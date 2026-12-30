<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/billing.php';
require_login();
$workspaceId = current_workspace_id();
$error = '';
$currencies = ['INR','USD','GBP','EUR','AUD'];
$profileStmt = $pdo->prepare('SELECT * FROM business_profiles WHERE workspace_id=? LIMIT 1');
$profileStmt->execute([$workspaceId]);
$profile = $profileStmt->fetch();
if (!$profile) { http_response_code(503); exit('Business profile is not configured. Open Business settings first.'); }

$taxDefaults = ['CGST'=>0.0,'SGST'=>0.0,'IGST'=>0.0,'VAT'=>0.0,'OTHER'=>0.0];
$taxDefaultStmt = $pdo->prepare('SELECT component_code,rate FROM business_tax_rates WHERE workspace_id=? AND is_active=1');
$taxDefaultStmt->execute([$workspaceId]);
foreach ($taxDefaultStmt->fetchAll() as $taxDefault) {
    if (array_key_exists($taxDefault['component_code'], $taxDefaults)) $taxDefaults[$taxDefault['component_code']] = (float)$taxDefault['rate'];
}
$taxDefaults['CGST_SGST'] = $taxDefaults['CGST'] + $taxDefaults['SGST'];


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'create') {
        require_permission('create');
        $clientId = filter_var($_POST['client_id'] ?? null, FILTER_VALIDATE_INT);
        $currency = (string)($_POST['currency'] ?? $profile['default_currency']);
        $taxInclusive = (string)($_POST['tax_inclusive'] ?? (string)$profile['default_tax_inclusive']);
        $documentType = (string)($_POST['document_type'] ?? 'commercial_invoice');
        $supplyType = (string)($_POST['supply_type'] ?? 'domestic');
        $placeOfSupply = trim((string)($_POST['place_of_supply'] ?? ''));
        $placeOfSupplyCode = strtoupper(trim((string)($_POST['place_of_supply_code'] ?? '')));
        $reverseCharge = (string)($_POST['reverse_charge'] ?? '0');
        $issueDate = (string)($_POST['issue_date'] ?? date('Y-m-d'));
        $validUntil = (string)($_POST['valid_until'] ?? '');
        $terms = trim((string)($_POST['terms'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));
        $descriptions = $_POST['item_description'] ?? [];
        $quantities = $_POST['item_quantity'] ?? [];
        $units = $_POST['item_unit'] ?? [];
        $prices = $_POST['item_price'] ?? [];
        $discounts = $_POST['item_discount'] ?? [];
        $taxRates = $_POST['item_tax'] ?? [];
        $taxComponents = $_POST['item_tax_component'] ?? [];
        $hsns = $_POST['item_hsn_sac'] ?? [];

        $clientStmt = $pdo->prepare('SELECT id,name,company,email,phone,address,gstin,country_code,state_region,state_code FROM clients WHERE id=? AND workspace_id=? LIMIT 1');
        $clientStmt->execute([(int)$clientId, $workspaceId]);
        $client = $clientStmt->fetch();

        if (!$clientId || !$client) $error = 'Choose a valid client from this workspace.';
        elseif (!in_array($currency, $currencies, true)) $error = 'Choose a supported quotation currency.';
        elseif (!in_array($taxInclusive, ['0','1'], true)) $error = 'Choose a valid tax pricing mode.';
        elseif (!in_array($documentType,['commercial_invoice','tax_invoice','bill_of_supply','export_invoice'],true) || !in_array($supplyType,['domestic','export','exempt','nil_rated','non_gst'],true) || !in_array($reverseCharge,['0','1'],true)) $error = 'Choose valid tax-document details.';
        elseif ($supplyType==='export' && $documentType!=='export_invoice') $error = 'Export supplies must use the export invoice document type.';
        elseif ($documentType==='export_invoice' && $supplyType!=='export') $error = 'Choose Export supply type for an export invoice.';
        elseif ($profile['country_code']==='IN' && $profile['tax_registration_type']==='unregistered' && !in_array($documentType,['commercial_invoice','export_invoice'],true)) $error = 'An unregistered Indian business cannot issue a GST Tax Invoice or Bill of Supply.';
        elseif ($profile['country_code']==='IN' && $profile['tax_registration_type']==='composition' && $documentType!=='bill_of_supply') $error = 'A composition taxpayer must use a Bill of Supply for domestic supplies.';
        elseif ($documentType==='tax_invoice' && (($profile['country_code']==='IN'&&$profile['tax_registration_type']!=='regular') || ($profile['country_code']!=='IN'&&$profile['tax_registration_type']!=='other'))) $error = 'A tax invoice requires the appropriate active tax registration for this business country.';
        elseif ($documentType==='tax_invoice' && $supplyType==='non_gst') $error = 'A non-GST supply must not be classified as a GST Tax Invoice.';
        elseif ($profile['country_code']==='IN' && $profile['tax_registration_type']==='regular' && $documentType==='commercial_invoice' && $supplyType!=='non_gst') $error = 'A regular Indian GST business must use a Tax Invoice or Bill of Supply for GST supplies. Use Commercial invoice only for non-GST supplies.';
        elseif ($profile['country_code']==='IN' && $profile['tax_registration_type']==='regular' && (($supplyType==='domestic'&&$documentType!=='tax_invoice') || (in_array($supplyType,['exempt','nil_rated'],true)&&$documentType!=='bill_of_supply') || ($supplyType==='non_gst'&&$documentType!=='commercial_invoice') || ($supplyType==='export'&&$documentType!=='export_invoice'))) $error = 'Document type must match the selected GST supply category for a regular Indian registration.';
        elseif ($documentType==='bill_of_supply' && !($profile['country_code']==='IN' && ($profile['tax_registration_type']==='composition'||($profile['tax_registration_type']==='regular'&&in_array($supplyType,['exempt','nil_rated'],true))))) $error = 'A Bill of Supply is available for composition businesses or regular registrants issuing exempt/nil-rated supplies.';
        elseif (in_array($profile['tax_registration_type'],['regular','composition'],true) && $profile['country_code']==='IN' && (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',$profile['gstin']??'') || !preg_match('/^[0-9]{2}$/',$profile['state_code']??'') || substr((string)$profile['gstin'],0,2)!==(string)$profile['state_code'])) $error = 'Complete a format-correct GSTIN and matching two-digit supplier state code in Business Settings.';
        elseif ($documentType==='tax_invoice' && $profile['country_code']==='IN' && ($placeOfSupply==='' || !preg_match('/^[0-9]{2}$/',$placeOfSupplyCode))) $error = 'For an Indian GST Tax Invoice, enter the place of supply and its two-digit state code.';
        elseif ($client['country_code']==='IN' && !empty($client['gstin']) && (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',strtoupper((string)$client['gstin'])) || (!empty($client['state_code']) && substr(strtoupper((string)$client['gstin']),0,2)!==$client['state_code']))) $error = 'The recipient GSTIN must use the correct 15-character format and match the client state code.';
        elseif (!valid_date_or_empty($issueDate) || $issueDate === '') $error = 'Enter a valid issue date.';
        elseif ($validUntil !== '' && (!valid_date_or_empty($validUntil) || $validUntil < $issueDate)) $error = 'Validity date must be valid and on or after the issue date.';
        elseif (!is_array($descriptions) || count($descriptions) < 1 || count($descriptions) > 30) $error = 'Add between 1 and 30 quotation items.';

        $items = [];
        if ($error === '') {
            foreach ($descriptions as $i => $rawDescription) {
                $description = trim((string)$rawDescription);
                $hsn = trim((string)($hsns[$i] ?? ''));
                $qtyRaw = trim((string)($quantities[$i] ?? '1'));
                $unit = trim((string)($units[$i] ?? 'unit')) ?: 'unit';
                $priceRaw = trim((string)($prices[$i] ?? '0'));
                $discountRaw = trim((string)($discounts[$i] ?? '0'));
                $taxRaw = trim((string)($taxRates[$i] ?? '0'));
                $component = (string)($taxComponents[$i] ?? 'NONE');
                if ($description === '' && $priceRaw === '' && $qtyRaw === '') continue;
                if ($description === '' || strlen($description) > 500 || strlen($hsn)>20 || !is_numeric($qtyRaw) || (float)$qtyRaw <= 0 || (float)$qtyRaw > 1000000 || !is_numeric($priceRaw) || (float)$priceRaw < 0 || (float)$priceRaw > 999999999999 || !is_numeric($discountRaw) || (float)$discountRaw < 0 || (float)$discountRaw > 100 || !is_numeric($taxRaw) || (float)$taxRaw < 0 || (float)$taxRaw > 100 || !in_array($component,['NONE','CGST_SGST','IGST','VAT','OTHER'],true)) {
                    $error = 'Check item descriptions, quantities, prices, discounts and tax details.';
                    break;
                }
                try {
                    $calc = billingCalculateLine(round((float)$qtyRaw,3),round((float)$priceRaw,2),round((float)$discountRaw,4),round((float)$taxRaw,4),(bool)$taxInclusive,$component);
                } catch (InvalidArgumentException $e) {
                    $error = $e->getMessage();
                    break;
                }
                if ($profile['country_code']==='IN' && $documentType==='tax_invoice' && $profile['tax_registration_type']==='regular') {
                    if (in_array($component,['VAT','OTHER'],true)) { $error='Indian GST Tax Invoices must use CGST + SGST, IGST or No tax; VAT/Other are not GST components.'; break; }
                    if ($supplyType==='domestic' && (float)$taxRaw>0) { $expected=$placeOfSupplyCode===$profile['state_code']?'CGST_SGST':'IGST'; if($component!==$expected){$error='Tax component does not match the supplier state and place-of-supply state. Use '.$expected.' for this supply.'; break;} }
                    if ($supplyType==='export' && $component==='CGST_SGST') { $error='Export supplies cannot use CGST + SGST treatment.'; break; }
                }
                if ($reverseCharge==='1' && $component!=='NONE') { $error='For reverse-charge documents, tax must not be added as tax collected by the supplier. Use No tax and confirm recipient liability separately.'; break; }
                if ($supplyType==='non_gst' && $component!=='NONE') { $error='Non-GST supplies cannot have GST/VAT tax added in this document workflow.'; break; }
                if ($profile['country_code']==='IN' && $documentType==='export_invoice' && $profile['tax_registration_type']==='regular' && !in_array($component,['IGST','NONE'],true)) { $error='Indian export invoices may use IGST or No tax treatment, not CGST + SGST/VAT/Other.'; break; }
                if ($documentType==='bill_of_supply' && $component!=='NONE') { $error='Bill of Supply documents cannot separately charge GST.'; break; }
                if ($profile['country_code']==='IN' && in_array($profile['tax_registration_type'],['unregistered','composition'],true) && $component!=='NONE') { $error='Unregistered and composition Indian businesses cannot separately charge GST. Use No tax for these documents.'; break; }
                $items[] = array_merge($calc,[
                    'description'=>$description,'hsn_sac'=>$hsn,'quantity'=>round((float)$qtyRaw,3),'unit'=>$unit,
                    'unit_price'=>round((float)$priceRaw,2),'discount_percent'=>round((float)$discountRaw,4)
                ]);
            }
            if (!$items && $error === '') $error = 'Add at least one complete quotation item.';
        }
        $summary = billingSummarizeLines($items);
        $subtotal=$summary['subtotal'];$discountTotal=$summary['discount_total'];$taxTotal=$summary['tax_total'];$grandTotal=$summary['grand_total'];

        if ($error === '') {
            try {
                $pdo->beginTransaction();
                $lock = $pdo->prepare('SELECT quotation_prefix,next_quotation_number FROM business_profiles WHERE workspace_id=? FOR UPDATE');
                $lock->execute([$workspaceId]);
                $sequence = $lock->fetch();
                if (!$sequence) throw new RuntimeException('Business numbering settings are missing.');
                $quoteNumber = $sequence['quotation_prefix'] . '-' . str_pad((string)$sequence['next_quotation_number'], 5, '0', STR_PAD_LEFT);
                $increment = $pdo->prepare('UPDATE business_profiles SET next_quotation_number=next_quotation_number+1 WHERE workspace_id=?');
                $increment->execute([$workspaceId]);
                $businessSnapshot = [
                    'legal_name'=>$profile['legal_name'],'display_name'=>$profile['display_name'],'email'=>$profile['email'],'phone'=>$profile['phone'],
                    'website'=>$profile['website'],'address_line1'=>$profile['address_line1'],'address_line2'=>$profile['address_line2'],
                    'city'=>$profile['city'],'state_region'=>$profile['state_region'],'state_code'=>$profile['state_code'],
                    'postal_code'=>$profile['postal_code'],'country_code'=>$profile['country_code'],'gstin'=>$profile['gstin'],'pan'=>$profile['pan'],'tax_registration_type'=>$profile['tax_registration_type'],'tax_inclusive'=>(int)$taxInclusive
                ];
                $clientSnapshot = ['name'=>$client['name'],'company'=>$client['company'],'email'=>$client['email'],'phone'=>$client['phone'],'address'=>$client['address'],'gstin'=>$client['gstin'],'country_code'=>$client['country_code'],'state_region'=>$client['state_region'],'state_code'=>$client['state_code']];
                $insert = $pdo->prepare('INSERT INTO quotations (workspace_id,client_id,quotation_number,status,currency,tax_inclusive,document_type,supply_type,place_of_supply,place_of_supply_code,reverse_charge,issue_date,valid_until,subtotal,discount_total,tax_total,grand_total,terms,notes,business_snapshot,client_snapshot,created_by) VALUES (?,?,?,\'draft\',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $insert->execute([$workspaceId,$clientId,$quoteNumber,$currency,(int)$taxInclusive,$documentType,$supplyType,$placeOfSupply?:null,$placeOfSupplyCode?:null,(int)$reverseCharge,$issueDate,$validUntil ?: null,round($subtotal,2),round($discountTotal,2),round($taxTotal,2),round($grandTotal,2),$terms ?: null,$notes ?: null,json_encode($businessSnapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),json_encode($clientSnapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),(int)$_SESSION['user_id']]);
                $quotationId = (int)$pdo->lastInsertId();
                $itemInsert = $pdo->prepare('INSERT INTO quotation_items (quotation_id,description,hsn_sac,quantity,unit,unit_price,discount_percent,discount_amount,tax_rate,tax_component,taxable_amount,tax_amount,line_total,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                foreach ($items as $index=>$item) $itemInsert->execute([$quotationId,$item['description'],$item['hsn_sac']?:null,$item['quantity'],$item['unit'],$item['unit_price'],$item['discount_percent'],$item['discount_amount'],$item['tax_rate'],$item['tax_component'],$item['taxable_amount'],$item['tax_amount'],$item['line_total'],$index]);
                log_activity($pdo,'create','quotation',$quotationId,'Created quotation '.$quoteNumber,['currency'=>$currency,'total'=>round($grandTotal,2)]);
                $pdo->commit();
                flash('Quotation '.$quoteNumber.' created as a draft.');
                header('Location: quotations.php'); exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('[FreelanceOS] Quotation creation failed: '.$e->getMessage());
                $error = 'Could not create the quotation. Check the database migration and try again.';
            }
        }
    } elseif ($action === 'status') {
        require_permission('update');
        $id = filter_var($_POST['quotation_id'] ?? null, FILTER_VALIDATE_INT);
        $newStatus = (string)($_POST['status'] ?? '');
        $allowed = ['sent','accepted','rejected','cancelled'];
        if (!$id || !in_array($newStatus,$allowed,true)) $error = 'Invalid quotation action.';
        else {
            $find = $pdo->prepare('SELECT id,status,quotation_number FROM quotations WHERE id=? AND workspace_id=?');
            $find->execute([$id,$workspaceId]); $quote=$find->fetch();
            $transitions = ['draft'=>['sent','cancelled'],'sent'=>['accepted','rejected','cancelled'],'accepted'=>['cancelled']];
            if (!$quote || !in_array($newStatus,$transitions[$quote['status']] ?? [],true)) $error = 'This quotation status change is not allowed.';
            else {
                $pdo->beginTransaction();
                try {
                    $lockedStmt=$pdo->prepare('SELECT id,status,quotation_number FROM quotations WHERE id=? AND workspace_id=? FOR UPDATE');
                    $lockedStmt->execute([$id,$workspaceId]);$lockedQuote=$lockedStmt->fetch();
                    if (!$lockedQuote || !in_array($newStatus,$transitions[$lockedQuote['status']] ?? [],true)) throw new RuntimeException('This quotation status has changed. Refresh and try again.');
                    if ($newStatus==='cancelled' && $lockedQuote['status']==='accepted') {
                        $invoiceCheck=$pdo->prepare("SELECT invoice_no,status FROM invoices WHERE quotation_id=? AND workspace_id=? AND status<>'cancelled' LIMIT 1");
                        $invoiceCheck->execute([$id,$workspaceId]);
                        $linkedInvoice=$invoiceCheck->fetchColumn();
                        if ($linkedInvoice) throw new RuntimeException('This accepted quotation has active invoice '.$linkedInvoice.'. Cancel the invoice first, then cancel the quotation.');
                    }
                    $update=$pdo->prepare('UPDATE quotations SET status=? WHERE id=? AND workspace_id=?');
                    $update->execute([$newStatus,$id,$workspaceId]);
                    log_activity($pdo,'status_change','quotation',$id,'Changed quotation '.$lockedQuote['quotation_number'].' to '.$newStatus);
                    $pdo->commit();
                    flash('Quotation status updated.');
                    header('Location: quotations.php'); exit;
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    if ($e instanceof RuntimeException) $error=$e->getMessage();
                    else { error_log('[FreelanceOS] Quotation status update failed: '.$e->getMessage()); $error='Could not update quotation status.'; }
                }
            }
        }
    } else { http_response_code(400); exit('Unsupported action.'); }
}

$clientsStmt=$pdo->prepare('SELECT id,name,company,email FROM clients WHERE workspace_id=? ORDER BY name');
$clientsStmt->execute([$workspaceId]); $clients=$clientsStmt->fetchAll();
$listStmt=$pdo->prepare('SELECT q.*,c.name AS client_name,c.company AS client_company FROM quotations q JOIN clients c ON c.id=q.client_id AND c.workspace_id=q.workspace_id WHERE q.workspace_id=? ORDER BY q.id DESC LIMIT 200');
$listStmt->execute([$workspaceId]); $quotations=$listStmt->fetchAll();
$flash=get_flash();
function quoteMoney($amount,$currency){return e($currency).' '.number_format((float)$amount,2);}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Quotations · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><script defer src="assets/js/app.js"></script></head>
<body><div class="layout"><?php render_app_sidebar(); ?>
<main class="main"><header class="topbar"><div><p class="eyebrow"><?=e($_SESSION['workspace_name'] ?? 'WORKSPACE')?> / BILLING</p><h1>Quotations</h1><p class="muted">Prepare priced proposals for clients and track their decisions.</p></div><?php if(can('create')):?><button class="btn primary" type="button" data-modal-open="quotation-modal">＋ Create quotation</button><?php endif;?></header>
<?php if($flash):?><div class="alert" role="status"><?=e($flash['message'])?></div><?php endif;?><?php if($error):?><div class="alert error" role="alert"><?=e($error)?></div><?php endif;?>
<section class="panel"><div class="panel-head"><div><h2>Recent quotations</h2><p class="muted">Up to 200 newest quotations. Issued documents retain the business and client details captured at creation.</p></div><span class="record-count"><?=count($quotations)?> records</span></div><div class="table-wrap"><table><thead><tr><th>Number</th><th>Client</th><th>Issue date</th><th>Valid until</th><th>Total</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach($quotations as $q):?><tr><td><b><?=e($q['quotation_number'])?></b></td><td><?=e($q['client_company'] ?: $q['client_name'])?></td><td><?=e($q['issue_date'])?></td><td><?=e($q['valid_until'] ?: '—')?></td><td><?=quoteMoney($q['grand_total'],$q['currency'])?></td><td><span class="pill"><?=e(ucfirst($q['status']))?></span></td><td><a class="btn small secondary" href="quotation_view.php?id=<?=$q['id']?>">View / Print</a> <?php $next=['draft'=>['sent'=>'Mark sent','cancelled'=>'Cancel'],'sent'=>['accepted'=>'Accept','rejected'=>'Reject','cancelled'=>'Cancel'],'accepted'=>['cancelled'=>'Cancel accepted quotation']][$q['status']]??[];if($next && can('update')):?><form method="post" class="inline-action" onsubmit="return this.querySelector('[name=status]').value !== 'cancelled' || confirm('Cancel this quotation? This cannot be undone.');"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="status"><input type="hidden" name="quotation_id" value="<?=$q['id']?>"><select name="status" aria-label="Change quotation status"><?php foreach($next as $v=>$label):?><option value="<?=e($v)?>"><?=e($label)?></option><?php endforeach;?></select><button class="btn small secondary" type="submit">Update</button></form><?php else:?>—<?php endif;?></td></tr><?php endforeach;?>
<?php if(!$quotations):?><tr><td colspan="7"><div class="empty compact"><b>No quotations yet</b><p>Create your first quotation using the button above.</p></div></td></tr><?php endif;?></tbody></table></div></section>
<?php if(can('create')):?><div class="modal-backdrop" id="quotation-modal" aria-hidden="true"><section class="modal-card quotation-modal" role="dialog" aria-modal="true" aria-labelledby="quotation-title"><div class="modal-head"><div><h2 id="quotation-title">Create quotation</h2><p class="muted">Add client, items and pricing. This creates a draft quotation.</p><?php if($profile['country_code']==='IN'&&$profile['tax_registration_type']==='unregistered'):?><div class="alert" role="note">GST status: Not registered. This is an ordinary commercial proposal with no GST charged. Do not add GST until registration is granted.</div><?php elseif($profile['country_code']==='IN'&&$profile['tax_registration_type']==='regular'):?><div class="alert" role="note">GST registered profile: confirm the supply category, place of supply and applicable service rate before sending. The system checks CGST + SGST versus IGST using the state codes you enter.</div><?php endif;?></div><button class="icon-button" type="button" data-modal-close aria-label="Close">×</button></div>
<form method="post" id="quotation-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="create"><div class="form-grid">
<div class="field"><label for="client_id">Client *</label><select name="client_id" id="client_id" required><option value="">Choose a client…</option><?php foreach($clients as $c):?><option value="<?=$c['id']?>"><?=e($c['company'] ? $c['company'].' — '.$c['name'] : $c['name'])?></option><?php endforeach;?></select><?php if(!$clients):?><small class="field-hint">Add a client before creating a quotation.</small><?php endif;?></div>
<div class="field"><label for="currency">Currency</label><select name="currency" id="currency"><?php foreach($currencies as $c):?><option value="<?=$c?>" <?=$profile['default_currency']===$c?'selected':''?>><?=$c?></option><?php endforeach;?></select></div><div class="field"><label>Document type</label><select name="document_type"><option value="commercial_invoice" <?=$profile['tax_registration_type']==='unregistered'||$profile['tax_registration_type']==='other'?'selected':''?>>Commercial invoice / proposal</option><option value="tax_invoice" <?=$profile['tax_registration_type']==='regular'?'selected':''?>>GST Tax Invoice (regular)</option><option value="bill_of_supply" <?=$profile['tax_registration_type']==='composition'?'selected':''?>>Bill of Supply (composition)</option><option value="export_invoice">Export invoice</option></select></div><div class="field"><label>Supply type</label><select name="supply_type"><option value="domestic">Domestic</option><option value="export">Export</option><option value="exempt">Exempt</option><option value="nil_rated">Nil-rated</option><option value="non_gst">Non-GST</option></select></div><div class="field"><label>Place of supply</label><input name="place_of_supply" maxlength="160"></div><div class="field"><label>Place-of-supply code</label><input name="place_of_supply_code" maxlength="10"></div><div class="field"><label>Reverse charge</label><select name="reverse_charge"><option value="0">No</option><option value="1">Yes</option></select></div><div class="field"><label for="tax_inclusive">Tax pricing</label><select name="tax_inclusive" id="tax_inclusive"><option value="1" <?=$profile['default_tax_inclusive']?'selected':''?>>Tax-inclusive (tax already in price)</option><option value="0" <?=!$profile['default_tax_inclusive']?'selected':''?>>Tax-exclusive (add tax to price)</option></select></div>
<div class="field"><label for="issue_date">Issue date *</label><input type="date" name="issue_date" id="issue_date" value="<?=e(date('Y-m-d'))?>" required></div>
<div class="field"><label for="valid_until">Valid until</label><input type="date" name="valid_until" id="valid_until"></div></div>
<div class="quotation-items-head"><h3>Line items</h3><button class="btn secondary small" type="button" id="add-quotation-item">＋ Add item</button></div>
<div class="quotation-items-wrap"><table class="quotation-items-table"><thead><tr><th>Description</th><th>HSN / SAC</th><th>Qty</th><th>Unit</th><th>Unit price</th><th>Discount %</th><th>Tax type</th><th>Rate %</th><th></th></tr></thead><tbody id="quotation-items"><tr class="quotation-item"><td><input name="item_description[]" maxlength="500" placeholder="Website design" required></td><td><input name="item_hsn_sac[]" maxlength="20" placeholder="SAC / HSN"></td><td><input name="item_quantity[]" type="number" min="0.001" max="1000000" step="0.001" value="1" required></td><td><input name="item_unit[]" maxlength="40" value="unit"></td><td><input name="item_price[]" type="number" min="0" step="0.01" value="0.00" required></td><td><input name="item_discount[]" type="number" min="0" max="100" step="0.0001" value="0"></td><td><select name="item_tax_component[]"><option value="NONE" data-rate="0">No tax</option><?php if(!($profile['country_code']==='IN'&&in_array($profile['tax_registration_type'],['unregistered','composition'],true))):?><option value="CGST_SGST" data-rate="<?=e(number_format($taxDefaults['CGST_SGST'],4,'.',''))?>">CGST + SGST</option><option value="IGST" data-rate="<?=e(number_format($taxDefaults['IGST'],4,'.',''))?>">IGST</option><option value="VAT" data-rate="<?=e(number_format($taxDefaults['VAT'],4,'.',''))?>">VAT</option><option value="OTHER" data-rate="<?=e(number_format($taxDefaults['OTHER'],4,'.',''))?>">Other</option><?php endif;?></select></td><td><input name="item_tax[]" type="number" min="0" max="100" step="0.0001" value="0"></td><td><button type="button" class="icon-button remove-quotation-item" aria-label="Remove item" disabled>×</button></td></tr></tbody></table></div>
<div class="form-grid quotation-extra"><div class="field wide"><label for="terms">Terms and payment conditions</label><textarea name="terms" id="terms" rows="2" placeholder="Payment schedule, delivery conditions…"></textarea></div><div class="field wide"><label for="notes">Notes for client</label><textarea name="notes" id="notes" rows="2"></textarea></div></div>
<p class="muted small">Select the tax treatment and enter the applicable rate manually for each line. For CGST + SGST, enter the combined rate; it will be split equally in the document. The quote captures business and client details as a snapshot.</p>
<div class="modal-actions"><button class="btn secondary" type="button" data-modal-close>Cancel</button><button class="btn primary" type="submit" <?=$clients?'':'disabled'?>>Save draft quotation</button></div></form></section></div><?php endif;?>
</main></div>
<script>
document.addEventListener('DOMContentLoaded',function(){
 const body=document.getElementById('quotation-items'), add=document.getElementById('add-quotation-item');
 if(!body||!add)return;
 function refresh(){const rows=body.querySelectorAll('.quotation-item');rows.forEach(row=>{const btn=row.querySelector('.remove-quotation-item');if(btn)btn.disabled=rows.length===1;});}
 add.addEventListener('click',function(){if(body.querySelectorAll('.quotation-item').length>=30)return;const row=body.querySelector('.quotation-item').cloneNode(true);row.querySelectorAll('input').forEach(input=>{if(input.name==='item_quantity[]')input.value='1';else if(input.name==='item_unit[]')input.value='unit';else if(input.name==='item_price[]')input.value='0.00';else if(input.name==='item_description[]')input.value='';else if(input.name==='item_tax[]')input.value='0';else input.value='';});row.querySelector('select[name="item_tax_component[]"]').value='NONE';body.appendChild(row);refresh();});
 body.addEventListener('change',function(event){if(event.target.matches('select[name="item_tax_component[]"]')){const rate=event.target.selectedOptions[0].dataset.rate;if(rate!==undefined)event.target.closest('tr').querySelector('input[name="item_tax[]"]').value=rate;}});
 body.addEventListener('click',function(event){const button=event.target.closest('.remove-quotation-item');if(button&&body.querySelectorAll('.quotation-item').length>1){button.closest('.quotation-item').remove();refresh();}});
 refresh();
});
</script></body></html>
