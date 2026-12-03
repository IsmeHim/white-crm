<?php
declare(strict_types=1);

namespace CRM;

use InvalidArgumentException;

final class Importer {
    /**
     * Parse raw text or binary .zip archive supporting:
     * 0. ZIP Archive (.zip) containing .json/.jsonl/.ndjson/.txt/.csv/.tsv files (pure PHP + zlib, no ext-zip required)
     * 1. JSON Array: [ {...}, {...} ] or { items/data/records: [...] }
     * 2. Single JSON Object: {...}
     * 3. Concatenated JSON Stream / JSONL / NDJSON: {...}{...} or {...}\n{...}
     * 4. CSV / TSV with header row
     */
    public static function parseRaw(string $raw): array {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        if (str_starts_with($raw, "PK\x03\x04") || str_starts_with($raw, "PK\x05\x06")) {
            return self::parseZipBytes($raw);
        }
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        // 1. Try standard JSON first
        $decoded = json_decode($text, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            if (array_is_list($decoded)) {
                return array_values(array_filter($decoded, 'is_array'));
            }
            if (isset($decoded['groups']) && is_array($decoded['groups']) && array_is_list($decoded['groups'])) {
                return self::flattenGroupedExport($decoded['groups']);
            }
            foreach (['items', 'records', 'data', 'contacts', 'families'] as $wrapKey) {
                if (isset($decoded[$wrapKey]) && is_array($decoded[$wrapKey]) && array_is_list($decoded[$wrapKey])) {
                    return array_values(array_filter($decoded[$wrapKey], 'is_array'));
                }
            }
            return [$decoded];
        }

        // 2. Brace-balanced JSON stream parser for {...}{...} / JSONL / NDJSON
        $firstChar = $text[0];
        if ($firstChar === '{' || $firstChar === '[') {
            $items = self::parseJsonStream($text);
            if ($items) {
                return $items;
            }
            throw new InvalidArgumentException('รูปแบบ JSON ไม่ถูกต้อง กรุณาตรวจสอบวงเล็บปีกกาหรือเครื่องหมายคำพูด');
        }

        // 3. Fallback: CSV / TSV parser
        return self::parseCsv($text);
    }

    /**
     * Pure-PHP ZIP Central Directory extractor using built-in zlib (gzinflate).
     * Extracts all .json, .jsonl, .ndjson, .txt, .csv, .tsv entries inside the archive.
     */
    public static function parseZipBytes(string $zipBytes): array {
        $len = strlen($zipBytes);
        if ($len < 22) {
            throw new InvalidArgumentException('ไฟล์ .zip ไม่สมบูรณ์หรือมีขนาดเล็กเกินไป');
        }

        // Locate End of Central Directory (PK\x05\x06) within last 65,557 bytes
        $minOff = max(0, $len - 65557);
        $eocd = -1;
        for ($i = $len - 22; $i >= $minOff; $i--) {
            if ($zipBytes[$i] === 'P' && substr($zipBytes, $i, 4) === "PK\x05\x06") {
                $eocd = $i;
                break;
            }
        }
        if ($eocd < 0) {
            throw new InvalidArgumentException('ไม่พบโครงสร้างสารบัญไฟล์ .zip (End of Central Directory)');
        }

        $cdSize   = unpack('V', substr($zipBytes, $eocd + 12, 4))[1];
        $cdOffset = unpack('V', substr($zipBytes, $eocd + 16, 4))[1];

        // Support ZIP64 if >65,535 files or >4GB
        if (($cdOffset === 0xFFFFFFFF || $cdSize === 0xFFFFFFFF) && $eocd >= 20 && substr($zipBytes, $eocd - 20, 4) === "PK\x06\x07") {
            $z64Off = unpack('P', substr($zipBytes, $eocd - 12, 8))[1];
            if ($z64Off >= 0 && $z64Off + 56 <= $len && substr($zipBytes, $z64Off, 4) === "PK\x06\x06") {
                $cdSize   = unpack('P', substr($zipBytes, $z64Off + 40, 8))[1];
                $cdOffset = unpack('P', substr($zipBytes, $z64Off + 48, 8))[1];
            }
        }

        $cdEnd = min($len, $cdOffset + $cdSize);
        $pos = $cdOffset;
        $allItems = [];
        $totalUncomp = 0;

        while ($pos + 46 <= $cdEnd && substr($zipBytes, $pos, 4) === "PK\x01\x02") {
            $method     = unpack('v', substr($zipBytes, $pos + 10, 2))[1];
            $compSize   = unpack('V', substr($zipBytes, $pos + 20, 4))[1];
            $uncompSize = unpack('V', substr($zipBytes, $pos + 24, 4))[1];
            $nameLen    = unpack('v', substr($zipBytes, $pos + 28, 2))[1];
            $extraLen   = unpack('v', substr($zipBytes, $pos + 30, 2))[1];
            $commentLen = unpack('v', substr($zipBytes, $pos + 32, 2))[1];
            $localOff   = unpack('V', substr($zipBytes, $pos + 42, 4))[1];

            $entryName = substr($zipBytes, $pos + 46, $nameLen);
            $pos += 46 + $nameLen + $extraLen + $commentLen;

            $normEntry = str_replace('\\', '/', $entryName);
            $baseName  = basename($normEntry);
            if (str_ends_with($normEntry, '/') || str_starts_with($normEntry, '__MACOSX/') || str_starts_with($baseName, '.')) {
                continue;
            }
            if (!preg_match('/\.(json|jsonl|ndjson|txt|csv|tsv)$/i', $baseName)) {
                continue;
            }
            if ($compSize === 0 || $uncompSize === 0) {
                continue;
            }
            if ($uncompSize > 64 * 1024 * 1024 || ($totalUncomp + $uncompSize) > 256 * 1024 * 1024) {
                throw new InvalidArgumentException('ขนาดข้อมูลภายในไฟล์ .zip ใหญ่เกินขีดจำกัดความปลอดภัย (256 MB)');
            }
            if ($localOff + 30 > $len || substr($zipBytes, $localOff, 4) !== "PK\x03\x04") {
                continue;
            }

            $lNameLen  = unpack('v', substr($zipBytes, $localOff + 26, 2))[1];
            $lExtraLen = unpack('v', substr($zipBytes, $localOff + 28, 2))[1];
            $dataOff   = $localOff + 30 + $lNameLen + $lExtraLen;
            if ($dataOff + $compSize > $len) {
                continue;
            }

            $compData = substr($zipBytes, $dataOff, $compSize);
            $content  = false;
            if ($method === 0) {
                $content = $compData;
            } elseif ($method === 8) {
                $content = @gzinflate($compData);
            } else {
                throw new InvalidArgumentException("ไฟล์ {$baseName} ใน .zip ใช้วิธีบีบอัดที่ไม่รองรับ (รองรับเฉพาะ ZIP มาตรฐาน Deflate/Store)");
            }

            if (is_string($content) && $content !== '') {
                $totalUncomp += strlen($content);
                try {
                    $subItems = self::parseRaw($content);
                    foreach ($subItems as $it) {
                        $allItems[] = $it;
                    }
                } catch (\Throwable) {
                    // Skip unreadable non-data entry inside zip
                }
            }
        }

        return $allItems;
    }

