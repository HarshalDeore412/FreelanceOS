<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_permission('manage_workspace');

$workspaceId = current_workspace_id();
$workspaceStmt = $pdo->prepare('SELECT name FROM workspaces WHERE id=? LIMIT 1');
$workspaceStmt->execute([$workspaceId]);
$workspaceName = (string)($workspaceStmt->fetchColumn() ?: ($_SESSION['workspace_name'] ?? 'FreelanceOS'));
$currencies = ['INR','USD','GBP','EUR','AUD'];
$countries = ['IN'=>'India','US'=>'United States','GB'=>'United Kingdom','AU'=>'Australia','CA'=>'Canada','AE'=>'United Arab Emirates','SG'=>'Singapore','ZZ'=>'Other'];
$taxTypes = ['unregistered'=>'Not registered','regular'=>'Regular GST','composition'=>'Composition GST','other'=>'Other / foreign tax registration'];
$timezones = DateTimeZone::listIdentifiers();
$error = '';
$newLogoAbsolute = null;

$profileStmt = $pdo->prepare('SELECT * FROM business_profiles WHERE workspace_id=? LIMIT 1');
$profileStmt->execute([$workspaceId]);
$profile = $profileStmt->fetch();

if (!$profile) {
    $create = $pdo->prepare('INSERT INTO business_profiles (workspace_id,legal_name,display_name) VALUES (?,?,?)');
    $create->execute([$workspaceId, (string)($_SESSION['workspace_name'] ?? ''), (string)($_SESSION['workspace_name'] ?? '')]);
    $profileStmt->execute([$workspaceId]);
    $profile = $profileStmt->fetch();
}
$oldLogoPath = (string)($profile['logo_path'] ?? '');
$currentLogoUrl = business_logo_url($workspaceId);

