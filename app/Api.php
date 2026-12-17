<?php
namespace CRM;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class Api {
    private Store $store;
    private Auth $auth;
    public function __construct(Store $store, Auth $auth){$this->store=$store;$this->auth=$auth;}
    public function run(string $action): never {
        try {
            $method=$_SERVER['REQUEST_METHOD']??'GET';
            if($action==='login' && $method==='POST'){
                crm_check_csrf();$d=crm_input();$ok=$this->auth->login((string)($d['username']??''),(string)($d['password']??''));
                if(!$ok)crm_json(['error'=>'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง หรือถูกล็อกชั่วคราว'],401);
                crm_json(['ok'=>true,'csrf'=>crm_csrf()]);
            }
            if($action==='logout'&&$method==='POST'){crm_check_csrf();$this->auth->logout();crm_json(['ok'=>true]);}
            if($action==='session'&&$method==='GET'){
                $u=$this->auth->current();crm_json(['user'=>$u?$this->auth->publicUser($u):null,'roles'=>$this->auth->roles(),'csrf'=>crm_csrf()]);
            }
            if($method!=='GET')crm_check_csrf();
            $user=$this->auth->current();if(!$user)crm_json(['error'=>'Session expired'],401);
            switch($action) {
                case 'schema':
                    crm_json(['modules'=>Schema::all(),'roles'=>$this->auth->roles()]);
                case 'summary':
                    $this->auth->require('dashboard');crm_json($this->dashboard());
                case 'wallboard':
                    $this->wallboard();break;
                case 'module':
                    $this->module($method);break;
                case 'record':
                    $this->record($method);break;
                case 'quick-status':
                    $this->quickStatus($method);break;
                case 'callcenter-context':
                    $this->callcenterContext($method);break;
                case 'callcenter-resolve':
                    $this->callcenterResolve($method);break;
                case 'callcenter-sync':
                    $this->callcenterSync($method);break;
                case 'options':
                    $module=(string)($_GET['module']??'');
                    if($module==='users') {
                        if(!$this->auth->can('users')&&!$this->auth->can('tasks'))crm_json(['error'=>'Permission denied'],403);
                    } elseif($module==='hadeeya') {
                        if(!$this->auth->can('hadeeya')&&!$this->auth->can('donations')&&!$this->auth->can('tasks')&&!$this->auth->can('campaigns'))crm_json(['error'=>'Permission denied'],403);
                    } elseif($module==='campaigns') {
                        if(!$this->auth->can('campaigns')&&!$this->auth->can('donations')&&!$this->auth->can('stock_lots')&&!$this->auth->can('inventory_moves'))crm_json(['error'=>'Permission denied'],403);
                    } elseif($module==='contacts') {
                        if(!$this->auth->can('contacts')&&!$this->auth->can('donations')&&!$this->auth->can('tasks'))crm_json(['error'=>'Permission denied'],403);
                    } else $this->auth->require($module);
                    if($module==='users'){$items=[];foreach($this->store->summaries('users') as $s){if(!empty($s['active']))$items[]=['id'=>$s['id'],'name'=>$s['name']];}crm_json(['items'=>array_slice($items,0,300)]);}
                    if(!Schema::module($module))crm_json(['error'=>'Invalid module'],404);
                    $forModule=(string)($_GET['for_module']??'');
                    $currentId=(string)($_GET['current_id']??'');
                    $currentDonationId=(string)($_GET['current_donation_id']??'');
                    if($module==='donations' && $forModule==='shipments'){
                        $shippedDonationIds=[];
                        foreach($this->store->summaries('shipments') as $s){
                            if(empty($s['deleted_at']) && !empty($s['donation_id']) && ($s['status']??'')!=='cancelled'){
                                if($currentId!=='' && ($s['id']??'')===$currentId)continue;
                                if($currentDonationId!=='' && ($s['donation_id']??'')===$currentDonationId)continue;
                                $shippedDonationIds[$s['donation_id']]=true;
                            }
                        }
                        $q=mb_strtolower(trim((string)($_GET['q']??'')),'UTF-8');
                        $filtered=[];
                        foreach($this->store->summaries('donations') as $d){
                            if(isset($shippedDonationIds[$d['id']]))continue;
                            if($q!==''){
                                $st=mb_strtolower(implode(' ',array_map('strval',$d)),'UTF-8');
                                if(!str_contains($st,$q))continue;
                            }
                            $filtered[]=$d;
                            if(count($filtered)>=300)break;
                        }
                        $r=['items'=>$filtered,'total'=>count($filtered)];
                    } else {
                        $optLimit=in_array($module,['hadeeya','stock_lots','campaigns','categories','receivers','delivery_companies'],true)?5000:300;
                        $r=$this->store->listing($module,(string)($_GET['q']??''),[],1,$optLimit);
                    }
                    $hadeeyaNames=[];
                    if($module==='stock_lots'||$module==='donations'){
                        foreach($this->store->summaries('hadeeya') as $h)$hadeeyaNames[$h['id']]=$h['name']??$h['id'];
                    }
                    if($module==='stock_lots'){
                        usort($r['items'],function($a,$b){
                            $qa=((int)($a['quantity']??0))>0?1:0;
                            $qb=((int)($b['quantity']??0))>0?1:0;
                            if($qa!==$qb)return $qb<=>$qa;
                            return strcmp((string)($a['created_at']??''),(string)($b['created_at']??''));
                        });
                    }
                    $contactsMap=[];
                    if($module==='donations'){
                        $cIds=array_values(array_filter(array_column($r['items'],'contact_id')));
                        $contactsMap=$this->store->summariesByIds('contacts',$cIds);
                    }
                    $items=array_map(function($x) use ($module,$hadeeyaNames,$contactsMap){
                        if($module==='stock_lots'){
                            $hName=$hadeeyaNames[$x['hadeeya_id']??'']??'';
                            $qty=(int)($x['quantity']??0);
                            $label=($x['lot_code']??$x['id']).($hName!==''?" · $hName":'')." (คงเหลือ {$qty})";
                            return ['id'=>$x['id'],'name'=>$label,'hadeeya_id'=>$x['hadeeya_id']??'','quantity'=>$qty,'lot_code'=>$x['lot_code']??''];
                        }
                        if($module==='donations'){
                            $con=$contactsMap[$x['contact_id']??'']??[];
                            $cName=$con['name']??'ผู้บริจาค';
                            $cPhone=trim((string)($con['phone']??''));
                            $amt=number_format(((int)($x['amount_satang']??0))/100,2);
                            $lead=$cPhone!==''?"{$cPhone} · {$cName}":$cName;
                            $hId=(string)($x['hadeeya_id']??'');
                            $hQty=max(1,(int)($x['hadeeya_qty']??1));
                            $hItems=isset($x['hadeeya_items'])&&is_array($x['hadeeya_items'])?$x['hadeeya_items']:($hId!==''?[['hadeeya_id'=>$hId,'qty'=>$hQty]]:[]);
                            $hName=$hId!==''?($hadeeyaNames[$hId]??''):'';
                            $extraCnt=max(0,count($hItems)-1);
                            $hTag=$hName!==''?" · 🎁 {$hName}".($extraCnt>0?" +อีก {$extraCnt} รายการ":($hQty>1?" x{$hQty}":'')):'';
                            $addrParts=array_filter([
                                !empty($con['name'])?'ผู้รับ: '.$con['name']:'',
                                !empty($con['phone'])?'โทร: '.$con['phone']:'',
                                !empty($con['address'])?'ที่อยู่: '.$con['address'].(!empty($con['province'])?' จ.'.$con['province']:''):''
                            ]);
                            return [
                                'id'=>$x['id'],
                                'name'=>"{$lead} (฿{$amt}){$hTag}",
                                'contact_id'=>$x['contact_id']??'',
                                'hadeeya_id'=>$hId,
                                'hadeeya_qty'=>$hQty,
                                'hadeeya_items'=>$hItems,
                                'hadeeya_status'=>$x['hadeeya_status']??'',
                                'shipping_note'=>implode(' | ',$addrParts)
                            ];
                        }
                        if($module==='contacts'){
                            return [
                                'id'=>$x['id'],
                                'name'=>$x['name']??$x['id'],
                                'phone'=>$x['phone']??'',
                                'address'=>$x['address']??'',
                                'province'=>$x['province']??'',
                            ];
                        }
                        if($module==='delivery_companies'){
                            return ['id'=>$x['id'],'name'=>$x['name']??$x['id'],'tracking_url'=>$x['tracking_url']??''];
                        }
                        return ['id'=>$x['id'],'name'=>$x['name']??$x['title']??$x['lot_code']??$x['barcode']??$x['tracking_no']??$x['id']];
                    },$r['items']);
                    crm_json(['items'=>$items,'total'=>$r['total']]);
                case 'contact-profile':
                    $this->contactProfile();break;
                case 'phone-lookup':
                    $this->phoneLookup();break;
                case 'shipping-labels':
                    $this->shippingLabels();break;
                case 'import-tracking':
                    $this->importTracking($method);break;
                case 'db-info':
                    $this->dbInfo();break;
                case 'backup-download':
                    $this->backupDownload();break;
                case 'backup-encrypted':
                    $this->backupEncrypted($method);break;
                case 'db-optimize':
                    $this->dbOptimize($method);break;
                case 'export-analytics':
                    $this->exportAnalytics();break;
                case 'search':
                    $this->globalSearch();break;
                case 'ai-config':
                    $this->aiConfig($method);break;
                case 'ai-search':
                    $this->aiSearch($method);break;
                case 'users': $this->users($method);break;
                case 'inventory': $this->inventory($method);break;
                case 'audit':
                    $this->audit($method);break;
                case 'export': $this->export();break;
                case 'import-contacts': $this->importContacts($method);break;
                case 'import-hadeeya': $this->importHadeeya($method);break;
                case 'campaign-hadeeya': $this->campaignHadeeya($method);break;
                case 'watch-import': $this->watchImport($method);break;
                case 'change-password':$this->changePassword($method);break;
                case 'upload':$this->upload($method);break;
                case 'file':$this->downloadFile($method);break;
                default:crm_json(['error'=>'Endpoint not found'],404);
            }
        } catch (InvalidArgumentException $e) {crm_json(['error'=>$e->getMessage()],422);}
          catch (RuntimeException $e) {
            $conflict=str_starts_with($e->getMessage(),'Conflict');
            error_log('CRM runtime: '.$e->getMessage());
            crm_json(['error'=>$conflict?$e->getMessage():'ไม่สามารถดำเนินการได้ กรุณาตรวจสอบข้อมูลและ Log'], $conflict?409:500);
          }
          catch(Throwable $e) {error_log('CRM exception: '.$e->getMessage());crm_json(['error'=>'Unexpected server error'],500);}
    }
    private function module(string $method): never {
        $module=(string)($_GET['module']??'');$schema=Schema::module($module);
        if(!$schema)crm_json(['error'=>'Unknown module'],404);
        $this->auth->require($module,$method==='GET'?'read':'write');
        if($method==='GET'){
            if($module==='tasks'){
                crm_json($this->listTasksEnriched());
            }
            if($module==='stock_lots'){
                crm_json($this->listStockLotsEnriched());
            }
            if($module==='inventory_moves'){
                crm_json($this->listInventoryMovesEnriched());
            }
            $filter=[];
            foreach(['status','hadeeya_status','campaign_id','category_id','contact_id','hadeeya_id','lot_id','assigned_to','date_from','date_to'] as $field){
                if(isset($_GET[$field])&&$_GET[$field]!=='')$filter[$field]=(string)$_GET[$field];
            }
            $r=$this->store->listing($module,(string)($_GET['q']??''),$filter,(int)($_GET['page']??1),(int)($_GET['limit']??20));
            if($module==='campaigns' && !empty($r['items'])){
                $dynamicByCamp=[];
                foreach($this->store->summaries('stock_lots') as $lot){
                    $hid=(string)($lot['hadeeya_id']??'');
                    if($hid==='')continue;
                    $lCamps=isset($lot['linked_campaign_ids'])&&is_array($lot['linked_campaign_ids'])?$lot['linked_campaign_ids']:[];
                    if(!empty($lot['campaign_id'])&&!in_array($lot['campaign_id'],$lCamps,true))$lCamps[]=(string)$lot['campaign_id'];
                    foreach($lCamps as $lcid){
                        if($lcid!=='')$dynamicByCamp[(string)$lcid][$hid]=true;
                    }
                }
                foreach($r['items'] as &$camRow){
                    $cid=(string)($camRow['id']??'');
                    $baseCnt=(int)($camRow['linked_hadeeya_count']??0);
                    $dynCnt=isset($dynamicByCamp[$cid])?count($dynamicByCamp[$cid]):0;
                    $camRow['linked_hadeeya_count']=max($baseCnt,$dynCnt);
                }
                unset($camRow);
            }
            if(in_array($module,['donations','feedback'],true) && !empty($r['items'])){
                $cIds=array_values(array_filter(array_column($r['items'],'contact_id')));
                $cMap=$this->store->summariesByIds('contacts',$cIds);
                foreach($r['items'] as &$row){
                    $cid=(string)($row['contact_id']??'');
                    if($cid!=='' && isset($cMap[$cid])){
                        $row['contact_name']=(string)($cMap[$cid]['name']??'');
                        $row['contact_phone']=(string)($cMap[$cid]['phone']??'');
                    }
                }
                unset($row);
            }
            crm_json($r);
        }
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        if(!empty($schema['readonly']))crm_json(['error'=>'Read only'],403);
        $data=Schema::data($module,crm_input(),$this->store);
        $id=crm_id($schema['prefix']);$now=crm_now();
        $actorId=$this->auth->current()['id'];
        if($module==='tasks' && empty($data['assigned_to']))$data['assigned_to']=$actorId;
        if($module==='donations'){
            if(!empty($data['hadeeya_id']) && empty($data['hadeeya_status']))$data['hadeeya_status']='contacting';
            if(!empty($data['hadeeya_id']) && (int)($data['hadeeya_qty']??0)<=0)$data['hadeeya_qty']=1;
        }
        $record=['id'=>$id,'version'=>1,'created_at'=>$now,'updated_at'=>$now,'deleted_at'=>null,'created_by'=>$actorId]+$data;
        $changes=[];
        if($module==='donations'){
            if(($record['status']??'')==='confirmed' && !empty($record['contact_id'])){
                $changes=array_merge($changes,$this->syncContactLoyaltyChange((string)$record['contact_id'],$id,(int)$record['amount_satang'],true,$now));
            }
            $donCon=!empty($record['contact_id'])?$this->store->read('contacts',(string)$record['contact_id']):null;
            $cName=$donCon['name']??'ผู้บริจาค';
            $cPhone=trim((string)($donCon['phone']??''));
            $cAddr=trim((string)($donCon['address']??''));
            $hasAddr=$cAddr!=='';
            $amtFmt=number_format(((int)($record['amount_satang']??0))/100,2);
            $hId=(string)($record['hadeeya_id']??'');
            $hQty=max(1,(int)($record['hadeeya_qty']??1));
            $hStatus=(string)($record['hadeeya_status']??'');
            $hItemsList=isset($record['hadeeya_items'])&&is_array($record['hadeeya_items'])?$record['hadeeya_items']:[];
            $hDescParts=[];
            foreach($hItemsList as $hi){
                $hiObj=$this->store->read('hadeeya',(string)($hi['hadeeya_id']??''));
                $hiNm=$hiObj['name']??($hi['hadeeya_id']??'ฮาดียะห์');
                $hDescParts[]="{$hiNm} (".(int)($hi['qty']??1)." ชิ้น)";
            }
            if(!$hDescParts && $hId!==''){
                $hItem=$this->store->read('hadeeya',$hId);
                $hDescParts[]=($hItem['name']??'ของฮาดียะห์')." ({$hQty} ชิ้น)";
            }
            $hName=implode(', ',$hDescParts);
            $noteParts=array_filter([
                "ยอดบริจาค: ฿{$amtFmt}",
                $hName!==''?"ขอรับฮาดียะห์: {$hName}":($hStatus==='no_hadeeya'?'ระบุ: ไม่รับของฮาดียะห์':''),
                $cPhone!==''?"โทร: {$cPhone}":'',
                $hasAddr?"ที่อยู่: {$cAddr}".(!empty($donCon['province'])?" จ.{$donCon['province']}":''):'⚠️ ยังไม่มีที่อยู่จัดส่งในระบบ',
            ]);
            $needCallCenter=(!$hasAddr && !$this->isDonationNoShipping($hStatus)) || $this->isDonationPendingFollowUp($hStatus,$hId,false);
            if($needCallCenter){
                if($hStatus!=='no_hadeeya' && $hStatus!=='self_pickup' && $hName!=='' && !$hasAddr){
                    $tTitle="📞 โทรขอที่อยู่จัดส่งฮาดียะห์: {$hName} ({$cName})";
                    $tPriority='high';
                } elseif($this->isDonationPendingFollowUp($hStatus,$hId,false)){
                    $tTitle="📞 โทรติดต่อยืนยันข้อมูลและฮาดียะห์: {$cName} (฿{$amtFmt})";
                    $tPriority='normal';
                } else {
                    $tTitle="📞 โทรสอบถามที่อยู่จัดส่ง: {$cName} (฿{$amtFmt})";
                    $tPriority='normal';
                }
                $changes=array_merge($changes,$this->buildAutoTaskChange(
                    $tTitle,
                    (string)($record['contact_id']??''),
                    $actorId,
                    $tPriority,
                    implode(' | ',$noteParts),
                    $now,
                    $id
                ));
            }
        }
        if($module==='feedback' && ($record['category']??'')==='complaint'){
            $changes=array_merge($changes,$this->buildAutoTaskChange(
                '⚠️ ติดตามเรื่องร้องเรียน: '.mb_substr((string)($record['topic']??''),0,80),
                (string)($record['contact_id']??''),
                $actorId,
                'high',
                'ระบบสร้างอัตโนมัติจากข้อเสนอแนะ/ร้องเรียน (#'.substr($id,0,10).'): '.(string)($record['message']??''),
                $now
            ));
        }
        if($module==='stock_lots'){
            $initQty=(int)($record['quantity']??0);
            $record['received_total']=$initQty;
            $record['used_total']=0;
            if(!empty($record['campaign_id'])){
                $cidStr=(string)$record['campaign_id'];
                $record['campaign_ids']=[$cidStr];
                $record['linked_campaign_ids']=[$cidStr];
                $record['by_campaign']=[$cidStr=>[0,$initQty,0]];
            }
            if($initQty>0){
                $movId=crm_id('mov');
                $hItem=!empty($record['hadeeya_id'])?$this->store->read('hadeeya',(string)$record['hadeeya_id']):null;
                $movement=[
                    'id'=>$movId,'version'=>1,'created_at'=>$now,'updated_at'=>$now,'deleted_at'=>null,
                    'lot_display'=>(string)($record['lot_code']??$id),
                    'lot_id'=>$id,
                    'hadeeya_sku'=>(string)($hItem['sku']??''),
                    'hadeeya_id'=>(string)($record['hadeeya_id']??''),
                    'hadeeya_name'=>(string)($hItem['name']??''),
                    'campaign_id'=>(string)($record['campaign_id']??''),
                    'movement'=>'receive',
                    'move_date'=>substr($now,0,10),
                    'quantity'=>$initQty,'before'=>0,'after'=>$initQty,
                    'reason'=>(string)($record['note']??''),
                    'actor'=>$actorId,
                ];
                $changes[]=['collection'=>'inventory_moves','id'=>$movId,'record'=>$movement,'summary'=>Schema::summary('inventory_moves',$movement)];
                $changes[]=$this->auditChange('inventory_moves',$movId,'initial_receive');
            }
        }
        if($module==='shipments'){
            $qty=max(1,(int)($record['quantity']??1));
            $status=(string)($record['status']??'preparing');
            $donForShip=!empty($record['donation_id'])?$this->store->read('donations',(string)$record['donation_id']):null;
            $multiItems=($donForShip && !empty($donForShip['hadeeya_items']) && is_array($donForShip['hadeeya_items']) && count($donForShip['hadeeya_items'])>1 && empty($record['lot_id']) && (($record['hadeeya_id']??'')==='' || ($record['hadeeya_id']??'')===($donForShip['hadeeya_id']??'')))
                ?$donForShip['hadeeya_items']
                :[];
            if($multiItems && !in_array($status,['returned','cancelled'],true)){
                $record['hadeeya_items']=$multiItems;
                $allocs=$this->deductMultiHadeeyaFifo($multiItems,$id,$actorId,$now,'ตัดสต็อกอัตโนมัติจากรายการจัดส่ง #'.substr($id,0,12),$changes,true);
                if($allocs){
                    $record['lot_id']=$allocs[0]['lot_id'];
                    $record['hadeeya_id']=$multiItems[0]['hadeeya_id'];
                    $record['quantity']=array_sum(array_column($multiItems,'qty'));
                    $record['stock_deducted']=true;
                    $record['deducted_lot_id']=$allocs[0]['lot_id'];
                    $record['deducted_qty']=$allocs[0]['qty'];
                    $record['deducted_allocations']=$allocs;
                }
            } else {
                if(empty($record['lot_id']) && !empty($record['hadeeya_id']) && !in_array($status,['returned','cancelled'],true)){
                    $fifo=$this->findFifoLot((string)$record['hadeeya_id'],$qty);
                    if($fifo)$record['lot_id']=$fifo['id'];
                }
                $lotId=(string)($record['lot_id']??'');
                if($lotId!=='' && !in_array($status,['returned','cancelled'],true)){
                    $lot=$this->store->read('stock_lots',$lotId);
                    if(!$lot||!empty($lot['deleted_at']))throw new InvalidArgumentException('ไม่พบล็อตคลังสินค้าที่เลือก');
                    $oldQty=(int)($lot['quantity']??0);
                    if($oldQty<$qty)throw new InvalidArgumentException('สต็อกในล็อต '.($lot['lot_code']??$lotId).' ไม่เพียงพอ (คงเหลือ '.$oldQty.' ชิ้น)');
                    if(empty($record['hadeeya_id'])&&!empty($lot['hadeeya_id'])){
                        $record['hadeeya_id']=$lot['hadeeya_id'];
                    }
                    $newQty=$oldQty-$qty;
                    $lotPrevVersion=(int)$lot['version'];
                    $lot['quantity']=$newQty;
                    $lot['used_total']=max(0,(int)($lot['used_total']??0)+$qty);
                    $lot['updated_at']=$now;$lot['version']++;
                    $record['stock_deducted']=true;
                    $record['deducted_lot_id']=$lotId;
                    $record['deducted_qty']=$qty;
                    $record['deducted_allocations']=[['lot_id'=>$lotId,'hadeeya_id'=>(string)$record['hadeeya_id'],'qty'=>$qty]];
                    $movId=crm_id('mov');
                    $movement=['id'=>$movId,'version'=>1,'created_at'=>$now,'updated_at'=>$now,'deleted_at'=>null,'lot_id'=>$lotId,'movement'=>'issue','quantity'=>$qty,'before'=>$oldQty,'after'=>$newQty,'reason'=>'ตัดสต็อกอัตโนมัติจากรายการจัดส่ง #'.substr($id,0,12),'actor'=>$actorId];
                    $changes[]=['collection'=>'stock_lots','id'=>$lotId,'record'=>$lot,'summary'=>Schema::summary('stock_lots',$lot),'expected_version'=>$lotPrevVersion];
                    $changes[]=['collection'=>'inventory_moves','id'=>$movId,'record'=>$movement,'summary'=>Schema::summary('inventory_moves',$movement)];
                    $changes[]=$this->auditChange('inventory_moves',$movId,'auto_issue');
                }
            }
            if($status==='returned'){
                $don=!empty($record['donation_id'])?$this->store->read('donations',(string)$record['donation_id']):null;
                $changes=array_merge($changes,$this->buildAutoTaskChange(
                    '📦 พัสดุตีกลับ: โทรตรวจสอบที่อยู่จัดส่งใหม่ ('.(($record['tracking_no']??'')?:substr($id,0,8)).')',
                    (string)($don['contact_id']??''),
                    $actorId,
                    'urgent',
                    'ระบบสร้างอัตโนมัติเนื่องจากรายการจัดส่ง #'.substr($id,0,10).' สถานะเป็น ตีกลับ',
                    $now,
                    (string)($record['donation_id']??'')
                ));
            }
        }
        array_unshift($changes,['collection'=>$module,'id'=>$id,'record'=>$record,'summary'=>Schema::summary($module,$record)]);
        $changes[]=$this->auditChange($module,$id,'created');
        $this->store->transact($changes);
        crm_json(['ok'=>true,'record'=>$record],201);
    }
    private function record(string $method): never {
        $module=(string)($_GET['module']??'');$id=(string)($_GET['id']??'');$schema=Schema::module($module);
        if(!$schema)crm_json(['error'=>'Unknown module'],404);
        $this->auth->require($module,$method==='GET'?'read':($method==='DELETE'?'delete':'write'));
        $current=$this->store->read($module,$id);
        if(!$current||!empty($current['deleted_at']))crm_json(['error'=>'Record not found'],404);
        if($method==='GET')crm_json(['record'=>$current]);
        if(!in_array($method,['PUT','DELETE'],true))crm_json(['error'=>'Method not allowed'],405);
        if(!empty($schema['readonly']))crm_json(['error'=>'Read only'],403);
        $body=crm_input();$version=(int)($body['version']??-1);
        if($version!==(int)$current['version'])crm_json(['error'=>'Record changed; reload'],409);
        $now=crm_now();
        $actorId=$this->auth->current()['id'];
        $extraChanges=[];
        if($method==='DELETE'){
            if($this->hasReferences($module,$id))throw new InvalidArgumentException('มีข้อมูลอื่นอ้างอิงรายการนี้ ไม่สามารถลบได้');
            if($module==='donations'&&!in_array($this->auth->current()['role']??'',['admin','manager','live'],true))crm_json(['error'=>'ไม่มีสิทธิ์ลบรายการบริจาค'],403);
            if($module==='stock_lots' && (int)($current['quantity']??0)!==0)crm_json(['error'=>'Cannot delete a non-empty stock lot'],422);
            $record=$current;
            $record['deleted_at']=$now;
            if($module==='shipments' && !empty($current['stock_deducted'])){
                $this->restoreShipmentAllocations($current,$id,$actorId,$now,'คืนสต็อกอัตโนมัติ (ลบรายการจัดส่ง #'.substr($id,0,12).')',$extraChanges);
                $record['stock_deducted']=false;
                $record['deducted_allocations']=[];
            }
        } else {
            $data=Schema::data($module,$body,$this->store,false);
            $record=array_replace($current,$data);
            if($module==='donations' && !empty($record['contact_id'])){
                $extraChanges=array_merge($extraChanges,$this->syncContactLoyaltyChange((string)$record['contact_id'],$id,(int)$record['amount_satang'],true,$now));
            }
            if($module==='shipments'){
                $wasDeducted=!empty($current['stock_deducted']);
                $newStatus=(string)($record['status']??'preparing');
                $isCancelledOrReturned=in_array($newStatus,['returned','cancelled'],true);
                if(empty($record['lot_id']) && !empty($record['hadeeya_id']) && !$isCancelledOrReturned && !$wasDeducted){
                    $fifo=$this->findFifoLot((string)$record['hadeeya_id'],max(1,(int)($record['quantity']??1)));
                    if($fifo)$record['lot_id']=$fifo['id'];
                }
                if($wasDeducted && $isCancelledOrReturned){
                    $lotId=(string)($current['deducted_lot_id']??$current['lot_id']??'');
                    $restoreQty=max(1,(int)($current['deducted_qty']??$current['quantity']??1));
                    $lot=$lotId!==''?$this->store->read('stock_lots',$lotId):null;
                    if($lot && empty($lot['deleted_at'])){
                        $oldQty=(int)$lot['quantity'];$newQty=$oldQty+$restoreQty;$lotPrev=(int)$lot['version'];
                        $lot['quantity']=$newQty;$lot['updated_at']=$now;$lot['version']++;
                        $record['stock_deducted']=false;
                        $movId=crm_id('mov');
                        $movement=['id'=>$movId,'version'=>1,'created_at'=>$now,'updated_at'=>$now,'deleted_at'=>null,'lot_id'=>$lotId,'movement'=>'receive','quantity'=>$restoreQty,'before'=>$oldQty,'after'=>$newQty,'reason'=>'คืนสต็อกอัตโนมัติเนื่องจากจัดส่ง #'.substr($id,0,12).' เปลี่ยนสถานะเป็น '.$newStatus,'actor'=>$actorId];
                        $extraChanges[]=['collection'=>'stock_lots','id'=>$lotId,'record'=>$lot,'summary'=>Schema::summary('stock_lots',$lot),'expected_version'=>$lotPrev];
                        $extraChanges[]=['collection'=>'inventory_moves','id'=>$movId,'record'=>$movement,'summary'=>Schema::summary('inventory_moves',$movement)];
                    }
                } elseif(!$wasDeducted && !$isCancelledOrReturned && !empty($record['lot_id'])){
                    $lotId=(string)$record['lot_id'];
                    $qty=max(1,(int)($record['quantity']??1));
                    $lot=$this->store->read('stock_lots',$lotId);
                    if(!$lot||!empty($lot['deleted_at']))throw new InvalidArgumentException('ไม่พบล็อตคลังสินค้าที่เลือก');
                    $oldQty=(int)$lot['quantity'];
                    if($oldQty<$qty)throw new InvalidArgumentException('สต็อกในล็อต '.($lot['lot_code']??$lotId).' ไม่เพียงพอ (คงเหลือ '.$oldQty.' ชิ้น)');
                    if(empty($record['hadeeya_id'])&&!empty($lot['hadeeya_id']))$record['hadeeya_id']=$lot['hadeeya_id'];
                    $newQty=$oldQty-$qty;$lotPrev=(int)$lot['version'];
                    $lot['quantity']=$newQty;$lot['updated_at']=$now;$lot['version']++;
                    $record['stock_deducted']=true;$record['deducted_lot_id']=$lotId;$record['deducted_qty']=$qty;
                    $movId=crm_id('mov');
                    $movement=['id'=>$movId,'version'=>1,'created_at'=>$now,'updated_at'=>$now,'deleted_at'=>null,'lot_id'=>$lotId,'movement'=>'issue','quantity'=>$qty,'before'=>$oldQty,'after'=>$newQty,'reason'=>'ตัดสต็อกอัตโนมัติจากรายการจัดส่ง #'.substr($id,0,12),'actor'=>$actorId];
                    $extraChanges[]=['collection'=>'stock_lots','id'=>$lotId,'record'=>$lot,'summary'=>Schema::summary('stock_lots',$lot),'expected_version'=>$lotPrev];
                    $extraChanges[]=['collection'=>'inventory_moves','id'=>$movId,'record'=>$movement,'summary'=>Schema::summary('inventory_moves',$movement)];
                }
                if($newStatus==='returned' && ($current['status']??'')!=='returned'){
                    $don=!empty($record['donation_id'])?$this->store->read('donations',(string)$record['donation_id']):null;
                    $extraChanges=array_merge($extraChanges,$this->buildAutoTaskChange(
                        '📦 พัสดุตีกลับ: โทรตรวจสอบที่อยู่จัดส่งใหม่ ('.(($record['tracking_no']??'')?:substr($id,0,8)).')',
                        (string)($don['contact_id']??''),
                        $actorId,
                        'urgent',
                        'ระบบสร้างอัตโนมัติเนื่องจากรายการจัดส่ง #'.substr($id,0,10).' เปลี่ยนสถานะเป็น ตีกลับ (คืนสต็อกเข้าคลังแล้ว)',
                        $now,
                        (string)($record['donation_id']??'')
                    ));
                }
            }
        }
        $record['updated_at']=$now;$record['version']++;
        $allChanges=array_merge(
            [['collection'=>$module,'id'=>$id,'record'=>$record,'summary'=>Schema::summary($module,$record),'expected_version'=>$version]],
            $extraChanges,
            [$this->auditChange($module,$id,$method==='DELETE'?'deleted':'updated')]
        );
        $this->store->transact($allChanges);
        crm_json(['ok'=>true,'record'=>$record]);
    }
    private function quickStatus(string $method): never {
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        $body=crm_input();
        $module=(string)($body['module']??'');
        $id=(string)($body['id']??'');
        $field=(string)($body['field']??'status');
        $value=(string)($body['value']??'');
        $schema=Schema::module($module);
        if(!$schema||!empty($schema['readonly']))crm_json(['error'=>'Unknown or read-only module'],404);
        $this->auth->require($module,'write');
        $fieldDef=$schema['fields'][$field]??null;
        if(!$fieldDef||($fieldDef['type']??'')!=='select'||!isset($fieldDef['options'][$value])){
            throw new InvalidArgumentException('ค่าสถานะไม่ถูกต้อง');
        }
        $current=$this->store->read($module,$id);
        if(!$current||!empty($current['deleted_at']))crm_json(['error'=>'ไม่พบรายการข้อมูล'],404);
        if((string)($current[$field]??'')===$value){
            crm_json(['ok'=>true,'record'=>$current]);
        }
        $now=crm_now();
        $actorId=$this->auth->current()['id'];
        $version=(int)$current['version'];
        $record=$current;
        $record[$field]=$value;
        $extraChanges=[];
        if($module==='donations' && $field==='status' && $value==='confirmed' && !empty($record['contact_id'])){
            $extraChanges=array_merge($extraChanges,$this->syncContactLoyaltyChange((string)$record['contact_id'],$id,(int)($record['amount_satang']??0),true,$now));
        }
        if($module==='shipments' && $field==='status'){
            if(isset($body['tracking_no']) && trim((string)$body['tracking_no'])!==''){
                $record['tracking_no']=trim((string)$body['tracking_no']);
            }
            if(isset($body['delivery_company_id']) && trim((string)$body['delivery_company_id'])!==''){
                $record['delivery_company_id']=trim((string)$body['delivery_company_id']);
            }
            if(isset($body['sent_at']) && trim((string)$body['sent_at'])!==''){
                $record['sent_at']=trim((string)$body['sent_at']);
            }
            if($value==='shipped' && empty($record['sent_at']))$record['sent_at']=gmdate('Y-m-d');
            if($value==='delivered' && empty($record['received_at']))$record['received_at']=gmdate('Y-m-d');
            $wasDeducted=!empty($current['stock_deducted']);
            $isCancelledOrReturned=in_array($value,['returned','cancelled'],true);
            if($wasDeducted && $isCancelledOrReturned){
                $this->restoreShipmentAllocations($current,$id,$actorId,$now,'คืนสต็อกอัตโนมัติเนื่องจากจัดส่ง #'.substr($id,0,12).' เปลี่ยนสถานะเป็น '.$value,$extraChanges);
                $record['stock_deducted']=false;
                $record['deducted_allocations']=[];
            } elseif(!$wasDeducted && !$isCancelledOrReturned && !empty($record['lot_id'])){
                $lotId=(string)$record['lot_id'];
                $qty=max(1,(int)($record['quantity']??1));
                $lot=$this->store->read('stock_lots',$lotId);
                if(!$lot||!empty($lot['deleted_at']))throw new InvalidArgumentException('ไม่พบล็อตคลังสินค้าที่เลือก');
                $oldQty=(int)$lot['quantity'];
                if($oldQty<$qty)throw new InvalidArgumentException('สต็อกในล็อต '.($lot['lot_code']??$lotId).' ไม่เพียงพอ (คงเหลือ '.$oldQty.' ชิ้น)');
                $newQty=$oldQty-$qty;$lotPrev=(int)$lot['version'];
                $lot['quantity']=$newQty;$lot['updated_at']=$now;$lot['version']++;
                $record['stock_deducted']=true;$record['deducted_lot_id']=$lotId;$record['deducted_qty']=$qty;
                $movId=crm_id('mov');
                $movement=['id'=>$movId,'version'=>1,'created_at'=>$now,'updated_at'=>$now,'deleted_at'=>null,'lot_id'=>$lotId,'movement'=>'issue','quantity'=>$qty,'before'=>$oldQty,'after'=>$newQty,'reason'=>'ตัดสต็อกอัตโนมัติจากรายการจัดส่ง #'.substr($id,0,12),'actor'=>$actorId];
                $extraChanges[]=['collection'=>'stock_lots','id'=>$lotId,'record'=>$lot,'summary'=>Schema::summary('stock_lots',$lot),'expected_version'=>$lotPrev];
                $extraChanges[]=['collection'=>'inventory_moves','id'=>$movId,'record'=>$movement,'summary'=>Schema::summary('inventory_moves',$movement)];
            }
            if($value==='returned' && ($current['status']??'')!=='returned'){
                $don=!empty($record['donation_id'])?$this->store->read('donations',(string)$record['donation_id']):null;
                $extraChanges=array_merge($extraChanges,$this->buildAutoTaskChange(
                    '📦 พัสดุตีกลับ: โทรตรวจสอบที่อยู่จัดส่งใหม่ ('.(($record['tracking_no']??'')?:substr($id,0,8)).')',
                    (string)($don['contact_id']??''),
                    $actorId,
                    'urgent',
                    'ระบบสร้างอัตโนมัติเนื่องจากรายการจัดส่ง #'.substr($id,0,10).' เปลี่ยนสถานะเป็น ตีกลับ (คืนสต็อกเข้าคลังแล้ว)',
                    $now,
                    (string)($record['donation_id']??'')
                ));
            }
        }
        $record['updated_at']=$now;$record['version']++;
        $allChanges=array_merge(
            [['collection'=>$module,'id'=>$id,'record'=>$record,'summary'=>Schema::summary($module,$record),'expected_version'=>$version]],
            $extraChanges,
            [$this->auditChange($module,$id,'status_'.$value)]
        );
        $this->store->transact($allChanges);
        crm_json(['ok'=>true,'record'=>$record]);
    }
    private function deductMultiHadeeyaFifo(array $items,string $shipId,string $actorId,string $now,string $reason,array &$changes,bool $strict=false): array {
        $allocs=[];
        foreach($items as $it){
            $hid=trim((string)($it['hadeeya_id']??''));
            $qty=max(1,(int)($it['qty']??1));
            if($hid==='')continue;
            $fifo=$this->findFifoLot($hid,$qty);
            if(!$fifo){
                if($strict){
                    $hObj=$this->store->read('hadeeya',$hid);
                    throw new InvalidArgumentException('สต็อกของ "'.($hObj['name']??$hid).'" ไม่เพียงพอสำหรับจัดส่ง (ต้องการ '.$qty.' ชิ้น)');
                }
                continue;
            }
            $lot=$this->store->read('stock_lots',(string)$fifo['id']);
            if(!$lot || !empty($lot['deleted_at']) || (int)$lot['quantity']<$qty){
                if($strict)throw new InvalidArgumentException('สต็อกในล็อตไม่เพียงพอ');
                continue;
            }
            $lotId=(string)$lot['id'];
            $lotPrev=(int)$lot['version'];
            $beforeQty=(int)$lot['quantity'];
            $afterQty=$beforeQty-$qty;
            $lot['quantity']=$afterQty;
            $lot['used_total']=max(0,(int)($lot['used_total']??0)+$qty);
            $lot['updated_at']=$now;
            $lot['version']++;
            $movId=crm_id('mov');
            $movement=['id'=>$movId,'version'=>1,'created_at'=>$now,'updated_at'=>$now,'deleted_at'=>null,'lot_id'=>$lotId,'movement'=>'issue','quantity'=>$qty,'before'=>$beforeQty,'after'=>$afterQty,'reason'=>$reason,'actor'=>$actorId];
            $changes[]=['collection'=>'stock_lots','id'=>$lotId,'record'=>$lot,'summary'=>Schema::summary('stock_lots',$lot),'expected_version'=>$lotPrev];
            $changes[]=['collection'=>'inventory_moves','id'=>$movId,'record'=>$movement,'summary'=>Schema::summary('inventory_moves',$movement)];
            $changes[]=$this->auditChange('inventory_moves',$movId,'auto_issue');
            $allocs[]=['lot_id'=>$lotId,'hadeeya_id'=>$hid,'qty'=>$qty];
        }
        return $allocs;
    }
    private function restoreShipmentAllocations(array $shipRecord,string $shipId,string $actorId,string $now,string $reason,array &$changes): void {
        $allocs=[];
        if(!empty($shipRecord['deducted_allocations']) && is_array($shipRecord['deducted_allocations'])){
            $allocs=$shipRecord['deducted_allocations'];
        } else {
            $lid=(string)($shipRecord['deducted_lot_id']??$shipRecord['lot_id']??'');
            $rq=max(1,(int)($shipRecord['deducted_qty']??$shipRecord['quantity']??1));
            if($lid!=='')$allocs=[['lot_id'=>$lid,'qty'=>$rq]];
        }
        foreach($allocs as $al){
            $lid=trim((string)($al['lot_id']??''));
            $rq=max(1,(int)($al['qty']??1));
            if($lid==='')continue;
            $lot=$this->store->read('stock_lots',$lid);
            if(!$lot || !empty($lot['deleted_at']))continue;
            $oldQty=(int)$lot['quantity'];
            $newQty=$oldQty+$rq;
            $lotPrev=(int)$lot['version'];
            $lot['quantity']=$newQty;
            $lot['used_total']=max(0,(int)($lot['used_total']??0)-$rq);
            $lot['updated_at']=$now;
            $lot['version']++;
            $movId=crm_id('mov');
            $movement=['id'=>$movId,'version'=>1,'created_at'=>$now,'updated_at'=>$now,'deleted_at'=>null,'lot_id'=>$lid,'movement'=>'receive','quantity'=>$rq,'before'=>$oldQty,'after'=>$newQty,'reason'=>$reason,'actor'=>$actorId];
            $changes[]=['collection'=>'stock_lots','id'=>$lid,'record'=>$lot,'summary'=>Schema::summary('stock_lots',$lot),'expected_version'=>$lotPrev];
            $changes[]=['collection'=>'inventory_moves','id'=>$movId,'record'=>$movement,'summary'=>Schema::summary('inventory_moves',$movement)];
        }
    }
    private function findFifoLot(string $hadeeyaId,int $minQty=1): ?array {
        $candidates=[];
        foreach($this->store->summaries('stock_lots') as $lot){
            if(($lot['hadeeya_id']??'')===$hadeeyaId && (int)($lot['quantity']??0)>=$minQty){
                $candidates[]=$lot;
            }
        }
        if(!$candidates)return null;
        usort($candidates,fn($a,$b)=>strcmp((string)($a['created_at']??''),(string)($b['created_at']??'')));
        return $candidates[0];
    }
    private function syncContactLoyaltyChange(string $contactId,string $currentDonationId,int $currentSatang,bool $isCurrentConfirmed,string $now): array {
        $contact=$this->store->read('contacts',$contactId);
        if(!$contact||!empty($contact['deleted_at']))return [];
        $totalSatang=$isCurrentConfirmed?$currentSatang:0;
        $confirmedCount=$isCurrentConfirmed?1:0;
        foreach($this->store->summariesByField('donations','contact_id',$contactId) as $d){
            if(($d['id']??'')===$currentDonationId)continue;
            if(($d['status']??'')==='confirmed'){
                $totalSatang+=(int)($d['amount_satang']??0);
                $confirmedCount++;
            }
        }
        $rawTags=array_filter(array_map('trim',explode(',',(string)($contact['tags']??''))));
        $changed=false;
        if($totalSatang>=1000000 && !in_array('VIP',$rawTags,true)){
            $rawTags[]='VIP';
            $changed=true;
        }
        if($confirmedCount>=3 && !in_array('ผู้บริจาคประจำ',$rawTags,true)){
            $rawTags[]='ผู้บริจาคประจำ';
            $changed=true;
        }
        if(!$changed)return [];
        $prevVersion=(int)$contact['version'];
        $contact['tags']=implode(', ',$rawTags);
        $contact['updated_at']=$now;
        $contact['version']++;
        return [
            ['collection'=>'contacts','id'=>$contactId,'record'=>$contact,'summary'=>Schema::summary('contacts',$contact),'expected_version'=>$prevVersion],
            $this->auditChange('contacts',$contactId,'auto_loyalty_tag')
        ];
    }
    private function buildAutoTaskChange(string $title,string $contactId,string $assignedTo,string $priority,string $note,string $now,string $donationId=''): array {
        $tskId=crm_id('tsk');
        $task=[
            'id'=>$tskId,
            'version'=>1,
            'created_at'=>$now,
            'updated_at'=>$now,
            'deleted_at'=>null,
            'created_by'=>$assignedTo,
            'title'=>$title,
            'contact_id'=>$contactId,
            'donation_id'=>$donationId,
            'assigned_to'=>$assignedTo,
            'due_date'=>gmdate('Y-m-d'),
            'priority'=>$priority,
            'status'=>'open',
            'note'=>$note,
        ];
        return [
            ['collection'=>'tasks','id'=>$tskId,'record'=>$task,'summary'=>Schema::summary('tasks',$task)],
            $this->auditChange('tasks',$tskId,'auto_created')
        ];
    }
    private function inventory(string $method): never {
        $this->auth->require('inventory_moves','write');
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        $body=crm_input();$lotId=(string)($body['lot_id']??'');$type=(string)($body['type']??'');$qty=filter_var($body['quantity']??null,FILTER_VALIDATE_INT);
        if(!in_array($type,['receive','issue','adjust'],true)||$qty===false||$qty===null||$qty<0||$qty>10000000)throw new InvalidArgumentException('ประเภทหรือจำนวนไม่ถูกต้อง');
        if($type!=='adjust'&&$qty===0)throw new InvalidArgumentException('จำนวนต้องมากกว่า 0');
        $reason=trim((string)($body['reason']??''));if(mb_strlen($reason)>1000)throw new InvalidArgumentException('หมายเหตุยาวเกินไป');
        $campaignId=trim((string)($body['campaign_id']??''));
        $moveDate=trim((string)($body['move_date']??''));
        if($moveDate===''||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$moveDate))$moveDate=date('Y-m-d');
        $lot=$this->store->read('stock_lots',$lotId);if(!$lot||$lot['deleted_at'])crm_json(['error'=>'ไม่พบล็อต'],404);
        $old=(int)$lot['quantity'];$new=match($type){'receive'=>$old+$qty,'issue'=>$old-$qty,'adjust'=>$qty};
        if($new<0||$new>1000000000)throw new InvalidArgumentException('ยอดคงเหลือไม่เพียงพอหรือจำนวนมากเกินไป');
        $lot['quantity']=$new;
        if($type==='receive')$lot['received_total']=(int)($lot['received_total']??$old)+$qty;
        elseif($type==='issue')$lot['used_total']=(int)($lot['used_total']??0)+$qty;
        if($campaignId!==''){
            $cids=isset($lot['campaign_ids'])&&is_array($lot['campaign_ids'])?$lot['campaign_ids']:[];
            if(!in_array($campaignId,$cids,true))$cids[]=$campaignId;
            $lot['campaign_ids']=$cids;
            if($type==='receive'){
                $byC=isset($lot['by_campaign'])&&is_array($lot['by_campaign'])?$lot['by_campaign']:[];
                if(!isset($byC[$campaignId]))$byC[$campaignId]=[0,0,0];
                $byC[$campaignId][1]=(int)($byC[$campaignId][1]??0)+$qty;
                $lot['by_campaign']=$byC;
            }
        }
        $lot['updated_at']=crm_now();$lot['version']++;
        $id=crm_id('mov');$now=crm_now();$actor=$this->auth->current()['id'];
        $hItem=!empty($lot['hadeeya_id'])?$this->store->read('hadeeya',(string)$lot['hadeeya_id']):null;
        $movement=[
            'id'=>$id,'version'=>1,'created_at'=>$now,'updated_at'=>$now,'deleted_at'=>null,
            'lot_display'=>(string)($lot['lot_code']??$lotId),
            'lot_id'=>$lotId,
            'hadeeya_sku'=>(string)($hItem['sku']??''),
            'hadeeya_id'=>(string)($lot['hadeeya_id']??''),
            'hadeeya_name'=>(string)($hItem['name']??''),
            'campaign_id'=>$campaignId!==''?$campaignId:(string)($lot['campaign_id']??''),
            'movement'=>$type,
            'move_date'=>$moveDate,
            'quantity'=>$qty,'before'=>$old,'after'=>$new,'reason'=>$reason,'actor'=>$actor
        ];
        $this->store->transact([
            ['collection'=>'stock_lots','id'=>$lotId,'record'=>$lot,'summary'=>Schema::summary('stock_lots',$lot),'expected_version'=>$lot['version']-1],
            ['collection'=>'inventory_moves','id'=>$id,'record'=>$movement,'summary'=>Schema::summary('inventory_moves',$movement)],
            $this->auditChange('inventory_moves',$id,$type)
        ]);
        crm_json(['ok'=>true,'record'=>$movement]);
    }
    private function users(string $method): never {
        $this->auth->require('users',$method==='GET'?'read':'write');
        if($method==='GET'){
            $items=[];foreach($this->store->summaries('users') as $u)$items[]=$u;
            usort($items,fn($a,$b)=>strcmp($b['created_at'],$a['created_at']));crm_json(['items'=>$items,'total'=>count($items)]);
        }
        if(!in_array($method,['POST','PUT'],true))crm_json(['error'=>'Method not allowed'],405);
        $d=crm_input();$username=mb_strtolower(trim((string)($d['username']??'')));
        if(!preg_match('/^[a-z0-9._-]{3,40}$/D',$username))throw new InvalidArgumentException('Username: 3-40 ตัว ใช้ a-z 0-9 . _ -');
        $role=(string)($d['role']??'viewer');if(!isset($this->auth->roles()[$role]))throw new InvalidArgumentException('Invalid role');
        $name=trim((string)($d['name']??''));if($name===''||mb_strlen($name)>150)throw new InvalidArgumentException('Invalid display name');
        $active=!empty($d['active']);$id=(string)($d['id']??'');$old=$method==='PUT'?$this->store->read('users',$id):null;
        if($method==='PUT'&&!$old)crm_json(['error'=>'User not found'],404);
        foreach($this->store->summaries('users') as $u){if(($u['username']??'')===$username&&$u['id']!==$id)throw new InvalidArgumentException('Username already used');}
        $currentUser=$this->auth->current();
        if($old&&$old['id']===$currentUser['id']&&(!$active||$role!=='admin'))throw new InvalidArgumentException('Cannot remove your own admin access');
        if($old&&($old['role']??'')==='admin'&&(!$active||$role!=='admin')){
            $others=0;foreach($this->store->summaries('users') as $u)if($u['id']!==$id&&($u['role']??'')==='admin'&&!empty($u['active']))$others++;
            if($others===0)throw new InvalidArgumentException('At least one active admin is required');
        }
        $password=(string)($d['password']??'');if($method==='POST'&&$password==='')throw new InvalidArgumentException('Password required');
        $now=crm_now();$u=$old??['id'=>crm_id('usr'),'version'=>0,'created_at'=>$now,'deleted_at'=>null,'auth_version'=>bin2hex(random_bytes(16))];
        $expected=(int)$u['version'];if($method==='PUT'&&(int)($d['version']??-1)!==$expected)crm_json(['error'=>'Record changed; reload'],409);
        $u['username']=$username;$u['name']=$name;$u['role']=$role;$u['active']=$active;$u['updated_at']=$now;$u['version']++;
        if($password!==''){$u['password_hash']=Auth::hash($password);$u['auth_version']=bin2hex(random_bytes(16));}
        if($old&&($old['role']!==$role||$old['active']!==$active))$u['auth_version']=bin2hex(random_bytes(16));
        $this->store->transact([
            ['collection'=>'users','id'=>$u['id'],'record'=>$u,'summary'=>Auth::userSummary($u)]+($method==='PUT'?['expected_version'=>$expected]:[]),
            $this->auditChange('users',$u['id'],$method==='POST'?'created':'updated')
        ]);
        crm_json(['ok'=>true,'user'=>Auth::userSummary($u)]);
    }
    private function changePassword(string $method): never {
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        $d=crm_input();$me=$this->auth->current();
        if(!password_verify((string)($d['current_password']??''),$me['password_hash']))crm_json(['error'=>'รหัสผ่านเดิมไม่ถูกต้อง'],422);
        $me['password_hash']=Auth::hash((string)($d['new_password']??''));$me['auth_version']=bin2hex(random_bytes(16));$previous=$me['version'];$me['version']++;$me['updated_at']=crm_now();
        $this->store->transact([
            ['collection'=>'users','id'=>$me['id'],'record'=>$me,'summary'=>Auth::userSummary($me),'expected_version'=>$previous],
            $this->auditChange('users',$me['id'],'password_changed')
        ]);
        $_SESSION['auth_version']=$me['auth_version'];crm_json(['ok'=>true]);
    }
    private function hasReferences(string $module,string $id): bool {
        $relations=[
            'contacts'=>[['donations','contact_id'],['tasks','contact_id'],['feedback','contact_id']],
            'categories'=>[['campaigns','category_id']],
            'campaigns'=>[['donations','campaign_id']],
            'receivers'=>[['donations','receiver_id']],
            'donations'=>[['shipments','donation_id']],
            'hadeeya'=>[['stock_lots','hadeeya_id'],['shipments','hadeeya_id']],
            'stock_lots'=>[['inventory_moves','lot_id'],['shipments','lot_id']],
            'delivery_companies'=>[['shipments','delivery_company_id']],
        ];
        foreach($relations[$module]??[] as [$collection,$field]) {
            foreach($this->store->summaries($collection) as $summary)if(($summary[$field]??'')===$id)return true;
        }
        return false;
    }
    private function upload(string $method): never {
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        $module=(string)($_GET['module']??'');$id=(string)($_GET['id']??'');
        if(!in_array($module,['campaigns','shipments'],true))crm_json(['error'=>'Attachments are not available for this module'],404);
        $this->auth->require($module,'write');
        $record=$this->store->read($module,$id);if(!$record||!empty($record['deleted_at']))crm_json(['error'=>'Record not found'],404);
        $file=$_FILES['file']??null;
        if(!is_array($file)||($file['error']??-1)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']??''))throw new InvalidArgumentException('ไฟล์อัปโหลดไม่ถูกต้อง');
        $size=(int)$file['size'];if($size<1||$size>10*1024*1024)throw new InvalidArgumentException('รองรับไฟล์ไม่เกิน 10 MB');
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $allowed=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','application/pdf'=>'pdf'];
        if(!isset($allowed[$mime]))throw new InvalidArgumentException('รองรับเฉพาะ PNG, JPEG, WEBP และ PDF');
        if(str_starts_with($mime,'image/')&&!@getimagesize($file['tmp_name']))throw new InvalidArgumentException('รูปภาพไม่ถูกต้อง');
        if($mime==='application/pdf'){$fh=fopen($file['tmp_name'],'rb');$magic=fread($fh,5);fclose($fh);if($magic!=='%PDF-')throw new InvalidArgumentException('PDF ไม่ถูกต้อง');}
        $sha=hash_file('sha256',$file['tmp_name']);$ext=$allowed[$mime];
        $destDir=CRM_STORAGE.'/uploads/'.substr($sha,0,2);if(!is_dir($destDir))mkdir($destDir,0700,true);
        $dest=$destDir.'/'.$sha.'.'.$ext;
        if(!is_file($dest) && !move_uploaded_file($file['tmp_name'],$dest))throw new RuntimeException('Cannot save uploaded file');
        @chmod($dest,0600);
        $fileId=crm_id('fil');$now=crm_now();
        $meta=['id'=>$fileId,'version'=>1,'created_at'=>$now,'updated_at'=>$now,'deleted_at'=>null,'module'=>$module,'record_id'=>$id,'mime'=>$mime,'size'=>$size,'sha256'=>$sha,'ext'=>$ext,'original_name'=>mb_substr(basename((string)$file['name']),0,180),'actor'=>$this->auth->current()['id']];
        $field=$module==='shipments'?'proof_file_id':'cover_file_id';$previous=$record['version'];$record[$field]=$fileId;$record['updated_at']=$now;$record['version']++;
        $this->store->transact([
            ['collection'=>$module,'id'=>$id,'record'=>$record,'summary'=>Schema::summary($module,$record),'expected_version'=>$previous],
            ['collection'=>'files','id'=>$fileId,'record'=>$meta,'summary'=>$meta],
            $this->auditChange($module,$id,'file_uploaded')
        ]);
        crm_json(['ok'=>true,'file_id'=>$fileId]);
    }
    private function downloadFile(string $method): never {
        if($method!=='GET')crm_json(['error'=>'Method not allowed'],405);
        $id=(string)($_GET['id']??'');$file=$this->store->read('files',$id);
        if(!$file)crm_json(['error'=>'File not found'],404);
        $this->auth->require($file['module'],'read');
        $record=$this->store->read($file['module'],$file['record_id']);
        if(!$record||!empty($record['deleted_at']))crm_json(['error'=>'File not available'],404);
        $sha=$file['sha256'];$ext=$file['ext'];
        if(!preg_match('/^[a-f0-9]{64}$/D',$sha)||!in_array($ext,['png','jpg','webp','pdf'],true))crm_json(['error'=>'Invalid file storage'],500);
        $path=CRM_STORAGE.'/uploads/'.substr($sha,0,2).'/'.$sha.'.'.$ext;
        if(!is_file($path))crm_json(['error'=>'Stored file missing'],404);
        header('Content-Type: '.$file['mime']);
        header('Content-Disposition: attachment; filename="attachment.'.$ext.'"');
        header('Content-Length: '.filesize($path));
        header('Cache-Control: private, no-store');readfile($path);exit;
    }
    // [DEV-FEATURE] Toggle audit logging to save disk space
    private ?bool $auditEnabled = null;

    private function isAuditEnabled(): bool {
        if ($this->auditEnabled !== null) {
            return $this->auditEnabled;
        }
        $cfg = $this->store->read('settings', 'audit_config');
        $this->auditEnabled = ($cfg === null) ? true : (bool)($cfg['enabled'] ?? true);
        return $this->auditEnabled;
    }

    private function auditChange(string $module,string $id,string $action): array {
        if (!$this->isAuditEnabled()) {
            return [];
        }
        $actor=$this->auth->current();$now=crm_now();$uid=crm_id('aud');
        $record=['id'=>$uid,'created_at'=>$now,'updated_at'=>$now,'version'=>1,'deleted_at'=>null,'actor_id'=>$actor['id']??'system','actor_name'=>$actor['name']??'System','module'=>$module,'record_id'=>$id,'action'=>$action,'ip_hash'=>hash('sha256',($_SERVER['REMOTE_ADDR']??'cli'))];
        return ['collection'=>'audit','id'=>$uid,'record'=>$record,'summary'=>$record];
    }

    private function audit(string $method): never {
        $this->auth->require('audit');
        if ($method === 'POST') {
            $me = $this->auth->current();
            if (($me['role'] ?? '') !== 'admin' && !$this->auth->can('audit', 'write')) {
                crm_json(['error' => 'เฉพาะผู้ดูแลระบบ (Admin) เท่านั้นที่สามารถเปลี่ยนการตั้งค่านี้ได้'], 403);
            }
            $body = crm_input();
            $action = trim((string)($body['action'] ?? 'toggle'));
            if ($action === 'clear') {
                $pdo = $this->store->pdo();
                $pdo->exec("DELETE FROM records WHERE collection = 'audit'");
                $pdo->exec("DELETE FROM cache WHERE `key` LIKE 'summary:audit%'");
                $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
                $pdo->exec('VACUUM');
                crm_json(['ok' => true, 'message' => 'ล้างประวัติการทำงานทั้งหมดและคืนพื้นที่ฐานข้อมูลเรียบร้อย']);
            }
            $newEnabled = isset($body['enabled']) ? (bool)$body['enabled'] : !$this->isAuditEnabled();
            $now = crm_now();
            $rec = [
                'id' => 'audit_config',
                'version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
                'enabled' => $newEnabled,
                'updated_by' => $me['name'] ?? 'System',
            ];
            $this->store->transact([
                ['collection' => 'settings', 'id' => 'audit_config', 'record' => $rec, 'summary' => $rec]
            ]);
            $this->auditEnabled = $newEnabled;
            crm_json([
                'ok' => true,
                'enabled' => $newEnabled,
                'message' => $newEnabled ? 'เปิดการบันทึกประวัติการทำงานตามปกติแล้ว' : 'ปิดการบันทึกประวัติการทำงานชั่วคราวแล้ว (โหมดพัฒนา)'
            ]);
        }
        $r = $this->store->listing('audit', (string)($_GET['q'] ?? ''), [], max(1, (int)($_GET['page'] ?? 1)), 25);
        $r['enabled'] = $this->isAuditEnabled();
        crm_json($r);
    }
    private function computeAnalytics(string $dateFrom='',string $dateTo=''): array {
        $cacheKey='dashboard-overview-v6-'.$dateFrom.'-'.$dateTo;
        return $this->store->cached($cacheKey,60,function() use ($dateFrom,$dateTo){
            $counts=[];foreach(['contacts','campaigns','donations','hadeeya','stock_lots','shipments','tasks','feedback'] as $k)$counts[$k]=$this->store->count($k);

            $contactProvinces=[];
            foreach($this->store->summaries('contacts') as $con){
                $cid=(string)($con['id']??'');
                if($cid==='')continue;
                $prov=Schema::detectProvince((string)($con['province']??''));
                if($prov==='' && !empty($con['address'])){
                    $prov=Schema::detectProvince((string)$con['address']);
                }
                if($prov!=='')$contactProvinces[$cid]=$prov;
            }

            $receiverMap=[];
            foreach($this->store->summaries('receivers') as $rcv){
                $receiverMap[$rcv['id']]=[
                    'name'=>(string)($rcv['name']??$rcv['id']),
                    'kind'=>(string)($rcv['kind']??'other'),
                    'active'=>($rcv['active']??'1')==='1',
                ];
            }

            $campaignMap=[];
            foreach($this->store->summaries('campaigns') as $cam){
                $campaignMap[$cam['id']]=[
                    'name'=>(string)($cam['name']??$cam['id']),
                    'goal_satang'=>(int)($cam['goal_satang']??0),
                    'status'=>(string)($cam['status']??'active'),
                ];
            }

            $amount=0;$pendingAmount=0;$periodCount=0;$confirmedCount=0;
            $byCampaign=[];$byCampaignCounts=[];$byMonth=[];$byMonthCounts=[];$status=[];
            $rcvAgg=[];$chanAgg=[];$provAgg=[];$regAgg=[];$uniqueDonors=[];
            $regionLabels=Schema::regionLabels();
            $channelLabels=['bank'=>'โอนเงินธนาคาร / QR','cash'=>'เงินสด','other'=>'ช่องทางอื่น ๆ'];

            foreach($this->store->summaries('donations') as $d){
                $dDate=substr((string)(($d['donated_at']??'')!==''?$d['donated_at']:($d['created_at']??'')),0,10);
                if($dateFrom!=='' && ($dDate===''||$dDate<$dateFrom))continue;
                if($dateTo!=='' && ($dDate===''||$dDate>$dateTo))continue;
                $periodCount++;
                $s=(string)($d['status']??'');$status[$s]=($status[$s]??0)+1;
                $v=(int)($d['amount_satang']??0);
                if($s==='pending')$pendingAmount+=$v;
                if($s!=='confirmed')continue;

                $amount+=$v;
                $confirmedCount++;
                $conId=trim((string)($d['contact_id']??''));
                $donorKey=$conId!==''?$conId:('anon_'.($d['id']??$confirmedCount));
                if($conId!=='')$uniqueDonors[$conId]=true;

                $c=trim((string)($d['campaign_id']??''));
                if($c==='')$c='unknown';
                $byCampaign[$c]=($byCampaign[$c]??0)+$v;
                $byCampaignCounts[$c]=($byCampaignCounts[$c]??0)+1;

                $month=substr($dDate,0,7);
                if(preg_match('/^\d{4}-\d\d$/',$month)){
                    $byMonth[$month]=($byMonth[$month]??0)+$v;
                    $byMonthCounts[$month]=($byMonthCounts[$month]??0)+1;
                }

                $rcvId=trim((string)($d['receiver_id']??''));
                $rKey=$rcvId!==''?$rcvId:'__unassigned__';
                if(!isset($rcvAgg[$rKey]))$rcvAgg[$rKey]=['amount'=>0,'count'=>0,'donors'=>[]];
                $rcvAgg[$rKey]['amount']+=$v;
                $rcvAgg[$rKey]['count']++;
                $rcvAgg[$rKey]['donors'][$donorKey]=true;

                $chan=trim((string)($d['channel']??'bank'));
                if(!isset($channelLabels[$chan]))$chan='other';
                if(!isset($chanAgg[$chan]))$chanAgg[$chan]=['amount'=>0,'count'=>0];
                $chanAgg[$chan]['amount']+=$v;
                $chanAgg[$chan]['count']++;

                $prov=$conId!==''?($contactProvinces[$conId]??''):'';
                if($prov==='')$prov='ไม่ระบุจังหวัด';
                $reg=Schema::provinceRegion($prov);
                if(!isset($provAgg[$prov]))$provAgg[$prov]=['region'=>$reg,'amount'=>0,'count'=>0,'donors'=>[]];
                $provAgg[$prov]['amount']+=$v;
                $provAgg[$prov]['count']++;
                $provAgg[$prov]['donors'][$donorKey]=true;

                if(!isset($regAgg[$reg]))$regAgg[$reg]=['amount'=>0,'count'=>0,'donors'=>[],'provinces'=>[]];
                $regAgg[$reg]['amount']+=$v;
                $regAgg[$reg]['count']++;
                $regAgg[$reg]['donors'][$donorKey]=true;
                if($prov!=='ไม่ระบุจังหวัด')$regAgg[$reg]['provinces'][$prov]=true;
            }

            ksort($byMonth);ksort($byMonthCounts);arsort($byCampaign);

            // Build detailed campaign comparison with fundraising goal progress
            $campaignDetails=[];
            $seenCampaigns=[];
            foreach($byCampaign as $cid=>$cAmt){
                $seenCampaigns[$cid]=true;
                $meta=$campaignMap[$cid]??['name'=>$cid==='unknown'?'ไม่ระบุโครงการ':$cid,'goal_satang'=>0,'status'=>'active'];
                $goal=(int)$meta['goal_satang'];
                $cnt=(int)($byCampaignCounts[$cid]??0);
                $campaignDetails[]=[
                    'id'=>$cid,
                    'name'=>$meta['name'],
                    'status'=>$meta['status'],
                    'goal_satang'=>$goal,
                    'amount_satang'=>$cAmt,
                    'count'=>$cnt,
                    'share_pct'=>$amount>0?round(($cAmt/$amount)*100,1):0.0,
                    'goal_pct'=>$goal>0?round(($cAmt/$goal)*100,1):null,
                ];
            }
            // Also include active campaigns with goals even if 0 donations in period (when no date filter or active)
            foreach($campaignMap as $cid=>$meta){
                if(isset($seenCampaigns[$cid]))continue;
                if($meta['status']==='active' && $meta['goal_satang']>0 && count($campaignDetails)<15){
                    $campaignDetails[]=[
                        'id'=>$cid,
                        'name'=>$meta['name'],
                        'status'=>$meta['status'],
                        'goal_satang'=>(int)$meta['goal_satang'],
                        'amount_satang'=>0,
                        'count'=>0,
                        'share_pct'=>0.0,
                        'goal_pct'=>0.0,
                    ];
                }
            }

            // Build receiver / intake channel breakdown
            uasort($rcvAgg,fn($a,$b)=>$b['amount']<=>$a['amount'] ?: $b['count']<=>$a['count']);
            $byReceiver=[];
            foreach($rcvAgg as $rid=>$agg){
                $isUnassigned=($rid==='__unassigned__');
                $meta=$isUnassigned
                    ?['name'=>'ไม่ระบุผู้รับแจ้ง / ช่องทาง','kind'=>'unassigned']
                    :($receiverMap[$rid]??['name'=>$rid,'kind'=>'other']);
                $byReceiver[]=[
                    'id'=>$rid,
                    'name'=>$meta['name'],
                    'kind'=>$meta['kind'],
                    'amount_satang'=>$agg['amount'],
                    'count'=>$agg['count'],
                    'donor_count'=>count($agg['donors']),
                    'avg_satang'=>$agg['count']>0?(int)round($agg['amount']/$agg['count']):0,
                    'share_pct'=>$amount>0?round(($agg['amount']/$amount)*100,1):0.0,
                ];
            }

            // Build payment channel breakdown
            uasort($chanAgg,fn($a,$b)=>$b['amount']<=>$a['amount']);
            $byChannel=[];
            foreach($chanAgg as $ck=>$agg){
                $byChannel[]=[
                    'channel'=>$ck,
                    'label'=>$channelLabels[$ck]??$ck,
                    'amount_satang'=>$agg['amount'],
                    'count'=>$agg['count'],
                    'share_pct'=>$amount>0?round(($agg['amount']/$amount)*100,1):0.0,
                ];
            }

            // Build province breakdown (all active provinces sorted by amount)
            uasort($provAgg,fn($a,$b)=>$b['amount']<=>$a['amount'] ?: count($b['donors'])<=>count($a['donors']));
            $byProvince=[];
            foreach($provAgg as $pName=>$agg){
                $reg=$agg['region'];
                $byProvince[]=[
                    'province'=>$pName,
                    'region'=>$reg,
                    'region_label'=>$regionLabels[$reg]??'ไม่ระบุจังหวัด',
                    'amount_satang'=>$agg['amount'],
                    'count'=>$agg['count'],
                    'donor_count'=>count($agg['donors']),
                    'avg_satang'=>$agg['count']>0?(int)round($agg['amount']/$agg['count']):0,
                    'share_pct'=>$amount>0?round(($agg['amount']/$amount)*100,1):0.0,
                ];
            }

            // Build geographical region breakdown (include all 7 Thai regions + unknown if present)
            $byRegion=[];
            foreach($regionLabels as $rk=>$rLabel){
                if($rk==='unknown' && empty($regAgg['unknown']))continue;
                $agg=$regAgg[$rk]??['amount'=>0,'count'=>0,'donors'=>[],'provinces'=>[]];
                $byRegion[]=[
                    'region'=>$rk,
                    'label'=>$rLabel,
                    'amount_satang'=>$agg['amount'],
                    'count'=>$agg['count'],
                    'donor_count'=>count($agg['donors']),
                    'province_count'=>count($agg['provinces']),
                    'share_pct'=>$amount>0?round(($agg['amount']/$amount)*100,1):0.0,
                ];
            }
            usort($byRegion,function($a,$b){
                if($a['region']==='unknown')return 1;
                if($b['region']==='unknown')return -1;
                return $b['amount_satang']<=>$a['amount_satang'];
            });

            $lowPos=[];$lowZero=[];
            foreach($this->store->summaries('stock_lots') as $lot){
                $q=(int)($lot['quantity']??0);
                if($q>0 && $q<=5)$lowPos[]=['lot_code'=>$lot['lot_code']??'','quantity'=>$q];
                elseif($q===0 && count($lowZero)<8)$lowZero[]=['lot_code'=>$lot['lot_code']??'','quantity'=>0];
            }
            usort($lowPos,fn($a,$b)=>$a['quantity']<=>$b['quantity']);
            $low=array_merge($lowPos,$lowZero);
            return [
                'counts'=>$counts,
                'confirmed_satang'=>$amount,
                'confirmed_count'=>$confirmedCount,
                'pending_satang'=>$pendingAmount,
                'period_donations_count'=>$periodCount,
                'unique_donors_count'=>count($uniqueDonors),
                'avg_donation_satang'=>$confirmedCount>0?(int)round($amount/$confirmedCount):0,
                'date_from'=>$dateFrom,
                'date_to'=>$dateTo,
                'donation_status'=>$status,
                'by_month'=>array_slice($byMonth,-12,null,true),
                'by_month_counts'=>array_slice($byMonthCounts,-12,null,true),
                'by_campaign'=>array_slice($byCampaign,0,10,true),
                'by_campaign_counts'=>$byCampaignCounts,
                'campaign_details'=>$campaignDetails,
                'by_receiver'=>$byReceiver,
                'by_channel'=>$byChannel,
                'by_province'=>$byProvince,
                'by_region'=>$byRegion,
                'low_stock'=>array_slice($low,0,8),
            ];
        });
    }
    private function dashboard(): array {
        $dateFrom=isset($_GET['date_from'])&&preg_match('/^\d{4}-\d\d-\d\d$/',(string)$_GET['date_from'])?(string)$_GET['date_from']:'';
        $dateTo=isset($_GET['date_to'])&&preg_match('/^\d{4}-\d\d-\d\d$/',(string)$_GET['date_to'])?(string)$_GET['date_to']:'';
        $stats=$this->computeAnalytics($dateFrom,$dateTo);
        $ann=[];foreach($this->store->summaries('announcements') as $a)if(($a['status']??'')==='published')$ann[]=['title'=>$a['title'],'created_at'=>$a['created_at']];
        usort($ann,fn($a,$b)=>strcmp($b['created_at'],$a['created_at']));$stats['announcements']=array_slice($ann,0,4);
        crm_json($stats);
    }
    private static function maskDonorName(string $rawName): string {
        $clean=trim(preg_replace('/\s+/u',' ',$rawName)??'');
        if($clean==='')return 'ผู้มีจิตศรัทธา';
        if(preg_match('/^(บจก\.|หจก\.|บริษัท|มูลนิธิ|มัสยิด|โรงเรียน|ชมรม|สมาคม)/u',$clean)){
            return $clean;
        }
        $parts=explode(' ',$clean);
        if(count($parts)>=2){
            $first=$parts[0];
            $last=$parts[count($parts)-1];
            if(preg_match('/^.\p{Mn}*/u',$last,$m)){
                return $first.' '.$m[0].'.';
            }
            return $first;
        }
        return $clean;
    }
    private static function maskThaiPhone(string $rawPhone): string {
        $digits=preg_replace('/\D+/','',$rawPhone)??'';
        if(strlen($digits)>=10){
            return substr($digits,0,3).'-XXX-'.substr($digits,-4);
        }
        if(strlen($digits)>=7){
            return substr($digits,0,2).'-XXX-'.substr($digits,-3);
        }
        return '';
    }
    private function wallboard(): never {
        $this->auth->require('wallboard');
        $campaignId=trim((string)($_GET['campaign_id']??'all'));
        if($campaignId==='')$campaignId='all';
        $scope=($_GET['scope']??'all')==='today'?'today':'all';
        $todayLocal=date('Y-m-d');

        $cacheKey='wallboard-v3-'.$campaignId.'-'.$scope.'-'.$todayLocal;
        $payload=$this->store->cached($cacheKey,5,function() use ($campaignId,$scope,$todayLocal){
            $contactProvinces=[];
            foreach($this->store->summaries('contacts') as $con){
                $cidKey=(string)($con['id']??'');
                if($cidKey==='')continue;
                $prov=Schema::detectProvince((string)($con['province']??''));
                if($prov==='' && !empty($con['address'])){
                    $prov=Schema::detectProvince((string)$con['address']);
                }
                if($prov!=='')$contactProvinces[$cidKey]=$prov;
            }

            $campaigns=[];
            $campaignMap=[];
            $activeGoalsSum=0;
            foreach($this->store->summaries('campaigns') as $cam){
                $cid=(string)$cam['id'];
                $goal=(int)($cam['goal_satang']??0);
                $st=(string)($cam['status']??'active');
                $item=[
                    'id'=>$cid,
                    'name'=>(string)($cam['name']??$cid),
                    'goal_satang'=>$goal,
                    'status'=>$st,
                ];
                $campaignMap[$cid]=$item;
                $campaigns[]=$item;
                if($st==='active' && $goal>0)$activeGoalsSum+=$goal;
            }
            usort($campaigns,function($a,$b){
                $pa=$a['status']==='active'?0:($a['status']==='draft'?1:2);
                $pb=$b['status']==='active'?0:($b['status']==='draft'?1:2);
                return $pa<=>$pb ?: strcmp($a['name'],$b['name']);
            });

            $distOptions=Schema::module('donations')['fields']['distribution_period']['options']??[];

            $confirmedSatang=0;$todayConfirmedSatang=0;$confirmedCount=0;$todayConfirmedCount=0;
            $pendingSatang=0;$pendingCount=0;
            $donors=[];$provAgg=[];$confirmedList=[];

            foreach($this->store->summaries('donations') as $d){
                $cid=(string)($d['campaign_id']??'');
                if($campaignId!=='all' && $cid!==$campaignId)continue;

                $dDate=substr((string)(($d['donated_at']??'')!==''?$d['donated_at']:($d['created_at']??'')),0,10);
                $isToday=($dDate===$todayLocal);
                $st=(string)($d['status']??'');
                $val=(int)($d['amount_satang']??0);

                if($st==='confirmed' && $isToday){
                    $todayConfirmedSatang+=$val;
                    $todayConfirmedCount++;
                }

                if($scope==='today' && !$isToday)continue;

                if($st==='pending'){
                    $pendingCount++;
                    $pendingSatang+=$val;
                    continue;
                }
                if($st!=='confirmed')continue;

                $confirmedSatang+=$val;
                $confirmedCount++;
                $conId=trim((string)($d['contact_id']??''));
                $donorKey=$conId!==''?$conId:('anon_'.($d['id']??$confirmedCount));
                $donors[$donorKey]=true;

                $prov=$conId!==''?($contactProvinces[$conId]??''):'';
                if($prov!==''){
                    if(!isset($provAgg[$prov]))$provAgg[$prov]=['amount'=>0,'count'=>0,'donors'=>[]];
                    $provAgg[$prov]['amount']+=$val;
                    $provAgg[$prov]['count']++;
                    $provAgg[$prov]['donors'][$donorKey]=true;
                }

                $sortTs=(string)(($d['updated_at']??'')!==''?$d['updated_at']:($d['created_at']??''));
                if(count($confirmedList)<12 || strcmp($sortTs,$confirmedList[count($confirmedList)-1]['sort_ts'])>0){
                    $confirmedList[]=[
                        'raw'=>$d,
                        'con_id'=>$conId,
                        'cam_name'=>$campaignMap[$cid]['name']??'โครงการทั่วไป',
                        'sort_ts'=>$sortTs,
                    ];
                    usort($confirmedList,fn($x,$y)=>strcmp($y['sort_ts'],$x['sort_ts']));
                    if(count($confirmedList)>12)array_pop($confirmedList);
                }
            }

            $feedConIds=array_values(array_filter(array_column($confirmedList,'con_id')));
            $feedContacts=$this->store->summariesByIds('contacts',$feedConIds);

            $recentFeed=[];
            foreach($confirmedList as $entry){
                $d=$entry['raw'];
                $conId=(string)($entry['con_id']??'');
                $con=$conId!==''?($feedContacts[$conId]??null):null;
                $rawName=(string)($con['name']??'');
                $rawPhone=(string)($con['phone']??'');
                $prov=$conId!==''?($contactProvinces[$conId]??(string)($con['province']??'')):'';
                $distKey=(string)($d['distribution_period']??'once');
                $distLabel=($distKey!==''&&$distKey!=='once')?($distOptions[$distKey]??''):'';

                $timeText='';
                $ts=(string)($entry['sort_ts']??'');
                if($ts!==''){
                    $unix=strtotime($ts);
                    if($unix!==false)$timeText=date('H:i น.',$unix);
                }

                $recentFeed[]=[
                    'id'=>(string)($d['id']??''),
                    'donor_short'=>self::maskDonorName($rawName),
                    'phone_masked'=>self::maskThaiPhone($rawPhone),
                    'province'=>$prov,
                    'campaign_name'=>$entry['cam_name'],
                    'amount_satang'=>(int)($d['amount_satang']??0),
                    'distribution_label'=>$distLabel,
                    'donated_at'=>substr((string)($d['donated_at']??''),0,10),
                    'time_label'=>$timeText,
                ];
            }

            uasort($provAgg,fn($a,$b)=>$b['amount']<=>$a['amount'] ?: count($b['donors'])<=>count($a['donors']));
            $topProvinces=[];
            $provinceAmounts=[];
            foreach($provAgg as $pName=>$agg){
                $provinceAmounts[$pName]=$agg['amount'];
                if(count($topProvinces)<12){
                    $topProvinces[]=[
                        'province'=>$pName,
                        'amount_satang'=>$agg['amount'],
                        'count'=>$agg['count'],
                        'donor_count'=>count($agg['donors']),
                        'share_pct'=>$confirmedSatang>0?round(($agg['amount']/$confirmedSatang)*100,1):0.0,
                    ];
                }
            }

            $selectedMeta=($campaignId!=='all' && isset($campaignMap[$campaignId]))
                ?$campaignMap[$campaignId]
                :['id'=>'all','name'=>'รวมทุกโครงการระดมทุน','goal_satang'=>$activeGoalsSum,'status'=>'active'];

            $goal=(int)($selectedMeta['goal_satang']??0);
            return [
                'today_date'=>$todayLocal,
                'campaigns'=>$campaigns,
                'selected_campaign'=>$selectedMeta,
                'scope'=>$scope,
                'confirmed_satang'=>$confirmedSatang,
                'confirmed_count'=>$confirmedCount,
                'today_confirmed_satang'=>$todayConfirmedSatang,
                'today_confirmed_count'=>$todayConfirmedCount,
                'pending_satang'=>$pendingSatang,
                'pending_count'=>$pendingCount,
                'unique_donors'=>count($donors),
                'avg_satang'=>$confirmedCount>0?(int)round($confirmedSatang/$confirmedCount):0,
                'goal_satang'=>$goal,
                'goal_pct'=>$goal>0?round(($confirmedSatang/$goal)*100,1):null,
                'remaining_satang'=>$goal>0?max(0,$goal-$confirmedSatang):0,
                'recent_feed'=>$recentFeed,
                'top_provinces'=>$topProvinces,
                'province_amounts'=>$provinceAmounts,
            ];
        });

        $payload['server_time']=date('H:i:s');
        crm_json($payload);
    }
    private function exportAnalytics(): never {
        if(!$this->auth->can('reports')&&($this->auth->current()['role']??'')!=='admin'){
            crm_json(['error'=>'Export requires reports permission'],403);
        }
        $type=(string)($_GET['type']??'receivers');
        if(!in_array($type,['receivers','provinces','campaigns'],true)){
            crm_json(['error'=>'Invalid analytics export type'],422);
        }
        $dateFrom=isset($_GET['date_from'])&&preg_match('/^\d{4}-\d\d-\d\d$/',(string)$_GET['date_from'])?(string)$_GET['date_from']:'';
        $dateTo=isset($_GET['date_to'])&&preg_match('/^\d{4}-\d\d-\d\d$/',(string)$_GET['date_to'])?(string)$_GET['date_to']:'';
        $stats=$this->computeAnalytics($dateFrom,$dateTo);
        $filename='analytics_'.$type.($dateFrom?"_{$dateFrom}":'').($dateTo?"_to_{$dateTo}":'').'_'.gmdate('Ymd_His').'.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        header('Cache-Control: no-store');
        $out=fopen('php://output','w');
        fwrite($out,"\xEF\xBB\xBF");
        $safeCell=static function(mixed $v): string {
            $s=(string)$v;
            return preg_match('/^[\s]*[=+@\-]/u',$s)?"'".$s:$s;
        };
        if($type==='receivers'){
            fputcsv($out,['อันดับ','ผู้รับแจ้งยอด / ช่องทาง','ประเภทช่องทาง','ยอดบริจาคยืนยัน (บาท)','จำนวนรายการ (บิล)','จำนวนผู้บริจาค (คน)','เฉลี่ยต่อรายการ (บาท)','สัดส่วน (%)']);
            $kindLabels=['callcenter'=>'Call Center','person'=>'บุคคล','other'=>'อื่น ๆ','unassigned'=>'ไม่ระบุ'];
            foreach($stats['by_receiver'] as $idx=>$r){
                fputcsv($out,[
                    $idx+1,
                    $safeCell($r['name']),
                    $kindLabels[$r['kind']]??$r['kind'],
                    number_format($r['amount_satang']/100,2,'.',''),
                    $r['count'],
                    $r['donor_count'],
                    number_format($r['avg_satang']/100,2,'.',''),
                    number_format($r['share_pct'],1,'.',''),
                ]);
            }
        } elseif($type==='provinces'){
            fputcsv($out,['อันดับ','จังหวัด','ภูมิภาค','ยอดบริจาคยืนยัน (บาท)','จำนวนผู้บริจาค (คน)','จำนวนรายการ (บิล)','เฉลี่ยต่อรายการ (บาท)','สัดส่วน (%)']);
            foreach($stats['by_province'] as $idx=>$p){
                fputcsv($out,[
                    $idx+1,
                    $safeCell($p['province']),
                    $safeCell($p['region_label']),
                    number_format($p['amount_satang']/100,2,'.',''),
                    $p['donor_count'],
                    $p['count'],
                    number_format($p['avg_satang']/100,2,'.',''),
                    number_format($p['share_pct'],1,'.',''),
                ]);
            }
        } else {
            fputcsv($out,['อันดับ','ชื่อโครงการ','สถานะ','ยอดระดมทุนยืนยัน (บาท)','เป้าหมายโครงการ (บาท)','ความสำเร็จตามเป้าหมาย (%)','จำนวนรายการ (บิล)','สัดส่วนยอดรวม (%)']);
            $stLabels=['active'=>'ดำเนินการ','closed'=>'ปิดโครงการ','draft'=>'ร่าง'];
            foreach($stats['campaign_details'] as $idx=>$c){
                fputcsv($out,[
                    $idx+1,
                    $safeCell($c['name']),
                    $stLabels[$c['status']]??$c['status'],
                    number_format($c['amount_satang']/100,2,'.',''),
                    number_format($c['goal_satang']/100,2,'.',''),
                    $c['goal_pct']!==null?number_format($c['goal_pct'],1,'.',''):'ไม่จำกัดเป้าหมาย',
                    $c['count'],
                    number_format($c['share_pct'],1,'.',''),
                ]);
            }
        }
        fclose($out);
        exit;
    }
    private function export(): never {
        $module=(string)($_GET['module']??'');$schema=Schema::module($module);
        if(!$schema)crm_json(['error'=>'Unknown module'],404);
        $this->auth->require($module);
        if(!$this->auth->can('reports')&&($this->auth->current()['role']??'')!=='admin')crm_json(['error'=>'Export requires reports permission'],403);
        $dateFrom=isset($_GET['date_from'])&&preg_match('/^\d{4}-\d\d-\d\d$/',(string)$_GET['date_from'])?(string)$_GET['date_from']:'';
        $dateTo=isset($_GET['date_to'])&&preg_match('/^\d{4}-\d\d-\d\d$/',(string)$_GET['date_to'])?(string)$_GET['date_to']:'';
        $statusFilter=trim((string)($_GET['status']??''));
        $campaignFilter=trim((string)($_GET['campaign_id']??''));
        $qFilter=mb_strtolower(trim((string)($_GET['q']??'')),'UTF-8');
        $filename=$module.($campaignFilter?"_{$campaignFilter}":'').($dateFrom?"_{$dateFrom}":'').($dateTo?"_to_{$dateTo}":'').'_'.gmdate('Ymd_His').'.csv';
        header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="'.$filename.'"');header('Cache-Control: no-store');
        $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
        $keys=array_merge(['id'],array_keys($schema['fields']),['created_at','updated_at','legacy_id']);$keys=array_values(array_unique($keys));
        fputcsv($out,$keys);
        foreach($this->store->summaries($module) as $r){
            if($statusFilter!=='' && (string)($r['status']??'')!==$statusFilter)continue;
            if($campaignFilter!==''){
                if($module==='stock_lots'){
                    $cids=isset($r['campaign_ids'])&&is_array($r['campaign_ids'])?$r['campaign_ids']:[];
                    $lids=isset($r['linked_campaign_ids'])&&is_array($r['linked_campaign_ids'])?$r['linked_campaign_ids']:[];
                    if((string)($r['campaign_id']??'')!==$campaignFilter && !in_array($campaignFilter,$cids,true) && !in_array($campaignFilter,$lids,true))continue;
                } elseif((string)($r['campaign_id']??'')!==$campaignFilter){
                    continue;
                }
            }
            if($dateFrom!==''||$dateTo!==''){
                $rawDate=match($module){
                    'donations'=>($r['donated_at']??'')!==''?$r['donated_at']:($r['created_at']??''),
                    'shipments'=>($r['sent_at']??'')!==''?$r['sent_at']:($r['created_at']??''),
                    'tasks'=>($r['due_date']??'')!==''?$r['due_date']:($r['created_at']??''),
                    default=>($r['created_at']??''),
                };
                $recDate=substr((string)$rawDate,0,10);
                if($dateFrom!=='' && ($recDate===''||$recDate<$dateFrom))continue;
                if($dateTo!=='' && ($recDate===''||$recDate>$dateTo))continue;
            }
            if($qFilter!==''){
                $hay=mb_strtolower(implode(' ',array_map(fn($x)=>is_scalar($x)?(string)$x:'',$r)),'UTF-8');
                if(!str_contains($hay,$qFilter))continue;
            }
            $full=$this->store->read($module,$r['id'])?:$r;
            $row=[];foreach($keys as $key){
                $value=$full[$key]??'';
                if(($schema['fields'][$key]['type']??'')==='money' && is_numeric($value)){
                    $value=number_format(((int)$value)/100,2,'.','');
                }
                $value=(string)$value;
                if(preg_match('/^[\s]*[=+@\-]/u',$value))$value="'".$value;
                $row[]=$value;
            }
            fputcsv($out,$row);
        }
        fclose($out);exit;
    }
    private function contactProfile(): never {
        $this->auth->require('contacts','read');
        $id=(string)($_GET['id']??'');
        $contact=$this->store->read('contacts',$id);
        if(!$contact||!empty($contact['deleted_at']))crm_json(['error'=>'ไม่พบข้อมูลสมาชิก/ผู้บริจาค'],404);
        $campaigns=[];foreach($this->store->summaries('campaigns') as $c)$campaigns[$c['id']]=$c['name']??$c['id'];
        $receivers=[];foreach($this->store->summaries('receivers') as $r)$receivers[$r['id']]=$r['name']??$r['id'];
        $hadeeya=[];foreach($this->store->summaries('hadeeya') as $h)$hadeeya[$h['id']]=$h['name']??$h['id'];
        $lots=[];foreach($this->store->summaries('stock_lots') as $l)$lots[$l['id']]=$l['lot_code']??$l['id'];
        $couriers=[];foreach($this->store->summaries('delivery_companies') as $dc)$couriers[$dc['id']]=$dc['name']??$dc['id'];
        $users=[];foreach($this->store->summaries('users') as $u)$users[$u['id']]=$u['name']??$u['username']??$u['id'];

        $donations=[];$donationIds=[];
        $confirmedSatang=0;$pendingSatang=0;$confirmedCount=0;$lastDonatedAt='';
        foreach($this->store->summariesByField('donations','contact_id',$id) as $d){
            $donationIds[$d['id']]=$d;
            $amt=(int)($d['amount_satang']??0);
            $st=(string)($d['status']??'pending');
            if($st==='confirmed'){
                $confirmedSatang+=$amt;$confirmedCount++;
                $dt=(string)($d['donated_at']??'');
                if($dt!==''&&($lastDonatedAt===''||$dt>$lastDonatedAt))$lastDonatedAt=$dt;
            } elseif($st==='pending'){
                $pendingSatang+=$amt;
            }
            $d['campaign_name']=$campaigns[$d['campaign_id']??'']??($d['campaign_id']??'—');
            $d['receiver_name']=$receivers[$d['receiver_id']??'']??($d['receiver_id']??'—');
            $donations[]=$d;
        }
        usort($donations,fn($a,$b)=>strcmp(($b['donated_at']??$b['created_at']??''),($a['donated_at']??$a['created_at']??'')));

        $shipments=[];$deliveredCount=0;
        if($donationIds){
            foreach($this->store->summaries('shipments') as $s){
                $did=(string)($s['donation_id']??'');
                if(!isset($donationIds[$did]))continue;
                if(($s['status']??'')==='delivered')$deliveredCount++;
                $s['hadeeya_name']=$hadeeya[$s['hadeeya_id']??'']??($s['hadeeya_id']??'—');
                $s['lot_code']=$lots[$s['lot_id']??'']??($s['lot_id']??'—');
                $s['courier_name']=$couriers[$s['delivery_company_id']??'']??($s['delivery_company_id']??'—');
                $s['donation_barcode']=$donationIds[$did]['barcode']?:substr($did,0,10);
                $shipments[]=$s;
            }
        }
        usort($shipments,fn($a,$b)=>strcmp(($b['sent_at']??$b['created_at']??''),($a['sent_at']??$a['created_at']??'')));

        $tasks=[];$openTasksCount=0;
        foreach($this->store->summaries('tasks') as $t){
            if(($t['contact_id']??'')!==$id)continue;
            if(!in_array($t['status']??'',['done','unreachable'],true))$openTasksCount++;
            $t['assigned_name']=$users[$t['assigned_to']??'']??($t['assigned_to']??'ยังไม่ระบุ');
            $tasks[]=$t;
        }
        usort($tasks,fn($a,$b)=>strcmp(($b['due_date']??$b['created_at']??''),($a['due_date']??$a['created_at']??'')));

        $feedback=[];
        foreach($this->store->summaries('feedback') as $f){
            if(($f['contact_id']??'')!==$id)continue;
            $feedback[]=$f;
        }

        crm_json([
            'record'=>$contact,
            'stats'=>[
                'confirmed_satang'=>$confirmedSatang,
                'pending_satang'=>$pendingSatang,
                'total_donations'=>count($donations),
                'confirmed_donations'=>$confirmedCount,
                'total_shipments'=>count($shipments),
                'delivered_shipments'=>$deliveredCount,
                'total_tasks'=>count($tasks),
                'open_tasks'=>$openTasksCount,
                'total_feedback'=>count($feedback),
                'last_donated_at'=>$lastDonatedAt,
            ],
            'donations'=>array_slice($donations,0,100),
            'shipments'=>array_slice($shipments,0,100),
            'tasks'=>array_slice($tasks,0,100),
            'feedback'=>array_slice($feedback,0,50),
        ]);
    }
    private function phoneLookup(): never {
        $this->auth->require('contacts','read');
        $rawPhone=trim((string)($_GET['phone']??''));
        $digits=preg_replace('/\D+/','',$rawPhone)??'';
        if(strlen($digits)<8){
            crm_json(['found'=>false,'phone_formatted'=>Schema::formatPhone($rawPhone)]);
        }
        $found=null;
        $tail=substr($digits,-8);
        $cand=$this->store->listing('contacts',$tail,[],1,30);
        foreach($cand['items'] as $c){
            $cDigits=preg_replace('/\D+/','',(string)($c['phone']??''))??'';
            if($cDigits!==''&&($cDigits===$digits||str_ends_with($cDigits,$digits)||str_ends_with($digits,$cDigits))){
                $found=$this->store->read('contacts',$c['id']);
                break;
            }
        }
        if(!$found){
            foreach($this->store->summaries('contacts') as $c){
                $cDigits=preg_replace('/\D+/','',(string)($c['phone']??''))??'';
                if($cDigits!==''&&($cDigits===$digits||str_ends_with($cDigits,$digits)||str_ends_with($digits,$cDigits))){
                    $found=$this->store->read('contacts',$c['id']);
                    break;
                }
            }
        }
        if(!$found||!empty($found['deleted_at'])){
            crm_json(['found'=>false,'phone_formatted'=>Schema::formatPhone($rawPhone)]);
        }
        $donations=[];$totalSatang=0;
        $campaigns=[];foreach($this->store->summaries('campaigns') as $cam)$campaigns[$cam['id']]=$cam['name']??$cam['id'];
        foreach($this->store->summariesByField('donations','contact_id',(string)$found['id']) as $d){
            $d['campaign_name']=$campaigns[$d['campaign_id']??'']??'—';
            if(($d['status']??'')==='confirmed')$totalSatang+=(int)($d['amount_satang']??0);
            $donations[]=$d;
        }
        usort($donations,fn($a,$b)=>strcmp((string)($b['donated_at']??$b['created_at']??''),(string)($a['donated_at']??$a['created_at']??'')));

        $shipments=[];$hadeeyas=[];
        foreach($this->store->summaries('hadeeya') as $h)$hadeeyas[$h['id']]=$h['name']??$h['id'];
        $donationIds=array_column($donations,'id');
        if($donationIds){
            $dMap=array_flip($donationIds);
            foreach($this->store->summaries('shipments') as $s){
                if(isset($dMap[$s['donation_id']??''])){
                    $s['hadeeya_name']=$hadeeyas[$s['hadeeya_id']??'']??'—';
                    $shipments[]=$s;
                }
            }
        }
        usort($shipments,fn($a,$b)=>strcmp((string)($b['created_at']??''),(string)($a['created_at']??'')));

        crm_json([
            'found'=>true,
            'contact'=>$found,
            'phone_formatted'=>Schema::formatPhone((string)($found['phone']??$rawPhone)),
            'lifetime_satang'=>$totalSatang,
            'donations_count'=>count($donations),
            'recent_donations'=>array_slice($donations,0,3),
            'recent_shipments'=>array_slice($shipments,0,3),
        ]);
    }
    private function shippingLabels(): never {
        $this->auth->require('shipments', 'read');
        $id = trim((string)($_GET['id'] ?? ''));
        $idsParam = trim((string)($_GET['ids'] ?? ''));
        $preparingOnly = !empty($_GET['preparing']);

        $targetIds = [];
        if ($id !== '') {
            $targetIds[] = $id;
        } elseif ($idsParam !== '') {
            $targetIds = array_filter(array_map('trim', explode(',', $idsParam)));
        } elseif ($preparingOnly) {
            foreach ($this->store->summaries('shipments') as $s) {
                if (($s['status'] ?? '') === 'preparing') {
                    $targetIds[] = $s['id'];
                }
            }
        }

        if (empty($targetIds)) {
            crm_json(['error' => 'กรุณาระบุรายการจัดส่งที่ต้องการพิมพ์ใบปะหน้า'], 400);
        }

        $targetIds = array_slice(array_unique($targetIds), 0, 100);

        $hadeeyaMap = [];
        foreach ($this->store->summaries('hadeeya') as $h) {
            $hadeeyaMap[$h['id']] = $h;
        }
        $lotMap = [];
        foreach ($this->store->summaries('stock_lots') as $l) {
            $lotMap[$l['id']] = $l;
        }
        $courierMap = [];
        foreach ($this->store->summaries('delivery_companies') as $c) {
            $courierMap[$c['id']] = $c;
        }

        $config = require ROOT . '/config/app.php';
        $sender = $config['sender'] ?? [
            'name' => 'สถานีโทรทัศน์ไวท์แชนแนล (White Channel)',
            'organization' => 'มูลนิธิศรัทธาชนเพื่อการศึกษาและเด็กกำพร้า',
            'phone' => '02-103-6000',
            'address' => '58 ซอยรามคำแหง 60 แยก 7 แขวงหัวหมาก เขตบางกะปิ กรุงเทพฯ 10240',
        ];

        $labels = [];
        foreach ($targetIds as $shipId) {
            $shipment = $this->store->read('shipments', $shipId);
            if (!$shipment || !empty($shipment['deleted_at'])) {
                continue;
            }

            $donation = null;
            $contact = null;
            if (!empty($shipment['donation_id'])) {
                $donation = $this->store->read('donations', (string)$shipment['donation_id']);
                if ($donation && !empty($donation['contact_id'])) {
                    $contact = $this->store->read('contacts', (string)$donation['contact_id']);
                }
            }

            $hadeeya = $hadeeyaMap[$shipment['hadeeya_id'] ?? ''] ?? null;
            $lot = $lotMap[$shipment['lot_id'] ?? ''] ?? null;
            $courier = $courierMap[$shipment['delivery_company_id'] ?? ''] ?? null;

            // Build multi-item display if donation or shipment has multiple hadeeya_items
            $shipHadItems = [];
            if (!empty($shipment['hadeeya_items']) && is_array($shipment['hadeeya_items'])) {
                $shipHadItems = $shipment['hadeeya_items'];
            } elseif ($donation && !empty($donation['hadeeya_items']) && is_array($donation['hadeeya_items']) && count($donation['hadeeya_items']) > 1) {
                $shipHadItems = $donation['hadeeya_items'];
            }
            $itemDisplayName = $hadeeya['name'] ?? 'ของที่ระลึก ฮาดียะห์ White Channel';
            $itemDisplaySku = $hadeeya['sku'] ?? '';
            $itemDisplayQty = (int)($shipment['quantity'] ?? 1);
            if (count($shipHadItems) > 1) {
                $parts = [];
                $skus = [];
                $totQ = 0;
                foreach ($shipHadItems as $shi) {
                    $shObj = $hadeeyaMap[$shi['hadeeya_id'] ?? ''] ?? null;
                    $q = max(1, (int)($shi['qty'] ?? 1));
                    $totQ += $q;
                    $nm = $shObj['name'] ?? ($shi['hadeeya_id'] ?? 'ฮาดียะห์');
                    $parts[] = "{$nm} (×{$q})";
                    if (!empty($shObj['sku'])) $skus[] = $shObj['sku'];
                }
                $itemDisplayName = implode(' · ', $parts);
                $itemDisplaySku = implode(', ', array_unique($skus));
                $itemDisplayQty = $totQ;
            }

            $recipientName = $contact['name'] ?? 'ผู้รับ (ไม่ระบุนาม)';
            $recipientPhone = $contact['phone'] ?? '';
            $recipientAddress = $contact['address'] ?? '';
            $recipientProvince = $contact['province'] ?? '';

            $trackingNo = trim((string)($shipment['tracking_no'] ?? ''));
            $barcodeText = $trackingNo !== '' ? $trackingNo : (!empty($donation['barcode']) ? $donation['barcode'] : strtoupper(substr($shipId, 0, 14)));
            $barcodeSvg = Barcode::code128Svg($barcodeText, 44, 1.5, true);

            $donationBarcode = !empty($donation['barcode']) ? $donation['barcode'] : (!empty($shipment['donation_id']) ? substr((string)$shipment['donation_id'], 0, 12) : '');

            $trackingUrl = '';
            if (!empty($courier['tracking_url']) && $trackingNo !== '') {
                $trackingUrl = str_replace('{tracking}', rawurlencode($trackingNo), (string)$courier['tracking_url']);
            } elseif ($trackingNo !== '') {
                $trackingUrl = 'https://www.google.com/search?q=' . rawurlencode($trackingNo);
            }

            $labels[] = [
                'shipment_id' => $shipId,
                'status' => $shipment['status'] ?? 'preparing',
                'tracking_no' => $trackingNo,
                'tracking_url' => $trackingUrl,
                'courier_tracking_url' => $trackingUrl,
                'barcode_text' => $barcodeText,
                'barcode_svg' => $barcodeSvg,
                'donation_barcode' => $donationBarcode,
                'courier_name' => $courier['name'] ?? 'ขนส่งทั่วไป / พัสดุด่วน',
                'recipient' => [
                    'name' => $recipientName,
                    'phone' => $recipientPhone,
                    'address' => $recipientAddress,
                    'province' => $recipientProvince,
                ],
                'item' => [
                    'name' => $itemDisplayName,
                    'sku' => $itemDisplaySku,
                    'unit' => $hadeeya['unit'] ?? 'ชิ้น',
                    'quantity' => $itemDisplayQty,
                    'lot_code' => $lot['lot_code'] ?? ($shipment['lot_id'] ?? '—'),
                    'location' => $lot['location'] ?? '',
                ],
                'note' => trim((string)($shipment['note'] ?? '')),
                'created_at' => $shipment['created_at'] ?? '',
            ];
        }

        crm_json([
            'sender' => $sender,
            'count' => count($labels),
            'labels' => $labels,
        ]);
    }

    private function importTracking(string $method): never {
        if ($method !== 'POST') {
            crm_json(['error' => 'Method not allowed'], 405);
        }
        $this->auth->require('shipments', 'write');
        $body = crm_input();
        $items = $body['items'] ?? [];
        if (!is_array($items) || empty($items)) {
            crm_json(['error' => 'กรุณาระบุข้อมูลรายการเลขพัสดุอย่างน้อย 1 รายการ'], 422);
        }
        $courierId = trim((string)($body['courier_id'] ?? ''));
        $sentAt = trim((string)($body['sent_at'] ?? ''));
        if ($sentAt === '' || !preg_match('/^\d{4}-\d\d-\d\d$/', $sentAt)) {
            $sentAt = date('Y-m-d');
        }

        $shipments = [];
        $shipDonIds = [];
        foreach ($this->store->summaries('shipments') as $s) {
            $shipments[$s['id']] = $s;
            if (!empty($s['donation_id'])) {
                $shipDonIds[] = (string)$s['donation_id'];
            }
        }

        $donations = $this->store->summariesByIds('donations', $shipDonIds);
        $donContactIds = [];
        foreach ($donations as $d) {
            if (!empty($d['contact_id'])) {
                $donContactIds[] = (string)$d['contact_id'];
            }
        }

        $contacts = $this->store->summariesByIds('contacts', $donContactIds);

        $now = crm_now();
        $updated = [];
        $failed = [];
        $changes = [];

        foreach ($items as $row) {
            $trackingNo = trim((string)($row['tracking_no'] ?? ''));
            $matchKey = trim((string)($row['match'] ?? ''));
            if ($trackingNo === '' || $matchKey === '') {
                continue;
            }

            $matchedShipId = null;
            $cleanMatch = preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($matchKey, 'UTF-8'));
            $digitsMatch = preg_replace('/\D/', '', $matchKey);

            foreach ($shipments as $sId => $s) {
                // 1. Match by shipment ID directly
                if (strcasecmp($sId, $matchKey) === 0 || str_contains($matchKey, $sId)) {
                    $matchedShipId = $sId;
                    break;
                }
                $dId = (string)($s['donation_id'] ?? '');
                $don = $donations[$dId] ?? null;
                $donBarcode = (string)($don['barcode'] ?? '');
                // 2. Match by donation ID or donation barcode
                if ($dId !== '' && (
                    strcasecmp($dId, $matchKey) === 0 ||
                    str_contains($matchKey, $dId) ||
                    ($donBarcode !== '' && (strcasecmp($donBarcode, $matchKey) === 0 || str_contains($matchKey, $donBarcode)))
                )) {
                    $matchedShipId = $sId;
                    break;
                }
                // 3. Match by recipient phone or recipient name
                if ($don && !empty($don['contact_id'])) {
                    $c = $contacts[(string)$don['contact_id']] ?? null;
                    if ($c) {
                        $cPhone = preg_replace('/\D/', '', (string)($c['phone'] ?? ''));
                        if ($digitsMatch !== '' && strlen($digitsMatch) >= 8 && $cPhone !== '' && (str_ends_with($cPhone, substr($digitsMatch, -8)) || str_contains($digitsMatch, substr($cPhone, -8)))) {
                            $matchedShipId = $sId;
                            break;
                        }
                        $cName = preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower((string)($c['name'] ?? ''), 'UTF-8'));
                        if ($cleanMatch !== '' && mb_strlen($cleanMatch, 'UTF-8') >= 3 && (str_contains($cName, $cleanMatch) || str_contains($cleanMatch, $cName))) {
                            $matchedShipId = $sId;
                            break;
                        }
                    }
                }
            }

            if (!$matchedShipId) {
                $failed[] = ['tracking_no' => $trackingNo, 'match' => $matchKey, 'reason' => 'ไม่พบข้อมูลที่ตรงกันในระบบ'];
                continue;
            }

            $current = $this->store->read('shipments', $matchedShipId);
            if (!$current || !empty($current['deleted_at'])) {
                $failed[] = ['tracking_no' => $trackingNo, 'match' => $matchKey, 'reason' => 'ข้อมูลพัสดุถูกลบไปแล้ว'];
                continue;
            }

            $current['tracking_no'] = $trackingNo;
            $current['status'] = 'shipped';
            $current['sent_at'] = $sentAt;
            if ($courierId !== '') {
                $current['delivery_company_id'] = $courierId;
            }
            $current['updated_at'] = $now;
            $current['version'] = (int)($current['version'] ?? 1) + 1;

            $changes[] = [
                'collection' => 'shipments',
                'id' => $matchedShipId,
                'record' => $current,
                'summary' => Schema::summary('shipments', $current),
                'expected_version' => $current['version'] - 1,
            ];
            $changes[] = $this->auditChange('shipments', $matchedShipId, 'updated');

            $recipName = 'ผู้รับ';
            if (!empty($current['donation_id'])) {
                $don = $donations[(string)$current['donation_id']] ?? null;
                if ($don && !empty($don['contact_id'])) {
                    $c = $contacts[(string)$don['contact_id']] ?? null;
                    if ($c && !empty($c['name'])) $recipName = $c['name'];
                }
            }

            $updated[] = [
                'shipment_id' => $matchedShipId,
                'recipient_name' => $recipName,
                'tracking_no' => $trackingNo,
                'match' => $matchKey,
            ];

            unset($shipments[$matchedShipId]);
        }

        if (!empty($changes)) {
            $this->store->transact($changes);
        }

        crm_json([
            'ok' => true,
            'updated_count' => count($updated),
            'failed_count' => count($failed),
            'updated' => $updated,
            'failed' => $failed,
        ]);
    }
    private function dbInfo(): never {
        $me=$this->auth->current();
        if(($me['role']??'')!=='admin')crm_json(['error'=>'Admin only'],403);
        $dbBytes=$this->store->diskUsage();
        $uploadsBytes=0;$uploadsCount=0;
        $uploadsDir=CRM_STORAGE.'/uploads';
        if(is_dir($uploadsDir)){
            foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($uploadsDir,\FilesystemIterator::SKIP_DOTS)) as $f){
                if($f->isFile()){$uploadsBytes+=$f->getSize();$uploadsCount++;}
            }
        }
        $totalRecords=0;
        foreach(array_keys(Schema::all()) as $m)$totalRecords+=$this->store->count($m);
        $sqliteVer=$this->store->pdo()->query('SELECT sqlite_version()')->fetchColumn();
        $lastBackup=$this->store->read('settings','backup_meta')?:[];
        crm_json([
            'sqlite_version'=>(string)$sqliteVer,
            'sodium_loaded'=>Backup::isEncryptionSupported(),
            'db_bytes'=>$dbBytes,
            'uploads_bytes'=>$uploadsBytes,
            'uploads_count'=>$uploadsCount,
            'total_records'=>$totalRecords,
            'last_backup_at'=>$lastBackup['last_backup_at']??null,
            'last_backup_by'=>$lastBackup['last_backup_by']??null,
            'last_backup_format'=>$lastBackup['last_backup_format']??null,
            'last_wcb_backup_at'=>$lastBackup['last_wcb_backup_at']??null,
            'last_wcb_backup_by'=>$lastBackup['last_wcb_backup_by']??null,
            'last_wcb_bytes'=>$lastBackup['last_wcb_bytes']??null,
        ]);
    }
    private function backupDownload(): never {
        $me=$this->auth->current();
        if(($me['role']??'')!=='admin')crm_json(['error'=>'เฉพาะผู้ดูแลระบบ (Admin) เท่านั้นที่สำรองฐานข้อมูลได้'],403);
        $token=(string)($_GET['_csrf']??'');
        if(!hash_equals(crm_csrf(),$token))crm_json(['error'=>'Invalid CSRF token for backup download'],419);
        $format=(string)($_GET['format']??'sqlite');
        $fmtKey=$format==='archive'?'tar':'sqlite';
        $now=crm_now();
        $prevMeta=$this->store->read('settings','backup_meta')?:[];
        $meta=array_merge($prevMeta,[
            'id'=>'backup_meta',
            'version'=>(int)($prevMeta['version']??0)+1,
            'created_at'=>$prevMeta['created_at']??$now,
            'updated_at'=>$now,
            'deleted_at'=>null,
            'last_backup_at'=>$now,
            'last_backup_by'=>$me['name']??$me['username']??'Admin',
            'last_backup_format'=>$fmtKey,
        ]);
        $this->store->transact([
            ['collection'=>'settings','id'=>'backup_meta','record'=>$meta,'summary'=>$meta],
            $this->auditChange('settings','backup_meta','web_backup_'.$format)
        ]);
        $tmpSnap=sys_get_temp_dir().'/wc-crm-snap-'.bin2hex(random_bytes(8)).'.sqlite';
        try {
            $pdo=$this->store->pdo();
            $pdo->exec('PRAGMA wal_checkpoint(FULL)');
            try {
                $escaped=str_replace("'","''",$tmpSnap);
                $pdo->exec("VACUUM INTO '{$escaped}'");
            } catch (Throwable) {
                copy(CRM_STORAGE.'/crm.sqlite',$tmpSnap);
            }
            if(!is_file($tmpSnap))throw new RuntimeException('ไม่สามารถสร้างไฟล์สแนปช็อตฐานข้อมูลได้');
            $stamp=date('Ymd-His');
            if($format==='archive'){
                $tarPath=sys_get_temp_dir().'/wc-crm-full-'.bin2hex(random_bytes(8)).'.tar';
                try {
                    $phar=new \PharData($tarPath);
                    $phar->addFile($tmpSnap,'storage/crm.sqlite');
                    $upDir=CRM_STORAGE.'/uploads';
                    if(is_dir($upDir)){
                        foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($upDir,\FilesystemIterator::SKIP_DOTS)) as $f){
                            if($f->isFile()){
                                $rel='storage/uploads/'.str_replace('\\','/',substr($f->getPathname(),strlen($upDir)+1));
                                $phar->addFile($f->getPathname(),$rel);
                            }
                        }
                    }
                    unset($phar);
                    header('Content-Type: application/x-tar');
                    header('Content-Disposition: attachment; filename="whitechannel-crm-full-backup-'.$stamp.'.tar"');
                    header('Content-Length: '.filesize($tarPath));
                    header('Cache-Control: private, no-store');
                    readfile($tarPath);
                } finally {
                    @unlink($tarPath);
                }
            } else {
                header('Content-Type: application/vnd.sqlite3');
                header('Content-Disposition: attachment; filename="whitechannel-crm-db-'.$stamp.'.sqlite"');
                header('Content-Length: '.filesize($tmpSnap));
                header('Cache-Control: private, no-store');
                readfile($tmpSnap);
            }
        } finally {
            @unlink($tmpSnap);
        }
        exit;
    }
    private function backupEncrypted(string $method): never {
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        $me=$this->auth->current();
        if(($me['role']??'')!=='admin')crm_json(['error'=>'เฉพาะผู้ดูแลระบบ (Admin) เท่านั้นที่สร้างไฟล์สำรองเข้ารหัส (.wcb) ได้'],403);
        if(!Backup::isEncryptionSupported()){
            crm_json(['error'=>'เซิร์ฟเวอร์ยังไม่เปิดใช้งานส่วนขยาย PHP sodium สำหรับเข้ารหัสไฟล์สำรอง (.wcb)'],500);
        }
        $body=crm_input();
        $password=(string)($body['password']??'');
        if(mb_strlen($password,'UTF-8')<12 || strlen($password)<12){
            throw new InvalidArgumentException('กรุณาตั้งรหัสผ่านสำหรับเข้ารหัสไฟล์สำรองอย่างน้อย 12 ตัวอักษร');
        }
        $now=crm_now();
        $actorName=$me['name']??$me['username']??'Admin';
        $prevMeta=$this->store->read('settings','backup_meta')?:[];
        $meta=array_merge($prevMeta,[
            'id'=>'backup_meta',
            'version'=>(int)($prevMeta['version']??0)+1,
            'created_at'=>$prevMeta['created_at']??$now,
            'updated_at'=>$now,
            'deleted_at'=>null,
            'last_backup_at'=>$now,
            'last_backup_by'=>$actorName,
            'last_backup_format'=>'wcb',
            'last_wcb_backup_at'=>$now,
            'last_wcb_backup_by'=>$actorName,
        ]);
        $this->store->transact([
            ['collection'=>'settings','id'=>'backup_meta','record'=>$meta,'summary'=>$meta],
            $this->auditChange('settings','backup_meta','web_backup_wcb')
        ]);

        $tmpWcb=sys_get_temp_dir().'/wc-crm-enc-'.bin2hex(random_bytes(8)).'.wcb';
        try {
            $bytes=Backup::createEncrypted($password,$tmpWcb,$this->store->pdo());
            if(function_exists('sodium_memzero')){
                sodium_memzero($password);
            }
            $meta['version']=(int)$meta['version']+1;
            $meta['last_wcb_bytes']=$bytes;
            $this->store->transact([
                ['collection'=>'settings','id'=>'backup_meta','record'=>$meta,'summary'=>$meta],
            ]);

            $stamp=date('Ymd-His');
            $filename='whitechannel-crm-backup-'.$stamp.'.wcb';
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="'.$filename.'"');
            header('X-Backup-Filename: '.$filename);
            header('Content-Length: '.$bytes);
            header('Cache-Control: private, no-store');
            readfile($tmpWcb);
        } finally {
            @unlink($tmpWcb);
        }
        exit;
    }
    private function dbOptimize(string $method): never {
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        $me=$this->auth->current();
        if(($me['role']??'')!=='admin')crm_json(['error'=>'Admin only'],403);
        $pdo=$this->store->pdo();
        $stmt=$pdo->query('SELECT collection, id, record_json FROM records');
        $changes=[];$count=0;
        while($row=$stmt->fetch()){
            $mod=(string)$row['collection'];
            $rec=json_decode((string)$row['record_json'],true);
            if(!is_array($rec)||empty($rec['id']))continue;
            $schema=Schema::module($mod);
            $sum=$mod==='users'?Auth::userSummary($rec):($schema?Schema::summary($mod,$rec):$rec);
            $changes[]=['collection'=>$mod,'id'=>$rec['id'],'record'=>$rec,'summary'=>$sum];
            $count++;
        }
        if($changes)$this->store->transact($changes);
        $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        $pdo->exec('VACUUM');
        crm_json(['ok'=>true,'rebuilt_records'=>$count,'db_bytes'=>$this->store->diskUsage()]);
    }
    private function globalSearch(): never {
        $q=trim((string)($_GET['q']??''));
        if(mb_strlen($q)<1)crm_json(['items'=>[]]);
        $results=[];
        foreach(Schema::all() as $module=>$schema){
            if(!$this->auth->can($module,'read'))continue;
            $r=$this->store->listing($module,$q,[],1,5);
            foreach($r['items'] as $x){
                $title=$x['name']??$x['title']??$x['topic']??$x['lot_code']??$x['barcode']??$x['tracking_no']??$x['id'];
                $sub=$x['phone']??$x['sku']??$x['province']??$x['donated_at']??$x['due_date']??$x['status']??'';
                if(isset($x['amount_satang']))$sub=number_format(((int)$x['amount_satang'])/100,2).' บาท'.($sub?" · $sub":'');
                $results[]=[
                    'module'=>$module,
                    'module_label'=>$schema['label'],
                    'id'=>$x['id'],
                    'title'=>(string)$title,
                    'subtitle'=>(string)$sub,
                ];
                if(count($results)>=15)break 2;
            }
        }
        crm_json(['items'=>$results]);
    }
    private function aiModels(): array {
        return [
            'gemini-3.5-flash-lite'=>['label'=>'gemini-3.5-flash-lite · ตัวหลัก (ฟรี 500 ครั้ง/วัน · เร็ว ฉลาดพอดี)','rpm'=>15,'tpm'=>250000,'rpd'=>500],
            'gemini-3.1-flash-lite'=>['label'=>'gemini-3.1-flash-lite · สำรอง 1 (ฟรีอีก 500 ครั้ง/วัน · รวมเป็น 1,000)','rpm'=>15,'tpm'=>250000,'rpd'=>500],
            'gemini-3.6-flash'=>['label'=>'gemini-3.6-flash · สำรอง 2 (ตัวท็อป กรณี Lite ใช้งานไม่ได้)','rpm'=>5,'tpm'=>250000,'rpd'=>20],
            'gemini-2.5-flash'=>['label'=>'gemini-2.5-flash · สำรอง 3 (วดเร็ว แม่นยำ)','rpm'=>10,'tpm'=>250000,'rpd'=>250],
            'gemini-2.5-flash-lite'=>['label'=>'gemini-2.5-flash-lite · สำรอง 4 (ประหยัดโควต้า ตอบไวมาก)','rpm'=>15,'tpm'=>250000,'rpd'=>500],
            'gemini-2.0-flash'=>['label'=>'gemini-2.0-flash · สำรอง 5 (เสถียรสูง)','rpm'=>15,'tpm'=>1000000,'rpd'=>1500],
        ];
    }
    private function readAiSettings(): array {
        $s=$this->store->read('settings','ai_config');
        if(!is_array($s))return ['enabled'=>false,'model'=>'gemini-3.5-flash-lite','auto_fallback'=>true,'api_key'=>''];
        $key='';
        if(!empty($s['api_key_enc'])){
            $secret=hash('sha256',(string)($s['iv']??'wc').ROOT,true);
            $dec=openssl_decrypt((string)$s['api_key_enc'],'aes-256-cbc',$secret,0,substr(hash('sha256',(string)($s['iv']??'iv')),0,16));
            if(is_string($dec))$key=$dec;
        }
        $models=$this->aiModels();
        $model=(string)($s['model']??'gemini-3.5-flash-lite');
        if(!isset($models[$model]))$model='gemini-3.5-flash-lite';
        return ['enabled'=>!empty($s['enabled'])&&$key!=='','model'=>$model,'auto_fallback'=>array_key_exists('auto_fallback',$s)?!empty($s['auto_fallback']):true,'api_key'=>$key];
    }
    private function getAiUsageStats(string $activeModel): array {
        $models=$this->aiModels();
        $today=date('Y-m-d');
        $currentMin=date('Y-m-d H:i');
        $raw=$this->store->read('settings','ai_usage');
        $byDay=is_array($raw['days'][$today]??null)?$raw['days'][$today]:[];
        $byMin=is_array($raw['mins'][$currentMin]??null)?$raw['mins'][$currentMin]:[];
        $stats=[];
        foreach($models as $m=>$meta){
            $dUsed=(int)($byDay[$m]['requests']??0);
            $dTokens=(int)($byDay[$m]['tokens']??0);
            $mUsed=(int)($byMin[$m]['requests']??0);
            $mTokens=(int)($byMin[$m]['tokens']??0);
            $stats[$m]=[
                'model'=>$m,
                'label'=>$meta['label'],
                'is_active'=>$m===$activeModel,
                'rpm_used'=>$mUsed,
                'rpm_limit'=>$meta['rpm'],
                'rpm_remaining'=>max(0,$meta['rpm']-$mUsed),
                'tpm_used'=>$mTokens,
                'tpm_limit'=>$meta['tpm'],
                'rpd_used'=>$dUsed,
                'rpd_limit'=>$meta['rpd'],
                'rpd_remaining'=>max(0,$meta['rpd']-$dUsed),
                'd_tokens'=>$dTokens,
                'last_used_at'=>$byDay[$m]['last_at']??null,
            ];
        }
        return ['date'=>$today,'reset_note'=>'โควต้ารายวัน (RPD) รีเซ็ตทุกวัน และโควต้ารายนาที (RPM/TPM) รีเซ็ตทุก 60 วินาที','active'=>$stats[$activeModel]??reset($stats),'all'=>$stats];
    }
    private function recordAiUsage(string $model,int $tokens): void {
        $today=date('Y-m-d');
        $currentMin=date('Y-m-d H:i');
        $now=crm_now();
        $raw=$this->store->read('settings','ai_usage');
        if(!is_array($raw))$raw=['id'=>'ai_usage','version'=>0,'created_at'=>$now,'deleted_at'=>null,'days'=>[],'mins'=>[]];
        $days=is_array($raw['days']??null)?$raw['days']:[];
        $mins=is_array($raw['mins']??null)?$raw['mins']:[];
        foreach(array_keys($days) as $d){if($d!==$today)unset($days[$d]);}
        foreach(array_keys($mins) as $m){if($m!==$currentMin)unset($mins[$m]);}
        $days[$today][$model]['requests']=((int)($days[$today][$model]['requests']??0))+1;
        $days[$today][$model]['tokens']=((int)($days[$today][$model]['tokens']??0))+$tokens;
        $days[$today][$model]['last_at']=$now;
        $mins[$currentMin][$model]['requests']=((int)($mins[$currentMin][$model]['requests']??0))+1;
        $mins[$currentMin][$model]['tokens']=((int)($mins[$currentMin][$model]['tokens']??0))+$tokens;
        $raw['days']=$days;$raw['mins']=$mins;$raw['updated_at']=$now;$raw['version']=((int)($raw['version']??0))+1;
        $this->store->transact([['collection'=>'settings','id'=>'ai_usage','record'=>$raw,'summary'=>['id'=>'ai_usage','updated_at'=>$now]]]);
    }
    private function aiConfig(string $method): never {
        $me=$this->auth->current();
        $models=$this->aiModels();
        if($method==='GET'){
            $cfg=$this->readAiSettings();
            $masked=$cfg['api_key']!==''?(substr($cfg['api_key'],0,6).'••••••••'.substr($cfg['api_key'],-4)):'';
            crm_json([
                'enabled'=>$cfg['enabled'],
                'has_key'=>$cfg['api_key']!=='',
                'masked_key'=>$masked,
                'model'=>$cfg['model'],
                'auto_fallback'=>$cfg['auto_fallback'],
                'models'=>$models,
                'usage'=>$this->getAiUsageStats($cfg['model']),
                'can_edit'=>($me['role']??'')==='admin',
            ]);
        }
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        if(($me['role']??'')!=='admin')crm_json(['error'=>'เฉพาะผู้ดูแลระบบ (Admin) เท่านั้นที่ตั้งค่า AI API Key ได้'],403);
        $d=crm_input();
        if(!empty($d['reset_usage'])){
            $now=crm_now();
            $raw=['id'=>'ai_usage','version'=>1,'created_at'=>$now,'updated_at'=>$now,'deleted_at'=>null,'days'=>[],'mins'=>[]];
            $this->store->transact([['collection'=>'settings','id'=>'ai_usage','record'=>$raw,'summary'=>['id'=>'ai_usage','updated_at'=>$now]]]);
            $cfg=$this->readAiSettings();
            crm_json(['ok'=>true,'usage'=>$this->getAiUsageStats($cfg['model'])]);
        }
        $current=$this->readAiSettings();
        $newKey=trim((string)($d['api_key']??''));
        $clear=!empty($d['clear_key']);
        $keyToSave=$clear?'':($newKey!==''?$newKey:$current['api_key']);
        if($keyToSave!==''&&(strlen($keyToSave)<15||strlen($keyToSave)>250))throw new InvalidArgumentException('รูปแบบ Gemini API Key ไม่ถูกต้อง');
        $model=trim((string)($d['model']??'gemini-3.5-flash-lite'));
        if(!isset($models[$model]))$model='gemini-3.5-flash-lite';
        $enabled=array_key_exists('enabled',$d)?!empty($d['enabled']):($keyToSave!=='');
        $autoFallback=array_key_exists('auto_fallback',$d)?!empty($d['auto_fallback']):true;
        $iv=bin2hex(random_bytes(12));
        $secret=hash('sha256',$iv.ROOT,true);
        $enc=$keyToSave!==''?(string)openssl_encrypt($keyToSave,'aes-256-cbc',$secret,0,substr(hash('sha256',$iv),0,16)):'';
        $now=crm_now();
        $old=$this->store->read('settings','ai_config');
        $record=['id'=>'ai_config','version'=>($old['version']??0)+1,'created_at'=>$old['created_at']??$now,'updated_at'=>$now,'deleted_at'=>null,'enabled'=>$enabled&&$keyToSave!=='','model'=>$model,'auto_fallback'=>$autoFallback,'iv'=>$iv,'api_key_enc'=>$enc];
        $this->store->transact([
            ['collection'=>'settings','id'=>'ai_config','record'=>$record,'summary'=>['id'=>'ai_config','updated_at'=>$now,'enabled'=>$record['enabled'],'model'=>$model]],
            $this->auditChange('settings','ai_config','ai_config_updated')
        ]);
        $masked=$keyToSave!==''?(substr($keyToSave,0,6).'••••••••'.substr($keyToSave,-4)):'';
        crm_json([
            'ok'=>true,
            'enabled'=>$record['enabled'],
            'has_key'=>$keyToSave!=='',
            'masked_key'=>$masked,
            'model'=>$model,
            'auto_fallback'=>$autoFallback,
            'models'=>$models,
            'usage'=>$this->getAiUsageStats($model),
        ]);
    }
    private function aiSearch(string $method): never {
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        $d=crm_input();
        $q=mb_substr(trim((string)($d['q']??'')),0,200);
        if($q==='')crm_json(['error'=>'กรุณาพิมพ์คำค้นหา'],422);
        $cfg=$this->readAiSettings();
        if(!$cfg['enabled']||$cfg['api_key']==='')crm_json(['error'=>'ยังไม่ได้ตั้งค่า Gemini API Key (ตั้งค่าได้ที่เมนู ตั้งค่าส่วนตัว)'],422);
        $pages=[
            'dashboard'=>'ภาพรวมระบบ / หน้าแรก / แดชบอร์ด / สรุปยอด (Dashboard)',
            'reports'=>'รายงานและสถิติ / ส่งออก CSV / Excel (Reports & Export)',
            'contacts'=>'สมาชิก / ผู้บริจาค / รายชื่อลูกค้า / เบอร์โทร / ที่อยู่ (Contacts / Donors / Members)',
            'campaigns'=>'โครงการ / แคมเปญรับบริจาค (Campaigns / Projects)',
            'categories'=>'หมวดหมู่โครงการ / ประเภทโครงการ (Campaign Categories)',
            'donations'=>'รายการบริจาค / แจ้งโอน / ยอดเงินบริจาค / ใบเสร็จ (Donations)',
            'receivers'=>'ผู้รับแจ้งยอด / ช่องทางรับบริจาค (Receivers / Channels)',
            'hadeeya'=>'รายการฮาดียะห์ / ของที่ระลึก / สินค้า / ของขวัญ (Hadeeya / Gifts)',
            'stock_lots'=>'ล็อตและคลังสินค้า / สต็อกคงเหลือ / คลัง (Stock Lots / Warehouse)',
            'inventory_moves'=>'ประวัติเคลื่อนไหวสต็อก / รับเข้า-จ่ายออกสต็อก (Inventory Movements)',
            'shipments'=>'การจัดส่ง / รับคืน / เลขพัสดุ / ส่งของ (Shipments / Tracking)',
            'delivery_companies'=>'บริษัทขนส่ง / ขนส่งเอกชน / ไปรษณีย์ (Delivery Companies)',
            'tasks'=>'Call Center / งานติดตาม / โทรติดตามลูกค้า (Tasks / Call Center)',
            'feedback'=>'ความคิดเห็น / ข้อเสนอแนะ / ร้องเรียน (Feedback)',
            'announcements'=>'ประกาศภายใน / ข่าวสารองค์กร (Announcements)',
            'users'=>'ผู้ใช้งานและสิทธิ์ / แอดมิน / พนักงาน (Users & Roles)',
            'audit'=>'ประวัติการทำงาน / ตรวจสอบย้อนหลัง / ล็อก (Audit Log)',
            'settings'=>'ตั้งค่าส่วนตัว / เปลี่ยนธีม / เปลี่ยนรหัสผ่าน / ตั้งค่า AI (Settings)',
        ];
        $allowedPages=[];
        foreach($pages as $mod=>$desc){
            if($mod==='settings'||$this->auth->can($mod,'read'))$allowedPages[$mod]=$desc;
        }
        $sampleRecords=[];
        foreach(Schema::all() as $module=>$schema){
            if(!$this->auth->can($module,'read'))continue;
            $count=0;
            foreach($this->store->summaries($module) as $item){
                $title=$item['name']??$item['title']??$item['topic']??$item['lot_code']??$item['barcode']??$item['tracking_no']??$item['id'];
                $extra=$item['phone']??$item['sku']??$item['province']??$item['status']??'';
                $sampleRecords[]=['module'=>$module,'module_label'=>$schema['label'],'id'=>$item['id'],'title'=>(string)$title,'subtitle'=>(string)$extra];
                if(++$count>=8 || count($sampleRecords)>=60)break;
            }
            if(count($sampleRecords)>=60)break;
        }
        $prompt="คุณคือ AI ผู้ช่วยนำทางและค้นหาอัจฉริยะของระบบ White Channel CRM V2\n"
            ."ผู้ใช้พิมพ์คำสั่งหรือคำค้นหาแล้วกด Enter เพื่อให้ระบบพาไปยังหน้าที่ต้องการทันที (อาจพิมพ์ผิด สะกดผิด พิมพ์แป้นไทย/อังกฤษสลับกัน หรือพิมพ์เป็นประโยคคำสั่ง): ".json_encode($q,JSON_UNESCAPED_UNICODE)."\n\n"
            ."รายการหน้าโมดูลที่ผู้ใช้มีสิทธิ์เข้าถึง (module_id => คำอธิบาย):\n".json_encode($allowedPages,JSON_UNESCAPED_UNICODE)."\n\n"
            ."ข้อมูลรายการในระบบบางส่วน (สำหรับจับคู่กรณีผู้ใช้ค้นหาชื่อคน โครงการ หรือรหัสเฉพาะเจาะจง):\n".json_encode($sampleRecords,JSON_UNESCAPED_UNICODE)."\n\n"
            ."งานของคุณ:\n"
            ."1. วิเคราะห์เจตนาที่แท้จริงของผู้ใช้ว่าต้องการเปิดหน้าไหน (`primary_intent`: 'module') หรือต้องการเปิดดูข้อมูลเฉพาะรายบุคคล/รายการ (`primary_intent`: 'record')\n"
            ."2. รองรับคำพิมพ์ผิดและภาษาพูดทุกแบบ เช่น:\n"
            ."   - 'บริจาก', 'แจ้งโอน', 'คีย์ยอด' -> module='donations'\n"
            ."   - 'บริจาครอตรวจ', 'สลิปรอเช็ค' -> module='donations', status_filter='pending'\n"
            ."   - 'ยอดบริจาควันนี้' -> module='donations', date_preset='today'\n"
            ."   - 'รายงานเดือนนี้', 'สรุปยอดเดือนนี้' -> module='reports', date_preset='month'\n"
            ."   - 'สมาชิค', 'ผู้บริจาก', 'หาเบอร์ลูกค้า' -> module='contacts'\n"
            ."   - 'เพิ่มผู้บริจาค', 'สมัครสมาชิกใหม่' -> module='contacts', action='create'\n"
            ."   - 'ส่งของ', 'พัสดุ', 'เช็คเลขพัสดุ' -> module='shipments'\n"
            ."   - 'พัสดุตีกลับ' -> module='shipments', status_filter='returned'\n"
            ."   - 'ฮาดียะ', 'ของที่ระลึก', 'ของขวัญ' -> module='hadeeya'\n"
            ."   - 'เช็คสต็อก', 'ล็อตสินค้า', 'คลัง' -> module='stock_lots'\n"
            ."   - 'งานติดตาม', 'คอลเซ็นเตอร์', 'งานค้าง' -> module='tasks', status_filter='open'\n"
            ."   - 'ตั้งค่า', 'เปลี่ยนรหัส', 'เปลี่ยนธีม', 'สำรองข้อมูล', 'backup' -> module='settings'\n"
            ."3. ตอบกลับเป็น JSON Object เท่านั้น ตามโครงสร้างนี้:\n"
            ."{\n"
            ."  \"primary_intent\": \"module หรือ record\",\n"
            ."  \"corrected_query\": \"คำหรือความหมายที่แก้คำผิดแล้ว\",\n"
            ."  \"explanation\": \"คำอธิบายสั้นๆ ว่ากำลังพาไปหน้าไหนเพราะอะไร\",\n"
            ."  \"recommended_modules\": [\n"
            ."    {\n"
            ."      \"module\": \"ชื่อ module_id ที่ตรงที่สุด\",\n"
            ."      \"action\": \"navigate หรือ create หรือ filter\",\n"
            ."      \"filter_keyword\": \"คำค้นเฉพาะสำหรับกรองในตาราง (ถ้าเป็นการสั่งเปิดหน้าทั่วไปให้ใส่ค่าว่าง '')\",\n"
            ."      \"status_filter\": \"ค่าสถานะถ้าผู้ใช้ระบุ เช่น pending, confirmed, open, progress, done, preparing, shipped, delivered, returned, new, resolved (ถ้าไม่ระบุให้ใส่ '')\",\n"
            ."      \"date_preset\": \"ช่วงเวลาถ้าผู้ใช้ระบุ: today, 7d, month, last_month, year (ถ้าไม่ระบุให้ใส่ '')\",\n"
            ."      \"reason\": \"เหตุผลสั้นๆ\"\n"
            ."    }\n"
            ."  ],\n"
            ."  \"matched_records\": [\n"
            ."    {\"module\": \"module_id\", \"id\": \"record_id จากข้อมูลที่ให้ไปเท่านั้น\", \"reason\": \"เหตุผลที่ตรง\"}\n"
            ."  ]\n"
            ."}";
        $payload=[
            'contents'=>[['parts'=>[['text'=>$prompt]]]],
            'generationConfig'=>[
                'temperature'=>0.1,
                'maxOutputTokens'=>600,
                'responseMimeType'=>'application/json',
            ],
        ];
        $allModels=array_keys($this->aiModels());
        $tryOrder=[$cfg['model']];
        if(!empty($cfg['auto_fallback'])){
            foreach($allModels as $m){if(!in_array($m,$tryOrder,true))$tryOrder[]=$m;}
        }
        $resp=false;$httpCode=0;$errDetail='';$usedModel=$cfg['model'];
        $bodyJson=json_encode($payload,JSON_UNESCAPED_UNICODE);
        foreach($tryOrder as $candidateModel){
            $usedModel=$candidateModel;
            $url='https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($candidateModel).':generateContent?key='.rawurlencode($cfg['api_key']);
            [$resp,$httpCode,$errDetail]=$this->httpPostJson($url,$bodyJson);
            if($resp!==false && $httpCode>=200 && $httpCode<300)break;
        }
        if($resp===false||$httpCode>=400){
            $errData=json_decode((string)$resp,true);
            $apiMsg=$errData['error']['message']??($errDetail?:'เชื่อมต่อ Gemini API ไม่สำเร็จ');
            crm_json(['error'=>'Gemini API Error ('.$usedModel.'): '.$apiMsg],502);
        }
        $decoded=json_decode((string)$resp,true);
        $totalTokens=(int)($decoded['usageMetadata']['totalTokenCount']??0);
        $this->recordAiUsage($usedModel,$totalTokens);
        $rawText=(string)($decoded['candidates'][0]['content']['parts'][0]['text']??'{}');
        $rawText=preg_replace('/^```(?:json)?\s*|\s*```$/m','',trim($rawText));
        $ai=json_decode($rawText,true);
        if(!is_array($ai))crm_json(['error'=>'ไม่สามารถอ่านผลลัพธ์จาก AI ได้'],502);
        $mods=[];
        foreach(($ai['recommended_modules']??[]) as $m){
            $mod=(string)($m['module']??'');
            if(!isset($allowedPages[$mod]))continue;
            $schema=Schema::module($mod);
            $label=$schema['label']??(['dashboard'=>'ภาพรวมระบบ','reports'=>'รายงานและสถิติ','users'=>'ผู้ใช้งานและสิทธิ์','audit'=>'ประวัติการทำงาน','settings'=>'ตั้งค่าส่วนตัว'][$mod]??$mod);
            $mods[]=[
                'module'=>$mod,
                'label'=>$label,
                'action'=>in_array($m['action']??'',['navigate','create','filter'],true)?$m['action']:'navigate',
                'filter_keyword'=>trim((string)($m['filter_keyword']??'')),
                'status_filter'=>trim((string)($m['status_filter']??'')),
                'date_preset'=>in_array($m['date_preset']??'',['today','7d','month','last_month','year','all'],true)?$m['date_preset']:'',
                'reason'=>(string)($m['reason']??''),
            ];
        }
        $recs=[];
        $sampleMap=[];
        foreach($sampleRecords as $sr)$sampleMap[$sr['module'].':'.$sr['id']]=$sr;
        foreach(($ai['matched_records']??[]) as $mr){
            $key=($mr['module']??'').':'.($mr['id']??'');
            if(isset($sampleMap[$key])){
                $item=$sampleMap[$key];
                $item['reason']=(string)($mr['reason']??'');
                $recs[]=$item;
            }
        }
        crm_json([
            'ok'=>true,
            'used_model'=>$usedModel,
            'tokens_used'=>$totalTokens,
            'usage'=>$this->getAiUsageStats($usedModel),
            'primary_intent'=>in_array($ai['primary_intent']??'',['module','record'],true)?$ai['primary_intent']:'module',
            'corrected_query'=>(string)($ai['corrected_query']??$q),
            'explanation'=>(string)($ai['explanation']??''),
            'recommended_modules'=>array_slice($mods,0,4),
            'matched_records'=>array_slice($recs,0,6),
        ]);
    }
    private function isDonationPendingFollowUp(string $hStatus,string $hId,bool $hasActiveShipment=false): bool {
        if($hasActiveShipment)return false;
        if(in_array($hStatus,['contacting','no_answer','pending'],true))return true;
        if(in_array($hStatus,['receive','confirmed','confirmed_call','self_pickup'],true) && $hId==='')return true;
        return false;
    }
    private function isDonationNoShipping(string $hStatus): bool {
        return in_array($hStatus,['no_hadeeya','none','self_pickup','wrong_number'],true);
    }
    private function resolveTaskDonation(array $task,array $donationsById,array $donationsByContact,array $shipments): ?array {
        $explicitDonId=trim((string)($task['donation_id']??''));
        if($explicitDonId!=='' && isset($donationsById[$explicitDonId])){
            return $donationsById[$explicitDonId];
        }
        $cid=trim((string)($task['contact_id']??''));
        $haystack=((string)($task['title']??'')).' '.((string)($task['note']??''));
        $isReturnTask=str_contains($haystack,'พัสดุตีกลับ');

        // 1. Prefer returned shipments belonging to this contact matching tracking or full ID
        if($isReturnTask){
            foreach($shipments as $s){
                if(($s['status']??'')!=='returned')continue;
                $donId=(string)($s['donation_id']??'');
                if($donId==='' || !isset($donationsById[$donId]))continue;
                if($cid!=='' && (string)($donationsById[$donId]['contact_id']??'')!==$cid)continue;
                $trk=trim((string)($s['tracking_no']??''));
                if($trk!=='' && str_contains($haystack,$trk))return $donationsById[$donId];
            }
            foreach($shipments as $s){
                if(($s['status']??'')!=='returned')continue;
                $donId=(string)($s['donation_id']??'');
                if($donId==='' || !isset($donationsById[$donId]))continue;
                if($cid!=='' && (string)($donationsById[$donId]['contact_id']??'')===$cid){
                    return $donationsById[$donId];
                }
            }
        }

        // 2. Match shipment tracking number within the same contact
        foreach($shipments as $s){
            $donId=(string)($s['donation_id']??'');
            if($donId==='' || !isset($donationsById[$donId]))continue;
            if($cid!=='' && (string)($donationsById[$donId]['contact_id']??'')!==$cid)continue;
            $trk=trim((string)($s['tracking_no']??''));
            if($trk!=='' && str_contains($haystack,$trk))return $donationsById[$donId];
            $fullId=(string)($s['id']??'');
            if($fullId!=='' && str_contains($haystack,$fullId))return $donationsById[$donId];
        }

        if($cid==='' || empty($donationsByContact[$cid]))return null;
        $candidates=$donationsByContact[$cid];
        foreach($candidates as $d){
            if(($d['status']??'')==='cancelled')continue;
            $hs=(string)($d['hadeeya_status']??'');
            $hid=trim((string)($d['hadeeya_id']??''));
            if($this->isDonationPendingFollowUp($hs,$hid))return $d;
        }
        foreach($candidates as $d){
            if(($d['status']??'')==='cancelled')continue;
            if(in_array((string)($d['hadeeya_status']??''),['receive','confirmed','confirmed_call','self_pickup'],true))return $d;
        }
        foreach($candidates as $d){
            if(($d['status']??'')!=='cancelled')return $d;
        }
        return $candidates[0]??null;
    }
    private function listTasksEnriched(): array {
        if($this->auth->can('tasks','write') && (int)($_GET['page']??1)===1 && trim((string)($_GET['q']??''))===''){
            $this->syncIncompleteDonationsInternal();
        }
        $page=max(1,min(100000,(int)($_GET['page']??1)));
        $perPage=max(1,min(100,(int)($_GET['limit']??20)));
        $q=mb_strtolower(trim((string)($_GET['q']??'')),'UTF-8');
        $statusFilter=trim((string)($_GET['status']??''));
        $assignedFilter=trim((string)($_GET['assigned_to']??''));
        $contactFilter=trim((string)($_GET['contact_id']??''));
        $dateFrom=isset($_GET['date_from'])&&preg_match('/^\d{4}-\d\d-\d\d$/',(string)$_GET['date_from'])?(string)$_GET['date_from']:'';
        $dateTo=isset($_GET['date_to'])&&preg_match('/^\d{4}-\d\d-\d\d$/',(string)$_GET['date_to'])?(string)$_GET['date_to']:'';
        $queue=trim((string)($_GET['queue']??''));

        $hadeeyas=[];
        foreach($this->store->summaries('hadeeya') as $h)$hadeeyas[$h['id']]=$h;
        $campaigns=[];
        foreach($this->store->summaries('campaigns') as $cam)$campaigns[$cam['id']]=$cam['name']??$cam['id'];

        $rawTasks=iterator_to_array($this->store->summaries('tasks'),false);
        $neededConIds=[];
        $neededDonIds=[];
        foreach($rawTasks as $rt){
            if(!empty($rt['contact_id']))$neededConIds[]=(string)$rt['contact_id'];
            if(!empty($rt['donation_id']))$neededDonIds[]=(string)$rt['donation_id'];
        }

        $shipments=iterator_to_array($this->store->summaries('shipments'),false);
        $shipmentByDon=[];
        foreach($shipments as $s){
            $did=(string)($s['donation_id']??'');
            if($did==='' || ($s['status']??'')==='cancelled')continue;
            $neededDonIds[]=$did;
            if(!isset($shipmentByDon[$did]) || strcmp((string)($s['created_at']??''),(string)($shipmentByDon[$did]['created_at']??''))>0){
                $shipmentByDon[$did]=$s;
            }
        }

        $donationsById=$this->store->summariesByIds('donations',$neededDonIds);
        $donationsByContact=[];
        foreach(array_unique($neededConIds) as $cid){
            $cDons=$this->store->summariesByField('donations','contact_id',$cid);
            if($cDons){
                $donationsByContact[$cid]=$cDons;
                foreach($cDons as $cd)$donationsById[$cd['id']]=$cd;
            }
        }
        foreach($donationsById as $d){
            if(!empty($d['contact_id']))$neededConIds[]=(string)$d['contact_id'];
        }
        $contacts=$this->store->summariesByIds('contacts',$neededConIds);
        usort($rawTasks,function($a,$b){
            $ar=str_contains((string)($a['title']??''),'พัสดุตีกลับ')?1:0;
            $br=str_contains((string)($b['title']??''),'พัสดุตีกลับ')?1:0;
            if($ar!==$br)return $br<=>$ar;
            return strcmp((string)($b['created_at']??''),(string)($a['created_at']??''));
        });

        $queueCounts=[
            'all'=>0,
            'open_all'=>0,
            'need_address'=>0,
            'need_hadeeya'=>0,
            'returned'=>0,
            'retry'=>0,
            'wrong_number'=>0,
            'done'=>0,
        ];
        $matched=[];
        $seenActiveDonIds=[];

        foreach($rawTasks as $t){
            if($statusFilter!=='' && (string)($t['status']??'')!==$statusFilter)continue;
            if($assignedFilter!=='' && (string)($t['assigned_to']??'')!==$assignedFilter)continue;
            if($contactFilter!=='' && (string)($t['contact_id']??'')!==$contactFilter)continue;
            if($dateFrom!=='' || $dateTo!==''){
                $rawDate=($t['due_date']??'')!==''?$t['due_date']:($t['created_at']??'');
                $recDate=substr((string)$rawDate,0,10);
                if($dateFrom!=='' && ($recDate==='' || $recDate<$dateFrom))continue;
                if($dateTo!=='' && ($recDate==='' || $recDate>$dateTo))continue;
            }

            $cid=(string)($t['contact_id']??'');
            $con=$cid!==''?($contacts[$cid]??null):null;
            $don=$this->resolveTaskDonation($t,$donationsById,$donationsByContact,$shipments);
            $donId=(string)($don['id']??'');
            $ship=$donId!==''?($shipmentByDon[$donId]??null):null;

            $cName=(string)($con['name']??'');
            $cPhone=(string)($con['phone']??'');
            $cAddr=trim((string)($con['address']??''));
            $cProv=trim((string)($con['province']??''));
            $hStatus=(string)($don['hadeeya_status']??'');
            $hId=trim((string)($don['hadeeya_id']??''));
            if($hId==='' && $ship && !empty($ship['hadeeya_id'])){
                $hId=trim((string)$ship['hadeeya_id']);
            }
            $hName=$hId!==''?(string)($hadeeyas[$hId]['name']??''):'';
            $hQty=max(0,(int)($don['hadeeya_qty']??($ship['quantity']??0)));
            $donBarcode=(string)($don['barcode']??'');
            $camName=$don && !empty($don['campaign_id'])?(string)($campaigns[$don['campaign_id']]??''):'';

            if($q!==''){
                $searchBlob=mb_strtolower(implode(' ',[
                    (string)($t['title']??''),
                    (string)($t['note']??''),
                    $cName,
                    $cPhone,
                    preg_replace('/\D+/','',$cPhone)??'',
                    $cAddr,
                    $cProv,
                    $donBarcode,
                    $hName,
                    $camName,
                ]),'UTF-8');
                $qDigits=preg_replace('/\D+/','',$q)??'';
                if(!str_contains($searchBlob,$q) && ($qDigits==='' || strlen($qDigits)<4 || !str_contains($searchBlob,$qDigits))){
                    continue;
                }
            }

            $status=(string)($t['status']??'open');
            $shipStatus=(string)($ship['status']??'');
            $hasActiveShipment=in_array($shipStatus,['preparing','shipped','delivered'],true);
            $isActive=!in_array($status,['done','unreachable'],true);
            $isReturned=($shipStatus==='returned') || ($shipStatus==='' && str_contains((string)($t['title']??''),'พัสดุตีกลับ'));
            $missingAddress=!$hasActiveShipment
                && (($con!==null && $cAddr==='') || ($con===null && $cid===''))
                && !$this->isDonationNoShipping($hStatus)
                && !($don!==null && $hStatus==='' && $hId==='');
            $missingHadeeya=$don!==null && $this->isDonationPendingFollowUp($hStatus,$hId,$hasActiveShipment);
            $needsCallCenter=$missingAddress || $missingHadeeya || $isReturned;

            // Skip active tasks whose donor already has complete info or whose parcel is already shipped/preparing
            if($isActive && !$needsCallCenter){
                continue;
            }
            if($isActive && $donId!==''){
                if(isset($seenActiveDonIds[$donId]))continue;
                $seenActiveDonIds[$donId]=true;
            }

            $t['contact_name']=$cName;
            $t['contact_phone']=$cPhone;
            $t['contact_address']=$cAddr;
            $t['contact_province']=$cProv;
            $t['resolved_donation_id']=$donId;
            $t['donation_barcode']=$donBarcode;
            $t['donation_amount_satang']=(int)($don['amount_satang']??0);
            $t['campaign_name']=$camName;
            $t['hadeeya_status']=$hStatus;
            $t['hadeeya_id']=$hId;
            $t['hadeeya_name']=$hName;
            $t['hadeeya_qty']=$hQty;
            $t['missing_address']=$missingAddress;
            $t['missing_hadeeya']=$missingHadeeya;
            $t['is_returned']=$isReturned;
            $t['shipment_status']=$shipStatus;
            $t['shipment_tracking_no']=(string)($ship['tracking_no']??'');

            $isWrongNumber=($status==='unreachable');
            $isOpenQueue=($isActive && $needsCallCenter) || $isWrongNumber;

            $queueCounts['all']++;
            if($isOpenQueue){
                $queueCounts['open_all']++;
            }
            if($isActive && $needsCallCenter){
                if($missingAddress)$queueCounts['need_address']++;
                if($missingHadeeya)$queueCounts['need_hadeeya']++;
                if($isReturned)$queueCounts['returned']++;
                if(in_array($status,['no_answer','callback'],true))$queueCounts['retry']++;
            }
            if($isWrongNumber)$queueCounts['wrong_number']++;
            if($status==='done')$queueCounts['done']++;

            $keep=match($queue){
                'open_all'=>$isOpenQueue,
                'need_address'=>$isActive && $missingAddress,
                'need_hadeeya'=>$isActive && $missingHadeeya,
                'returned'=>$isActive && $isReturned,
                'retry'=>$isActive && $needsCallCenter && in_array($status,['no_answer','callback'],true),
                'wrong_number'=>$isWrongNumber,
                'done'=>$status==='done',
                default=>true,
            };
            if($keep)$matched[]=$t;
        }

        $total=count($matched);
        $pages=max(1,(int)ceil($total/$perPage));
        $page=min($page,$pages);
        $offset=($page-1)*$perPage;

        return [
            'items'=>array_slice($matched,$offset,$perPage),
            'total'=>$total,
            'page'=>$page,
            'pages'=>$pages,
            'queue_counts'=>$queueCounts,
        ];
    }
    private function callcenterContext(string $method): never {
        if($method!=='GET')crm_json(['error'=>'Method not allowed'],405);
        $this->auth->require('tasks','read');
        $taskId=trim((string)($_GET['task_id']??''));
        if($taskId==='')throw new InvalidArgumentException('ไม่พบรหัสงานติดตาม');
        $task=$this->store->read('tasks',$taskId);
        if(!$task || !empty($task['deleted_at']))crm_json(['error'=>'ไม่พบงานติดตาม'],404);

        $contactId=trim((string)($task['contact_id']??''));
        $contact=$contactId!==''?$this->store->read('contacts',$contactId):null;
        if($contact && !empty($contact['deleted_at']))$contact=null;

        $campaigns=[];
        foreach($this->store->summaries('campaigns') as $cam)$campaigns[$cam['id']]=$cam['name']??$cam['id'];
        $hadeeyaMap=[];
        foreach($this->store->summaries('hadeeya') as $h)$hadeeyaMap[$h['id']]=$h;

        $shipments=iterator_to_array($this->store->summaries('shipments'),false);
        $requestedDonId=trim((string)($_GET['donation_id']??''));
        $neededDonIds=array_filter([$requestedDonId,(string)($task['donation_id']??'')]);
        foreach($shipments as $s){
            if(!empty($s['donation_id']))$neededDonIds[]=(string)$s['donation_id'];
        }
        $donationsById=$this->store->summariesByIds('donations',$neededDonIds);
        $donationsByContact=[];
        if($contactId!==''){
            $cDons=$this->store->summariesByField('donations','contact_id',$contactId);
            if($cDons){
                $donationsByContact[$contactId]=$cDons;
                foreach($cDons as $cd)$donationsById[$cd['id']]=$cd;
            }
        }
        if($requestedDonId!=='' && isset($donationsById[$requestedDonId])){
            $resolvedDonSummary=$donationsById[$requestedDonId];
        } else {
            $resolvedDonSummary=$this->resolveTaskDonation($task,$donationsById,$donationsByContact,$shipments);
        }
        $donation=null;
        if($resolvedDonSummary){
            $fullDon=$this->store->read('donations',(string)$resolvedDonSummary['id']);
            if($fullDon && empty($fullDon['deleted_at']))$donation=$fullDon;
        }

        if(!$contact && $donation && !empty($donation['contact_id'])){
            $conFromDon=$this->store->read('contacts',(string)$donation['contact_id']);
            if($conFromDon && empty($conFromDon['deleted_at'])){
                $contact=$conFromDon;
                $contactId=(string)$contact['id'];
            }
        }

        $contactDonations=[];
        if($contactId!=='' && !empty($donationsByContact[$contactId])){
            foreach($donationsByContact[$contactId] as $d){
                if(($d['status']??'')==='cancelled')continue;
                $hid=trim((string)($d['hadeeya_id']??''));
                $contactDonations[]=[
                    'id'=>$d['id'],
                    'barcode'=>$d['barcode']??substr((string)$d['id'],0,10),
                    'amount_satang'=>(int)($d['amount_satang']??0),
                    'donated_at'=>$d['donated_at']??substr((string)($d['created_at']??''),0,10),
                    'status'=>$d['status']??'confirmed',
                    'campaign_name'=>$campaigns[$d['campaign_id']??'']??'',
                    'hadeeya_status'=>$d['hadeeya_status']??'contacting',
                    'hadeeya_id'=>$hid,
                    'hadeeya_name'=>$hid!==''?($hadeeyaMap[$hid]['name']??''):'',
                    'hadeeya_qty'=>max(1,(int)($d['hadeeya_qty']??1)),
                ];
            }
        }

        $existingShipment=null;
        if($donation){
            $donId=(string)$donation['id'];
            $candidates=[];
            foreach($shipments as $s){
                if(($s['donation_id']??'')===$donId && ($s['status']??'')!=='cancelled'){
                    $candidates[]=$s;
                }
            }
            if($candidates){
                usort($candidates,fn($a,$b)=>strcmp((string)($b['created_at']??''),(string)($a['created_at']??'')));
                $fullShip=$this->store->read('shipments',(string)$candidates[0]['id']);
                if($fullShip && empty($fullShip['deleted_at']))$existingShipment=$fullShip;
            }
        }

        $stockByHadeeya=[];
        foreach($this->store->summaries('stock_lots') as $lot){
            $hid=(string)($lot['hadeeya_id']??'');
            if($hid==='')continue;
            $stockByHadeeya[$hid]=($stockByHadeeya[$hid]??0)+max(0,(int)($lot['quantity']??0));
        }

        $currentHId=(string)($donation['hadeeya_id']??'');
        $hadeeyaItems=[];
        foreach($hadeeyaMap as $hid=>$h){
            if(($h['active']??'1')==='0' && $hid!==$currentHId)continue;
            $hadeeyaItems[]=[
                'id'=>$hid,
                'name'=>$h['name']??$hid,
                'sku'=>$h['sku']??'',
                'unit'=>$h['unit']??'ชิ้น',
                'stock_qty'=>(int)($stockByHadeeya[$hid]??0),
            ];
        }
        usort($hadeeyaItems,fn($a,$b)=>(($b['stock_qty']>0)<=>($a['stock_qty']>0)) ?: strcmp((string)$a['name'],(string)$b['name']));

        crm_json([
            'task'=>$task,
            'contact'=>$contact,
            'donation'=>$donation,
            'campaign_name'=>$donation?($campaigns[$donation['campaign_id']??'']??''):'',
            'contact_donations'=>$contactDonations,
            'existing_shipment'=>$existingShipment,
            'hadeeya_items'=>$hadeeyaItems,
        ]);
    }
    private function callcenterResolve(string $method): never {
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        $this->auth->require('tasks','write');
        $body=crm_input();
        $taskId=trim((string)($body['task_id']??''));
        if($taskId==='')throw new InvalidArgumentException('ไม่พบรหัสงานติดตาม');
        $task=$this->store->read('tasks',$taskId);
        if(!$task || !empty($task['deleted_at']))crm_json(['error'=>'ไม่พบงานติดตาม'],404);

        $outcome=trim((string)($body['outcome']??''));
        if(!in_array($outcome,['complete','no_answer','callback','unreachable'],true)){
            throw new InvalidArgumentException('ผลการโทรไม่ถูกต้อง');
        }

        $now=crm_now();
        $actorId=$this->auth->current()['id'];
        $thaiStamp=gmdate('d/m H:i',time()+7*3600);
        $taskPrevVer=(int)$task['version'];
        $donationId=trim((string)($body['donation_id']??$task['donation_id']??''));
        $contactId=trim((string)($body['contact_id']??$task['contact_id']??''));
        $rawNote=isset($body['task_note'])?trim((string)$body['task_note']):trim((string)($task['note']??''));
        if(mb_strlen($rawNote)>6000)throw new InvalidArgumentException('บันทึกผลการติดต่อยาวเกินกำหนด');

        if($outcome==='unreachable'){
            $oldNote=trim((string)($task['note']??''));
            if($rawNote===$oldNote){
                $logTag="[เบอร์ผิด/ติดต่อไม่ได้ {$thaiStamp}]";
                $rawNote=$oldNote!==''?mb_substr($oldNote.' | '.$logTag,0,6000):$logTag;
            }
            $task['status']='unreachable';
            $task['note']=$rawNote;
            if($donationId!=='')$task['donation_id']=$donationId;
            if($contactId!=='')$task['contact_id']=$contactId;
            if(empty($task['assigned_to']))$task['assigned_to']=$actorId;
            $task['updated_at']=$now;
            $task['version']++;
            $txChanges=[
                ['collection'=>'tasks','id'=>$taskId,'record'=>$task,'summary'=>Schema::summary('tasks',$task),'expected_version'=>$taskPrevVer],
                $this->auditChange('tasks',$taskId,'callcenter_unreachable'),
            ];
            if($donationId!==''){
                $don=$this->store->read('donations',$donationId);
                if($don && empty($don['deleted_at'])){
                    $donVer=(int)$don['version'];
                    $don['hadeeya_status']='wrong_number';
                    $don['updated_at']=$now;
                    $don['version']++;
                    $txChanges[]=['collection'=>'donations','id'=>$donationId,'record'=>$don,'summary'=>Schema::summary('donations',$don),'expected_version'=>$donVer];
                }
            }
            $this->store->transact($txChanges);
            crm_json([
                'ok'=>true,
                'message'=>'บันทึกสถานะ "เบอร์ผิด" เรียบร้อย (ยังแสดงอยู่ในคิวเพื่อรอแก้ไขเบอร์)',
                'task'=>$task,
            ]);
        }

        if($outcome==='no_answer'){
            $oldNote=trim((string)($task['note']??''));
            if($rawNote===$oldNote){
                $logTag="[โทรไม่ติด {$thaiStamp}]";
                $rawNote=$oldNote!==''?mb_substr($oldNote.' | '.$logTag,0,6000):$logTag;
            }
            $task['status']='no_answer';
            $task['note']=$rawNote;
            if($donationId!=='')$task['donation_id']=$donationId;
            if($contactId!=='')$task['contact_id']=$contactId;
            if(empty($task['assigned_to']))$task['assigned_to']=$actorId;
            $task['updated_at']=$now;
            $task['version']++;
            $txChanges=[
                ['collection'=>'tasks','id'=>$taskId,'record'=>$task,'summary'=>Schema::summary('tasks',$task),'expected_version'=>$taskPrevVer],
                $this->auditChange('tasks',$taskId,'callcenter_no_answer'),
            ];
            if($donationId!==''){
                $don=$this->store->read('donations',$donationId);
                if($don && empty($don['deleted_at']) && in_array((string)($don['hadeeya_status']??''),['','contacting','pending'],true)){
                    $donVer=(int)$don['version'];
                    $don['hadeeya_status']='no_answer';
                    $don['updated_at']=$now;
                    $don['version']++;
                    $txChanges[]=['collection'=>'donations','id'=>$donationId,'record'=>$don,'summary'=>Schema::summary('donations',$don),'expected_version'=>$donVer];
                }
            }
            $this->store->transact($txChanges);
            crm_json([
                'ok'=>true,
                'message'=>'บันทึกสถานะ "โทรไม่ติด" เรียบร้อย เก็บไว้ในคิวโทรซ้ำ',
                'task'=>$task,
            ]);
        }

        if($outcome==='callback'){
            $dueDate=trim((string)($body['due_date']??''));
            if($dueDate==='' || !preg_match('/^\d{4}-\d\d-\d\d$/D',$dueDate) || !checkdate((int)substr($dueDate,5,2),(int)substr($dueDate,8,2),(int)substr($dueDate,0,4))){
                throw new InvalidArgumentException('กรุณาเลือกวันที่นัดโทรกลับให้ถูกต้อง');
            }
            $oldNote=trim((string)($task['note']??''));
            if($rawNote===$oldNote){
                $logTag="[นัดโทรกลับ {$dueDate}]";
                $rawNote=$oldNote!==''?mb_substr($oldNote.' | '.$logTag,0,6000):$logTag;
            }
            $task['status']='callback';
            $task['due_date']=$dueDate;
            $task['note']=$rawNote;
            if($donationId!=='')$task['donation_id']=$donationId;
            if($contactId!=='')$task['contact_id']=$contactId;
            if(empty($task['assigned_to']))$task['assigned_to']=$actorId;
            $task['updated_at']=$now;
            $task['version']++;
            $this->store->transact([
                ['collection'=>'tasks','id'=>$taskId,'record'=>$task,'summary'=>Schema::summary('tasks',$task),'expected_version'=>$taskPrevVer],
                $this->auditChange('tasks',$taskId,'callcenter_callback'),
            ]);
            crm_json([
                'ok'=>true,
                'message'=>"ตั้งนัดโทรกลับวันที่ {$dueDate} เรียบร้อย",
                'task'=>$task,
            ]);
        }

        // Case: outcome === 'complete' -> Atomic 4-in-1 Transaction
        $cName=trim((string)($body['contact_name']??''));
        $cPhone=trim((string)($body['contact_phone']??''));
        $cAddress=trim((string)($body['contact_address']??''));
        $cProvince=trim((string)($body['contact_province']??''));
        if(mb_strlen($cName)>350 || mb_strlen($cProvince)>350 || mb_strlen($cAddress)>6000){
            throw new InvalidArgumentException('ข้อมูลชื่อหรือที่อยู่ยาวเกินกำหนด');
        }
        if($cPhone!==''){
            if(!preg_match('/^[0-9+() \-.]{5,30}$/D',$cPhone)){
                throw new InvalidArgumentException('รูปแบบเบอร์โทรศัพท์ไม่ถูกต้อง');
            }
            $cPhone=Schema::formatPhone($cPhone);
        }
        if($cProvince==='' && $cAddress!==''){
            $cProvince=Schema::detectProvince($cAddress);
        }

        $hStatus=trim((string)($body['hadeeya_status']??'none'));
        if(!in_array($hStatus,['receive','self_pickup','none'],true)){
            throw new InvalidArgumentException('กรุณาเลือกว่าผู้บริจาค "รับฮาดียะห์" หรือ "ไม่รับฮาดียะห์" ก่อนปิดงาน');
        }
        $wantsGift=in_array($hStatus,['receive','self_pickup'],true);
        $normHadItems=[];
        if($wantsGift){
            $normHadItems=Schema::normalizeHadeeyaItems(
                $body['hadeeya_items']??null,
                $this->store,
                trim((string)($body['hadeeya_id']??'')),
                (int)($body['hadeeya_qty']??1)
            );
            if(!$normHadItems)throw new InvalidArgumentException('กรุณาเลือกรายการของฮาดียะห์ที่ผู้บริจาคต้องการรับอย่างน้อย 1 รายการ');
        }
        $hId=$normHadItems?$normHadItems[0]['hadeeya_id']:'';
        $hQty=$normHadItems?array_sum(array_column($normHadItems,'qty')):0;

        if($hStatus==='receive'){
            if($cAddress==='')throw new InvalidArgumentException('กรุณากรอกที่อยู่จัดส่งพัสดุให้ครบถ้วนก่อนบันทึกส่งฮาดียะห์');
            if($donationId==='')throw new InvalidArgumentException('ไม่พบรายการบริจาคอ้างอิงสำหรับสร้างใบจัดส่ง');
        }

        $changes=[];
        $contactUpdated=false;
        $donationUpdated=false;
        $shipmentAction='none';
        $stockDeducted=false;

        // 1. Update Contact Profile & Address
        $contact=null;
        if($contactId!==''){
            $contact=$this->store->read('contacts',$contactId);
            if(!$contact || !empty($contact['deleted_at'])){
                throw new InvalidArgumentException('ไม่พบโปรไฟล์สมาชิกที่เชื่อมโยง');
            }
            $conPrevVer=(int)$contact['version'];
            if($cName!=='')$contact['name']=$cName;
            if($cPhone!=='')$contact['phone']=$cPhone;
            $contact['address']=$cAddress;
            $contact['province']=$cProvince;
            $contact['updated_at']=$now;
            $contact['version']++;
            $changes[]=['collection'=>'contacts','id'=>$contactId,'record'=>$contact,'summary'=>Schema::summary('contacts',$contact),'expected_version'=>$conPrevVer];
            $changes[]=$this->auditChange('contacts',$contactId,'callcenter_address_updated');
            $contactUpdated=true;
        }

        // 2. Update Donation Hadeeya Status & Item (mapped to main 6-option enum)
        if($donationId!==''){
            $donation=$this->store->read('donations',$donationId);
            if(!$donation || !empty($donation['deleted_at'])){
                throw new InvalidArgumentException('ไม่พบรายการบริจาคที่อ้างอิง');
            }
            $donPrevVer=(int)$donation['version'];
            $donation['hadeeya_status']=match($hStatus){
                'receive'=>'confirmed_call',
                'self_pickup'=>'self_pickup',
                default=>'no_hadeeya',
            };
            $donation['hadeeya_id']=$hId;
            $donation['hadeeya_qty']=$hQty;
            $donation['hadeeya_items']=$normHadItems;
            $donation['updated_at']=$now;
            $donation['version']++;
            $changes[]=['collection'=>'donations','id'=>$donationId,'record'=>$donation,'summary'=>Schema::summary('donations',$donation),'expected_version'=>$donPrevVer];
            $changes[]=$this->auditChange('donations',$donationId,'callcenter_hadeeya_updated');
            $donationUpdated=true;
        }

        // 3. Create or Update Shipment + Auto FIFO Stock Deduction
        if($donationId!==''){
            $finalName=$cName!==''?$cName:(string)($contact['name']??'');
            $finalPhone=$cPhone!==''?$cPhone:(string)($contact['phone']??'');
            $shipNoteParts=array_filter([
                $finalName!==''?'ผู้รับ: '.$finalName:'',
                $finalPhone!==''?'โทร: '.$finalPhone:'',
                $cAddress!==''?'ที่อยู่: '.$cAddress.($cProvince!==''?' จ.'.$cProvince:''):'',
            ]);
            $shipNote=implode(' | ',$shipNoteParts);

            $existingShipSummary=null;
            foreach($this->store->summaries('shipments') as $s){
                if(($s['donation_id']??'')===$donationId && ($s['status']??'')!=='cancelled'){
                    if(!$existingShipSummary || strcmp((string)($s['created_at']??''),(string)($existingShipSummary['created_at']??''))>0){
                        $existingShipSummary=$s;
                    }
                }
            }
            $existingShip=$existingShipSummary?$this->store->read('shipments',(string)$existingShipSummary['id']):null;
            if($existingShip && !empty($existingShip['deleted_at']))$existingShip=null;

            if($hStatus==='receive' && $cAddress!==''){
                if($existingShip){
                    $shipId=(string)$existingShip['id'];
                    $shipPrevVer=(int)$existingShip['version'];
                    $prevShipStatus=(string)($existingShip['status']??'preparing');

                    if(in_array($prevShipStatus,['shipped','delivered'],true)){
                        $existingShip['note']=$shipNote;
                        $existingShip['updated_at']=$now;
                        $existingShip['version']++;
                        $changes[]=['collection'=>'shipments','id'=>$shipId,'record'=>$existingShip,'summary'=>Schema::summary('shipments',$existingShip),'expected_version'=>$shipPrevVer];
                        $changes[]=$this->auditChange('shipments',$shipId,'callcenter_address_updated');
                        $shipmentAction='updated_existing';
                        $stockDeducted=!empty($existingShip['stock_deducted']);
                    } else {
                        $wasDeducted=!empty($existingShip['stock_deducted']);
                        $oldLotId=(string)($existingShip['deducted_lot_id']??$existingShip['lot_id']??'');
                        $oldDeductedQty=max(1,(int)($existingShip['deducted_qty']??$existingShip['quantity']??1));
                        $oldHId=(string)($existingShip['hadeeya_id']??'');

                        if($prevShipStatus==='returned'){
                            $oldTrk=trim((string)($existingShip['tracking_no']??''));
                            if($oldTrk!=='')$shipNote.=" | ส่งใหม่แทนพัสดุตีกลับ ({$oldTrk})";
                            $existingShip['tracking_no']='';
                            $existingShip['sent_at']='';
                            $existingShip['received_at']='';
                        }
                        $existingShip['status']='preparing';
                        $existingShip['hadeeya_id']=$hId;
                        $existingShip['quantity']=$hQty;
                        $existingShip['hadeeya_items']=$normHadItems;
                        $existingShip['note']=$shipNote;

                        if($wasDeducted){
                            $this->restoreShipmentAllocations($existingShip,$shipId,$actorId,$now,'คืนสต็อกเดิมก่อนอัปเดตรายการฮาดียะห์ในใบจัดส่ง #'.substr($shipId,0,12),$changes);
                            $existingShip['stock_deducted']=false;
                            $existingShip['deducted_lot_id']='';
                            $existingShip['deducted_qty']=0;
                            $existingShip['deducted_allocations']=[];
                            $existingShip['lot_id']='';
                        }
                        $allocs=$this->deductMultiHadeeyaFifo($normHadItems,$shipId,$actorId,$now,'ตัดสต็อกอัตโนมัติจาก Call Center (ใบจัดส่ง #'.substr($shipId,0,12).')',$changes,false);
                        if($allocs){
                            $existingShip['lot_id']=$allocs[0]['lot_id'];
                            $existingShip['stock_deducted']=true;
                            $existingShip['deducted_lot_id']=$allocs[0]['lot_id'];
                            $existingShip['deducted_qty']=$allocs[0]['qty'];
                            $existingShip['deducted_allocations']=$allocs;
                            $stockDeducted=true;
                        }

                        $existingShip['updated_at']=$now;
                        $existingShip['version']++;
                        $changes[]=['collection'=>'shipments','id'=>$shipId,'record'=>$existingShip,'summary'=>Schema::summary('shipments',$existingShip),'expected_version'=>$shipPrevVer];
                        $changes[]=$this->auditChange('shipments',$shipId,'callcenter_updated_preparing');
                        $shipmentAction=$prevShipStatus==='returned'?'requeued_returned':'updated_existing';
                    }
                } else {
                    $shipId=crm_id('shp');
                    $allocs=$this->deductMultiHadeeyaFifo($normHadItems,$shipId,$actorId,$now,'ตัดสต็อกอัตโนมัติจาก Call Center (สร้างใบจัดส่ง #'.substr($shipId,0,12).')',$changes,false);
                    $lotId=$allocs?((string)$allocs[0]['lot_id']):'';
                    $stockDeducted=!empty($allocs);
                    $newShip=[
                        'id'=>$shipId,
                        'version'=>1,
                        'created_at'=>$now,
                        'updated_at'=>$now,
                        'deleted_at'=>null,
                        'created_by'=>$actorId,
                        'donation_id'=>$donationId,
                        'hadeeya_id'=>$hId,
                        'lot_id'=>$lotId,
                        'quantity'=>$hQty,
                        'hadeeya_items'=>$normHadItems,
                        'delivery_company_id'=>'',
                        'tracking_no'=>'',
                        'status'=>'preparing',
                        'sent_at'=>'',
                        'received_at'=>'',
                        'note'=>$shipNote,
                        'proof_file_id'=>'',
                        'stock_deducted'=>$stockDeducted,
                        'deducted_lot_id'=>$stockDeducted?$lotId:'',
                        'deducted_qty'=>$stockDeducted?(int)$allocs[0]['qty']:0,
                        'deducted_allocations'=>$allocs,
                    ];
                    $changes[]=['collection'=>'shipments','id'=>$shipId,'record'=>$newShip,'summary'=>Schema::summary('shipments',$newShip)];
                    $changes[]=$this->auditChange('shipments',$shipId,'callcenter_auto_created');
                    $shipmentAction='created';
                }
            } elseif($hStatus!=='receive' && $existingShip && ($existingShip['status']??'')==='preparing'){
                $shipId=(string)$existingShip['id'];
                $shipPrevVer=(int)$existingShip['version'];
                if(!empty($existingShip['stock_deducted'])){
                    $oldLotId=(string)($existingShip['deducted_lot_id']??$existingShip['lot_id']??'');
                    $restoreQty=max(1,(int)($existingShip['deducted_qty']??$existingShip['quantity']??1));
                    $oldLot=$oldLotId!==''?$this->store->read('stock_lots',$oldLotId):null;
                    if($oldLot && empty($oldLot['deleted_at'])){
                        $lotPrev=(int)$oldLot['version'];
                        $beforeQty=(int)$oldLot['quantity'];
                        $afterQty=$beforeQty+$restoreQty;
                        $oldLot['quantity']=$afterQty;
                        $oldLot['updated_at']=$now;
                        $oldLot['version']++;
                        $existingShip['stock_deducted']=false;
                        $movId=crm_id('mov');
                        $movement=['id'=>$movId,'version'=>1,'created_at'=>$now,'updated_at'=>$now,'deleted_at'=>null,'lot_id'=>$oldLotId,'movement'=>'receive','quantity'=>$restoreQty,'before'=>$beforeQty,'after'=>$afterQty,'reason'=>'คืนสต็อกอัตโนมัติ (ผู้บริจาคแจ้งไม่รับฮาดียะห์ ยกเลิกใบจัดส่ง #'.substr($shipId,0,12).')','actor'=>$actorId];
                        $changes[]=['collection'=>'stock_lots','id'=>$oldLotId,'record'=>$oldLot,'summary'=>Schema::summary('stock_lots',$oldLot),'expected_version'=>$lotPrev];
                        $changes[]=['collection'=>'inventory_moves','id'=>$movId,'record'=>$movement,'summary'=>Schema::summary('inventory_moves',$movement)];
                    }
                }
                $existingShip['status']='cancelled';
                $existingShip['updated_at']=$now;
                $existingShip['version']++;
                $changes[]=['collection'=>'shipments','id'=>$shipId,'record'=>$existingShip,'summary'=>Schema::summary('shipments',$existingShip),'expected_version'=>$shipPrevVer];
                $changes[]=$this->auditChange('shipments',$shipId,'callcenter_cancelled');
                $shipmentAction='cancelled';
            }
        }

        // 4. Mark Task as Done
        $oldNote=trim((string)($task['note']??''));
        if($rawNote===$oldNote){
            $doneTag=$hStatus==='receive'?"[ปิดงาน {$thaiStamp}: ยืนยันที่อยู่และส่งฮาดียะห์]":"[ปิดงาน {$thaiStamp}: อัปเดตข้อมูลแล้ว (ไม่รับฮาดียะห์)]";
            $rawNote=$oldNote!==''?mb_substr($oldNote.' | '.$doneTag,0,6000):$doneTag;
        }
        $task['status']='done';
        $task['note']=$rawNote;
        if($contactId!=='')$task['contact_id']=$contactId;
        if($donationId!=='')$task['donation_id']=$donationId;
        if(empty($task['assigned_to']))$task['assigned_to']=$actorId;
        $task['updated_at']=$now;
        $task['version']++;
        $changes[]=['collection'=>'tasks','id'=>$taskId,'record'=>$task,'summary'=>Schema::summary('tasks',$task),'expected_version'=>$taskPrevVer];
        $changes[]=$this->auditChange('tasks',$taskId,'callcenter_completed');

        $this->store->transact($changes);

        $msgParts=['✓ บันทึกข้อมูลและปิดงานเรียบร้อย'];
        if($shipmentAction==='created'){
            $msgParts[]=$stockDeducted?'สร้างรายการเตรียมจัดส่ง + ตัดสต็อกอัตโนมัติแล้ว':'สร้างรายการเตรียมจัดส่งแล้ว (รอคลังเติมสต็อกเพื่อตัดล็อต)';
        } elseif($shipmentAction==='requeued_returned'){
            $msgParts[]=$stockDeducted?'อัปเดตที่อยู่ใหม่ส่งซ้ำ + ตัดสต็อกอัตโนมัติแล้ว':'อัปเดตที่อยู่ใหม่เป็นเตรียมจัดส่งแล้ว';
        } elseif($shipmentAction==='updated_existing'){
            $msgParts[]='อัปเดตที่อยู่และฮาดียะห์ในใบจัดส่งเดิมแล้ว (ไม่สร้างซ้ำ)';
        } elseif($shipmentAction==='cancelled'){
            $msgParts[]='ยกเลิกใบจัดส่งเดิมและคืนสต็อกแล้ว';
        }

        crm_json([
            'ok'=>true,
            'message'=>implode(' · ',$msgParts),
            'summary'=>[
                'contact_updated'=>$contactUpdated,
                'donation_updated'=>$donationUpdated,
                'shipment_action'=>$shipmentAction,
                'stock_deducted'=>$stockDeducted,
                'task_status'=>'done',
            ],
            'task'=>$task,
        ]);
    }
    private function syncIncompleteDonationsInternal(): int {
        $now=crm_now();
        $actorId=$this->auth->current()['id']??'';

        $hadeeyas=[];
        foreach($this->store->summaries('hadeeya') as $h)$hadeeyas[$h['id']]=$h['name']??'';

        $activeShipmentDonIds=[];
        $returnedShipmentsByDon=[];
        foreach($this->store->summaries('shipments') as $s){
            $did=(string)($s['donation_id']??'');
            $st=(string)($s['status']??'');
            if($did==='')continue;
            if(in_array($st,['preparing','shipped','delivered'],true)){
                $activeShipmentDonIds[$did]=true;
            } elseif($st==='returned'){
                $returnedShipmentsByDon[$did]=$s;
            }
        }

        $trackedDonIds=[];
        $activeTaskDonIds=[];
        $activeTaskContactIds=[];
        $activeReturnContactIds=[];
        foreach($this->store->summaries('tasks') as $t){
            if(!empty($t['donation_id']))$trackedDonIds[$t['donation_id']]=true;
            if(!in_array($t['status']??'open',['done','unreachable'],true)){
                if(!empty($t['donation_id']))$activeTaskDonIds[$t['donation_id']]=true;
                if(!empty($t['contact_id'])){
                    $activeTaskContactIds[$t['contact_id']]=true;
                    if(str_contains((string)($t['title']??''),'พัสดุตีกลับ')){
                        $activeReturnContactIds[$t['contact_id']]=true;
                    }
                }
            }
        }

        // Only inspect recent donations (last 30 days) for auto-queueing Call Center follow-ups, plus any returned shipments
        $recentCutoff=gmdate('Y-m-d\\TH:i:s\\Z',time()-30*86400);
        $recentStmt=$this->store->pdo()->prepare("SELECT summary_json FROM records WHERE collection = 'donations' AND deleted_at IS NULL AND created_at >= ? ORDER BY created_at DESC, id DESC LIMIT 1500");
        $recentStmt->execute([$recentCutoff]);
        $donations=[];
        while($rawD=$recentStmt->fetchColumn()){
            $decD=json_decode((string)$rawD,true);
            if(is_array($decD) && empty($decD['deleted_at']))$donations[]=$decD;
        }
        $donMap=$this->store->summariesByIds('donations',array_keys($returnedShipmentsByDon));
        $neededConIds=[];
        foreach($donations as $d){
            $donMap[$d['id']]=$d;
            if(!empty($d['contact_id']))$neededConIds[]=(string)$d['contact_id'];
        }
        foreach($donMap as $d){
            if(!empty($d['contact_id']))$neededConIds[]=(string)$d['contact_id'];
        }
        $contacts=$this->store->summariesByIds('contacts',$neededConIds);

        $changes=[];
        $createdCount=0;
        $queuedContacts=[];

        // Auto-queue returned shipments that do not yet have an active task
        foreach($returnedShipmentsByDon as $donId=>$retShip){
            if(isset($activeShipmentDonIds[$donId]) || isset($activeTaskDonIds[$donId]))continue;
            $d=$donMap[$donId]??null;
            if(!$d || ($d['status']??'')==='cancelled')continue;
            $cid=(string)($d['contact_id']??'');
            if($cid!=='' && isset($activeReturnContactIds[$cid]))continue;
            $trk=trim((string)($retShip['tracking_no']??''));
            $changes=array_merge($changes,$this->buildAutoTaskChange(
                '📦 พัสดุตีกลับ: โทรขอที่อยู่จัดส่งใหม่'.($trk!==''?" ({$trk})":''),
                $cid,
                $actorId,
                'urgent',
                'พัสดุตีกลับ ต้องโทรสอบถามและยืนยันที่อยู่จัดส่งใหม่',
                $now,
                $donId
            ));
            $trackedDonIds[$donId]=true;
            if($cid!=='')$activeReturnContactIds[$cid]=true;
            $createdCount++;
        }

        foreach($donations as $d){
            if(($d['status']??'')==='cancelled')continue;
            $donId=(string)$d['id'];
            $cid=(string)($d['contact_id']??'');
            if(isset($trackedDonIds[$donId]) || isset($activeShipmentDonIds[$donId]))continue;
            if($cid!=='' && (isset($activeTaskContactIds[$cid]) || isset($queuedContacts[$cid])))continue;

            $con=$cid!==''?($contacts[$cid]??null):null;
            $cName=(string)($con['name']??'ผู้บริจาค');
            $cPhone=trim((string)($con['phone']??''));
            $cAddr=trim((string)($con['address']??''));
            $hasAddr=$cAddr!=='';

            $hStatus=(string)($d['hadeeya_status']??'');
            $hId=trim((string)($d['hadeeya_id']??''));
            $hQty=max(1,(int)($d['hadeeya_qty']??1));
            $hName=$hId!==''?($hadeeyas[$hId]??'ของฮาดียะห์'):'';

            $missingAddr=(!$hasAddr) && !$this->isDonationNoShipping($hStatus) && !($hStatus==='' && $hId==='');
            $missingHad=$this->isDonationPendingFollowUp($hStatus,$hId,false);
            if(!$missingAddr && !$missingHad)continue;

            $amtFmt=number_format(((int)($d['amount_satang']??0))/100,2);
            if($hName!=='' && !$hasAddr && !$this->isDonationNoShipping($hStatus)){
                $tTitle="📞 โทรขอที่อยู่จัดส่งฮาดียะห์: {$hName} ({$cName})";
                $tPriority='high';
            } elseif($this->isDonationPendingFollowUp($hStatus,$hId)){
                $tTitle="📞 โทรติดต่อยืนยันข้อมูลและฮาดียะห์: {$cName} (฿{$amtFmt})";
                $tPriority='normal';
            } else {
                $tTitle="📞 โทรสอบถามที่อยู่และข้อมูลฮาดียะห์: {$cName} (฿{$amtFmt})";
                $tPriority='normal';
            }
            $noteParts=array_filter([
                "ยอดบริจาค: ฿{$amtFmt}",
                $hName!==''?"ขอรับฮาดียะห์: {$hName} ({$hQty} ชิ้น)":($hStatus==='contacting'?'ระบุ: อยู่ระหว่างการติดต่อ':''),
                $cPhone!==''?"โทร: {$cPhone}":'',
                $hasAddr?"ที่อยู่: {$cAddr}":'⚠️ ยังไม่มีที่อยู่จัดส่งในระบบ',
            ]);
            $changes=array_merge($changes,$this->buildAutoTaskChange(
                $tTitle,
                $cid,
                $actorId,
                $tPriority,
                implode(' | ',$noteParts),
                $now,
                $donId
            ));
            if($cid!=='')$queuedContacts[$cid]=true;
            $createdCount++;
            if($createdCount>=200)break;
        }

        if($changes){
            $this->store->transact($changes);
        }
        return $createdCount;
    }
    private function callcenterSync(string $method): never {
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        $this->auth->require('tasks','write');
        $createdCount=$this->syncIncompleteDonationsInternal();
        crm_json([
            'ok'=>true,
            'created_count'=>$createdCount,
            'message'=>$createdCount>0?"ดึงรายการข้อมูลไม่ครบเข้าคิว Call Center เพิ่ม {$createdCount} รายการ":"ข้อมูลในคิวเป็นปัจจุบันแล้ว ไม่พบรายการตกหล่นเพิ่มเติม",
        ]);
    }
    private function importContacts(string $method): never {
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        $this->auth->require('contacts','write');
        $body=crm_input();
        $actorId=$this->auth->current()['id'];
        $mode=trim((string)($body['mode']??'upsert'));
        $defaultType=trim((string)($body['default_type']??'donor'));
        $defaultTag=trim((string)($body['default_tag']??''));

        $items=[];
        if(isset($body['items']) && is_array($body['items'])){
            $items=$body['items'];
        } elseif(isset($body['raw_text']) && is_string($body['raw_text'])){
            $items=Importer::parseRaw($body['raw_text']);
        }
        if(!$items){
            throw new InvalidArgumentException('ไม่พบข้อมูลสำหรับนำเข้า กรุณาตรวจสอบไฟล์หรือข้อความที่วาง');
        }
        if(count($items)>3000){
            throw new InvalidArgumentException('จำนวนต่อรอบเกิน 3,000 รายการ กรุณานำเข้าผ่านหน้าจอเว็บเพื่อให้ระบบแบ่งชุดอัตโนมัติ');
        }

        $stats=Importer::importContacts($this->store,$items,$actorId,$mode,$defaultType,$defaultTag);
        if(($stats['created']+$stats['updated'])>0){
            $this->store->transact([$this->auditChange('contacts','batch_import','imported_'.$stats['created'].'_updated_'.$stats['updated'])]);
        }

        crm_json([
            'ok'=>true,
            'stats'=>$stats,
        ]);
    }
    private function listStockLotsEnriched(): array {
        $q=mb_strtolower(trim((string)($_GET['q']??'')),'UTF-8');
        $campaignId=trim((string)($_GET['campaign_id']??''));
        if($campaignId==='0'||$campaignId==='all')$campaignId='';
        $page=max(1,(int)($_GET['page']??1));
        $perPage=max(1,min(100,(int)($_GET['limit']??20)));

        $hadeeyaMap=[];
        foreach($this->store->summaries('hadeeya') as $h){
            $hadeeyaMap[(string)$h['id']]=[
                'name'=>(string)($h['name']??''),
                'sku'=>(string)($h['sku']??''),
                'active'=>(string)($h['active']??'1'),
            ];
        }

        $campaignName='รวมทุกแคมเปญ';
        $camExplicitHadSet=[];
        if($campaignId!==''){
            $camRec=$this->store->read('campaigns',$campaignId);
            if($camRec && empty($camRec['deleted_at'])){
                $campaignName=(string)($camRec['name']??$campaignId);
                foreach(($camRec['linked_hadeeya_ids']??[]) as $lhid){
                    $camExplicitHadSet[(string)$lhid]=true;
                }
            }
        }

        $matched=[];
        $sumReceived=0;
        $sumUsed=0;
        $sumRemaining=0;
        $positiveItems=0;

        foreach($this->store->summaries('stock_lots') as $lot){
            $hid=(string)($lot['hadeeya_id']??'');
            $hMeta=$hadeeyaMap[$hid]??['name'=>'','sku'=>'','active'=>'1'];

            if($campaignId!==''){
                $cids=isset($lot['campaign_ids'])&&is_array($lot['campaign_ids'])?$lot['campaign_ids']:[];
                $lids=isset($lot['linked_campaign_ids'])&&is_array($lot['linked_campaign_ids'])?$lot['linked_campaign_ids']:[];
                $byC=isset($lot['by_campaign'])&&is_array($lot['by_campaign'])?$lot['by_campaign']:[];
                $isMatch=(($lot['campaign_id']??'')===$campaignId)
                    || isset($camExplicitHadSet[$hid])
                    || in_array($campaignId,$lids,true)
                    || in_array($campaignId,$cids,true)
                    || isset($byC[$campaignId]);
                if(!$isMatch)continue;
            }

            if($q!==''){
                $hay=mb_strtolower(implode(' ',[
                    (string)($lot['lot_code']??''),
                    (string)($lot['location']??''),
                    $hMeta['name'],
                    $hMeta['sku'],
                ]),'UTF-8');
                if(!str_contains($hay,$q))continue;
            }

            $remQty=(int)($lot['quantity']??0);
            $recvTotal=(int)($lot['received_total']??$remQty);
            $usedTotal=(int)($lot['used_total']??0);

            if($campaignId!==''){
                $tuple=$lot['by_campaign'][$campaignId]??null;
                if(is_array($tuple)){
                    $reqQty=(int)($tuple[0]??0);
                    $recvQty=(int)($tuple[1]??0);
                    $usedQty=(int)($tuple[2]??0);
                } else {
                    $reqQty=0;
                    $recvQty=(($lot['campaign_id']??'')===$campaignId)?$recvTotal:0;
                    $usedQty=0;
                }
                // Show total intake if received in an earlier shared pool so stock context is clear
                $lot['received_qty']=$recvQty;
                $lot['used_qty']=$usedQty;
                $lot['req_qty']=$reqQty;
            } else {
                $lot['received_qty']=$recvTotal;
                $lot['used_qty']=$usedTotal;
                $lot['req_qty']=0;
            }

            $lot['received_total']=$recvTotal;
            $lot['used_total']=$usedTotal;
            $lot['hadeeya_name']=$hMeta['name'];
            $lot['hadeeya_sku']=$hMeta['sku'];

            unset($lot['by_campaign'],$lot['campaign_ids'],$lot['linked_campaign_ids']);

            $sumReceived+=(int)$lot['received_qty'];
            $sumUsed+=(int)$lot['used_qty'];
            $sumRemaining+=$remQty;
            if($remQty>0)$positiveItems++;

            $matched[]=$lot;
        }

        $total=count($matched);
        $pages=max(1,(int)ceil($total/$perPage));
        $safePage=min($page,$pages);
        $offset=($safePage-1)*$perPage;

        return [
            'items'=>array_slice($matched,$offset,$perPage),
            'total'=>$total,
            'page'=>$safePage,
            'pages'=>$pages,
            'report_summary'=>[
                'campaign_id'=>$campaignId,
                'campaign_name'=>$campaignName,
                'total_items'=>$total,
                'positive_items'=>$positiveItems,
                'sum_received'=>$sumReceived,
                'sum_used'=>$sumUsed,
                'sum_remaining'=>$sumRemaining,
            ],
        ];
    }
    private function campaignHadeeya(string $method): never {
        if($method==='GET'){
            $this->auth->require('campaigns','read');
            $cid=trim((string)($_GET['campaign_id']??''));
            $cam=$cid!==''?$this->store->read('campaigns',$cid):null;
            if(!$cam||!empty($cam['deleted_at']))crm_json(['error'=>'ไม่พบโครงการ'],404);
            $ids=isset($cam['linked_hadeeya_ids'])&&is_array($cam['linked_hadeeya_ids'])?array_values($cam['linked_hadeeya_ids']):[];
            crm_json(['ok'=>true,'campaign_id'=>$cid,'campaign_name'=>$cam['name']??'','linked_hadeeya_ids'=>$ids]);
        }
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        $this->auth->require('campaigns','write');
        $body=crm_input();
        $cid=trim((string)($body['campaign_id']??''));
        $cam=$cid!==''?$this->store->read('campaigns',$cid):null;
        if(!$cam||!empty($cam['deleted_at']))crm_json(['error'=>'ไม่พบโครงการ'],404);
        $rawIds=isset($body['hadeeya_ids'])&&is_array($body['hadeeya_ids'])?$body['hadeeya_ids']:[];
        $cleanIds=array_values(array_unique(array_filter(array_map('strval',$rawIds),fn($x)=>$x!=='')));

        $now=crm_now();
        $prevVer=(int)$cam['version'];
        $cam['linked_hadeeya_ids']=$cleanIds;
        $cam['linked_hadeeya_count']=count($cleanIds);
        $cam['updated_at']=$now;
        $cam['version']=$prevVer+1;

        $changes=[
            ['collection'=>'campaigns','id'=>$cid,'record'=>$cam,'summary'=>Schema::summary('campaigns',$cam),'expected_version'=>$prevVer],
            $this->auditChange('campaigns',$cid,'linked_hadeeya_'.count($cleanIds)),
        ];
        $this->store->transact($changes);
        crm_json(['ok'=>true,'linked_hadeeya_count'=>count($cleanIds)]);
    }
    private function listInventoryMovesEnriched(): array {
        $q=mb_strtolower(trim((string)($_GET['q']??'')),'UTF-8');
        $movFilter=trim((string)($_GET['movement']??($_GET['status']??'')));
        $campaignId=trim((string)($_GET['campaign_id']??''));
        if($campaignId==='0'||$campaignId==='all')$campaignId='';
        $dateFrom=isset($_GET['date_from'])&&preg_match('/^\d{4}-\d\d-\d\d$/',(string)$_GET['date_from'])?(string)$_GET['date_from']:'';
        $dateTo=isset($_GET['date_to'])&&preg_match('/^\d{4}-\d\d-\d\d$/',(string)$_GET['date_to'])?(string)$_GET['date_to']:'';
        $page=max(1,(int)($_GET['page']??1));
        $perPage=max(1,min(100,(int)($_GET['limit']??20)));

        $hadeeyaMap=[];
        foreach($this->store->summaries('hadeeya') as $h){
            $hadeeyaMap[(string)$h['id']]=[
                'name'=>(string)($h['name']??''),
                'sku'=>(string)($h['sku']??''),
            ];
        }
        $lotMap=[];
        foreach($this->store->summaries('stock_lots') as $l){
            $lotMap[(string)$l['id']]=[
                'lot_code'=>(string)($l['lot_code']??''),
                'hadeeya_id'=>(string)($l['hadeeya_id']??''),
                'campaign_id'=>(string)($l['campaign_id']??''),
            ];
        }
        $campaignMap=[];
        foreach($this->store->summaries('campaigns') as $c){
            $campaignMap[(string)$c['id']]=(string)($c['name']??$c['id']);
        }

        $matched=[];
        $sumReceiveQty=0;
        $sumIssueQty=0;
        $receiveCount=0;
        $issueCount=0;

        foreach($this->store->summaries('inventory_moves') as $m){
            $lotId=(string)($m['lot_id']??'');
            $lotInfo=$lotMap[$lotId]??null;
            $hid=(string)($m['hadeeya_id']??($lotInfo['hadeeya_id']??''));
            $hInfo=$hadeeyaMap[$hid]??null;

            $hName=trim((string)($m['hadeeya_name']??($hInfo['name']??'')));
            $hSku=trim((string)($m['hadeeya_sku']??($hInfo['sku']??'')));
            $camId=trim((string)($m['campaign_id']??($lotInfo['campaign_id']??'')));
            $camName=$camId!==''?($campaignMap[$camId]??''):'';
            $lotDisp=trim((string)($m['lot_display']??''));
            if($lotDisp==='')$lotDisp=$lotInfo['lot_code']??($lotId!==''?$lotId:substr((string)$m['id'],0,10));
            $moveDate=substr((string)(($m['move_date']??'')!==''?$m['move_date']:($m['created_at']??'')),0,10);
            $movType=(string)($m['movement']??'receive');

            if($movFilter!=='' && $movType!==$movFilter)continue;
            if($campaignId!=='' && $camId!==$campaignId)continue;
            if($dateFrom!=='' && ($moveDate==='' || $moveDate<$dateFrom))continue;
            if($dateTo!=='' && ($moveDate==='' || $moveDate>$dateTo))continue;

            if($q!==''){
                $hay=mb_strtolower(implode(' ',[
                    $lotDisp,
                    $hSku,
                    $hName,
                    $camName,
                    (string)($m['reason']??''),
                ]),'UTF-8');
                if(!str_contains($hay,$q))continue;
            }

            $qty=(int)($m['quantity']??0);
            if($movType==='receive'){
                $sumReceiveQty+=$qty;
                $receiveCount++;
            } elseif($movType==='issue'){
                $sumIssueQty+=$qty;
                $issueCount++;
            }

            $m['lot_display']=$lotDisp;
            $m['hadeeya_id']=$hid;
            $m['hadeeya_name']=$hName;
            $m['hadeeya_sku']=$hSku;
            $m['campaign_id']=$camId;
            $m['campaign_name']=$camName;
            $m['move_date']=$moveDate;
            $matched[]=$m;
        }

        // Order newest first: move_date DESC, legacy_lot_no DESC, created_at DESC
        usort($matched,static function(array $a,array $b): int {
            $cmp=strcmp((string)($b['move_date']??''),(string)($a['move_date']??''));
            if($cmp!==0)return $cmp;
            $la=(int)($a['legacy_lot_no']??0);
            $lb=(int)($b['legacy_lot_no']??0);
            if($la!==$lb)return $lb<=>$la;
            return strcmp((string)($b['created_at']??''),(string)($a['created_at']??''));
        });

        $total=count($matched);
        $pages=max(1,(int)ceil($total/$perPage));
        $safePage=min($page,$pages);
        $offset=($safePage-1)*$perPage;

        return [
            'items'=>array_slice($matched,$offset,$perPage),
            'total'=>$total,
            'page'=>$safePage,
            'pages'=>$pages,
            'moves_summary'=>[
                'total_moves'=>$total,
                'receive_count'=>$receiveCount,
                'receive_qty'=>$sumReceiveQty,
                'issue_count'=>$issueCount,
                'issue_qty'=>$sumIssueQty,
                'campaign_name'=>$campaignId!==''?($campaignMap[$campaignId]??$campaignId):'รวมทุกแคมเปญ',
            ],
        ];
    }
    private function importHadeeya(string $method): never {
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        $this->auth->require('hadeeya','write');
        @ini_set('memory_limit','1024M');
        @set_time_limit(300);
        $raw=file_get_contents('php://input');
        if($raw===false || strlen($raw)>64*1024*1024){
            crm_json(['error'=>'ขนาดไฟล์เกิน 64 MB กรุณาใช้คำสั่ง php scripts/import-hadeeya.php สำหรับไฟล์ขนาดใหญ่'],413);
        }
        $body=json_decode($raw,true);
        if(!is_array($body)){
            crm_json(['error'=>'รูปแบบข้อมูล JSON ไม่ถูกต้อง'],422);
        }
        $actorId=$this->auth->current()['id'];
        $stats=Importer::importHadeeyaPayload($this->store,$body,$actorId);
        $this->store->transact([$this->auditChange('hadeeya','hadeeya_v2_import','imported_hadeeya_'.$stats['hadeeya_upserted'].'_lots_'.$stats['stock_lots_upserted'])]);
        crm_json([
            'ok'=>true,
            'stats'=>$stats,
        ]);
    }
    private function watchImport(string $method): never {
        if($method==='GET'){
            $this->auth->require('contacts','read');
            crm_json(['ok'=>true,'status'=>Importer::getWatchStatus($this->store)]);
        }
        if($method!=='POST')crm_json(['error'=>'Method not allowed'],405);
        $this->auth->require('contacts','write');
        $body=crm_input();
        $op=trim((string)($body['op']??'tick'));
        if($op==='save_settings'){
            $status=Importer::saveWatchSettings($this->store,$body);
            crm_json(['ok'=>true,'status'=>$status]);
        }
        $actorId=$this->auth->current()['id'];
        $res=Importer::scanWatchFolder($this->store,$actorId,$op==='scan');
        if(($res['created']+$res['updated'])>0){
            $this->store->transact([$this->auditChange('contacts','auto_watch_import','auto_imported_'.$res['created'].'_updated_'.$res['updated'])]);
        }
        crm_json(['ok'=>true]+$res);
    }
    private function httpPostJson(string $url,string $bodyJson): array {
        if(function_exists('curl_init')){
            $ch=\curl_init($url);
            \curl_setopt_array($ch,[
                CURLOPT_POST=>true,
                CURLOPT_RETURNTRANSFER=>true,
                CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
                CURLOPT_POSTFIELDS=>$bodyJson,
                CURLOPT_TIMEOUT=>12,
                CURLOPT_CONNECTTIMEOUT=>5,
                CURLOPT_SSL_VERIFYPEER=>false,
            ]);
            $resp=\curl_exec($ch);
            $code=(int)\curl_getinfo($ch,CURLINFO_HTTP_CODE);
            $err=\curl_error($ch);
            \curl_close($ch);
            return [$resp,$code,$err];
        }
        $ctx=stream_context_create([
            'http'=>[
                'method'=>'POST',
                'header'=>"Content-Type: application/json\r\nAccept: application/json\r\n",
                'content'=>$bodyJson,
                'timeout'=>12,
                'ignore_errors'=>true,
            ],
            'ssl'=>[
                'verify_peer'=>false,
                'verify_peer_name'=>false,
            ],
        ]);
        $resp=@file_get_contents($url,false,$ctx);
        $code=0;
        if(isset($http_response_header)&&is_array($http_response_header)){
            foreach($http_response_header as $hdr){
                if(preg_match('#^HTTP/\S+\s+(\d{3})#',$hdr,$m))$code=(int)$m[1];
            }
        }
        $err=$resp===false?(error_get_last()['message']??'Stream request failed'):'';
        return [$resp,$code,$err];
    }
}
