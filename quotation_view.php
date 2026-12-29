<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_permission('view');
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id) { http_response_code(404); exit('Quotation not found.'); }
$stmt=$pdo->prepare('SELECT q.*,c.name AS client_name FROM quotations q JOIN clients c ON c.id=q.client_id AND c.workspace_id=q.workspace_id WHERE q.id=? AND q.workspace_id=? LIMIT 1');
$stmt->execute([$id,current_workspace_id()]);
$q=$stmt->fetch();
if (!$q) { http_response_code(404); exit('Quotation not found.'); }
$itemsStmt=$pdo->prepare('SELECT * FROM quotation_items WHERE quotation_id=? ORDER BY sort_order,id');
$itemsStmt->execute([$id]); $items=$itemsStmt->fetchAll();
$business=json_decode((string)$q['business_snapshot'],true) ?: [];
$client=json_decode((string)$q['client_snapshot'],true) ?: [];
$taxInclusive=$q['tax_inclusive']===null?null:(bool)$q['tax_inclusive'];
$taxBreakdown=['CGST'=>0.0,'SGST'=>0.0,'IGST'=>0.0,'VAT'=>0.0,'OTHER'=>0.0];
$taxableTotal=0.0;
foreach($items as $item){$taxableTotal+=(float)$item['taxable_amount'];$component=$item['tax_component']??'OTHER';$amount=(float)$item['tax_amount'];if($component==='CGST_SGST'){$cgst=round($amount/2,2);$taxBreakdown['CGST']+=$cgst;$taxBreakdown['SGST']+=$amount-$cgst;}elseif(isset($taxBreakdown[$component]))$taxBreakdown[$component]+=$amount;}
function qv($v){return e($v === null || $v === '' ? '—' : $v);}
function qamount($v,$currency){return e($currency).' '.number_format((float)$v,2);}
$addressParts=array_filter([$business['address_line1']??null,$business['address_line2']??null,$business['city']??null,$business['state_region']??null,$business['postal_code']??null,$business['country_code']??null]);
$clientAddress=array_filter([($client['address']??null),($client['email']??null),($client['phone']??null)]);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($q['quotation_number'])?> · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><style>
.document-shell{max-width:920px;margin:24px auto;background:#fff;padding:42px;border:1px solid #e5eaf0;border-radius:14px;color:#172033}
.document-top{display:flex;justify-content:space-between;gap:24px;border-bottom:2px solid #172033;padding-bottom:24px}
.document-brand h1{font-size:25px;margin:0 0 8px}.document-brand p,.document-meta p{margin:4px 0;color:#657286;font-size:12px}
.document-meta{text-align:right}.document-meta h2{font-size:22px;margin:0 0 8px;letter-spacing:1px}
.document-parties{display:grid;grid-template-columns:1fr 1fr;gap:32px;padding:26px 0}
.document-parties h3,.document-totals h3{font-size:10px;letter-spacing:1px;text-transform:uppercase;color:#78869a;margin:0 0 10px}
.document-parties strong{display:block;margin-bottom:8px;font-size:14px}.document-parties p{margin:5px 0;color:#526075;font-size:12px;line-height:1.5}
.prepared-contact{display:grid;grid-template-columns:58px minmax(0,1fr);gap:4px 10px;margin-top:10px;font-size:12px;line-height:1.5}.prepared-contact span:nth-child(odd){color:#8994a3}.prepared-contact span:nth-child(even){color:#344155;overflow-wrap:anywhere}
.document-table{width:100%;border-collapse:collapse;margin:12px 0 20px}.document-table th{background:#f2f5f8;color:#657286;text-transform:uppercase;font-size:10px;letter-spacing:.5px}.document-table td,.document-table th{padding:11px 9px;border-bottom:1px solid #e5eaf0;text-align:left;font-size:12px}.document-table td.num,.document-table th.num{text-align:right;white-space:nowrap}
.document-bottom{display:flex;justify-content:flex-end;margin-top:12px}.document-totals{width:290px;max-width:100%}
.document-totals table{width:100%;border-collapse:collapse}.document-totals td{padding:7px 0;font-size:12px;border-bottom:1px solid #edf0f3}.document-totals td:last-child{text-align:right}.document-totals tr:last-child td{font-size:17px;font-weight:700;border-bottom:0;padding-top:14px}
.document-extra{margin-top:28px;display:grid;gap:14px}.document-extra section{border:1px solid #e5eaf0;border-radius:8px;padding:13px 15px;break-inside:avoid}.document-extra h3{font-size:10px;letter-spacing:1px;text-transform:uppercase;color:#78869a;margin:0 0 7px}.document-extra p{white-space:pre-wrap;color:#526075;font-size:12px;line-height:1.6;margin:0}
.document-footer{display:flex;justify-content:space-between;align-items:center;gap:18px;margin-top:30px;padding-top:13px;border-top:1px solid #dce3eb;color:#78869a;font-size:10px;line-height:1.5}.document-footer strong{color:#344155;font-weight:600}.document-footer div:last-child{text-align:right}
.document-status{display:inline-block;border:1px solid #dbe3ed;border-radius:20px;padding:4px 9px;font-size:10px;text-transform:uppercase;letter-spacing:.5px}
.document-actions{max-width:920px;margin:20px auto;display:flex;justify-content:space-between;gap:10px}
@media(max-width:700px){.document-shell{margin:8px;padding:18px}.document-top{flex-direction:column}.document-meta{text-align:left}.document-parties{gap:16px}.document-bottom{justify-content:stretch}.document-totals{width:100%}.document-footer{align-items:flex-start;flex-direction:column}.document-footer div:last-child{text-align:left}.document-actions{margin:12px 8px}}
@media print{.document-extra section{break-inside:avoid}.document-footer{position:static}}
@media print{body{background:#fff!important}.sidebar,.document-actions,.topbar{display:none!important}.layout{display:block!important}.main{padding:0!important}.document-shell{margin:0 auto;padding:0;border:0;border-radius:0;max-width:none}.document-table th{background:#edf1f5!important;print-color-adjust:exact;-webkit-print-color-adjust:exact}@page{size:A4;margin:16mm}}
</style></head><body>
<div class="document-actions"><a class="btn secondary" href="quotations.php">← Back to quotations</a><div><span class="document-status"><?=e($q['status'])?></span> <?php if($q['status']==='draft'&&can('update')):?><a class="btn secondary" href="quotation_edit.php?id=<?=$id?>">Edit quotation</a><?php endif;?> <button class="btn primary" type="button" onclick="window.print()">Print / Save PDF</button></div></div>
<article class="document-shell">
<header class="document-top"><div class="document-brand"><h1><?=qv($business['display_name']??$business['legal_name']??'Business name')?></h1><?php if(!empty($business['legal_name'])&&($business['legal_name']??'')!==($business['display_name']??'')):?><p><?=qv($business['legal_name'])?></p><?php endif;?><p><?=e(implode(', ',$addressParts))?></p><p><?=qv($business['email']??null)?> · <?=qv($business['phone']??null)?></p><?php if(!empty($business['gstin'])):?><p>GSTIN: <?=qv($business['gstin'])?></p><?php endif;?></div><div class="document-meta"><h2>QUOTATION</h2><p><b><?=e($q['quotation_number'])?></b></p><p>Issue date: <?=e($q['issue_date'])?></p><p>Valid until: <?=qv($q['valid_until'])?></p><p>Currency: <?=e($q['currency'])?></p></div></header>
<section class="document-parties"><div><h3>Prepared for</h3><strong><?=qv($client['company']??$client['name']??$q['client_name'])?></strong><?php if(!empty($client['company'])&&!empty($client['name'])):?><p><?=qv($client['name'])?></p><?php endif;?><?php foreach($clientAddress as $line):?><p><?=e($line)?></p><?php endforeach;?></div><div><h3>Prepared by</h3><strong><?=qv($business['display_name']??$business['legal_name']??null)?></strong><div class="prepared-contact"><?php if(!empty($business['website'])):?><span>Website</span><span><?=qv($business['website'])?></span><?php endif;?><?php if(!empty($business['email'])):?><span>Email</span><span><?=qv($business['email'])?></span><?php endif;?><?php if(!empty($business['phone'])):?><span>Phone</span><span><?=qv($business['phone'])?></span><?php endif;?></div></div></section>
<table class="document-table"><thead><tr><th>Description</th><th class="num">Qty</th><th>Unit</th><th class="num">Unit price</th><th class="num">Discount</th><th>Tax treatment</th><th class="num">Line total</th></tr></thead><tbody><?php foreach($items as $item):$component=$item['tax_component']??'OTHER';$taxLabel=['NONE'=>'No tax','CGST_SGST'=>'CGST + SGST','IGST'=>'IGST','VAT'=>'VAT','OTHER'=>'Other tax'][$component]??'Tax';?><tr><td><?=e($item['description'])?></td><td class="num"><?=e(rtrim(rtrim(number_format((float)$item['quantity'],3,'.',''),'0'),'.'))?></td><td><?=e($item['unit'])?></td><td class="num"><?=qamount($item['unit_price'],$q['currency'])?></td><td class="num"><?=qamount($item['discount_amount'],$q['currency'])?></td><td><?=e($taxLabel)?> · <?=e(number_format((float)$item['tax_rate'],2))?>%<br><?=qamount($item['tax_amount'],$q['currency'])?></td><td class="num"><?=qamount($item['line_total'],$q['currency'])?></td></tr><?php endforeach;?></tbody></table>
<div class="document-bottom"><div class="document-totals"><table><tr><td>Gross amount</td><td><?=qamount($q['subtotal'],$q['currency'])?></td></tr><tr><td>Discount</td><td>− <?=qamount($q['discount_total'],$q['currency'])?></td></tr><tr><td>Taxable value</td><td><?=qamount($taxableTotal,$q['currency'])?></td></tr><?php foreach($taxBreakdown as $label=>$amount):if($amount>0):?><tr><td><?=e($label)?></td><td><?=qamount($amount,$q['currency'])?></td></tr><?php endif;endforeach;?><tr><td><?=$taxInclusive===null?'Total (tax treatment not recorded)':($taxInclusive?'Total (tax inclusive)':'Total (tax exclusive + tax)')?></td><td><?=qamount($q['grand_total'],$q['currency'])?></td></tr></table></div></div>
<?php if(!empty($q['terms'])||!empty($q['notes'])):?><div class="document-extra"><?php if(!empty($q['terms'])):?><section><h3>Terms and conditions</h3><p><?=e($q['terms'])?></p></section><?php endif;?><?php if(!empty($q['notes'])):?><section><h3>Notes</h3><p><?=e($q['notes'])?></p></section><?php endif;?></div><?php endif;?>
<footer class="document-footer"><div><strong><?=qv($business['display_name']??$business['legal_name']??'')?></strong><?php if(!empty($business['email'])||!empty($business['phone'])):?> · <?=e(implode(' · ',array_filter([$business['email']??null,$business['phone']??null])))?><?php endif;?></div><div>Quotation <?=e($q['quotation_number'])?></div></footer>
</article></body></html>