$taxStmt = $pdo->prepare('SELECT component_code,label,rate,is_active FROM business_tax_rates WHERE workspace_id=?');
$taxStmt->execute([$workspaceId]);
$taxRows = [];
foreach ($taxStmt->fetchAll() as $taxRow) $taxRows[$taxRow['component_code']] = $taxRow;
$taxDefinitions = [
    'CGST' => 'Central GST (CGST)',
    'SGST' => 'State GST (SGST)',
    'IGST' => 'Integrated GST (IGST)',
    'VAT' => 'VAT',
    'OTHER' => 'Other tax'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $data = [
        'workspace_name' => trim((string)($_POST['workspace_name'] ?? $workspaceName)),
        'legal_name' => trim((string)($_POST['legal_name'] ?? '')),
        'display_name' => trim((string)($_POST['display_name'] ?? '')),
        'email' => trim((string)($_POST['email'] ?? '')),
        'phone' => trim((string)($_POST['phone'] ?? '')),
        'website' => trim((string)($_POST['website'] ?? '')),
        'address_line1' => trim((string)($_POST['address_line1'] ?? '')),
        'address_line2' => trim((string)($_POST['address_line2'] ?? '')),
        'city' => trim((string)($_POST['city'] ?? '')),
        'state_region' => trim((string)($_POST['state_region'] ?? '')),
        'state_code' => strtoupper(trim((string)($_POST['state_code'] ?? ''))),
        'postal_code' => trim((string)($_POST['postal_code'] ?? '')),
        'country_code' => (string)($_POST['country_code'] ?? 'IN'),
        'gstin' => strtoupper(trim((string)($_POST['gstin'] ?? ''))),
        'pan' => strtoupper(trim((string)($_POST['pan'] ?? ''))),
        'tax_registration_type' => (string)($_POST['tax_registration_type'] ?? 'unregistered'),
        'default_currency' => (string)($_POST['default_currency'] ?? 'INR'),
        'reporting_currency' => (string)($_POST['reporting_currency'] ?? 'INR'),
        'timezone' => (string)($_POST['timezone'] ?? 'Asia/Kolkata'),
        'financial_year_start_month' => filter_var($_POST['financial_year_start_month'] ?? 4, FILTER_VALIDATE_INT),
        'financial_year_start_day' => filter_var($_POST['financial_year_start_day'] ?? 1, FILTER_VALIDATE_INT),
        'invoice_prefix' => strtoupper(trim((string)($_POST['invoice_prefix'] ?? 'INV'))),
        'next_invoice_number' => filter_var($_POST['next_invoice_number'] ?? 1, FILTER_VALIDATE_INT),
        'quotation_prefix' => strtoupper(trim((string)($_POST['quotation_prefix'] ?? 'QUO'))),
        'next_quotation_number' => filter_var($_POST['next_quotation_number'] ?? 1, FILTER_VALIDATE_INT),
        'default_payment_terms_days' => filter_var($_POST['default_payment_terms_days'] ?? 15, FILTER_VALIDATE_INT),
        'default_tax_inclusive' => isset($_POST['default_tax_inclusive']) ? 1 : 0,
    ];

    if ($data['workspace_name'] === '') $error = 'Workspace name is required.';
    elseif (strlen($data['workspace_name']) > 160) $error = 'Workspace name must be 160 characters or fewer.';
    elseif ($data['legal_name'] === '' || $data['display_name'] === '') $error = 'Legal name and display name are required.';
    elseif (strlen($data['legal_name']) > 180 || strlen($data['display_name']) > 180) $error = 'Business names must be 180 characters or fewer.';
    elseif ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $error = 'Enter a valid business email address.';
    elseif ($data['website'] !== '' && (!filter_var($data['website'], FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($data['website'], PHP_URL_SCHEME)), ['http','https'], true))) $error = 'Website must be a valid http or https URL.';
    elseif (!isset($countries[$data['country_code']])) $error = 'Choose a supported country.';
    elseif (!in_array($data['tax_registration_type'], array_keys($taxTypes), true)) $error = 'Choose a valid tax registration type.';
    elseif (in_array($data['tax_registration_type'], ['regular','composition'], true) && $data['country_code'] === 'IN' && (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $data['gstin']) || !preg_match('/^[0-9]{2}$/', $data['state_code']) || substr($data['gstin'],0,2) !== $data['state_code'])) $error = 'For Indian regular or composition GST registration, enter a GSTIN in the correct 15-character format and the matching two-digit GST state code.';
    elseif (!in_array($data['default_currency'], $currencies, true) || !in_array($data['reporting_currency'], $currencies, true)) $error = 'Choose a supported currency.';
    elseif (!in_array($data['timezone'], $timezones, true)) $error = 'Choose a valid timezone.';
    elseif ($data['financial_year_start_month'] === false || $data['financial_year_start_month'] < 1 || $data['financial_year_start_month'] > 12) $error = 'Financial year start month must be between 1 and 12.';
    elseif ($data['financial_year_start_day'] === false || $data['financial_year_start_day'] < 1 || $data['financial_year_start_day'] > 31) $error = 'Financial year start day must be between 1 and 31.';
    elseif ($data['next_invoice_number'] === false || $data['next_invoice_number'] < 1 || $data['next_quotation_number'] === false || $data['next_quotation_number'] < 1) $error = 'Document sequence numbers must be positive whole numbers.';
    elseif ($data['default_payment_terms_days'] === false || $data['default_payment_terms_days'] > 365) $error = 'Payment terms must be between 0 and 365 days.';
    elseif ($data['invoice_prefix'] === '' || strlen($data['invoice_prefix']) > 20 || !preg_match('/^[A-Z0-9-]+$/', $data['invoice_prefix'])) $error = 'Invoice prefix may contain only letters, numbers and hyphens (up to 20 characters).';
    elseif ($data['quotation_prefix'] === '' || strlen($data['quotation_prefix']) > 20 || !preg_match('/^[A-Z0-9-]+$/', $data['quotation_prefix'])) $error = 'Quotation prefix may contain only letters, numbers and hyphens (up to 20 characters).';

    $taxInput = [];
    foreach ($taxDefinitions as $code => $label) {
        $raw = trim((string)($_POST['tax_rate'][$code] ?? '0'));
        $rate = $raw === '' ? 0 : (is_numeric($raw) ? (float)$raw : -1);
        $active = isset($_POST['tax_active'][$code]) ? 1 : 0;
        if ($rate < 0 || $rate > 100) $error = 'Tax rates must be between 0 and 100.';
        $taxInput[$code] = ['label'=>$label,'rate'=>$rate,'active'=>$active];
    }

    $logoPath = $profile['logo_path'] ?? null;
    $removeLogo = isset($_POST['remove_logo']) && $_POST['remove_logo'] === '1';
    if (isset($_FILES['business_logo']) && ($_FILES['business_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $upload = $_FILES['business_logo'];
        if (($upload['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) $error = 'Logo upload failed. Choose the image again.';
        elseif (!is_uploaded_file($upload['tmp_name']) || (int)$upload['size'] > 2 * 1024 * 1024) $error = 'Choose an image smaller than 2 MB.';
        else {
            $imageInfo = @getimagesize($upload['tmp_name']);
            $mime = $imageInfo['mime'] ?? '';
            $extensions = ['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
            if (!$imageInfo || !isset($extensions[$mime]) || (int)$imageInfo[0] > 3000 || (int)$imageInfo[1] > 3000) $error = 'Use a valid PNG, JPG or WebP image up to 3000 × 3000 pixels.';
            else {
                $directory = __DIR__ . '/uploads/business-logos';
                if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) $error = 'Could not prepare secure logo storage.';
                else {
                    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                    $destination = $directory . '/' . $filename;
                    if (!move_uploaded_file($upload['tmp_name'], $destination)) $error = 'Could not save the uploaded logo.';
                    else { $newLogoAbsolute = $destination; $logoPath = 'uploads/business-logos/' . $filename; }
                }
            }
        }
    } elseif ($removeLogo) $logoPath = null;

    if ($error === '') {
        try {
            $pdo->beginTransaction();
            $workspaceUpdate = $pdo->prepare('UPDATE workspaces SET name=? WHERE id=?');
            $workspaceUpdate->execute([$data['workspace_name'], $workspaceId]);
            $sql = 'UPDATE business_profiles SET legal_name=?,display_name=?,email=?,phone=?,website=?,address_line1=?,address_line2=?,city=?,state_region=?,state_code=?,postal_code=?,country_code=?,gstin=?,pan=?,tax_registration_type=?,default_currency=?,reporting_currency=?,timezone=?,financial_year_start_month=?,financial_year_start_day=?,invoice_prefix=?,next_invoice_number=?,quotation_prefix=?,next_quotation_number=?,default_payment_terms_days=?,default_tax_inclusive=?,logo_path=? WHERE workspace_id=?';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $data['legal_name'],$data['display_name'],$data['email'] ?: null,$data['phone'] ?: null,$data['website'] ?: null,
                $data['address_line1'] ?: null,$data['address_line2'] ?: null,$data['city'] ?: null,$data['state_region'] ?: null,
                $data['state_code'] ?: null,$data['postal_code'] ?: null,$data['country_code'],$data['gstin'] ?: null,$data['pan'] ?: null,
                $data['tax_registration_type'],$data['default_currency'],$data['reporting_currency'],$data['timezone'],
                $data['financial_year_start_month'],$data['financial_year_start_day'],$data['invoice_prefix'],$data['next_invoice_number'],
                $data['quotation_prefix'],$data['next_quotation_number'],$data['default_payment_terms_days'],$data['default_tax_inclusive'],$logoPath,$workspaceId
            ]);
            $upsertTax = $pdo->prepare('INSERT INTO business_tax_rates (workspace_id,component_code,label,rate,is_active) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE label=VALUES(label),rate=VALUES(rate),is_active=VALUES(is_active)');
            foreach ($taxInput as $code => $tax) $upsertTax->execute([$workspaceId,$code,$tax['label'],$tax['rate'],$tax['active']]);
            log_activity($pdo, 'update_settings', 'business_profile', (int)$profile['id'], 'Updated business and billing settings');
            $pdo->commit();
            $_SESSION['workspace_name'] = $data['workspace_name'];
            $workspaceName = $data['workspace_name'];
            if ($oldLogoPath !== '' && $oldLogoPath !== $logoPath && preg_match('#^uploads/business-logos/[a-f0-9]{32}\\.(?:png|jpe?g|webp)$#i', $oldLogoPath)) {
                $oldAbsolute = __DIR__ . '/' . $oldLogoPath;
                if (is_file($oldAbsolute)) @unlink($oldAbsolute);
            }
            flash('Workspace and business settings saved.');
            header('Location: settings.php');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[FreelanceOS] Business settings save failed: '.$e->getMessage());
            if ($newLogoAbsolute && is_file($newLogoAbsolute)) @unlink($newLogoAbsolute);
            $error = 'Could not save settings. Check the database migration and try again.';
        }
    }
    if ($error !== '' && $newLogoAbsolute && is_file($newLogoAbsolute)) @unlink($newLogoAbsolute);
    $profile = array_merge($profile, $data);
    $workspaceName = $data['workspace_name'];
    if ($error !== '' && isset($logoPath)) $profile['logo_path'] = $oldLogoPath ?: null;
    foreach ($taxInput as $code => $tax) $taxRows[$code] = ['component_code'=>$code,'label'=>$tax['label'],'rate'=>$tax['rate'],'is_active'=>$tax['active']];
}

$flash = get_flash();
function settingsField(string $label, string $name, mixed $value, string $type='text', bool $required=false, string $hint=''): void {
    echo '<div class="field"><label for="'.e($name).'">'.e($label).($required?' *':'').'</label><input id="'.e($name).'" name="'.e($name).'" type="'.e($type).'" value="'.e($value ?? '').'" '.($required?'required':'').'>';
    if ($hint !== '') echo '<small class="field-hint">'.e($hint).'</small>';
    echo '</div>';
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Business settings · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><script defer src="assets/js/app.js"></script></head>
<body><div class="layout">
<?php render_app_sidebar(); ?>
<main class="main"><header class="topbar"><div><p class="eyebrow"><?=e($_SESSION['workspace_name'] ?? 'WORKSPACE')?> / CONFIGURATION</p><h1>Workspace &amp; business settings</h1><p class="muted">Edit your workspace name, business identity and billing defaults before creating quotations and invoices.</p></div></header>
<?php if($flash):?><div class="alert" role="status"><?=e($flash['message'])?></div><?php endif;?><?php if($error):?><div class="alert error" role="alert"><?=e($error)?></div><?php endif;?>
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="_csrf" value="<?=e(csrf_token())?>">
<section class="panel settings-section"><div class="panel-head"><div><h2>Workspace details</h2><p class="muted">This is the workspace name shown in the sidebar, dashboard and document branding. It is separate from your legal and display business names.</p></div></div><div class="form-grid">
<?php settingsField('Workspace name','workspace_name',$workspaceName,'text',true,'This name will appear on quotations, invoices and email communications.');?></div></section>
<section class="panel settings-section"><div class="panel-head"><div><h2>Business identity</h2><p class="muted">These details will appear on future quotations and invoices.</p></div></div><div class="form-grid">
<div class="field wide"><label for="business_logo">Business logo</label><input id="business_logo" name="business_logo" type="file" accept="image/png,image/jpeg,image/webp"><small class="logo-upload-help">PNG, JPG or WebP · maximum 2 MB · maximum 3000 × 3000 pixels. Used across your workspace, quotations, invoices and email branding.</small></div>
<?php if ($currentLogoUrl): ?><div class="field wide"><div class="business-logo-preview"><img src="<?=e($currentLogoUrl)?>" alt="Current business logo"><label class="check-field"><input type="checkbox" name="remove_logo" value="1"> Remove current logo (unless replaced by a new upload)</label></div></div><?php endif; ?>
<?php settingsField('Legal business name','legal_name',$profile['legal_name'],'text',true,'Registered/legal name, if applicable.');settingsField('Display name','display_name',$profile['display_name'],'text',true,'Name shown prominently on documents.');settingsField('Business email','email',$profile['email'],'email');settingsField('Business phone','phone',$profile['phone'],'tel');settingsField('Website','website',$profile['website'],'url');settingsField('GSTIN / tax registration number','gstin',$profile['gstin'],'text',false,'Leave blank while unregistered. Enter a valid GSTIN only after registration is granted; the first two digits must match the supplier state code.');settingsField('PAN','pan',$profile['pan'],'text'); ?>
<div class="field"><label for="tax_registration_type">Tax registration / business tax status</label><select id="tax_registration_type" name="tax_registration_type"><?php foreach($taxTypes as $v=>$label):?><option value="<?=e($v)?>" <?=$profile['tax_registration_type']===$v?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></div><p class="field-hint wide">Choose Not registered while you do not have an active GST registration. Only switch to Regular GST after your GST registration is granted and you have the GSTIN. Unregistered businesses issue ordinary commercial invoices and must not add GST as a separate tax. The app will enable GST document and tax options only for the registered status. Supply and place-of-supply details are captured separately on each document.</p>
</div></section>
<section class="panel settings-section"><div class="panel-head"><div><h2>Business address</h2><p class="muted">Used for document headers and tax-place information.</p></div></div><div class="form-grid">
<?php settingsField('Address line 1','address_line1',$profile['address_line1']);settingsField('Address line 2','address_line2',$profile['address_line2']);settingsField('City','city',$profile['city']);settingsField('State / region','state_region',$profile['state_region']);settingsField('State code','state_code',$profile['state_code'],'text',false,'For Indian GST registrations, use the two-digit GST state code (for example, 27 for Maharashtra).');settingsField('Postal code','postal_code',$profile['postal_code']);?>
<div class="field"><label for="country_code">Country</label><select id="country_code" name="country_code"><?php foreach($countries as $v=>$label):?><option value="<?=e($v)?>" <?=$profile['country_code']===$v?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></div>
</div></section>
<section class="panel settings-section"><div class="panel-head"><div><h2>Currency and regional settings</h2><p class="muted">Original document currency will be preserved; reporting currency is for summaries.</p></div></div><div class="form-grid">
<div class="field"><label for="default_currency">Default document currency</label><select id="default_currency" name="default_currency"><?php foreach($currencies as $c):?><option value="<?=$c?>" <?=$profile['default_currency']===$c?'selected':''?>><?=$c?></option><?php endforeach;?></select></div>
<div class="field"><label for="reporting_currency">Reporting currency</label><select id="reporting_currency" name="reporting_currency"><?php foreach($currencies as $c):?><option value="<?=$c?>" <?=$profile['reporting_currency']===$c?'selected':''?>><?=$c?></option><?php endforeach;?></select></div>
<div class="field"><label for="timezone">Timezone</label><select id="timezone" name="timezone"><?php foreach($timezones as $tz):?><option value="<?=$tz?>" <?=$profile['timezone']===$tz?'selected':''?>><?=$tz?></option><?php endforeach;?></select></div>
<div class="field"><label for="default_payment_terms_days">Default payment terms (days)</label><input id="default_payment_terms_days" name="default_payment_terms_days" type="number" min="0" max="365" value="<?=e($profile['default_payment_terms_days'])?>"></div>
</div></section>
<section class="panel settings-section"><div class="panel-head"><div><h2>Document numbering and financial year</h2><p class="muted">These are starting settings. Number allocation will be implemented with quotation and invoice creation.</p></div></div><div class="form-grid">
<?php settingsField('Invoice prefix','invoice_prefix',$profile['invoice_prefix'],'text',true,'Example: INV or HD-INV.');settingsField('Next invoice number','next_invoice_number',$profile['next_invoice_number'],'number',true);settingsField('Quotation prefix','quotation_prefix',$profile['quotation_prefix'],'text',true,'Example: QUO or HD-QUO.');settingsField('Next quotation number','next_quotation_number',$profile['next_quotation_number'],'number',true);?>
<div class="field"><label for="financial_year_start_month">Financial year starts (month)</label><select id="financial_year_start_month" name="financial_year_start_month"><?php for($m=1;$m<=12;$m++):?><option value="<?=$m?>" <?=(int)$profile['financial_year_start_month']===$m?'selected':''?>><?=date('F',mktime(0,0,0,$m,1))?></option><?php endfor;?></select></div>
<?php settingsField('Financial year start day','financial_year_start_day',$profile['financial_year_start_day'],'number',true,'India commonly uses 1 April; adjust if your business uses another period.');?>
<label class="check-field"><input type="checkbox" name="default_tax_inclusive" value="1" <?=$profile['default_tax_inclusive']?'checked':''?>> Prices entered are tax-inclusive by default</label>
</div></section>
<section class="panel settings-section"><div class="panel-head"><div><h2>Tax rate configuration</h2><p class="muted">These saved rates prefill the manual tax-rate field when you select a tax component on a quotation or invoice. You can override the rate for each line.</p></div></div><div class="table-wrap"><table><thead><tr><th>Tax component</th><th>Rate (%)</th><th>Enabled</th></tr></thead><tbody><?php foreach($taxDefinitions as $code=>$label):$tax=$taxRows[$code]??['rate'=>'0.0000','is_active'=>0];?><tr><td><b><?=e($label)?></b></td><td><input class="table-input" type="number" name="tax_rate[<?=e($code)?>]" min="0" max="100" step="0.0001" value="<?=e($tax['rate'])?>"></td><td><input type="checkbox" name="tax_active[<?=e($code)?>]" value="1" <?=$tax['is_active']?'checked':''?> aria-label="Enable <?=e($label)?>"></td></tr><?php endforeach;?></tbody></table></div><p class="muted small">Rates are editable defaults only. While your Indian business is marked Not registered, GST components are not offered on quotations or invoices and the server rejects GST charges. After GST registration is granted, update the registration status, GSTIN and two-digit state code here; then configure rates only after confirming the correct service classification and rate with a CA. Turnover thresholds and compulsory-registration exceptions depend on your facts and are not decided by this software.</p></section>
<div class="settings-actions"><button class="btn primary" type="submit">Save business settings</button></div>
</form>
</main></div></body></html>