    private static function parseJsonStream(string $text): array {
        $items = [];
        $len = strlen($text);
        $depth = 0;
        $inString = false;
        $escape = false;
        $objStart = -1;

        for ($i = 0; $i < $len; $i++) {
            $ch = $text[$i];
            if ($inString) {
                if ($escape) {
                    $escape = false;
                } elseif ($ch === '\\') {
                    $escape = true;
                } elseif ($ch === '"') {
                    $inString = false;
                }
                continue;
            }

            if ($ch === '"') {
                $inString = true;
            } elseif ($ch === '{') {
                if ($depth === 0) {
                    $objStart = $i;
                }
                $depth++;
            } elseif ($ch === '}') {
                if ($depth > 0) {
                    $depth--;
                    if ($depth === 0 && $objStart >= 0) {
                        $chunk = substr($text, $objStart, $i - $objStart + 1);
                        $obj = json_decode($chunk, true);
                        if (is_array($obj) && !array_is_list($obj)) {
                            $items[] = $obj;
                        }
                        $objStart = -1;
                    }
                }
            }
        }
        return $items;
    }

    private static function parseCsv(string $text): array {
        $fp = fopen('php://temp', 'r+');
        if (!$fp) return [];
        fwrite($fp, $text);
        rewind($fp);

        $firstLine = fgets($fp);
        if ($firstLine === false) {
            fclose($fp);
            return [];
        }
        $delim = substr_count($firstLine, "\t") > substr_count($firstLine, ',') ? "\t" : ',';
        rewind($fp);

        $headers = fgetcsv($fp, 0, $delim, '"', '');
        if (!is_array($headers) || !$headers) {
            fclose($fp);
            return [];
        }
        $headers = array_map(fn($h) => trim((string)$h), $headers);

        $rows = [];
        while (($row = fgetcsv($fp, 0, $delim, '"', '')) !== false) {
            if ($row === [null] || !array_filter($row, fn($v) => trim((string)$v) !== '')) {
                continue;
            }
            $assoc = [];
            foreach ($headers as $idx => $h) {
                if ($h === '') continue;
                $assoc[$h] = isset($row[$idx]) ? trim((string)$row[$idx]) : '';
            }
            if ($assoc) {
                $rows[] = $assoc;
            }
        }
        fclose($fp);
        return $rows;
    }

