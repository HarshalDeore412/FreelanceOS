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
.document-parties{display:grid;grid-template-columns:1fr 1fr;gap:28px;padding:26px 0}
.document-parties h3,.document-totals h3{font-size:10px;letter-spacing:1px;text-transform:uppercase;color:#78869a;margin:0 0 8px}
.document-parties strong{display:block;margin-bottom:5px}.document-parties p{margin:3px 0;color:#526075;font-size:12px}
.document-table{width:100%;border-collapse:collapse;margin:12px 0 20px}.document-table th{background:#f2f5f8;color:#657286;text-transform:uppercase;font-size:10px;letter-spacing:.5px}.document-table td,.document-table th{padding:11px 9px;border-bottom:1px solid #e5eaf0;text-align:left;font-size:12px}.document-table td.num,.document-table th.num{text-align:right;white-space:nowrap}
.document-bottom{display:grid;grid-template-columns:1fr 270px;gap:30px}.document-notes h3{font-size:11px;margin:18px 0 5px}.document-notes p{white-space:pre-wrap;color:#526075;font-size:12px;margin:0}
.document-totals table{width:100%;border-collapse:collapse}.document-totals td{padding:7px 0;font-size:12px;border-bottom:1px solid #edf0f3}.document-totals td:last-child{text-align:right}.document-totals tr:last-child td{font-size:17px;font-weight:700;border-bottom:0;padding-top:14px}
.document-status{display:inline-block;border:1px solid #dbe3ed;border-radius:20px;padding:4px 9px;font-size:10px;text-transform:uppercase;letter-spacing:.5px}
.document-actions{max-width:920px;margin:20px auto;display:flex;justify-content:space-between;gap:10px}
@media(max-width:700px){.document-shell{margin:8px;padding:18px}.document-top{flex-direction:column}.document-meta{text-align:left}.document-bottom{grid-template-columns:1fr}.document-actions{margin:12px 8px}.document-parties{gap:12px}}
@media print{body{background:#fff!important}.sidebar,.document-actions,.topbar{display:none!important}.layout{display:block!important}.main{padding:0!important}.document-shell{margin:0 auto;padding:0;border:0;border-radius:0;max-width:none}.document-table th{background:#edf1f5!important;print-color-adjust:exact;-webkit-print-color-adjust:exact}@page{size:A4;margin:16mm}}
</style></head><body>
<div class="document-actions"><a class="btn secondary" href="quotations.php">← Back to quotations</a><div><span class="document-status"><?=e($q['status'])?></span> <button class="btn primary" type="button" onclick="window.print()">Print / Save PDF</button></div></div>
<article class="document-shell">
<header class="document-top"><div class="document-brand"><h1><?=qv($business['display_name']??$business['legal_name']??'Business name')?></h1><?php if(!empty($business['legal_name'])&&($business['legal_name']??'')!==($business['display_name']??'')):?><p><?=qv($business['legal_name'])?></p><?php endif;?><p><?=e(implode(', ',$addressParts))?></p><p><?=qv($business['email']??null)?> · <?=qv($business['phone']??null)?></p><?php if(!empty($business['gstin'])):?><p>GSTIN: <?=qv($business['gstin'])?></p><?php endif;?></div><div class="document-meta"><h2>QUOTATION</h2><p><b><?=e($q['quotation_number'])?></b></p><p>Issue date: <?=e($q['issue_date'])?></p><p>Valid until: <?=qv($q['valid_until'])?></p><p>Currency: <?=e($q['currency'])?></p></div></header>
<section class="document-parties"><div><h3>Prepared for</h3><strong><?=qv($client['company']??$client['name']??$q['client_name'])?></strong><?php if(!empty($client['company'])):?><p><?=qv($client['name']??null)?></p><?php endif;?><?php foreach($clientAddress as $line):?><p><?=e($line)?></p><?php endforeach;?></div><div><h3>Prepared by</h3><strong><?=qv($business['display_name']??$business['legal_name']??null)?></strong><p><?=qv($business['website']??null)?></p></div></section>
<table class="document-table"><thead><tr><th>Description</th><th class="num">Qty</th><th>Unit</th><th class="num">Unit price</th><th class="num">Discount</th><th class="num">Tax</th><th class="num">Total</th></tr></thead><tbody><?php foreach($items as $item):?><tr><td><?=e($item['description'])?></td><td class="num"><?=e(rtrim(rtrim(number_format((float)$item['quantity'],3,'.',''),'0'),'.'))?></td><td><?=e($item['unit'])?></td><td class="num"><?=qamount($item['unit_price'],$q['currency'])?></td><td class="num"><?=qamount($item['discount_amount'],$q['currency'])?></td><td class="num"><?=qamount($item['tax_amount'],$q['currency'])?> <small>(<?=e(number_format((float)$item['tax_rate'],2))?>%)</small></td><td class="num"><?=qamount($item['line_total'],$q['currency'])?></td></tr><?php endforeach;?></tbody></table>
<div class="document-bottom"><div class="document-notes"><?php if(!empty($q['terms'])):?><h3>Terms and conditions</h3><p><?=e($q['terms'])?></p><?php endif;?><?php if(!empty($q['notes'])):?><h3>Notes</h3><p><?=e($q['notes'])?></p><?php endif;?></div><div class="document-totals"><table><tr><td>Subtotal</td><td><?=qamount($q['subtotal'],$q['currency'])?></td></tr><tr><td>Discount</td><td>− <?=qamount($q['discount_total'],$q['currency'])?></td></tr><tr><td>Tax</td><td><?=qamount($q['tax_total'],$q['currency'])?></td></tr><tr><td>Total</td><td><?=qamount($q['grand_total'],$q['currency'])?></td></tr></table></div></div>
</article></body></html>
