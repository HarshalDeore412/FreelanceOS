<?php
require __DIR__.'/includes/bootstrap.php';
require __DIR__.'/includes/billing.php';
require_login();
require_permission('view');
$workspaceId=current_workspace_id();
$id=filter_var($_GET['id']??$_POST['quotation_id']??null,FILTER_VALIDATE_INT);
if(!$id){http_response_code(404);exit('Quotation not found.');}
$qs=$pdo->prepare('SELECT * FROM quotations WHERE id=? AND workspace_id=? LIMIT 1');
$qs->execute([$id,$workspaceId]);$quote=$qs->fetch();
if(!$quote){http_response_code(404);exit('Quotation not found.');}
if($quote['status']!=='draft'){http_response_code(403);exit('Only draft quotations can be edited.');}
require_permission('update');
$profileStmt=$pdo->prepare('SELECT * FROM business_profiles WHERE workspace_id=? LIMIT 1');
$profileStmt->execute([$workspaceId]);$profile=$profileStmt->fetch();
if(!$profile){http_response_code(503);exit('Configure Business Settings first.');}
$clientStmt=$pdo->prepare('SELECT id,name,company,email,phone,address,gstin,country_code,state_region,state_code FROM clients WHERE workspace_id=? ORDER BY name');
$clientStmt->execute([$workspaceId]);$clients=$clientStmt->fetchAll();
$itemStmt=$pdo->prepare('SELECT * FROM quotation_items WHERE quotation_id=? ORDER BY sort_order,id');
$itemStmt->execute([$id]);$existingItems=$itemStmt->fetchAll();
$taxDefaults=['CGST'=>0.0,'SGST'=>0.0,'IGST'=>0.0,'VAT'=>0.0,'OTHER'=>0.0];
$taxStmt=$pdo->prepare('SELECT component_code,rate FROM business_tax_rates WHERE workspace_id=? AND is_active=1');
$taxStmt->execute([$workspaceId]);
foreach($taxStmt->fetchAll() as $r){if(array_key_exists($r['component_code'],$taxDefaults))$taxDefaults[$r['component_code']]=(float)$r['rate'];}
$taxDefaults['CGST_SGST']=$taxDefaults['CGST']+$taxDefaults['SGST'];
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 $clientId=filter_var($_POST['client_id']??null,FILTER_VALIDATE_INT);
 $currency=(string)($_POST['currency']??'');
 $taxInclusive=(string)($_POST['tax_inclusive']??'');
 $issueDate=(string)($_POST['issue_date']??'');
 $validUntil=(string)($_POST['valid_until']??'');
 $terms=trim((string)($_POST['terms']??''));$notes=trim((string)($_POST['notes']??''));
 $descriptions=$_POST['item_description']??[];$hsns=$_POST['item_hsn_sac']??[];$quantities=$_POST['item_quantity']??[];$units=$_POST['item_unit']??[];
 $prices=$_POST['item_price']??[];$discounts=$_POST['item_discount']??[];$taxRates=$_POST['item_tax']??[];$components=$_POST['item_tax_component']??[];
 $clientFind=$pdo->prepare('SELECT id,name,company,email,phone,address,gstin,country_code,state_region,state_code FROM clients WHERE id=? AND workspace_id=?');
 $clientFind->execute([(int)$clientId,$workspaceId]);$client=$clientFind->fetch();
 if(!$clientId||!$client)$error='Choose a valid client from this workspace.';
 elseif(!in_array($currency,['INR','USD','GBP','EUR','AUD'],true))$error='Choose a supported currency.';
 elseif(!in_array($taxInclusive,['0','1'],true))$error='Choose a valid tax pricing mode.';
 elseif(in_array($profile['tax_registration_type'],['regular','composition'],true)&&$profile['country_code']==='IN'&&(!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',$profile['gstin']??'')||!preg_match('/^[0-9]{2}$/',$profile['state_code']??'')||substr((string)$profile['gstin'],0,2)!==(string)$profile['state_code']))$error='Complete a format-correct GSTIN and matching two-digit supplier state code in Business Settings.';
 elseif($profile['country_code']==='IN'&&$profile['tax_registration_type']==='unregistered'&&in_array(($quote['document_type']??''),['tax_invoice','bill_of_supply'],true))$error='The current unregistered business profile is not compatible with this GST document type.';
 elseif(($quote['document_type']??'')==='tax_invoice'&&$profile['country_code']==='IN'&&$profile['tax_registration_type']!=='regular')$error='A GST Tax Invoice requires the current business profile to have regular GST registration.';
 elseif(($quote['document_type']??'')==='tax_invoice'&&($quote['supply_type']??'')==='non_gst')$error='A non-GST supply must not be classified as a GST Tax Invoice.';
 elseif($profile['country_code']==='IN'&&$profile['tax_registration_type']==='regular'&&($quote['document_type']??'')==='commercial_invoice'&&($quote['supply_type']??'')!=='non_gst')$error='A regular Indian GST business must use a Tax Invoice or Bill of Supply for GST supplies.';
 elseif($profile['country_code']==='IN'&&$profile['tax_registration_type']==='regular'&&((($quote['supply_type']??'')==='domestic'&&($quote['document_type']??'')!=='tax_invoice')||(in_array(($quote['supply_type']??''),['exempt','nil_rated'],true)&&($quote['document_type']??'')!=='bill_of_supply')||(($quote['supply_type']??'')==='non_gst'&&($quote['document_type']??'')!=='commercial_invoice')||(($quote['supply_type']??'')==='export'&&($quote['document_type']??'')!=='export_invoice')))$error='The saved document type does not match its GST supply category for the current business profile.';
 elseif(($quote['document_type']??'')==='bill_of_supply'&&!($profile['tax_registration_type']==='composition'||($profile['tax_registration_type']==='regular'&&in_array(($quote['supply_type']??''),['exempt','nil_rated'],true))))$error='The current business profile and supply type are not compatible with this Bill of Supply.';
 elseif(($quote['document_type']??'')==='tax_invoice'&&$profile['country_code']==='IN'&&(empty($quote['place_of_supply'])||empty($quote['place_of_supply_code'])))$error='This GST Tax Invoice quotation needs a place of supply and state code before it can be edited.';
 elseif($client['country_code']==='IN'&&!empty($client['gstin'])&&(!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',strtoupper((string)$client['gstin']))||(!empty($client['state_code'])&&substr(strtoupper((string)$client['gstin']),0,2)!==$client['state_code'])))$error='The recipient GSTIN must use the correct 15-character format and match the client state code.';
 elseif(!valid_date_or_empty($issueDate)||$issueDate==='')$error='Enter a valid issue date.';
 elseif($validUntil!==''&&(!valid_date_or_empty($validUntil)||$validUntil<$issueDate))$error='Validity date must be valid and on or after the issue date.';
 elseif(!is_array($descriptions)||count($descriptions)<1||count($descriptions)>30)$error='Add between 1 and 30 quotation items.';
 $items=[];
 if(!$error){
  foreach($descriptions as $i=>$raw){
   $description=trim((string)$raw);$hsn=trim((string)($hsns[$i]??''));$qty=trim((string)($quantities[$i]??'1'));$unit=trim((string)($units[$i]??'unit'))?:'unit';
   $price=trim((string)($prices[$i]??'0'));$discount=trim((string)($discounts[$i]??'0'));$rate=trim((string)($taxRates[$i]??'0'));$component=(string)($components[$i]??'NONE');
   if($description===''&&$price===''&&$qty==='')continue;
   if($description===''||strlen($description)>500||strlen($hsn)>20||!is_numeric($qty)||(float)$qty<=0||(float)$qty>1000000||!is_numeric($price)||(float)$price<0||(float)$price>999999999999||!is_numeric($discount)||(float)$discount<0||(float)$discount>100||!is_numeric($rate)||(float)$rate<0||(float)$rate>100||!in_array($component,['NONE','CGST_SGST','IGST','VAT','OTHER'],true)){$error='Check item descriptions, quantities, prices, discounts and tax details.';break;}
   try{$calc=billingCalculateLine(round((float)$qty,3),round((float)$price,2),round((float)$discount,4),round((float)$rate,4),(bool)$taxInclusive,$component);}
   catch(InvalidArgumentException $e){$error=$e->getMessage();break;}
   if(!empty($quote['reverse_charge'])&&$component!=='NONE'){$error='For reverse-charge documents, tax must not be added as tax collected by the supplier. Use No tax.';break;}
   if(($quote['supply_type']??'')==='non_gst'&&$component!=='NONE'){$error='Non-GST supplies cannot have tax added in this document workflow.';break;}
   if($profile['country_code']==='IN'&&($quote['document_type']??'')==='export_invoice'&&$profile['tax_registration_type']==='regular'&&!in_array($component,['IGST','NONE'],true)){$error='Indian export invoices may use IGST or No tax treatment, not CGST + SGST/VAT/Other.';break;}
   if(($quote['document_type']??'')==='bill_of_supply'&&$component!=='NONE'){$error='Bill of Supply documents cannot separately charge GST.';break;}
   if($profile['country_code']==='IN'&&in_array($profile['tax_registration_type'],['unregistered','composition'],true)&&$component!=='NONE'){$error='Unregistered and composition Indian businesses cannot separately charge GST. Use No tax.';break;}
   if($profile['country_code']==='IN'&&($quote['document_type']??'')==='tax_invoice'&&$profile['tax_registration_type']==='regular'){
    if(in_array($component,['VAT','OTHER'],true)){$error='Indian GST Tax Invoices must use CGST + SGST, IGST or No tax.';break;}
    if(($quote['supply_type']??'')==='domestic'&&(float)$rate>0){$expected=$quote['place_of_supply_code']===$profile['state_code']?'CGST_SGST':'IGST';if($component!==$expected){$error='Tax component does not match the saved supplier and place-of-supply state codes. Use '.$expected.'.';break;}}
   }
   $items[]=array_merge($calc,['description'=>$description,'hsn_sac'=>$hsn,'quantity'=>round((float)$qty,3),'unit'=>$unit,'unit_price'=>round((float)$price,2),'discount_percent'=>round((float)$discount,4)]);
  }
  if(!$items&&!$error)$error='Add at least one complete quotation item.';
 }
 $summary=billingSummarizeLines($items);
 if(!$error){
  try{
   $pdo->beginTransaction();
   $lock=$pdo->prepare('SELECT status,quotation_number FROM quotations WHERE id=? AND workspace_id=? FOR UPDATE');
   $lock->execute([$id,$workspaceId]);$locked=$lock->fetch();
   if(!$locked||$locked['status']!=='draft')throw new RuntimeException('This quotation is no longer a draft and cannot be edited.');
   $businessSnapshot=['legal_name'=>$profile['legal_name'],'display_name'=>$profile['display_name'],'email'=>$profile['email'],'phone'=>$profile['phone'],'website'=>$profile['website'],'address_line1'=>$profile['address_line1'],'address_line2'=>$profile['address_line2'],'city'=>$profile['city'],'state_region'=>$profile['state_region'],'state_code'=>$profile['state_code'],'postal_code'=>$profile['postal_code'],'country_code'=>$profile['country_code'],'gstin'=>$profile['gstin'],'pan'=>$profile['pan'],'tax_registration_type'=>$profile['tax_registration_type'],'tax_inclusive'=>(int)$taxInclusive];
   $clientSnapshot=['name'=>$client['name'],'company'=>$client['company'],'email'=>$client['email'],'phone'=>$client['phone'],'address'=>$client['address'],'gstin'=>$client['gstin'],'country_code'=>$client['country_code'],'state_region'=>$client['state_region'],'state_code'=>$client['state_code']];
   $up=$pdo->prepare('UPDATE quotations SET client_id=?,currency=?,tax_inclusive=?,issue_date=?,valid_until=?,subtotal=?,discount_total=?,tax_total=?,grand_total=?,terms=?,notes=?,business_snapshot=?,client_snapshot=? WHERE id=? AND workspace_id=? AND status=\'draft\'');
   $up->execute([$clientId,$currency,(int)$taxInclusive,$issueDate,$validUntil?:null,round($summary['subtotal'],2),round($summary['discount_total'],2),round($summary['tax_total'],2),round($summary['grand_total'],2),$terms?:null,$notes?:null,json_encode($businessSnapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),json_encode($clientSnapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$id,$workspaceId]);
   $pdo->prepare('DELETE FROM quotation_items WHERE quotation_id=?')->execute([$id]);
   $insert=$pdo->prepare('INSERT INTO quotation_items(quotation_id,description,hsn_sac,quantity,unit,unit_price,discount_percent,discount_amount,tax_rate,tax_component,taxable_amount,tax_amount,line_total,sort_order) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
   foreach($items as $n=>$it)$insert->execute([$id,$it['description'],$it['hsn_sac']?:null,$it['quantity'],$it['unit'],$it['unit_price'],$it['discount_percent'],$it['discount_amount'],$it['tax_rate'],$it['tax_component'],$it['taxable_amount'],$it['tax_amount'],$it['line_total'],$n]);
   log_activity($pdo,'update','quotation',$id,'Updated draft quotation '.$locked['quotation_number'],['total'=>round($summary['grand_total'],2),'currency'=>$currency]);
   $pdo->commit();flash('Quotation '.$locked['quotation_number'].' updated.');header('Location: quotation_view.php?id='.$id);exit;
  }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[FreelanceOS] Quotation update failed: '.$e->getMessage());$error=$e instanceof RuntimeException?$e->getMessage():'Could not update quotation. Check the server log.';}
 }
}
$flash=get_flash();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Edit <?=e($quote['quotation_number'])?> · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><script defer src="assets/js/app.js"></script></head><body><div class="layout"><aside class="sidebar"><a class="brand" href="index.php"><span class="brand-mark">F</span><span>FreelanceOS<small>WORKSPACE</small></span></a><nav><a href="index.php">▦ <span>Dashboard</span></a><a href="manage.php?module=leads">◎ <span>Leads</span></a><a href="manage.php?module=clients">♙ <span>Clients</span></a><a href="manage.php?module=projects">▤ <span>Projects</span></a><a href="manage.php?module=tasks">☑ <span>Tasks</span></a><a class="active" href="quotations.php">▧ <span>Quotations</span></a><a href="invoices.php">▤ <span>Invoices</span></a></nav></aside><main class="main"><header class="topbar"><div><p class="eyebrow">BILLING / QUOTATION</p><h1>Edit <?=e($quote['quotation_number'])?></h1><p class="muted">Changes are allowed while the quotation remains a draft.</p></div><a class="btn secondary" href="quotation_view.php?id=<?=$id?>">Cancel editing</a></header>
<?php if($error):?><div class="alert error" role="alert"><?=e($error)?></div><?php endif;?>
<section class="panel"><form method="post"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="quotation_id" value="<?=$id?>"><div class="form-grid"><div class="field"><label>Client *</label><select name="client_id" required><?php foreach($clients as $c):?><option value="<?=$c['id']?>" <?=$quote['client_id']==$c['id']?'selected':''?>><?=e($c['company']?$c['company'].' — '.$c['name']:$c['name'])?></option><?php endforeach;?></select></div><div class="field"><label>Currency</label><select name="currency"><?php foreach(['INR','USD','GBP','EUR','AUD'] as $cur):?><option <?=$quote['currency']===$cur?'selected':''?>><?=$cur?></option><?php endforeach;?></select></div><div class="field"><label>Tax pricing</label><select name="tax_inclusive"><option value="1" <?=$quote['tax_inclusive']?'selected':''?>>Tax-inclusive</option><option value="0" <?=!$quote['tax_inclusive']?'selected':''?>>Tax-exclusive</option></select></div><div class="field"><label>Issue date *</label><input type="date" name="issue_date" value="<?=e($quote['issue_date'])?>" required></div><div class="field"><label>Valid until</label><input type="date" name="valid_until" value="<?=e($quote['valid_until']??'')?>"></div></div>
<div class="quotation-items-head"><h3>Line items</h3><button class="btn secondary small" type="button" id="add-item">＋ Add item</button></div><div class="quotation-items-wrap"><table class="quotation-items-table"><thead><tr><th>Description</th><th>HSN / SAC</th><th>Qty</th><th>Unit</th><th>Unit price</th><th>Discount %</th><th>Tax type</th><th>Rate %</th><th></th></tr></thead><tbody id="items"><?php foreach($existingItems as $it):?><tr class="item-row"><td><input name="item_description[]" maxlength="500" value="<?=e($it['description'])?>" required></td><td><input name="item_hsn_sac[]" maxlength="20" value="<?=e($it['hsn_sac']??'')?>"></td><td><input name="item_quantity[]" type="number" min=".001" max="1000000" step=".001" value="<?=e($it['quantity'])?>" required></td><td><input name="item_unit[]" maxlength="40" value="<?=e($it['unit'])?>"></td><td><input name="item_price[]" type="number" min="0" step=".01" value="<?=e($it['unit_price'])?>" required></td><td><input name="item_discount[]" type="number" min="0" max="100" step=".0001" value="<?=e($it['discount_percent'])?>"></td><td><select name="item_tax_component[]"><?php foreach(['NONE'=>'No tax','CGST_SGST'=>'CGST + SGST','IGST'=>'IGST','VAT'=>'VAT','OTHER'=>'Other'] as $key=>$label):?><option value="<?=$key?>" <?=$it['tax_component']===$key?'selected':''?>><?=$label?></option><?php endforeach;?></select></td><td><input name="item_tax[]" type="number" min="0" max="100" step=".0001" value="<?=e($it['tax_rate'])?>"></td><td><button type="button" class="icon-button remove-item">×</button></td></tr><?php endforeach;?></tbody></table></div>
<div class="form-grid quotation-extra"><div class="field wide"><label>Terms and payment conditions</label><textarea name="terms" rows="3"><?=e($quote['terms'])?></textarea></div><div class="field wide"><label>Notes for client</label><textarea name="notes" rows="3"><?=e($quote['notes'])?></textarea></div></div><p class="muted small">Tax rates are editable. For CGST + SGST, enter the combined rate; it is split equally in the quotation.</p><div class="modal-actions"><a class="btn secondary" href="quotation_view.php?id=<?=$id?>">Cancel</a><button class="btn primary" type="submit">Save quotation changes</button></div></form></section></main></div>
<script>
document.addEventListener('DOMContentLoaded',function(){const body=document.getElementById('items'),add=document.getElementById('add-item');function refresh(){const rows=body.querySelectorAll('.item-row');rows.forEach(r=>{r.querySelector('.remove-item').disabled=rows.length===1;});}add.addEventListener('click',function(){if(body.querySelectorAll('.item-row').length>=30)return;const row=body.querySelector('.item-row').cloneNode(true);row.querySelectorAll('input').forEach(x=>{if(x.name==='item_quantity[]')x.value='1';else if(x.name==='item_unit[]')x.value='unit';else if(x.name==='item_price[]')x.value='0.00';else if(x.name==='item_tax[]'||x.name==='item_discount[]')x.value='0';else x.value='';});row.querySelector('select[name="item_tax_component[]"]').value='NONE';body.appendChild(row);refresh();});body.addEventListener('click',function(e){const b=e.target.closest('.remove-item');if(b&&body.querySelectorAll('.item-row').length>1){b.closest('.item-row').remove();refresh();}});refresh();});
</script></body></html>