    private static function flattenGroupedExport(array $groups): array {
        $out = [];
        foreach ($groups as $g) {
            if (!is_array($g)) continue;
            $groupTel = (string)($g['tel'] ?? '');
            $addresses = isset($g['addresses']) && is_array($g['addresses']) ? $g['addresses'] : [];
            $legacyList = isset($g['legacy_records']) && is_array($g['legacy_records']) ? $g['legacy_records'] : [];
            $families = isset($g['families']) && is_array($g['families']) ? $g['families'] : [];

            $pickBestAddr = static function (string $famId, array $famRow) use ($addresses, $legacyList): array {
                $best = null;
                foreach ($addresses as $a) {
                    if (!is_array($a) || (string)($a['is_deleted'] ?? '0') === '1') continue;
                    $hasData = trim((string)($a['address'] ?? '')) !== ''
                        || trim((string)($a['province'] ?? '')) !== ''
                        || trim((string)($a['ampor'] ?? '')) !== ''
                        || trim((string)($a['tambon'] ?? '')) !== '';
                    if (!$hasData) continue;
                    $sameFam = ($famId !== '' && (string)($a['family_id'] ?? '') === $famId);
                    $isMain  = ((string)($a['main_address'] ?? '') === '1');
                    if ($sameFam && $isMain) {
                        $best = $a;
                        break;
                    }
                    if ($best === null || ($sameFam && (string)($best['family_id'] ?? '') !== $famId) || ($isMain && (string)($best['main_address'] ?? '') !== '1')) {
                        $best = $a;
                    }
                }
                if ($best !== null) {
                    return $best;
                }
                $famHasAddr = trim((string)($famRow['address'] ?? '')) !== ''
                    || trim((string)($famRow['province'] ?? '')) !== ''
                    || trim((string)($famRow['ampor'] ?? '')) !== ''
                    || trim((string)($famRow['tambon'] ?? '')) !== '';
                if ($famHasAddr) {
                    return $famRow;
                }
                if (!empty($legacyList[0]) && is_array($legacyList[0])) {
                    return $legacyList[0];
                }
                return $famRow;
            };

            if ($families) {
                foreach ($families as $fam) {
                    if (!is_array($fam)) continue;
                    $fid = trim((string)($fam['id'] ?? ''));
                    $addrSrc = $pickBestAddr($fid, $fam);
                    $legName = (!empty($legacyList[0]['name']) && is_string($legacyList[0]['name'])) ? $legacyList[0]['name'] : '';
                    $out[] = [
                        'source_id'    => $fid,
                        'name'         => trim((string)($fam['name'] ?? '')) !== '' ? $fam['name'] : $legName,
                        'tel'          => trim((string)($fam['tel'] ?? '')) !== '' ? $fam['tel'] : $groupTel,
                        'email'        => $fam['email'] ?? '',
                        'job'          => $fam['job'] ?? '',
                        'dob_str'      => $fam['dob'] ?? '',
                        'created_date' => $fam['created_date'] ?? '',
                        'address'      => [
                            'address'         => $addrSrc['address'] ?? '',
                            'subdistrictText' => $addrSrc['tambon'] ?? ($addrSrc['subdistrictText'] ?? ''),
                            'districtText'    => $addrSrc['ampor'] ?? ($addrSrc['districtText'] ?? ''),
                            'provinceText'    => $addrSrc['province'] ?? ($addrSrc['provinceText'] ?? ''),
                            'zipcodeText'     => $addrSrc['zipcode'] ?? ($addrSrc['zipcodeText'] ?? ''),
                        ],
                    ];
                }
            } elseif (!empty($legacyList[0]) && is_array($legacyList[0])) {
                $leg = $legacyList[0];
                $addrSrc = $pickBestAddr('', $leg);
                $out[] = [
                    'source_id'    => (string)($leg['id'] ?? ''),
                    'name'         => $leg['name'] ?? '',
                    'tel'          => trim((string)($leg['tel'] ?? '')) !== '' ? $leg['tel'] : $groupTel,
                    'created_date' => $leg['created_date'] ?? '',
                    'address'      => [
                        'address'         => $addrSrc['address'] ?? '',
                        'subdistrictText' => $addrSrc['tambon'] ?? '',
                        'districtText'    => $addrSrc['ampor'] ?? '',
                        'provinceText'    => $addrSrc['province'] ?? '',
                        'zipcodeText'     => $addrSrc['zipcode'] ?? '',
                    ],
                ];
            }
        }
        return $out;
    }

    private static function cleanToken(mixed $v, bool $rejectNumericCode = false): string {
        if (!is_scalar($v)) return '';
        $s = str_replace("\xC2\xA0", ' ', (string)$v);
        $s = trim($s);
        if ($s === '' || $s === '-' || $s === '--' || $s === 'null' || $s === 'undefined') return '';
        if (preg_match('/^(--|เลือก|ไม่ระบุ|select)/iu', $s)) return '';
        if ($rejectNumericCode && preg_match('/^\d+$/', $s)) return '';
        return preg_replace('/\s+/u', ' ', $s) ?? $s;
    }

    /**
     * Extract a real Thai or international phone number, rejecting dummy placeholders (000000, 010101, etc.).
     * Returns [formattedPhone, extraPhoneNote].
     */
    private static function extractCleanPhone(string $rawTelStr): array {
        if ($rawTelStr === '') return ['', ''];
        $cleaned = ltrim($rawTelStr, ". \t\n\r\0\x0B");
        if ($cleaned === '') return ['', ''];

        // Fix accidental double leading zero on 11-digit Thai mobile: 00[689]XXXXXXXX -> 0[689]XXXXXXXX
        $onlyDigits = preg_replace('/\D+/', '', $cleaned) ?? '';
        if (strlen($onlyDigits) === 11 && preg_match('/^00[689]\d{8}$/', $onlyDigits)) {
            return [Schema::formatPhone(substr($onlyDigits, 1)), ''];
        }

        // International number 00[1-9]... (>= 11 digits) or +[1-9]...
        if (preg_match('/^(00[1-9]\d{8,14}|\+[1-9]\d{7,14})$/', $onlyDigits !== '' && str_starts_with($cleaned, '+') ? ('+' . $onlyDigits) : $onlyDigits)) {
            return [mb_substr($cleaned, 0, 30), ''];
        }

        // Reject obvious dummy placeholder digit strings (all zeros, 01..., <9 digits, 0123456789)
        if ($onlyDigits !== '') {
            if (preg_match('/^0+$/', $onlyDigits) || strlen($onlyDigits) < 9 || str_starts_with($onlyDigits, '00') || str_starts_with($onlyDigits, '01') || str_starts_with($onlyDigits, '012345')) {
                return ['', ''];
            }
        }

        // Standard Thai mobile (06, 08, 09) or landline (02, 03, 04, 05, 07)
        if (preg_match_all('/0[2-9][\d\- ]{7,11}/', $cleaned, $matches) && !empty($matches[0])) {
            $validFound = [];
            foreach ($matches[0] as $cand) {
                $d = preg_replace('/\D+/', '', $cand) ?? '';
                if ((str_starts_with($d, '02') || preg_match('/^0[3457]/', $d)) && strlen($d) === 9) {
                    $validFound[] = Schema::formatPhone($d);
                } elseif (preg_match('/^0[689]/', $d) && strlen($d) === 10) {
                    $validFound[] = Schema::formatPhone($d);
                } elseif (strlen($d) >= 9 && strlen($d) <= 10) {
                    $validFound[] = Schema::formatPhone($d);
                }
            }
            $validFound = array_values(array_unique($validFound));
            if ($validFound) {
                $extra = count($validFound) > 1 ? ('เบอร์สำรอง: ' . implode(', ', array_slice($validFound, 1))) : '';
                return [$validFound[0], $extra];
            }
        }

        return ['', ''];
    }

