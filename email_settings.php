<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/mailer.php';
require_login();
require_permission('manage_workspace');
$workspaceId = current_workspace_id();
$error = '';
$stmt = $pdo->prepare('SELECT * FROM workspace_email_settings WHERE workspace_id=? LIMIT 1');
$stmt->execute([$workspaceId]);
$settings = $stmt->fetch() ?: [
 'transport'=>'smtp','from_name'=>(string)($_SESSION['workspace_name'] ?? 'FreelanceOS'),
 'from_email'=>'','reply_to'=>'','smtp_host'=>'','smtp_port'=>587,'smtp_security'=>'tls',
 'smtp_username'=>'','smtp_password_encrypted'=>null,'smtp_auth'=>1
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 verify_csrf();
 $action = (string)($_POST['action'] ?? 'save');
 if ($action === 'save') {
  $transport=(string)($_POST['transport']??'smtp');
  $fromName=trim((string)($_POST['from_name']??''));$fromEmail=strtolower(trim((string)($_POST['from_email']??'')));
  $replyTo=strtolower(trim((string)($_POST['reply_to']??'')));
  $host=trim((string)($_POST['smtp_host']??''));$port=filter_var($_POST['smtp_port']??587,FILTER_VALIDATE_INT);
  $security=(string)($_POST['smtp_security']??'tls');$username=trim((string)($_POST['smtp_username']??''));
  $auth=isset($_POST['smtp_auth'])?1:0;$password=(string)($_POST['smtp_password']??'');
  if(!in_array($transport,['mail','smtp'],true))$error='Choose a valid delivery method.';
  elseif($fromName===''||strlen($fromName)>160||!filter_var($fromEmail,FILTER_VALIDATE_EMAIL))$error='Enter a sender name and valid sender email address.';
  elseif($replyTo!==''&&!filter_var($replyTo,FILTER_VALIDATE_EMAIL))$error='Enter a valid reply-to address.';
  elseif($transport==='smtp'&&($host===''||!preg_match('/^(?=.{1,190}$)[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?$/',$host)||$port===false||$port<1||$port>65535||!in_array($security,['none','ssl','tls'],true)))$error='Enter valid SMTP host, port and encryption settings.';
  elseif($transport==='smtp'&&$auth&&$security==='none')$error='SMTP authentication requires SSL/TLS or STARTTLS so credentials are not sent in plain text.';
  elseif($transport==='smtp'&&$auth&&$username==='')$error='Enter the SMTP username or disable authentication.';
  else {
   try {
    $oldPass=(string)($settings['smtp_password_encrypted']??'');
    $encrypted=$password!==''?email_encrypt_password($password):($oldPass?:null);
    if($transport==='smtp'&&$auth&&!$encrypted)$error='Enter the SMTP password.';
    else {
     $save=$pdo->prepare('INSERT INTO workspace_email_settings (workspace_id,transport,from_name,from_email,reply_to,smtp_host,smtp_port,smtp_security,smtp_username,smtp_password_encrypted,smtp_auth,updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE transport=VALUES(transport),from_name=VALUES(from_name),from_email=VALUES(from_email),reply_to=VALUES(reply_to),smtp_host=VALUES(smtp_host),smtp_port=VALUES(smtp_port),smtp_security=VALUES(smtp_security),smtp_username=VALUES(smtp_username),smtp_password_encrypted=VALUES(smtp_password_encrypted),smtp_auth=VALUES(smtp_auth),updated_by=VALUES(updated_by)');
     $save->execute([$workspaceId,$transport,$fromName,$fromEmail,$replyTo?:null,$host?:null,$port?:587,$security,$username?:null,$encrypted,$auth,(int)$_SESSION['user_id']]);
     flash('Email delivery settings saved.');header('Location: email_settings.php');exit;
    }
   } catch(Throwable $e){error_log('[FreelanceOS] Email settings save failed: '.$e->getMessage());$error=$e->getMessage();}
  }
  $settings=array_merge($settings,['transport'=>$transport,'from_name'=>$fromName,'from_email'=>$fromEmail,'reply_to'=>$replyTo,'smtp_host'=>$host,'smtp_port'=>$port?:587,'smtp_security'=>$security,'smtp_username'=>$username,'smtp_auth'=>$auth]);
 } elseif($action==='test') {
  $to=strtolower(trim((string)($_POST['test_email']??'')));
  if(!filter_var($to,FILTER_VALIDATE_EMAIL))$error='Enter a valid test recipient email.';
  else {
   try {
    $stmt=$pdo->prepare('SELECT * FROM workspace_email_settings WHERE workspace_id=?');$stmt->execute([$workspaceId]);$current=$stmt->fetch();
    if(!$current)throw new RuntimeException('Save email settings before sending a test.');
    $html='<div style="font-family:Arial,sans-serif;max-width:600px;margin:auto;padding:28px;color:#172033"><h2>FreelanceOS email test</h2><p>Your configured email transport accepted this test message.</p><p style="color:#64748b">This confirms transport submission only; it does not guarantee inbox delivery.</p></div>';
    $transport=email_send_message($current,$to,'FreelanceOS email configuration test',$html,"FreelanceOS email configuration test\nThe configured transport accepted this message.");
    flash('Test email accepted by '.$transport.'. Check the recipient inbox and spam folder.');header('Location: email_settings.php');exit;
   }catch(Throwable $e){error_log('[FreelanceOS] Email test failed: '.$e->getMessage());$error=$e->getMessage();}
  }
 }
}
$stmt=$pdo->prepare('SELECT * FROM workspace_email_settings WHERE workspace_id=?');$stmt->execute([$workspaceId]);$saved=$stmt->fetch();
$flash=get_flash();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Email settings · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><script defer src="assets/js/app.js"></script></head><body><div class="layout">
<aside class="sidebar"><a class="brand" href="index.php"><span class="brand-mark">F</span><span>FreelanceOS<small>WORKSPACE</small></span></a><nav>
<a href="index.php">▦ <span>Dashboard</span></a><a href="manage.php?module=leads">◎ <span>Leads</span></a><a href="manage.php?module=clients">♙ <span>Clients</span></a><a href="manage.php?module=projects">▤ <span>Projects</span></a><a href="manage.php?module=tasks">☑ <span>Tasks</span></a><a href="quotations.php">▧ <span>Quotations</span></a><a href="invoices.php">▤ <span>Invoices</span></a><a href="expenses.php">₹ <span>Expenses</span></a><a href="reports.php">▥ <span>Reports</span></a><a href="email.php">✉ <span>Mail Center</span></a><a class="active" href="email_settings.php">⚙ <span>Email settings</span></a>
</nav><div class="sidebar-bottom"><div class="user-chip"><span class="avatar"><?=e(strtoupper(substr($_SESSION['user_name'],0,1)))?></span><span><?=e($_SESSION['user_name'])?><small><?=e(ucwords(str_replace('_',' ',current_workspace_role())))?></small></span></div><form method="post" action="logout.php" class="logout-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><button class="logout" type="submit">Sign out ↗</button></form></div></aside>
<main class="main"><header class="topbar"><div><p class="eyebrow">WORKSPACE / COMMUNICATIONS</p><h1>Email settings</h1><p class="muted">Configure PHP mail() or SMTP for this workspace.</p></div><a class="btn secondary" href="email.php">Open Mail Center</a></header>
<?php if($flash):?><div class="alert success"><?=e($flash['message'])?></div><?php endif;?><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?>
<section class="panel"><h2>Sender and delivery</h2><form method="post"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save">
<div class="form-grid"><div class="field"><label>Delivery method</label><select name="transport"><option value="mail" <?=$settings['transport']==='mail'?'selected':''?>>PHP mail()</option><option value="smtp" <?=$settings['transport']==='smtp'?'selected':''?>>SMTP (default)</option></select></div>
<div class="field"><label>Sender name</label><input name="from_name" maxlength="160" required value="<?=e($settings['from_name'])?>"></div><div class="field"><label>Sender email</label><input type="email" name="from_email" maxlength="190" required value="<?=e($settings['from_email'])?>"></div><div class="field"><label>Reply-to (optional)</label><input type="email" name="reply_to" value="<?=e($settings['reply_to']??'')?>"></div>
<div class="field"><label>SMTP host</label><input name="smtp_host" placeholder="smtp.example.com" value="<?=e($settings['smtp_host']??'')?>"></div><div class="field"><label>SMTP port</label><input type="number" name="smtp_port" min="1" max="65535" value="<?=e($settings['smtp_port']??587)?>"></div><div class="field"><label>Encryption</label><select name="smtp_security"><option value="tls" <?=$settings['smtp_security']==='tls'?'selected':''?>>STARTTLS</option><option value="ssl" <?=$settings['smtp_security']==='ssl'?'selected':''?>>SSL/TLS</option><option value="none" <?=$settings['smtp_security']==='none'?'selected':''?>>None (not recommended)</option></select></div><div class="field"><label>SMTP username</label><input name="smtp_username" value="<?=e($settings['smtp_username']??'')?>"></div>
<div class="field"><label>SMTP password</label><input type="password" name="smtp_password" autocomplete="new-password" placeholder="<?=$saved?'Leave blank to keep saved password':'Enter SMTP password'?>"></div><div class="field"><label><input type="checkbox" name="smtp_auth" value="1" <?=$settings['smtp_auth']?'checked':''?>> SMTP authentication required</label></div></div>
<p class="muted small">SMTP passwords are encrypted before being stored. Configure a private encryption key in config/config.php before saving an SMTP password. Never commit that key or your SMTP credentials.</p><button class="btn primary" type="submit">Save email settings</button></form></section>
<section class="panel"><h2>Send a test email</h2><p class="muted">Save settings first. A successful test means the server accepted the message, not guaranteed inbox delivery.</p><form method="post" class="inline-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="test"><div class="field"><label>Test recipient</label><input type="email" name="test_email" required placeholder="you@example.com"></div><button class="btn secondary" type="submit">Send test email</button></form></section>
</main></div></body></html>
