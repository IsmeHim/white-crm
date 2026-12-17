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
                    // Detect Hadeeya V2 grouped/catalog export dropped into Auto-Watch inbox
                    if (self::isHadeeyaV2Payload($items)) {
                        $hst = self::importHadeeyaPayload($store, $items, $actorId);
                        $st = [
                            'created'           => (int)($hst['hadeeya_created'] ?? 0) + (int)($hst['stock_lots_created'] ?? 0) + (int)($hst['campaigns_created'] ?? 0) + (int)($hst['donations_created'] ?? 0),
                            'updated'           => (int)($hst['hadeeya_updated'] ?? 0) + (int)($hst['stock_lots_updated'] ?? 0) + (int)($hst['campaigns_updated'] ?? 0) + (int)($hst['donations_updated'] ?? 0),
                            'skipped_duplicate' => 0,
                            'skipped_empty'     => (int)($hst['hadeeya_skipped_deleted'] ?? 0),
                        ];
                    } else {
                        $st = self::importContacts($store, $items, $actorId, $mode, $defaultType, $defaultTag);
                    }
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

    /**
     * Detect whether decoded JSON data is a Hadeeya V2 export payload rather than contacts.
     */
    public static function isHadeeyaV2Payload(array $data): bool {
        if (($data['schema'] ?? '') === 'whitechannel.hadeeya.v2.grouped') {
            return true;
        }
        if (isset($data['hadeeya']) || isset($data['hadeeya_stock']) || isset($data['grouped'])) {
            return true;
        }
        $first = $data[0] ?? null;
        if (!is_array($first)) {
            return false;
        }
        if (isset($first['hadeeya']) && is_array($first['hadeeya']) && array_key_exists('stock_lots', $first)) {
            return true;
        }
        if (array_key_exists('amount_req', $first) && array_key_exists('code', $first) && array_key_exists('price', $first)) {
            return true;
        }
        if (array_key_exists('hadeeya_id', $first) && array_key_exists('add_date', $first) && array_key_exists('amount', $first)) {
            return true;
        }
        return false;
    }

    private static function toIsoTimestamp(string $raw, string $fallbackIso): string {
        $s = trim($raw);
        if ($s === '' || str_starts_with($s, '0000-00-00')) {
            return $fallbackIso;
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})/', $s, $m)) {
            $y = (int)substr($m[1], 0, 4);
            $mo = (int)substr($m[1], 5, 2);
            $da = (int)substr($m[1], 8, 2);
            if ($y >= 1990 && $y <= 2100 && checkdate($mo, $da, $y)) {
                $ts = strtotime($m[1] . ' ' . $m[2] . ' +0700');
                if ($ts !== false) {
                    return gmdate('Y-m-d\\TH:i:s\\Z', $ts);
                }
                return $m[1] . 'T' . $m[2] . 'Z';
            }
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})$/', $s, $m)) {
            $y = (int)substr($m[1], 0, 4);
            $mo = (int)substr($m[1], 5, 2);
            $da = (int)substr($m[1], 8, 2);
            if ($y >= 1990 && $y <= 2100 && checkdate($mo, $da, $y)) {
                return $m[1] . 'T00:00:00Z';
            }
        }
        return $fallbackIso;
    }

    private static function toCleanDate(string $raw, string $fallbackDate = ''): string {
        $s = substr(trim($raw), 0, 10);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m)) {
            $y = (int)$m[1];
            $mo = (int)$m[2];
            $da = (int)$m[3];
            if ($y >= 1990 && $y <= 2100 && checkdate($mo, $da, $y)) {
                return $s;
            }
        }
        return $fallbackDate;
    }

    /**
     * Import Hadeeya V2 JSON payload (from Web UI or Auto-Watch).
     * Accepts either:
     * - Grouped JSON: { schema: "whitechannel.hadeeya.v2.grouped", items: [...] } or flattened items array
     * - Bundle object: { grouped?: ..., hadeeya?: [...], hadeeya_stock?: [...], campaign?: [...], campaign_hadeeya?: [...] }
     * - Raw hadeeya[] array
     */
    public static function importHadeeyaPayload(Store $store, array $payload, string $actorId = 'hadeeya_import', array $options = []): array {
        $bundle = [
            'grouped'          => null,
            'hadeeya'          => [],
            'hadeeya_stock'    => [],
            'campaign'         => [],
            'campaign_hadeeya' => [],
            'donate'           => [],
            'donate_hadeeya'   => [],
        ];

        if (($payload['schema'] ?? '') === 'whitechannel.hadeeya.v2.grouped' && isset($payload['items']) && is_array($payload['items'])) {
            $bundle['grouped'] = $payload['items'];
        } elseif (isset($payload['grouped']) || isset($payload['hadeeya']) || isset($payload['campaign'])) {
            if (isset($payload['grouped']['items']) && is_array($payload['grouped']['items'])) {
                $bundle['grouped'] = $payload['grouped']['items'];
            } elseif (isset($payload['grouped']) && is_array($payload['grouped']) && array_is_list($payload['grouped'])) {
                $bundle['grouped'] = $payload['grouped'];
            }
            foreach (['hadeeya', 'hadeeya_stock', 'campaign', 'campaign_hadeeya', 'donate', 'donate_hadeeya'] as $k) {
                if (isset($payload[$k]) && is_array($payload[$k])) {
                    $bundle[$k] = $payload[$k];
                }
            }
            if (isset($payload['options']) && is_array($payload['options'])) {
                $options = array_merge($options, $payload['options']);
            }
        } elseif (array_is_list($payload) && !empty($payload[0]) && is_array($payload[0])) {
            $f = $payload[0];
            if (isset($f['hadeeya']) && is_array($f['hadeeya'])) {
                $bundle['grouped'] = $payload;
            } elseif (array_key_exists('amount_req', $f) && array_key_exists('code', $f)) {
                $bundle['hadeeya'] = $payload;
            } elseif (array_key_exists('hadeeya_id', $f) && array_key_exists('add_date', $f)) {
                $bundle['hadeeya_stock'] = $payload;
            } elseif (array_key_exists('is_delivery', $f) && array_key_exists('category_id', $f)) {
                $bundle['campaign'] = $payload;
            }
        }

        return self::importHadeeyaBundle($store, $bundle, $actorId, $options);
    }

    /**
     * Classify and load one or more Hadeeya V2 JSON files from disk and import into CRM V2.
     */
    public static function importHadeeyaFiles(Store $store, array $filePaths, string $actorId = 'cli_hadeeya_import', array $options = []): array {
        @ini_set('memory_limit', '3072M');
        @set_time_limit(0);

        $bundle = [
            'grouped'          => null,
            'hadeeya'          => [],
            'hadeeya_stock'    => [],
            'campaign'         => [],
            'campaign_hadeeya' => [],
            'donate_hadeeya'   => [],
            'donate_file'      => '',
        ];

        foreach ($filePaths as $fp) {
            if (!is_file($fp)) continue;
            $size = (int)@filesize($fp);
            $bn = strtolower(basename($fp));

            // Keep >50MB donate JSON path for direct memory-managed pass
            if ($size > 50 * 1048576 || str_contains($bn, '-donate-20') || preg_match('/(^|[-_])donate\.json$/i', $bn)) {
                // Peek first 2KB to verify it is raw donate array
                $h = @fopen($fp, 'rb');
                $head = $h ? (string)fread($h, 2048) : '';
                if ($h) fclose($h);
                if (str_contains($head, '"donate_date"') && str_contains($head, '"track_post"')) {
                    $bundle['donate_file'] = $fp;
                    continue;
                }
            }

            $raw = file_get_contents($fp);
            if ($raw === false || $raw === '') continue;
            $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
            $dec = json_decode($raw, true);
            unset($raw);
            if (!is_array($dec)) continue;

            if (($dec['schema'] ?? '') === 'whitechannel.hadeeya.v2.grouped' && isset($dec['items']) && is_array($dec['items'])) {
                $bundle['grouped'] = $dec['items'];
                continue;
            }
            if (!array_is_list($dec) || empty($dec[0]) || !is_array($dec[0])) {
                continue;
            }
            $f = $dec[0];
            if (isset($f['hadeeya']) && is_array($f['hadeeya'])) {
                $bundle['grouped'] = $dec;
            } elseif (array_key_exists('amount_req', $f) && array_key_exists('code', $f) && array_key_exists('price', $f)) {
                $bundle['hadeeya'] = $dec;
            } elseif (array_key_exists('hadeeya_id', $f) && array_key_exists('add_date', $f) && array_key_exists('amount', $f)) {
                $bundle['hadeeya_stock'] = $dec;
            } elseif (array_key_exists('is_delivery', $f) && array_key_exists('category_id', $f) && array_key_exists('name', $f)) {
                $bundle['campaign'] = $dec;
            } elseif (array_key_exists('hadeeya_quantity', $f) && array_key_exists('hadeeya_lock', $f)) {
                $bundle['campaign_hadeeya'] = $dec;
            } elseif (array_key_exists('donate_id', $f) && array_key_exists('hadeeya_id', $f) && array_key_exists('sent', $f)) {
                $bundle['donate_hadeeya'] = $dec;
            } elseif (array_key_exists('donate_date', $f) && array_key_exists('track_post', $f)) {
                $bundle['donate'] = $dec;
            }
        }

        return self::importHadeeyaBundle($store, $bundle, $actorId, $options);
    }

    /**
     * Core Hadeeya V2 multi-module importer:
     * - categories & campaigns
     * - hadeeya (skipping deleted status=3 by default)
     * - stock_lots & inventory_moves (net balance = max(0, received - used))
     * - receivers, missing contacts, and historical donations + donate_hadeeya links
     */
    public static function importHadeeyaBundle(Store $store, array $bundle, string $actorId = 'hadeeya_import', array $options = []): array {
        @ini_set('memory_limit', '3072M');
        @set_time_limit(0);

        $skipDeletedHadeeya = !array_key_exists('skip_deleted', $options) ? true : !empty($options['skip_deleted']);
        $importStock        = !array_key_exists('import_stock', $options) ? true : !empty($options['import_stock']);
        $resetStockQty      = !array_key_exists('reset_stock', $options) ? true : !empty($options['reset_stock']);
        $now = crm_now();

        $stats = [
            'categories_upserted'     => 0,
            'campaigns_created'       => 0,
            'campaigns_updated'       => 0,
            'hadeeya_created'         => 0,
            'hadeeya_updated'         => 0,
            'hadeeya_upserted'        => 0,
            'hadeeya_skipped_deleted' => 0,
            'stock_lots_created'      => 0,
            'stock_lots_updated'      => 0,
            'stock_lots_upserted'     => 0,
            'stock_positive_lots'     => 0,
            'stock_total_pieces'      => 0,
            'stock_clamped_negative'  => 0,
            'inventory_moves_upserted'=> 0,
            'contacts_created'        => 0,
            'receivers_upserted'      => 0,
            'donations_created'       => 0,
            'donations_updated'       => 0,
        ];

        $pdo = $store->pdo();
        $existingVersions = function (string $col) use ($pdo): array {
            $st = $pdo->prepare('SELECT id, version FROM records WHERE collection = ?');
            $st->execute([$col]);
            $map = [];
            while ($r = $st->fetch()) {
                $map[(string)$r['id']] = (int)$r['version'];
            }
            return $map;
        };

        $batch = [];
        $flush = static function () use ($store, &$batch): void {
            if (!$batch) return;
            $store->transact($batch);
            $batch = [];
        };

        // 1. Prepare Hadeeya items, stock intake/usage totals, and per-campaign linkage maps first
        $hadeeyaRows = [];
        $recvByHad = [];
        $usedByHad = [];
        $lotCountByHad = [];
        $primaryCampByHad = [];
        $byCampForHad = [];     // [hid => [crmCamId => [req, recv, used]]]
        $linkedCampForHad = []; // [hid => [crmCamId => true]]
        $linkedHadsForCamp = []; // [rawCid => [crmHadId => true]]
        $rawStockIntakes = [];  // [hsId => row]

        $ensureCampMetric = static function (array &$map, int $hid, int $rawCid): string {
            $camKey = 'cam_v2_' . $rawCid;
            if (!isset($map[$hid][$camKey])) {
                $map[$hid][$camKey] = [0, 0, 0]; // [req, recv, used]
            }
            return $camKey;
        };

        if (!empty($bundle['grouped']) && is_array($bundle['grouped'])) {
            foreach ($bundle['grouped'] as $g) {
                if (!is_array($g) || empty($g['hadeeya']) || !is_array($g['hadeeya'])) continue;
                $h = $g['hadeeya'];
                $hid = (int)($h['id'] ?? 0);
                if ($hid <= 0) continue;
                $hadeeyaRows[$hid] = $h;
                $isDelHad = $skipDeletedHadeeya && ((int)($h['status'] ?? 1) === 3);

                $sLots = isset($g['stock_lots']) && is_array($g['stock_lots']) ? $g['stock_lots'] : [];
                $lotCountByHad[$hid] = count($sLots);
                $rSum = 0;
                foreach ($sLots as $sl) {
                    if (isset($sl['id'])) {
                        $rawStockIntakes[(int)$sl['id']] = $sl;
                    }
                    $amt = (int)($sl['amount'] ?? 0);
                    $rSum += $amt;
                    $scid = (int)($sl['campaign_id'] ?? 0);
                    if ($scid > 0) {
                        $primaryCampByHad[$hid] = 'cam_v2_' . $scid;
                        $ck = $ensureCampMetric($byCampForHad, $hid, $scid);
                        $byCampForHad[$hid][$ck][1] += $amt;
                    }
                }
                $uSum = 0;
                foreach (($g['used_by_campaign'] ?? []) as $u) {
                    $uAmt = (int)($u['used_amount'] ?? 0);
                    $uSum += $uAmt;
                    $ucid = (int)($u['campaign_id'] ?? 0);
                    if ($ucid > 0) {
                        $ck = $ensureCampMetric($byCampForHad, $hid, $ucid);
                        $byCampForHad[$hid][$ck][2] += $uAmt;
                    }
                }
                foreach (($g['campaign_links'] ?? []) as $cl) {
                    $lcid = (int)($cl['campaign_id'] ?? 0);
                    if ($lcid <= 0) continue;
                    $ck = $ensureCampMetric($byCampForHad, $hid, $lcid);
                    $byCampForHad[$hid][$ck][0] += (int)($cl['hadeeya_quantity'] ?? 0);
                    $linkedCampForHad[$hid][$ck] = true;
                    if (!isset($primaryCampByHad[$hid])) {
                        $primaryCampByHad[$hid] = $ck;
                    }
                    if (!$isDelHad) {
                        $linkedHadsForCamp[$lcid]['had_v2_' . $hid] = true;
                    }
                }
                $recvByHad[$hid] = $rSum;
                $usedByHad[$hid] = $uSum;
            }
        } else {
            foreach (($bundle['hadeeya'] ?? []) as $h) {
                if (!is_array($h)) continue;
                $hid = (int)($h['id'] ?? 0);
                if ($hid > 0) $hadeeyaRows[$hid] = $h;
            }
            foreach (($bundle['hadeeya_stock'] ?? []) as $sl) {
                if (!is_array($sl)) continue;
                if (isset($sl['id'])) {
                    $rawStockIntakes[(int)$sl['id']] = $sl;
                }
                $hid = (int)($sl['hadeeya_id'] ?? 0);
                if ($hid <= 0) continue;
                $amt = (int)($sl['amount'] ?? 0);
                $lotCountByHad[$hid] = ($lotCountByHad[$hid] ?? 0) + 1;
                $recvByHad[$hid] = ($recvByHad[$hid] ?? 0) + $amt;
                $scid = (int)($sl['campaign_id'] ?? 0);
                if ($scid > 0) {
                    $primaryCampByHad[$hid] = 'cam_v2_' . $scid;
                    $ck = $ensureCampMetric($byCampForHad, $hid, $scid);
                    $byCampForHad[$hid][$ck][1] += $amt;
                }
            }
        }

        if (!empty($bundle['hadeeya_stock']) && is_array($bundle['hadeeya_stock'])) {
            foreach ($bundle['hadeeya_stock'] as $sl) {
                if (is_array($sl) && isset($sl['id'])) {
                    $rawStockIntakes[(int)$sl['id']] = $sl;
                }
            }
        }

        if (!empty($bundle['campaign_hadeeya']) && is_array($bundle['campaign_hadeeya'])) {
            foreach ($bundle['campaign_hadeeya'] as $ch) {
                if (!is_array($ch)) continue;
                $lcid = (int)($ch['campaign_id'] ?? 0);
                $hid = (int)($ch['hadeeya_id'] ?? 0);
                if ($lcid <= 0 || $hid <= 0) continue;
                $isDelHad = $skipDeletedHadeeya && isset($hadeeyaRows[$hid]) && ((int)($hadeeyaRows[$hid]['status'] ?? 1) === 3);
                $ck = $ensureCampMetric($byCampForHad, $hid, $lcid);
                if ($byCampForHad[$hid][$ck][0] === 0) {
                    $byCampForHad[$hid][$ck][0] = (int)($ch['hadeeya_quantity'] ?? 0);
                }
                $linkedCampForHad[$hid][$ck] = true;
                if (!isset($primaryCampByHad[$hid])) {
                    $primaryCampByHad[$hid] = $ck;
                }
                if (!$isDelHad) {
                    $linkedHadsForCamp[$lcid]['had_v2_' . $hid] = true;
                }
            }
        }

        // 2. Import Categories & Campaigns if campaign data is present
        $campaignIdMap = [];
        foreach ($store->summaries('campaigns') as $exCam) {
            $leg = trim((string)($exCam['legacy_id'] ?? ''));
            if (preg_match('/^WC-CAM-(\d+)$/', $leg, $m)) {
                $campaignIdMap[(int)$m[1]] = (string)$exCam['id'];
            }
        }

        if (!empty($bundle['campaign']) && is_array($bundle['campaign'])) {
            $catVer = $existingVersions('categories');
            $camVer = $existingVersions('campaigns');

            $catLabels = [
                0 => ['name' => 'โครงการทั่วไป (ระบบเดิม)', 'desc' => 'รายการบริจาคทั่วไปจากระบบเดิมที่ไม่ได้ระบุหมวดหมู่'],
                2 => ['name' => 'ช่วยเหลือผู้ประสบภัยและมนุษยธรรม', 'desc' => 'โครงการช่วยเหลือผู้ประสบภัยและมนุษยธรรม (Hadeeya V2 Category #2)'],
                4 => ['name' => 'ภารกิจผู้ศรัทธา (ประจำเดือน)', 'desc' => 'โครงการภารกิจผู้ศรัทธาประจำเดือน (Hadeeya V2 Category #4)'],
                5 => ['name' => 'อีเวนต์พิเศษและรายการรับบริจาคออนไลน์', 'desc' => 'กิจกรรมพิเศษและอีเวนต์ออนไลน์ (Hadeeya V2 Category #5)'],
                6 => ['name' => 'พัฒนาสื่อส่วนภูมิภาค (สาขานราธิวาส)', 'desc' => 'โครงการรับบริจาคเพื่อพัฒนาสื่อส่วนภูมิภาค (Hadeeya V2 Category #6)'],
                7 => ['name' => 'เศาะดะเกาะฮฺญาริยะฮฺ และสาธารณูปโภคไวท์', 'desc' => 'โครงการสาธารณูปโภคและบำรุงอาคารไวท์แชนแนล (Hadeeya V2 Category #7)'],
            ];

            $seenCatIds = [0 => true];
            foreach ($bundle['campaign'] as $c) {
                $seenCatIds[(int)($c['category_id'] ?? 0)] = true;
            }
            foreach (array_keys($seenCatIds) as $rawCatId) {
                $catId = 'cat_v2_' . $rawCatId;
                $meta = $catLabels[$rawCatId] ?? ['name' => 'หมวดหมู่โครงการ #' . $rawCatId, 'desc' => 'นำเข้าจากระบบเดิม (Category #' . $rawCatId . ')'];
                $ver = ($catVer[$catId] ?? 0) + 1;
                $catRec = [
                    'id'          => $catId,
                    'version'     => $ver,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                    'deleted_at'  => null,
                    'created_by'  => $actorId,
                    'name'        => $meta['name'],
                    'description' => $meta['desc'],
                    'active'      => '1',
                ];
                $batch[] = [
                    'collection' => 'categories',
                    'id'         => $catId,
                    'record'     => $catRec,
                    'summary'    => Schema::summary('categories', $catRec),
                ];
                $stats['categories_upserted']++;
            }

            foreach ($bundle['campaign'] as $c) {
                if (!is_array($c) || !isset($c['id'])) continue;
                $rawCid = (int)$c['id'];
                $camId = 'cam_v2_' . $rawCid;
                $rawCatId = (int)($c['category_id'] ?? 0);
                $catId = 'cat_v2_' . $rawCatId;
                $createdIso = self::toIsoTimestamp((string)($c['created_date'] ?? ''), $now);
                $updatedIso = self::toIsoTimestamp((string)($c['updated_date'] ?? ''), $createdIso);
                $startDate = self::toCleanDate((string)($c['created_date'] ?? ''), substr($createdIso, 0, 10));
                $linkedIds = array_keys($linkedHadsForCamp[$rawCid] ?? []);
                $linkedCnt = count($linkedIds);
                $descParts = ['นำเข้าจาก Hadeeya V2 (รหัสแคมเปญ #' . $rawCid . ')'];
                if ($linkedCnt > 0) $descParts[] = 'ผูกของฮาดียะห์ ' . number_format($linkedCnt) . ' รายการ';

                $isUpdate = isset($camVer[$camId]);
                $camRec = [
                    'id'                   => $camId,
                    'version'              => ($camVer[$camId] ?? 0) + 1,
                    'created_at'           => $createdIso,
                    'updated_at'           => $updatedIso,
                    'deleted_at'           => null,
                    'created_by'           => $actorId,
                    'name'                 => mb_substr(trim((string)($c['name'] ?? '')) ?: ('โครงการ #' . $rawCid), 0, 350),
                    'category_id'          => $catId,
                    'goal_satang'          => 0,
                    'start_date'           => $startDate,
                    'end_date'             => '',
                    'status'               => ((int)($c['status'] ?? 0) === 1) ? 'active' : 'closed',
                    'description'          => implode(' · ', $descParts),
                    'cover_file_id'        => '',
                    'legacy_id'            => 'WC-CAM-' . $rawCid,
                    'linked_hadeeya_ids'   => $linkedIds,
                    'linked_hadeeya_count' => $linkedCnt,
                ];
                $batch[] = [
                    'collection' => 'campaigns',
                    'id'         => $camId,
                    'record'     => $camRec,
                    'summary'    => Schema::summary('campaigns', $camRec),
                ];
                $campaignIdMap[$rawCid] = $camId;
                if ($isUpdate) $stats['campaigns_updated']++;
                else $stats['campaigns_created']++;
            }
            $flush();
        } elseif ($linkedHadsForCamp) {
            // Update linked_hadeeya_count on existing campaigns if only grouped/campaign_hadeeya was uploaded
            $camVer = $existingVersions('campaigns');
            foreach ($linkedHadsForCamp as $rawCid => $hadSet) {
                $camId = 'cam_v2_' . $rawCid;
                if (!isset($camVer[$camId])) continue;
                $exCam = $store->read('campaigns', $camId);
                if (!$exCam) continue;
                $linkedIds = array_keys($hadSet);
                $exCam['linked_hadeeya_ids'] = $linkedIds;
                $exCam['linked_hadeeya_count'] = count($linkedIds);
                $exCam['updated_at'] = $now;
                $exCam['version'] = ((int)$exCam['version']) + 1;
                $batch[] = [
                    'collection' => 'campaigns',
                    'id'         => $camId,
                    'record'     => $exCam,
                    'summary'    => Schema::summary('campaigns', $exCam),
                ];
                $stats['campaigns_updated']++;
            }
            $flush();
        }

        // Index donate_hadeeya by donate_id for donation import (and fallback usage calculation)
        $dhByDonate = [];
        if (!empty($bundle['donate_hadeeya']) && is_array($bundle['donate_hadeeya'])) {
            foreach ($bundle['donate_hadeeya'] as $dhRow) {
                if (!is_array($dhRow)) continue;
                $did = (int)($dhRow['donate_id'] ?? 0);
                $hid = (int)($dhRow['hadeeya_id'] ?? 0);
                $qty = max(0, (int)($dhRow['amount'] ?? 0));
                if ($did <= 0 || $hid <= 0 || $qty <= 0) continue;
                $dhByDonate[$did][$hid] = ($dhByDonate[$did][$hid] ?? 0) + $qty;
            }
            unset($bundle['donate_hadeeya']);
        }

        // Map of ALL legacy hadeeya names (including deleted status=3, so historical donation notes remain descriptive)
        $allLegacyHadeeyaNames = [];
        $importedHadeeyaIds = [];

        if ($hadeeyaRows) {
            $hadVer = $existingVersions('hadeeya');
            $lotVer = $existingVersions('stock_lots');
            $movVer = $existingVersions('inventory_moves');

            foreach ($hadeeyaRows as $hid => $h) {
                $rawName = trim(preg_replace('/\s+/u', ' ', (string)($h['name'] ?? '')) ?? '');
                if ($rawName === '') $rawName = 'ฮาดียะห์ #' . $hid;
                $allLegacyHadeeyaNames[$hid] = $rawName;

                $rawStatus = (int)($h['status'] ?? 1);
                if ($skipDeletedHadeeya && $rawStatus === 3) {
                    $stats['hadeeya_skipped_deleted']++;
                    continue;
                }

                $crmHadId = 'had_v2_' . $hid;
                $code = trim((string)($h['code'] ?? ''));
                $sku = $code !== '' ? $code : ('HDY-' . $hid);
                $amtReq = (int)($h['amount_req'] ?? 0);
                $priceNum = (float)($h['price'] ?? 0);
                $origDesc = trim((string)($h['description'] ?? ''));

                $descParts = [];
                if ($origDesc !== '') $descParts[] = $origDesc;
                if ($amtReq > 0) $descParts[] = 'ยอดบริจาคขั้นต่ำ: ' . number_format($amtReq) . ' บาท';
                if ($priceNum > 0) $descParts[] = 'ต้นทุน: ' . number_format($priceNum, 2) . ' บาท';
                $descParts[] = 'รหัสเดิม #' . $hid;

                $createdIso = self::toIsoTimestamp((string)($h['created_date'] ?? ''), $now);
                $updatedIso = self::toIsoTimestamp((string)($h['updated_date'] ?? ''), $createdIso);

                $isHadUpdate = isset($hadVer[$crmHadId]);
                $hadRec = [
                    'id'          => $crmHadId,
                    'version'     => ($hadVer[$crmHadId] ?? 0) + 1,
                    'created_at'  => $createdIso,
                    'updated_at'  => $updatedIso,
                    'deleted_at'  => null,
                    'created_by'  => $actorId,
                    'name'        => mb_substr($rawName, 0, 350),
                    'sku'         => mb_substr($sku, 0, 120),
                    'description' => mb_substr(implode(' | ', $descParts), 0, 6000),
                    'unit'        => 'ชิ้น',
                    'active'      => ($rawStatus === 1) ? '1' : '0',
                    'legacy_id'   => 'WC-HAD-' . $hid,
                    'amount_req'  => $amtReq,
                    'cost_baht'   => $priceNum,
                ];
                $batch[] = [
                    'collection' => 'hadeeya',
                    'id'         => $crmHadId,
                    'record'     => $hadRec,
                    'summary'    => Schema::summary('hadeeya', $hadRec),
                ];
                $importedHadeeyaIds[$hid] = $crmHadId;
                if ($isHadUpdate) $stats['hadeeya_updated']++;
                else $stats['hadeeya_created']++;
                $stats['hadeeya_upserted']++;

                // Stock lot creation for every non-deleted Hadeeya item (matching Hadeeya V2 stock report 2,059 items + per-campaign stats)
                if ($importStock) {
                    $recv = (int)($recvByHad[$hid] ?? 0);
                    $used = (int)($usedByHad[$hid] ?? 0);
                    $lotCnt = (int)($lotCountByHad[$hid] ?? 0);
                    $rawRem = $recv - $used;
                    if ($rawRem < 0) {
                        $stats['stock_clamped_negative']++;
                    }
                    $netQty = max(0, $rawRem);
                    $lotId = 'lot_v2_' . $hid;
                    $lotCode = 'LOT-V2-' . ($code !== '' ? preg_replace('/\s+/u', '', $code) : $hid) . '-' . $hid;
                    $lotCode = mb_substr($lotCode, 0, 100);

                    $isLotUpdate = isset($lotVer[$lotId]);
                    $finalQty = $netQty;
                    if ($isLotUpdate && !$resetStockQty) {
                        $exLot = $store->read('stock_lots', $lotId);
                        if ($exLot) $finalQty = (int)($exLot['quantity'] ?? $netQty);
                    }

                    $byCampMap = $byCampForHad[$hid] ?? [];
                    $allCampIds = array_keys($byCampMap);
                    $onlyLinkedCampIds = array_keys($linkedCampForHad[$hid] ?? []);
                    $primCamp = (string)($primaryCampByHad[$hid] ?? '');
                    if ($primCamp !== '' && !isset($campaignIdMap[(int)substr($primCamp, 7)])) {
                        $primCamp = '';
                    }

                    $noteParts = [
                        "ยกยอดคงเหลือสุทธิจาก Hadeeya V2",
                        "รับเข้าสะสม ({$lotCnt} ล็อต): " . number_format($recv) . " ชิ้น",
                        "ใช้ไป: " . number_format($used) . " ชิ้น",
                    ];
                    if ($rawRem < 0) {
                        $noteParts[] = "ยอดคำนวณเดิม {$rawRem} ชิ้น (ปรับตั้งต้นเป็น 0)";
                    }

                    $lotRec = [
                        'id'                  => $lotId,
                        'version'             => ($lotVer[$lotId] ?? 0) + 1,
                        'created_at'          => $updatedIso,
                        'updated_at'          => $now,
                        'deleted_at'          => null,
                        'created_by'          => $actorId,
                        'hadeeya_id'          => $crmHadId,
                        'campaign_id'         => $primCamp,
                        'lot_code'            => $lotCode,
                        'quantity'            => $finalQty,
                        'location'            => 'คลังหลัก (Hadeeya V2)',
                        'note'                => mb_substr(implode(' · ', $noteParts), 0, 6000),
                        'received_total'      => $recv,
                        'used_total'          => $used,
                        'campaign_ids'        => $allCampIds,
                        'linked_campaign_ids' => $onlyLinkedCampIds,
                        'by_campaign'         => $byCampMap,
                    ];
                    $batch[] = [
                        'collection' => 'stock_lots',
                        'id'         => $lotId,
                        'record'     => $lotRec,
                        'summary'    => Schema::summary('stock_lots', $lotRec),
                    ];

                    if ($finalQty > 0) {
                        $stats['stock_positive_lots']++;
                        $stats['stock_total_pieces'] += $finalQty;
                    }
                    if ($isLotUpdate) $stats['stock_lots_updated']++;
                    else $stats['stock_lots_created']++;
                    $stats['stock_lots_upserted']++;
                }

                if (count($batch) >= 2000) {
                    $flush();
                }
            }
            $flush();

            // Import all real historical stock intake lots (hadeeya_stock) into inventory_moves
            if ($importStock && $rawStockIntakes) {
                $pdo->exec("DELETE FROM records WHERE collection = 'inventory_moves' AND id LIKE 'mov_v2_init_%'");
                $movVer = $existingVersions('inventory_moves');
                ksort($rawStockIntakes, SORT_NUMERIC);

                foreach ($rawStockIntakes as $hsId => $sl) {
                    if ($hsId <= 0 || !is_array($sl)) continue;
                    $hid = (int)($sl['hadeeya_id'] ?? 0);
                    $rawCid = (int)($sl['campaign_id'] ?? 0);
                    $camId = ($rawCid > 0 && isset($campaignIdMap[$rawCid])) ? $campaignIdMap[$rawCid] : '';
                    $crmHadId = $importedHadeeyaIds[$hid] ?? '';
                    $crmLotId = isset($importedHadeeyaIds[$hid]) ? ('lot_v2_' . $hid) : '';
                    $hName = $allLegacyHadeeyaNames[$hid] ?? ('ฮาดียะห์ #' . $hid);
                    $hCode = trim((string)($hadeeyaRows[$hid]['code'] ?? ''));
                    $qty = max(0, (int)($sl['amount'] ?? 0));
                    $createdIso = self::toIsoTimestamp((string)($sl['created_date'] ?? ''), $now);
                    $moveDate = self::toCleanDate((string)($sl['add_date'] ?? ''), substr($createdIso, 0, 10));
                    $note = trim((string)($sl['note'] ?? ''));
                    $movId = 'mov_v2_hs_' . $hsId;

                    $movRec = [
                        'id'            => $movId,
                        'version'       => ($movVer[$movId] ?? 0) + 1,
                        'created_at'    => $createdIso,
                        'updated_at'    => $createdIso,
                        'deleted_at'    => null,
                        'lot_display'   => '#' . $hsId,
                        'legacy_lot_no' => $hsId,
                        'lot_id'        => $crmLotId,
                        'hadeeya_sku'   => $hCode,
                        'hadeeya_id'    => $crmHadId,
                        'hadeeya_name'  => $hName,
                        'campaign_id'   => $camId,
                        'movement'      => 'receive',
                        'move_date'     => $moveDate,
                        'quantity'      => $qty,
                        'before'        => 0,
                        'after'         => $qty,
                        'reason'        => mb_substr($note, 0, 6000),
                        'actor'         => 'Hadeeya V2',
                    ];
                    $batch[] = [
                        'collection' => 'inventory_moves',
                        'id'         => $movId,
                        'record'     => $movRec,
                        'summary'    => Schema::summary('inventory_moves', $movRec),
                    ];
                    $stats['inventory_moves_upserted']++;
                    if (count($batch) >= 2000) {
                        $flush();
                    }
                }
                $flush();
            }
        } else {
            // Populate existing hadeeya lookup if only importing donations
            foreach ($store->summaries('hadeeya') as $eh) {
                $eid = (string)($eh['id'] ?? '');
                if (preg_match('/^had_v2_(\d+)$/', $eid, $m)) {
                    $hid = (int)$m[1];
                    $importedHadeeyaIds[$hid] = $eid;
                    $allLegacyHadeeyaNames[$hid] = (string)($eh['name'] ?? '');
                }
            }
        }

        // 4. Import Donations (if donate array or donate_file is provided)
        $donatesList = null;
        if (!empty($bundle['donate_file']) && is_file((string)$bundle['donate_file'])) {
            $rawDon = file_get_contents((string)$bundle['donate_file']);
            if ($rawDon !== false) {
                $rawDon = preg_replace('/^\xEF\xBB\xBF/', '', $rawDon) ?? $rawDon;
                $donatesList = json_decode($rawDon, true);
                unset($rawDon);
            }
        } elseif (!empty($bundle['donate']) && is_array($bundle['donate'])) {
            $donatesList = $bundle['donate'];
            unset($bundle['donate']);
        }

        if (is_array($donatesList) && $donatesList) {
            // Build fast contact lookup maps
            $conByPhone = [];
            $conByName  = [];
            $conMeta    = [];
            foreach ($store->summaries('contacts') as $c) {
                $cid = (string)($c['id'] ?? '');
                if ($cid === '') continue;
                $p = (string)($c['phone'] ?? '');
                $nm = (string)($c['name'] ?? '');
                $conMeta[$cid] = ['name' => $nm, 'phone' => $p];
                $d = preg_replace('/\D+/', '', $p) ?? '';
                if (strlen($d) >= 9) $conByPhone[$d] = $cid;
                $nl = mb_strtolower(trim($nm), 'UTF-8');
                if ($nl !== '') $conByName[$nl] = $cid;
            }

            // Ensure fallback anonymous contact & fallback campaign #0 exist
            $conVer = $existingVersions('contacts');
            $camVer = $existingVersions('campaigns');
            $rcvVer = $existingVersions('receivers');
            $donVer = $existingVersions('donations');

            $anonConId = 'con_v2_anonymous';
            if (!isset($conVer[$anonConId])) {
                $anonRec = [
                    'id'         => $anonConId,
                    'version'    => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'deleted_at' => null,
                    'created_by' => $actorId,
                    'name'       => 'ผู้บริจาคไม่ประสงค์ออกนาม (ระบบเดิม)',
                    'phone'      => '',
                    'email'      => '',
                    'type'       => 'donor',
                    'province'   => '',
                    'address'    => '',
                    'tags'       => 'ระบบเดิม',
                    'notes'      => 'บัญชีกลางสำหรับผูกยอดบริจาคเดิมที่ไม่ได้ระบุชื่อและเบอร์โทรศัพท์',
                    'legacy_id'  => 'WC-ANON',
                ];
                $batch[] = [
                    'collection' => 'contacts',
                    'id'         => $anonConId,
                    'record'     => $anonRec,
                    'summary'    => Schema::summary('contacts', $anonRec),
                ];
                $conMeta[$anonConId] = ['name' => $anonRec['name'], 'phone' => ''];
                $stats['contacts_created']++;
            }

            // Ensure cat_v2_0 exists for any auto-created fallback campaigns
            $catVer = $existingVersions('categories');
            if (!isset($catVer['cat_v2_0'])) {
                $cat0 = [
                    'id'          => 'cat_v2_0',
                    'version'     => 1,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                    'deleted_at'  => null,
                    'created_by'  => $actorId,
                    'name'        => 'โครงการทั่วไป (ระบบเดิม)',
                    'description' => 'หมวดหมู่สำหรับรายการบริจาคจากระบบเดิมที่ไม่ได้ระบุแคมเปญ',
                    'active'      => '1',
                ];
                $batch[] = [
                    'collection' => 'categories',
                    'id'         => 'cat_v2_0',
                    'record'     => $cat0,
                    'summary'    => Schema::summary('categories', $cat0),
                ];
                $stats['categories_upserted']++;
            }

            $ensureCampaign = static function (int $rawCid) use (&$campaignIdMap, &$camVer, &$batch, &$stats, $now, $actorId): string {
                if (isset($campaignIdMap[$rawCid])) {
                    return $campaignIdMap[$rawCid];
                }
                $camId = 'cam_v2_' . $rawCid;
                $camName = $rawCid === 0
                    ? 'โครงการบริจาคทั่วไป (ก่อนระบุแคมเปญ ระบบเดิม)'
                    : ('โครงการระบบเดิม #' . $rawCid);
                $camRec = [
                    'id'            => $camId,
                    'version'       => ($camVer[$camId] ?? 0) + 1,
                    'created_at'    => '2017-01-01T00:00:00Z',
                    'updated_at'    => $now,
                    'deleted_at'    => null,
                    'created_by'    => $actorId,
                    'name'          => $camName,
                    'category_id'   => 'cat_v2_0',
                    'goal_satang'   => 0,
                    'start_date'    => '2017-01-01',
                    'end_date'      => '',
                    'status'        => 'closed',
                    'description'   => 'สร้างอัตโนมัติสำหรับอ้างอิงรายการบริจาคเดิม (campaign_id=' . $rawCid . ')',
                    'cover_file_id' => '',
                    'legacy_id'     => 'WC-CAM-' . $rawCid,
                ];
                $batch[] = [
                    'collection' => 'campaigns',
                    'id'         => $camId,
                    'record'     => $camRec,
                    'summary'    => Schema::summary('campaigns', $camRec),
                ];
                $campaignIdMap[$rawCid] = $camId;
                if (isset($camVer[$camId])) $stats['campaigns_updated']++;
                else $stats['campaigns_created']++;
                return $camId;
            };

            $seenReceivers = [];
            $ensureReceiver = static function (int $rawRid) use (&$seenReceivers, &$rcvVer, &$batch, &$stats, $now, $actorId): string {
                if ($rawRid <= 0) return '';
                $rcvId = 'rcv_v2_' . $rawRid;
                if (isset($seenReceivers[$rcvId])) return $rcvId;
                $seenReceivers[$rcvId] = true;
                $isSystem = $rawRid >= 1000000;
                $rcvName = $rawRid === 1000001
                    ? 'ระบบรับแจ้งออนไลน์ / อัตโนมัติ (#1000001)'
                    : ($isSystem ? "ช่องทางระบบเดิม #{$rawRid}" : "เจ้าหน้าที่รับแจ้งยอด #{$rawRid} (ระบบเดิม)");
                $rcvRec = [
                    'id'         => $rcvId,
                    'version'    => ($rcvVer[$rcvId] ?? 0) + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'deleted_at' => null,
                    'created_by' => $actorId,
                    'name'       => $rcvName,
                    'phone'      => '',
                    'kind'       => $isSystem ? 'other' : 'callcenter',
                    'active'     => '1',
                    'notes'      => 'นำเข้าจากรหัสผู้รับแจ้ง donate_receiver=' . $rawRid,
                ];
                $batch[] = [
                    'collection' => 'receivers',
                    'id'         => $rcvId,
                    'record'     => $rcvRec,
                    'summary'    => Schema::summary('receivers', $rcvRec),
                ];
                $stats['receivers_upserted']++;
                return $rcvId;
            };

            foreach ($donatesList as $don) {
                if (!is_array($don) || !isset($don['id'])) continue;
                $rawDid = (int)$don['id'];
                if ($rawDid <= 0) continue;

                // Resolve or create Contact
                $tel1 = preg_replace('/\D+/', '', (string)($don['tel'] ?? '')) ?? '';
                if (strlen($tel1) === 11 && str_starts_with($tel1, '00')) $tel1 = substr($tel1, 1);
                $tel2 = preg_replace('/\D+/', '', (string)($don['tel2'] ?? '')) ?? '';
                $nameKey = mb_strtolower(trim((string)($don['name'] ?? '')), 'UTF-8');

                $contactId = '';
                if (strlen($tel1) >= 9 && isset($conByPhone[$tel1])) {
                    $contactId = $conByPhone[$tel1];
                } elseif (strlen($tel2) >= 9 && isset($conByPhone[$tel2])) {
                    $contactId = $conByPhone[$tel2];
                } elseif ($nameKey !== '' && isset($conByName[$nameKey])) {
                    $contactId = $conByName[$nameKey];
                } else {
                    $normCon = self::normalizeContact([
                        'legacy_id' => 'WC-DONCON-' . $rawDid,
                        'name'      => $don['name'] ?? '',
                        'tel'       => $don['tel'] ?? '',
                        'email'     => $don['email'] ?? '',
                        'address'   => $don['address'] ?? '',
                        'tambon'    => $don['tambon'] ?? '',
                        'ampor'     => $don['ampor'] ?? '',
                        'province'  => $don['province'] ?? '',
                        'zipcode'   => $don['zipcode'] ?? '',
                        'job'       => $don['job'] ?? '',
                        'dob_str'   => $don['dob'] ?? '',
                    ], 'donor', 'ระบบเดิม');

                    if ($normCon !== null) {
                        $newConId = 'con_v2_d' . $rawDid;
                        $conCreatedIso = self::toIsoTimestamp((string)($don['created_date'] ?? ''), $now);
                        $conRec = [
                            'id'         => $newConId,
                            'version'    => ($conVer[$newConId] ?? 0) + 1,
                            'created_at' => $conCreatedIso,
                            'updated_at' => $now,
                            'deleted_at' => null,
                            'created_by' => $actorId,
                        ] + $normCon;
                        $batch[] = [
                            'collection' => 'contacts',
                            'id'         => $newConId,
                            'record'     => $conRec,
                            'summary'    => Schema::summary('contacts', $conRec),
                        ];
                        $contactId = $newConId;
                        $conMeta[$newConId] = ['name' => $normCon['name'], 'phone' => $normCon['phone']];
                        $pDigits = preg_replace('/\D+/', '', $normCon['phone']) ?? '';
                        if (strlen($pDigits) >= 9) $conByPhone[$pDigits] = $newConId;
                        $nLower = mb_strtolower(trim($normCon['name']), 'UTF-8');
                        if ($nLower !== '') $conByName[$nLower] = $newConId;
                        $stats['contacts_created']++;
                    } else {
                        $contactId = $anonConId;
                    }
                }

                $campaignId = $ensureCampaign((int)($don['campaign_id'] ?? 0));
                $receiverId = $ensureReceiver((int)($don['donate_receiver'] ?? 0));

                $amountSatang = (int)round(max(0.0, (float)($don['amount'] ?? 0)) * 100);
                $createdIso = self::toIsoTimestamp((string)($don['created_date'] ?? ''), '2017-01-01T00:00:00Z');
                $updatedIso = self::toIsoTimestamp((string)($don['updated_date'] ?? ''), $createdIso);
                $donatedAt = self::toCleanDate((string)($don['donate_date'] ?? ''), substr($createdIso, 0, 10));

                // Resolve linked Hadeeya items from donate_hadeeya
                $dhItems = $dhByDonate[$rawDid] ?? [];
                $primaryHadId = '';
                $totalHadQty = 0;
                $hadeeyaItemsList = [];
                $itemNotes = [];
                if ($dhItems) {
                    arsort($dhItems);
                    foreach ($dhItems as $legHid => $qty) {
                        $totalHadQty += $qty;
                        if (isset($importedHadeeyaIds[$legHid])) {
                            $crmHid = $importedHadeeyaIds[$legHid];
                            if ($primaryHadId === '') $primaryHadId = $crmHid;
                            $hadeeyaItemsList[] = ['hadeeya_id' => $crmHid, 'qty' => (int)$qty];
                        }
                        $hLabel = $allLegacyHadeeyaNames[$legHid] ?? ('ฮาดียะห์ #' . $legHid);
                        $itemNotes[] = $hLabel . ' (x' . $qty . ')';
                    }
                }

                // Map legacy donate.status (0..14) -> payment status & hadeeya_status
                $legStatus = (int)($don['status'] ?? 0);
                $payStatus = ($legStatus === 1) ? 'cancelled' : 'confirmed';
                $hadeeyaStatus = match ($legStatus) {
                    3           => 'confirmed_call', // จัดส่งแล้ว
                    6, 7        => 'self_pickup',    // มารับของเอง / รับแล้ว
                    2, 13       => 'no_hadeeya',     // ไม่รับของฮาดียะห์ / บริจาคต่อ
                    4, 9        => 'no_answer',      // ไม่รับสาย / ปิดเครื่อง
                    5           => 'wrong_number',   // เบอร์ผิดพลาด / ยังไม่เปิดใช้บริการ
                    8, 11, 14   => 'confirmed_call', // ยืนยันแล้ว
                    10, 12      => 'contacting',     // อยู่ระหว่างการติดต่อ / นัดโทรกลับ
                    default     => ($dhItems ? 'confirmed_call' : 'no_hadeeya'),
                };

                // Map split_* flags -> distribution_period
                $distPeriod = 'once';
                if ((int)($don['split_355'] ?? 0) > 0) $distPeriod = 'all_year';
                elseif ((int)($don['split_30'] ?? 0) > 0) $distPeriod = '30days';
                elseif ((int)($don['split_10'] ?? 0) > 0) $distPeriod = 'last_10days';
                elseif ((int)($don['split_even'] ?? 0) > 0) $distPeriod = 'even_days';
                elseif ((int)($don['split_odd'] ?? 0) > 0) $distPeriod = 'odd_days';
                elseif ((int)($don['split_day'] ?? 0) > 0) $distPeriod = 'day';
                elseif ((int)($don['split_night'] ?? 0) > 0) $distPeriod = 'night';

                // Compose note preserving original note, tracking number, and multi-item list
                $noteParts = [];
                $origNote = trim((string)($don['note'] ?? ''));
                if ($origNote !== '') $noteParts[] = $origNote;
                if (count($itemNotes) > 1 || ($primaryHadId === '' && $itemNotes)) {
                    $noteParts[] = 'ฮาดียะห์: ' . implode(', ', $itemNotes);
                }
                $trk = trim((string)($don['track_post'] ?? ''));
                if ($trk !== '') {
                    $sentDt = self::toCleanDate((string)($don['sent_date'] ?? ''), '');
                    $noteParts[] = 'เลขพัสดุเดิม: ' . $trk . ($sentDt !== '' ? " ({$sentDt})" : '');
                }
                $incTime = trim((string)($don['income_time'] ?? ''));
                if ($incTime !== '') $noteParts[] = 'เวลาโอน: ' . $incTime;

                $donId = 'don_v2_' . $rawDid;
                $isDonUpdate = isset($donVer[$donId]);
                $donRec = [
                    'id'                  => $donId,
                    'version'             => ($donVer[$donId] ?? 0) + 1,
                    'created_at'          => $createdIso,
                    'updated_at'          => $updatedIso,
                    'deleted_at'          => null,
                    'created_by'          => $actorId,
                    'contact_id'          => $contactId,
                    'campaign_id'         => $campaignId,
                    'receiver_id'         => $receiverId,
                    'amount_satang'       => $amountSatang,
                    'donated_at'          => $donatedAt,
                    'status'              => $payStatus,
                    'hadeeya_status'      => $hadeeyaStatus,
                    'distribution_period' => $distPeriod,
                    'hadeeya_id'          => $primaryHadId,
                    'hadeeya_qty'         => $totalHadQty,
                    'hadeeya_items'       => $hadeeyaItemsList,
                    'note'                => mb_substr(implode(' | ', $noteParts), 0, 6000),
                    'legacy_id'           => 'WC-DON-' . $rawDid,
                    'legacy_tracking'     => $trk,
                    'imported_legacy'     => true,
                ];

                $sum = Schema::summary('donations', $donRec);
                // Include contact name & phone in summary so search_text indexes phone/name on donations page
                $cm = $conMeta[$contactId] ?? null;
                if ($cm) {
                    $sum['contact_name'] = $cm['name'];
                    $sum['contact_phone'] = $cm['phone'];
                    $sum['phone'] = $cm['phone'];
                }
                if ($trk !== '') {
                    $sum['legacy_tracking'] = $trk;
                }

                $batch[] = [
                    'collection' => 'donations',
                    'id'         => $donId,
                    'record'     => $donRec,
                    'summary'    => $sum,
                ];

                if ($isDonUpdate) $stats['donations_updated']++;
                else $stats['donations_created']++;

                if (count($batch) >= 5000) {
                    $flush();
                }
            }
            $flush();
            unset($donatesList);
        }

        return $stats;
    }
}