    /**
     * Normalize a raw object (White Channel family/edit JSON OR flat JSON/CSV) into a CRM contacts payload.
     * Returns null if record has no usable name and phone.
     */
    public static function normalizeContact(array $raw, string $defaultType = 'donor', string $defaultTag = ''): ?array {
        $personal = isset($raw['personal']) && is_array($raw['personal']) ? $raw['personal'] : [];
        $addrObj  = isset($raw['address']) && is_array($raw['address']) ? $raw['address'] : null;
        $metaObj  = isset($raw['meta']) && is_array($raw['meta']) ? $raw['meta'] : [];

        // 1. Legacy ID / Source ID
        $legacyId = self::cleanToken($raw['legacy_id'] ?? $raw['รหัสระบบเก่า'] ?? '');
        if ($legacyId === '') {
            $srcId = self::cleanToken($raw['source_id'] ?? ($raw['id'] ?? ''));
            if ($srcId !== '' && !str_starts_with($srcId, 'con_')) {
                $legacyId = str_starts_with($srcId, 'WC-') ? $srcId : ('WC-' . $srcId);
            } elseif (!empty($metaObj['url']) && preg_match('#/family/edit/(\d+)#', (string)$metaObj['url'], $m)) {
                $legacyId = 'WC-' . $m[1];
            }
        }

        // 2. Name
        $rawName = $personal['name']
            ?? $raw['name']
            ?? $raw['fullname']
            ?? $raw['full_name']
            ?? $raw['ชื่อ-นามสกุล']
            ?? $raw['ชื่อ']
            ?? '';
        $name = self::cleanToken($rawName);

        // 3. Phone
        $rawTel = $personal['tel']
            ?? $personal['phone']
            ?? $raw['phone']
            ?? $raw['tel']
            ?? $raw['mobile']
            ?? $raw['เบอร์โทรศัพท์']
            ?? $raw['เบอร์โทร']
            ?? '';
        $rawTelStr = self::cleanToken($rawTel);
        [$phone, $extraPhoneNote] = self::extractCleanPhone($rawTelStr);
        $extraNotes = [];
        if ($extraPhoneNote !== '') {
            $extraNotes[] = $extraPhoneNote;
        }

        // 4. Email
        $rawEmail = self::cleanToken($personal['email'] ?? $raw['email'] ?? $raw['อีเมล'] ?? '');
        $email = '';
        if ($rawEmail !== '') {
            if (filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) {
                $email = $rawEmail;
            } else {
                $extraNotes[] = 'อีเมลเดิม: ' . $rawEmail;
            }
        }

        // 5. Address & Province (also supports flat tambon / ampor)
        $fullAddress = '';
        $province = '';

        if ($addrObj !== null || isset($raw['tambon']) || isset($raw['ampor'])) {
            $srcAddr = $addrObj ?? $raw;
            $line = self::cleanToken($srcAddr['address'] ?? '');
            $sub  = self::cleanToken(($srcAddr['subdistrictText'] ?? '') !== '' ? $srcAddr['subdistrictText'] : (($srcAddr['tambon'] ?? '') !== '' ? $srcAddr['tambon'] : ($srcAddr['subdistrict'] ?? '')), true);
            $dist = self::cleanToken(($srcAddr['districtText'] ?? '') !== '' ? $srcAddr['districtText'] : (($srcAddr['ampor'] ?? '') !== '' ? $srcAddr['ampor'] : ($srcAddr['district'] ?? '')), true);
            $prov = self::cleanToken(($srcAddr['provinceText'] ?? '') !== '' ? $srcAddr['provinceText'] : ($srcAddr['province'] ?? ''), true);
            $zip  = self::cleanToken(($srcAddr['zipcodeText'] ?? '') !== '' ? $srcAddr['zipcodeText'] : ($srcAddr['zipcode'] ?? ''));

            if ($prov !== '') {
                $normProv = Schema::detectProvince($prov);
                if ($normProv !== '') $prov = $normProv;
            } elseif ($line !== '') {
                $prov = Schema::detectProvince($line);
            }
            $province = $prov;

            $isBkk = ($province === 'กรุงเทพมหานคร');
            $parts = [];
            if ($line !== '') $parts[] = $line;
            if ($sub !== '' && ($line === '' || mb_strpos($line, $sub) === false)) {
                if (preg_match('/^(แขวง|ต\.|ตำบล)/u', $sub)) {
                    $parts[] = $sub;
                } else {
                    $parts[] = ($isBkk ? 'แขวง' : 'ต.') . $sub;
                }
            }
            if ($dist !== '' && ($line === '' || mb_strpos($line, $dist) === false)) {
                if (preg_match('/^(เขต|อ\.|อำเภอ)/u', $dist)) {
                    $parts[] = $dist;
                } else {
                    $parts[] = ($isBkk ? 'เขต' : 'อ.') . $dist;
                }
            }
            if ($prov !== '' && ($line === '' || mb_strpos($line, $prov) === false)) {
                if ($isBkk || preg_match('/^(จ\.|จังหวัด)/u', $prov)) {
                    $parts[] = $prov;
                } else {
                    $parts[] = 'จ.' . $prov;
                }
            }
            if ($zip !== '' && ($line === '' || mb_strpos($line, $zip) === false)) {
                $parts[] = $zip;
            }
            $fullAddress = implode(' ', $parts);
        } else {
            $fullAddress = self::cleanToken($raw['address'] ?? $raw['ที่อยู่'] ?? $raw['ที่อยู่จัดส่ง'] ?? '');
            $province = self::cleanToken($raw['province'] ?? $raw['จังหวัด'] ?? '', true);
            if ($province !== '') {
                $normProv = Schema::detectProvince($province);
                if ($normProv !== '') $province = $normProv;
            } elseif ($fullAddress !== '') {
                $province = Schema::detectProvince($fullAddress);
            }
        }

        // Rescue valid phone from address text if primary phone was blank/dummy
        if ($phone === '' && $fullAddress !== '') {
            [$rescuedPhone, ] = self::extractCleanPhone($fullAddress);
            if ($rescuedPhone !== '') {
                $phone = $rescuedPhone;
            }
        }

        // Skip completely blank/junk records (no name, no valid phone, no street address)
        $hasStreetAddr = ($addrObj !== null ? self::cleanToken($addrObj['address'] ?? '') !== '' : $fullAddress !== '');
        if ($name === '' && $phone === '' && !$hasStreetAddr) {
            return null;
        }
        if ($name === '') {
            $name = $phone !== '' ? ('ไม่ระบุชื่อ (' . $phone . ')') : ('ผู้บริจาค (' . ($legacyId !== '' ? $legacyId : 'ไม่ระบุชื่อ') . ')');
        }

        // 6. Personal extras -> notes
        if (isset($personal['gender'])) {
            if (is_array($personal['gender']) && !empty($personal['gender']['checked'])) {
                $gTxt = self::cleanToken($personal['gender']['text'] ?? '');
                if ($gTxt !== '') $extraNotes[] = 'เพศ: ' . $gTxt;
            } elseif (is_string($personal['gender'])) {
                $gTxt = self::cleanToken($personal['gender']);
                if ($gTxt !== '') $extraNotes[] = 'เพศ: ' . $gTxt;
            }
        }
        if (isset($personal['dob']) && is_array($personal['dob'])) {
            $d = self::cleanToken($personal['dob']['day'] ?? '');
            $m = self::cleanToken($personal['dob']['month'] ?? '');
            $y = self::cleanToken($personal['dob']['year'] ?? '');
            if (($d !== '' && $d !== '0') || ($m !== '' && $m !== '0') || ($y !== '' && $y !== '0')) {
                $extraNotes[] = 'วันเกิด: ' . implode('/', array_filter([$d ?: '-', $m ?: '-', $y ?: '-']));
            }
        } elseif (!empty($raw['dob_str']) && is_string($raw['dob_str']) && !str_starts_with((string)$raw['dob_str'], '0000-00-00')) {
            $extraNotes[] = 'วันเกิด: ' . self::cleanToken($raw['dob_str']);
        }
        $job = self::cleanToken($personal['job'] ?? $raw['job'] ?? '');
        if ($job !== '') {
            $extraNotes[] = 'อาชีพ: ' . $job;
        }
        if (!empty($raw['created_date']) && is_string($raw['created_date']) && !str_starts_with($raw['created_date'], '0000-00-00')) {
            $extraNotes[] = 'บันทึกในระบบเดิม: ' . substr(trim($raw['created_date']), 0, 10);
        }
        $rawNotes = self::cleanToken($raw['notes'] ?? $raw['note'] ?? $raw['หมายเหตุ'] ?? '');
        if ($rawNotes !== '') {
            array_unshift($extraNotes, $rawNotes);
        }
        $metaUrl = self::cleanToken($metaObj['url'] ?? '');
        if ($metaUrl !== '') {
            $extraNotes[] = 'อ้างอิงเดิม: ' . $metaUrl;
        }

        // 7. Type & Tags
        $rawType = self::cleanToken($raw['type'] ?? '');
        if (!in_array($rawType, ['donor', 'member', 'organization'], true)) {
            if (preg_match('/^(บจก\.|หจก\.|บริษัท|มูลนิธิ|สมาคม|มัสยิด|โรงเรียน|ชมรม)/u', $name)) {
                $rawType = 'organization';
            } else {
                $rawType = in_array($defaultType, ['donor', 'member', 'organization'], true) ? $defaultType : 'donor';
            }
        }

        $tagList = array_filter(array_map('trim', explode(',', (string)($raw['tags'] ?? $raw['แท็ก'] ?? ''))));
        if ($defaultTag !== '' && !in_array($defaultTag, $tagList, true)) {
            $tagList[] = $defaultTag;
        }

        return [
            'name'      => mb_substr($name, 0, 350),
            'phone'     => mb_substr($phone, 0, 30),
            'email'     => mb_substr($email, 0, 350),
            'type'      => $rawType,
            'province'  => mb_substr($province, 0, 350),
            'address'   => mb_substr($fullAddress, 0, 6000),
            'tags'      => mb_substr(implode(', ', $tagList), 0, 350),
            'notes'     => mb_substr(implode(' | ', $extraNotes), 0, 6000),
            'legacy_id' => mb_substr($legacyId, 0, 350),
        ];
    }

