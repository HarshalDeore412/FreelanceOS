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
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=e($q['quotation_number'])?> · FreelanceOS</title>
<link rel="stylesheet" href="assets/css/app.css">
<style>
.quotation-paper{max-width:1040px;margin:18px auto;background:#fff;padding:42px;border:1px solid #e5eaf0;border-radius:14px;color:#172033;box-shadow:0 2px 8px rgba(20,35,55,.03)}
.quotation-head{display:flex;justify-content:space-between;gap:28px;border-bottom:2px solid #172033;padding-bottom:24px}
.quotation-brand{min-width:0}.quotation-brand .business-document-logo{max-width:190px;max-height:80px}.quotation-brand h2{font-size:24px;line-height:1.25;margin:0 0 8px;overflow-wrap:anywhere}.quotation-brand p,.quotation-meta p{margin:4px 0;color:#657286;font-size:12px;line-height:1.5;overflow-wrap:anywhere}
.quotation-meta{text-align:right;min-width:190px}.quotation-meta h2{font-size:21px;letter-spacing:1px;margin:0 0 8px}.quotation-meta p strong{color:#172033}
.quotation-parties{display:grid;grid-template-columns:1fr 1fr;gap:32px;padding:26px 0}
.quotation-parties h3,.quotation-totals h3{font-size:10px;letter-spacing:1px;text-transform:uppercase;color:#78869a;margin:0 0 10px}
.quotation-parties strong{display:block;margin-bottom:8px;font-size:14px;overflow-wrap:anywhere}.quotation-parties p{margin:5px 0;color:#526075;font-size:12px;line-height:1.5;overflow-wrap:anywhere}
.quotation-contact{display:grid;grid-template-columns:65px minmax(0,1fr);gap:4px 10px;margin-top:10px;font-size:12px;line-height:1.5}.quotation-contact span:nth-child(odd){color:#8994a3}.quotation-contact span:nth-child(even){color:#344155;overflow-wrap:anywhere}
.quotation-table-wrap{width:100%;overflow-x:auto;margin:12px 0 20px;border:1px solid #e5eaf0;border-radius:8px}
.quotation-table{width:100%;min-width:790px;border-collapse:collapse;margin:0}.quotation-table th{background:#f2f5f8;color:#657286;text-transform:uppercase;font-size:10px;letter-spacing:.5px}.quotation-table td,.quotation-table th{padding:11px 9px;border-bottom:1px solid #e5eaf0;text-align:left;font-size:12px;vertical-align:top}.quotation-table tbody tr:last-child td{border-bottom:0}.quotation-table td.num,.quotation-table th.num{text-align:right;white-space:nowrap}
.quotation-bottom{display:flex;justify-content:flex-end;margin-top:12px}.quotation-totals{width:320px;max-width:100%;border-collapse:collapse}.quotation-totals td{padding:7px 0;font-size:12px;border-bottom:1px solid #edf0f3}.quotation-totals td:last-child{text-align:right;white-space:nowrap}.quotation-totals tr:last-child td{font-size:17px;font-weight:700;border-bottom:0;padding-top:14px}
.quotation-extra{margin-top:28px;display:grid;gap:14px}.quotation-extra section{border:1px solid #e5eaf0;border-radius:8px;padding:13px 15px;break-inside:avoid}.quotation-extra h3{font-size:10px;letter-spacing:1px;text-transform:uppercase;color:#78869a;margin:0 0 7px}.quotation-extra p{white-space:pre-wrap;overflow-wrap:anywhere;color:#526075;font-size:12px;line-height:1.6;margin:0}
.quotation-footer{display:flex;justify-content:space-between;align-items:center;gap:18px;margin-top:30px;padding-top:13px;border-top:1px solid #dce3eb;color:#78869a;font-size:10px;line-height:1.5}.quotation-footer strong{color:#344155;font-weight:600}.quotation-footer div:last-child{text-align:right}
.quotation-status{display:inline-flex;align-items:center;border:1px solid #dbe3ed;border-radius:20px;padding:5px 10px;font-size:10px;text-transform:uppercase;letter-spacing:.5px;color:#536174;background:#f8fafc}
.quotation-actions{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin:0 0 14px}.quotation-actions-right{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
@media(max-width:760px){.quotation-paper{padding:24px;margin:12px auto}.quotation-head{gap:16px}.quotation-meta{min-width:150px}.quotation-parties{gap:18px}}
@media(max-width:600px){.quotation-paper{padding:17px;margin:8px auto;border-radius:10px}.quotation-head{flex-direction:column}.quotation-meta{text-align:left;min-width:0}.quotation-parties{grid-template-columns:1fr;gap:18px;padding:20px 0}.quotation-bottom{justify-content:stretch}.quotation-totals{width:100%}.quotation-footer{align-items:flex-start;flex-direction:column;gap:5px}.quotation-footer div:last-child{text-align:left}.quotation-actions{align-items:flex-start}.quotation-actions-right{width:100%}}
@media print{body{background:#fff!important}.sidebar,.topbar,.quotation-actions{display:none!important}.layout,.main{display:block!important;margin:0!important;padding:0!important;max-width:none!important}.quotation-paper{box-shadow:none;margin:0 auto;padding:0;border:0;border-radius:0;max-width:none}.quotation-table-wrap{overflow:visible;border:0}.quotation-table{min-width:0}.quotation-table th{background:#edf1f5!important;print-color-adjust:exact;-webkit-print-color-adjust:exact}.quotation-extra section{break-inside:avoid}.quotation-footer{position:static}@page{size:A4;margin:16mm}}
</style>
<script defer src="assets/js/app.js"></script></head>
<body>
<div class="layout">
<aside class="sidebar">
<a class="brand" href="index.php"><span class="brand-mark">F</span><span>FreelanceOS<small>WORKSPACE</small></span></a>
<nav>
<a href="index.php">▦ <span>Dashboard</span></a>
<a href="manage.php?module=leads">◎ <span>Leads</span></a>
<a href="manage.php?module=clients">♙ <span>Clients</span></a>
<a href="manage.php?module=projects">▤ <span>Projects</span></a>
<a href="manage.php?module=tasks">☑ <span>Tasks</span></a>
<a class="active" href="quotations.php">▧ <span>Quotations</span></a>
<a href="invoices.php">▤ <span>Invoices</span></a>
<a href="expenses.php">₹ <span>Expenses</span></a><a href="reports.php">▥ <span>Reports</span></a><a href="email.php">✉ <span>Mail Center</span></a>
</nav>
</aside>
<main class="main">
<header class="topbar">
<div><p class="eyebrow">BILLING / QUOTATION</p><h1><?=e($q['quotation_number'])?></h1><p class="muted"><?=e(ucfirst($q['status']))?></p></div>
</header>
<div class="quotation-actions">
<a class="btn secondary" href="quotations.php">← Back to quotations</a>
<div class="quotation-actions-right">
<span class="quotation-status"><?=e($q['status'])?></span><?php if(can('create')):?><a class="btn secondary" href="email.php?type=quotation&amp;id=<?=$id?>">✉ Email quotation</a><?php endif;?>
<?php if($q['status']==='draft'&&can('update')):?>
<a class="btn secondary" href="quotation_edit.php?id=<?=$id?>">Edit quotation</a>
<?php endif;?>
<button class="btn primary" type="button" onclick="window.print()">Print / Save PDF</button>
</div>
</div>
<article class="quotation-paper">
<header class="quotation-head">
<div class="quotation-brand"><?=business_document_logo_html()?>
<h2><?=qv($business['display_name']??$business['legal_name']??'Business name')?></h2>
<?php if(!empty($business['legal_name'])&&($business['legal_name']??'')!==($business['display_name']??'')):?><p><?=qv($business['legal_name'])?></p><?php endif;?>
<p><?=e(implode(', ',$addressParts))?></p>
<p><?=qv($business['email']??null)?> · <?=qv($business['phone']??null)?></p>
<?php if(in_array(($business['tax_registration_type']??''),['regular','composition'],true)&&preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',strtoupper((string)($business['gstin']??'')))):?><p>GSTIN: <?=qv(strtoupper($business['gstin']))?></p><?php elseif(($business['tax_registration_type']??'')==='other'&&!empty($business['gstin'])):?><p>Tax ID: <?=qv($business['gstin'])?></p><?php endif;?>
</div>
<div class="quotation-meta">
<h2>QUOTATION</h2>
<p><strong><?=e($q['quotation_number'])?></strong></p>
<p>Issue date: <?=e($q['issue_date'])?></p>
<p>Valid until: <?=qv($q['valid_until'])?></p>
<?php if(($business['country_code']??'')==='IN'&&($business['tax_registration_type']??'')==='unregistered'):?><p class="alert" role="note">Supplier is not GST registered. This is an ordinary commercial quotation; GST is not charged separately.</p><?php endif;?><p>Currency: <?=e($q['currency'])?></p><p>Proposed document: <?=e(['commercial_invoice'=>'Commercial invoice','tax_invoice'=>'Tax Invoice','bill_of_supply'=>'Bill of Supply','export_invoice'=>'Export invoice'][$q['document_type']??'']??'Not specified')?></p><?php if(!empty($q['supply_type'])):?><p>Supply: <?=e(ucwords(str_replace('_',' ',$q['supply_type'])))?></p><?php endif;?><?php if(!empty($q['place_of_supply'])):?><p>Place of supply: <?=e($q['place_of_supply'])?> <?=e($q['place_of_supply_code']??'')?></p><?php endif;?><?php if($q['reverse_charge']!==null):?><p>Reverse charge: <?=$q['reverse_charge']?'Yes':'No'?></p><?php endif;?>
</div>
</header>
<section class="quotation-parties">
<div><h3>Prepared for</h3><strong><?=qv($client['company']??$client['name']??$q['client_name'])?></strong>
<?php if(!empty($client['company'])&&!empty($client['name'])):?><p><?=qv($client['name'])?></p><?php endif;?>
<?php foreach($clientAddress as $line):?><p><?=e($line)?></p><?php endforeach;?><?php if(!empty($client['state_region'])||!empty($client['country_code'])):?><p><?=qv($client['state_region']??'')?> <?=qv($client['country_code']??'')?></p><?php endif;?><?php if(($client['country_code']??'')==='IN'&&preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',strtoupper((string)($client['gstin']??'')))):?><p>GSTIN: <?=qv(strtoupper($client['gstin']))?></p><?php elseif(!empty($client['gstin'])&&($client['country_code']??'')!=='IN'):?><p>Tax ID: <?=qv($client['gstin'])?></p><?php endif;?>
</div>
<div><h3>Prepared by</h3><strong><?=qv($business['display_name']??$business['legal_name']??null)?></strong>
<div class="quotation-contact">
<?php if(!empty($business['website'])):?><span>Website</span><span><?=qv($business['website'])?></span><?php endif;?>
<?php if(!empty($business['email'])):?><span>Email</span><span><?=qv($business['email'])?></span><?php endif;?>
<?php if(!empty($business['phone'])):?><span>Phone</span><span><?=qv($business['phone'])?></span><?php endif;?>
</div></div>
</section>
<div class="quotation-table-wrap">
<table class="quotation-table">
<thead><tr><th>Description</th><th>HSN / SAC</th><th class="num">Qty</th><th>Unit</th><th class="num">Unit price</th><th class="num">Discount</th><th>Tax treatment</th><th class="num">Line total</th></tr></thead>
<tbody>
<?php foreach($items as $item):$component=$item['tax_component']??'OTHER';$taxLabel=['NONE'=>'No tax','CGST_SGST'=>'CGST + SGST','IGST'=>'IGST','VAT'=>'VAT','OTHER'=>'Other tax'][$component]??'Tax';?>
<tr><td><?=e($item['description'])?></td><td><?=e($item['hsn_sac']??'—')?></td><td class="num"><?=e(rtrim(rtrim(number_format((float)$item['quantity'],3,'.',''),'0'),'.'))?></td><td><?=e($item['unit'])?></td><td class="num"><?=qamount($item['unit_price'],$q['currency'])?></td><td class="num"><?=qamount($item['discount_amount'],$q['currency'])?></td><td><?=e($taxLabel)?> · <?=e(number_format((float)$item['tax_rate'],2))?>%<br><?=qamount($item['tax_amount'],$q['currency'])?></td><td class="num"><?=qamount($item['line_total'],$q['currency'])?></td></tr>
<?php endforeach;?>
</tbody></table>
</div>
<div class="quotation-bottom"><table class="quotation-totals">
<tr><td>Gross amount</td><td><?=qamount($q['subtotal'],$q['currency'])?></td></tr>
<tr><td>Discount</td><td>− <?=qamount($q['discount_total'],$q['currency'])?></td></tr>
<tr><td>Taxable value</td><td><?=qamount($taxableTotal,$q['currency'])?></td></tr>
<?php foreach($taxBreakdown as $label=>$amount):if($amount>0):?><tr><td><?=e($label)?></td><td><?=qamount($amount,$q['currency'])?></td></tr><?php endif;endforeach;?>
<tr><td><?=$taxInclusive===null?'Total (tax treatment not recorded)':($taxInclusive?'Total (tax inclusive)':'Total (tax exclusive + tax)')?></td><td><?=qamount($q['grand_total'],$q['currency'])?></td></tr>
</table></div>
<?php if(!empty($q['terms'])||!empty($q['notes'])):?><div class="quotation-extra">
<?php if(!empty($q['terms'])):?><section><h3>Terms and conditions</h3><p><?=e($q['terms'])?></p></section><?php endif;?>
<?php if(!empty($q['notes'])):?><section><h3>Notes</h3><p><?=e($q['notes'])?></p></section><?php endif;?>
</div><?php endif;?>
<footer class="quotation-footer"><div><strong><?=qv($business['display_name']??$business['legal_name']??'')?></strong><?php if(!empty($business['email'])||!empty($business['phone'])):?> · <?=e(implode(' · ',array_filter([$business['email']??null,$business['phone']??null])))?><?php endif;?></div><div>Quotation <?=e($q['quotation_number'])?></div></footer>
</article>
</main>
</div>
</body>
</html>