    /**
     * Import an array of raw or normalized items into contacts collection.
     * Supports mode = 'upsert' (update existing by legacy_id or phone) or 'skip_existing'.
     */
    public static function importContacts(
        Store $store,
        array $rawItems,
        string $actorId,
        string $mode = 'upsert',
        string $defaultType = 'donor',
        string $defaultTag = ''
    ): array {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $mode = in_array($mode, ['upsert', 'skip_existing', 'create_all'], true) ? $mode : 'upsert';
        $now = crm_now();

        // Build lookup indexes of existing contacts
        $byLegacyId = [];
        $byPhoneDigits = [];
        foreach ($store->summaries('contacts') as $c) {
            $cid = (string)($c['id'] ?? '');
            if ($cid === '') continue;
            $leg = trim((string)($c['legacy_id'] ?? ''));
            if ($leg !== '') {
                $byLegacyId[mb_strtolower($leg, 'UTF-8')] = $cid;
            }
            $digits = preg_replace('/\D+/', '', (string)($c['phone'] ?? '')) ?? '';
            if (strlen($digits) >= 9) {
                $byPhoneDigits[$digits] = $cid;
            }
        }

        $created = 0;
        $updated = 0;
        $skippedDuplicate = 0;
        $skippedEmpty = 0;

        // Track changes within this batch so duplicate rows inside the SAME file don't collide
        $pendingRecords = [];
        $pendingExpectedVer = [];

        // Flush in chunks of 1,500 inside SQLite transactions to keep memory low and throughput high
        $flushPending = static function () use ($store, &$pendingRecords, &$pendingExpectedVer): void {
            if (!$pendingRecords) return;
            $batch = [];
            foreach ($pendingRecords as $cid => $rec) {
                $change = [
                    'collection' => 'contacts',
                    'id'         => $cid,
                    'record'     => $rec,
                    'summary'    => Schema::summary('contacts', $rec),
                ];
                if (isset($pendingExpectedVer[$cid])) {
                    $change['expected_version'] = $pendingExpectedVer[$cid];
                }
                $batch[] = $change;
            }
            $store->transact($batch);
            $pendingRecords = [];
            $pendingExpectedVer = [];
        };

        foreach ($rawItems as $rawItem) {
            if (!is_array($rawItem)) {
                $skippedEmpty++;
                continue;
            }
            $norm = self::normalizeContact($rawItem, $defaultType, $defaultTag);
            if ($norm === null) {
                $skippedEmpty++;
                continue;
            }

            $legKey = $norm['legacy_id'] !== '' ? mb_strtolower($norm['legacy_id'], 'UTF-8') : '';
            $pDigits = preg_replace('/\D+/', '', $norm['phone']) ?? '';

            $matchedId = '';
            if ($mode !== 'create_all') {
                if ($legKey !== '' && isset($byLegacyId[$legKey])) {
                    $matchedId = $byLegacyId[$legKey];
                } elseif (strlen($pDigits) >= 9 && isset($byPhoneDigits[$pDigits])) {
                    $matchedId = $byPhoneDigits[$pDigits];
                }
            }

            if ($matchedId !== '') {
                if ($mode === 'skip_existing') {
                    $skippedDuplicate++;
                    continue;
                }

                if (isset($pendingRecords[$matchedId])) {
                    $existing = $pendingRecords[$matchedId];
                } else {
                    $existing = $store->read('contacts', $matchedId);
                    if (!$existing || !empty($existing['deleted_at'])) {
                        $matchedId = '';
                    } else {
                        $pendingExpectedVer[$matchedId] = (int)$existing['version'];
                        $existing['version']++;
                    }
                }

                if ($matchedId !== '' && isset($existing)) {
                    if ($norm['name'] !== '') $existing['name'] = $norm['name'];
                    if ($norm['phone'] !== '') $existing['phone'] = $norm['phone'];
                    if ($norm['email'] !== '') $existing['email'] = $norm['email'];
                    if ($norm['address'] !== '') $existing['address'] = $norm['address'];
                    if ($norm['province'] !== '') $existing['province'] = $norm['province'];
                    if ($norm['legacy_id'] !== '') $existing['legacy_id'] = $norm['legacy_id'];
                    if ($norm['tags'] !== '') {
                        $mergedTags = array_unique(array_filter(array_map('trim', array_merge(
                            explode(',', (string)($existing['tags'] ?? '')),
                            explode(',', $norm['tags'])
                        ))));
                        $existing['tags'] = mb_substr(implode(', ', $mergedTags), 0, 350);
                    }
                    if ($norm['notes'] !== '' && trim((string)($existing['notes'] ?? '')) === '') {
                        $existing['notes'] = $norm['notes'];
                    }
                    $existing['updated_at'] = $now;

                    if (!isset($pendingRecords[$matchedId])) {
                        $updated++;
                    }
                    $pendingRecords[$matchedId] = $existing;
                    if ($legKey !== '') $byLegacyId[$legKey] = $matchedId;
                    if (strlen($pDigits) >= 9) $byPhoneDigits[$pDigits] = $matchedId;
                    if (count($pendingRecords) >= 1500) $flushPending();
                    continue;
                }
            }

            // Create new contact
            $newId = crm_id('con');
            $record = [
                'id'         => $newId,
                'version'    => 1,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
                'created_by' => $actorId,
            ] + $norm;

            $pendingRecords[$newId] = $record;
            if ($legKey !== '') $byLegacyId[$legKey] = $newId;
            if (strlen($pDigits) >= 9) $byPhoneDigits[$pDigits] = $newId;
            $created++;
            if (count($pendingRecords) >= 1500) $flushPending();
        }

        $flushPending();

        return [
            'created'           => $created,
            'updated'           => $updated,
            'skipped_duplicate' => $skippedDuplicate,
            'skipped_empty'     => $skippedEmpty,
            'total_processed'   => $created + $updated + $skippedDuplicate + $skippedEmpty,
        ];
    }

    /**
     * Read current Auto-Watch Folder configuration and live folder counters.
     */
    public static function getWatchStatus(Store $store): array {
        $base = $store->basePath();
        $inboxDir  = $base . '/imports/inbox';
        $doneDir   = $base . '/imports/done';
        $failedDir = $base . '/imports/failed';

        foreach ([$inboxDir, $doneDir, $failedDir] as $d) {
            if (!is_dir($d)) @mkdir($d, 0700, true);
        }

        $cfg = $store->read('settings', 'cfg_auto_import') ?? [];
        $enabled     = !array_key_exists('enabled', $cfg) ? true : !empty($cfg['enabled']);
        $mode        = in_array($cfg['mode'] ?? '', ['upsert', 'skip_existing'], true) ? $cfg['mode'] : 'upsert';
        $defaultType = in_array($cfg['default_type'] ?? '', ['donor', 'member', 'organization'], true) ? $cfg['default_type'] : 'donor';
        $defaultTag  = trim((string)($cfg['default_tag'] ?? ''));
        $history     = isset($cfg['history']) && is_array($cfg['history']) ? $cfg['history'] : [];

        $inboxFiles = [];
        if (is_dir($inboxDir)) {
            foreach (new \FilesystemIterator($inboxDir, \FilesystemIterator::SKIP_DOTS) as $f) {
                $fn = $f->getFilename();
                if (!$f->isFile() || str_starts_with($fn, '.') || str_starts_with($fn, '~')) continue;
                if (preg_match('/\.(tmp|part|crdownload)$/i', $fn)) continue;
                if (preg_match('/\.(zip|json|jsonl|ndjson|txt|csv|tsv)$/i', $fn)) {
                    $inboxFiles[] = [
                        'name'       => $fn,
                        'size_bytes' => (int)$f->getSize(),
                        'mtime'      => gmdate('Y-m-d\\TH:i:s\\Z', (int)$f->getMTime()),
                    ];
                }
            }
        }

        $doneCount = 0;
        if (is_dir($doneDir)) {
            foreach (new \FilesystemIterator($doneDir, \FilesystemIterator::SKIP_DOTS) as $f) {
                if ($f->isFile() && !str_starts_with($f->getFilename(), '.')) $doneCount++;
            }
        }

        $failedCount = 0;
        if (is_dir($failedDir)) {
            foreach (new \FilesystemIterator($failedDir, \FilesystemIterator::SKIP_DOTS) as $f) {
                if ($f->isFile() && !str_starts_with($f->getFilename(), '.')) $failedCount++;
            }
        }

        $realInbox = realpath($inboxDir) ?: $inboxDir;
        $realDone  = realpath($doneDir) ?: $doneDir;

        return [
            'enabled'      => $enabled,
            'mode'         => $mode,
            'default_type' => $defaultType,
            'default_tag'  => $defaultTag,
            'last_scan_at' => (string)($cfg['last_scan_at'] ?? ''),
            'inbox_path'   => $realInbox,
            'done_path'    => $realDone,
            'inbox_count'  => count($inboxFiles),
            'inbox_files'  => array_slice($inboxFiles, 0, 20),
            'done_count'   => $doneCount,
            'failed_count' => $failedCount,
            'history'      => array_slice($history, 0, 30),
        ];
    }

    /**
     * Save Auto-Watch Folder configuration.
     */
    public static function saveWatchSettings(Store $store, array $input): array {
        $now = crm_now();
        $cur = $store->read('settings', 'cfg_auto_import');
        $prevVer = $cur ? (int)$cur['version'] : null;

        $rec = $cur ?? [
            'id'         => 'cfg_auto_import',
            'version'    => 0,
            'created_at' => $now,
            'deleted_at' => null,
            'history'    => [],
        ];

        if (array_key_exists('enabled', $input)) {
            $rec['enabled'] = !empty($input['enabled']);
        }
        if (isset($input['mode']) && in_array($input['mode'], ['upsert', 'skip_existing'], true)) {
            $rec['mode'] = $input['mode'];
        }
        if (isset($input['default_type']) && in_array($input['default_type'], ['donor', 'member', 'organization'], true)) {
            $rec['default_type'] = $input['default_type'];
        }
        if (array_key_exists('default_tag', $input)) {
            $rec['default_tag'] = mb_substr(trim((string)$input['default_tag']), 0, 120);
        }
        if (!empty($input['clear_history'])) {
            $rec['history'] = [];
        }

        $rec['updated_at'] = $now;
        $rec['version'] = ((int)$rec['version']) + 1;

        $change = [
            'collection' => 'settings',
            'id'         => 'cfg_auto_import',
            'record'     => $rec,
            'summary'    => ['id' => 'cfg_auto_import', 'created_at' => $rec['created_at'], 'updated_at' => $now, 'deleted_at' => null, 'version' => $rec['version']],
        ];
        if ($prevVer !== null) {
            $change['expected_version'] = $prevVer;
        }
        $store->transact([$change]);
        return self::getWatchStatus($store);
    }

    /**
     * Scan storage/imports/inbox/, import ready files, move to done/ (or failed/), and record history.
     * Uses non-blocking flock so concurrent browser tabs + CLI never process the same file twice.
     */
    public static function scanWatchFolder(Store $store, string $actorId = 'auto_watch', bool $forceImmediate = false): array {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $base = $store->basePath();
        $inboxDir  = $base . '/imports/inbox';
        $doneDir   = $base . '/imports/done';
        $failedDir = $base . '/imports/failed';
        $lockFile  = $base . '/locks/auto_import.lock';

        foreach ([$inboxDir, $doneDir, $failedDir, dirname($lockFile)] as $d) {
            if (!is_dir($d)) @mkdir($d, 0700, true);
        }

        $cfg = $store->read('settings', 'cfg_auto_import') ?? [];
        $enabled = !array_key_exists('enabled', $cfg) ? true : !empty($cfg['enabled']);
        if (!$enabled && !$forceImmediate) {
            return [
                'processed_files' => 0,
                'created'         => 0,
                'updated'         => 0,
                'results'         => [],
                'status'          => self::getWatchStatus($store),
            ];
        }

        $lockFp = @fopen($lockFile, 'c+');
        if (!$lockFp || !flock($lockFp, LOCK_EX | LOCK_NB)) {
            if ($lockFp) fclose($lockFp);
            return [
                'processed_files' => 0,
                'created'         => 0,
                'updated'         => 0,
                'results'         => [],
                'busy'            => true,
                'status'          => self::getWatchStatus($store),
            ];
        }

        try {
            $mode        = in_array($cfg['mode'] ?? '', ['upsert', 'skip_existing'], true) ? $cfg['mode'] : 'upsert';
            $defaultType = in_array($cfg['default_type'] ?? '', ['donor', 'member', 'organization'], true) ? $cfg['default_type'] : 'donor';
            $defaultTag  = trim((string)($cfg['default_tag'] ?? ''));

            $candidates = [];
            $nowTs = time();
            foreach (new \FilesystemIterator($inboxDir, \FilesystemIterator::SKIP_DOTS) as $f) {
                $fn = $f->getFilename();
                if (!$f->isFile() || str_starts_with($fn, '.') || str_starts_with($fn, '~')) continue;
                if (preg_match('/\.(tmp|part|crdownload)$/i', $fn)) continue;
                if (!preg_match('/\.(zip|json|jsonl|ndjson|txt|csv|tsv)$/i', $fn)) continue;

                // Wait at least 2s after last write when background polling so half-copied files settle
                if (!$forceImmediate && ($nowTs - (int)$f->getMTime()) < 2) {
                    continue;
                }
                $candidates[] = $f->getPathname();
            }

            sort($candidates);
            // Process at most 15 files per tick so web requests always finish fast
            $candidates = array_slice($candidates, 0, 15);

            $results = [];
            $totCreated = 0;
            $totUpdated = 0;
            $newHistory = [];

            foreach ($candidates as $filePath) {
                $origName = basename($filePath);
                $sizeBytes = (int)@filesize($filePath);
                $stampPrefix = gmdate('Ymd_His', time() + 7 * 3600) . '_' . substr(bin2hex(random_bytes(2)), 0, 4) . '_';

                // Check file is readable and not locked by writer
                $testFp = @fopen($filePath, 'rb');
                if (!$testFp) {
                    continue;
                }
                $raw = stream_get_contents($testFp);
                fclose($testFp);
                if ($raw === false) {
                    continue;
                }

                try {
                    $items = self::parseRaw($raw);
                    unset($raw);
                    if (!$items) {
                        throw new InvalidArgumentException('ไม่พบรายการข้อมูลที่อ่านได้ในไฟล์');
                    }
                    $st = self::importContacts($store, $items, $actorId, $mode, $defaultType, $defaultTag);
                    unset($items);

                    $destPath = $doneDir . '/' . $stampPrefix . $origName;
                    if (!@rename($filePath, $destPath)) {
                        if (@copy($filePath, $destPath)) @unlink($filePath);
                    }

                    $totCreated += $st['created'];
                    $totUpdated += $st['updated'];

                    $entry = [
                        'at'                => crm_now(),
                        'filename'          => $origName,
                        'archived_as'       => basename($destPath),
                        'size_bytes'        => $sizeBytes,
                        'status'            => 'success',
                        'created'           => $st['created'],
                        'updated'           => $st['updated'],
                        'skipped_duplicate' => $st['skipped_duplicate'],
                        'skipped_empty'     => $st['skipped_empty'],
                        'error'             => '',
                    ];
                    $results[] = $entry;
                    $newHistory[] = $entry;
                } catch (\Throwable $e) {
                    $destPath = $failedDir . '/' . $stampPrefix . $origName;
                    if (!@rename($filePath, $destPath)) {
                        if (@copy($filePath, $destPath)) @unlink($filePath);
                    }
                    $entry = [
                        'at'                => crm_now(),
                        'filename'          => $origName,
                        'archived_as'       => basename($destPath),
                        'size_bytes'        => $sizeBytes,
                        'status'            => 'failed',
                        'created'           => 0,
                        'updated'           => 0,
                        'skipped_duplicate' => 0,
                        'skipped_empty'     => 0,
                        'error'             => $e->getMessage(),
                    ];
                    $results[] = $entry;
                    $newHistory[] = $entry;
                }
            }

            // Update cfg_auto_import history & last_scan_at when files were processed or forced scan
            if ($newHistory || $forceImmediate) {
                $now = crm_now();
                $freshCfg = $store->read('settings', 'cfg_auto_import');
                $prevVer = $freshCfg ? (int)$freshCfg['version'] : null;
                $rec = $freshCfg ?? [
                    'id'           => 'cfg_auto_import',
                    'version'      => 0,
                    'created_at'   => $now,
                    'deleted_at'   => null,
                    'enabled'      => $enabled,
                    'mode'         => $mode,
                    'default_type' => $defaultType,
                    'default_tag'  => $defaultTag,
                    'history'      => [],
                ];
                $oldHist = isset($rec['history']) && is_array($rec['history']) ? $rec['history'] : [];
                $rec['history'] = array_slice(array_merge($newHistory, $oldHist), 0, 50);
                $rec['last_scan_at'] = $now;
                $rec['updated_at'] = $now;
                $rec['version'] = ((int)$rec['version']) + 1;

                $change = [
                    'collection' => 'settings',
                    'id'         => 'cfg_auto_import',
                    'record'     => $rec,
                    'summary'    => ['id' => 'cfg_auto_import', 'created_at' => $rec['created_at'], 'updated_at' => $now, 'deleted_at' => null, 'version' => $rec['version']],
                ];
                if ($prevVer !== null) {
                    $change['expected_version'] = $prevVer;
                }
                $store->transact([$change]);
            }

            return [
                'processed_files' => count($results),
                'created'         => $totCreated,
                'updated'         => $totUpdated,
                'results'         => $results,
                'status'          => self::getWatchStatus($store),
            ];
        } finally {
            flock($lockFp, LOCK_UN);
            fclose($lockFp);
        }
    }
}
