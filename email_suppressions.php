<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_permission('update');
$workspaceId=current_workspace_id();$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$action=(string)($_POST['action']??'');
 if($action==='add'){
  $email=strtolower(trim((string)($_POST['email']??'')));$reason=trim((string)($_POST['reason']??'Unsubscribed'));
  if(!filter_var($email,FILTER_VALIDATE_EMAIL))$error='Enter a valid email address.';
  elseif($reason===''||strlen($reason)>120)$error='Enter a reason up to 120 characters.';
  else{$s=$pdo->prepare('INSERT INTO email_suppressions(workspace_id,email,reason,created_by) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason)');$s->execute([$workspaceId,$email,$reason,(int)$_SESSION['user_id']]);log_activity($pdo,'suppress_email','email',$s->rowCount(),'Added email address to suppression list',['email'=>$email]);flash('Recipient added to the suppression list.');header('Location: email_suppressions.php');exit;}
 }elseif($action==='remove'){
  $id=filter_var($_POST['id']??0,FILTER_VALIDATE_INT)?:0;$s=$pdo->prepare('DELETE FROM email_suppressions WHERE id=? AND workspace_id=?');$s->execute([$id,$workspaceId]);if($s->rowCount()){log_activity($pdo,'remove_email_suppression','email',$id,'Removed email suppression');flash('Suppression removed.');header('Location: email_suppressions.php');exit;}$error='Suppression entry not found.';
 }
}
$s=$pdo->prepare('SELECT * FROM email_suppressions WHERE workspace_id=? ORDER BY created_at DESC');$s->execute([$workspaceId]);$rows=$s->fetchAll();$flash=get_flash();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Email suppressions · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><script defer src="assets/js/app.js"></script></head><body><div class="layout">
<aside class="sidebar"><a class="brand" href="index.php"><span class="brand-mark">F</span><span>FreelanceOS<small>WORKSPACE</small></span></a><nav><a href="index.php">▦ <span>Dashboard</span></a><a href="manage.php?module=leads">◎ <span>Leads</span></a><a href="manage.php?module=clients">♙ <span>Clients</span></a><a href="manage.php?module=projects">▤ <span>Projects</span></a><a href="manage.php?module=tasks">☑ <span>Tasks</span></a><a href="quotations.php">▧ <span>Quotations</span></a><a href="invoices.php">▤ <span>Invoices</span></a><a href="expenses.php">₹ <span>Expenses</span></a><a href="reports.php">▥ <span>Reports</span></a><a class="active" href="email.php">✉ <span>Mail Center</span></a></nav>
<div class="sidebar-bottom"><div class="user-chip"><span class="avatar"><?=e(strtoupper(substr($_SESSION['user_name'],0,1)))?></span><span><?=e($_SESSION['user_name'])?><small><?=e(ucwords(str_replace('_',' ',current_workspace_role())))?></small></span></div><form method="post" action="logout.php" class="logout-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><button class="logout" type="submit">Sign out ↗</button></form></div></aside>
<main class="main"><header class="topbar"><div><p class="eyebrow">WORKSPACE / COMMUNICATIONS</p><h1>Email suppression list</h1><p class="muted">Addresses on this list cannot be emailed from this workspace.</p></div><a class="btn secondary" href="email.php">Back to Mail Center</a></header>
<?php if($flash):?><div class="alert success"><?=e($flash['message'])?></div><?php endif;?><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?>
<section class="panel"><h2>Suppress an email address</h2><form method="post" class="inline-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="add"><div class="field"><label>Email address</label><input type="email" name="email" required placeholder="recipient@example.com"></div><div class="field"><label>Reason</label><input name="reason" maxlength="120" value="Unsubscribed"></div><button class="btn primary" type="submit">Add suppression</button></form></section>
<section class="panel"><div class="panel-head"><div><h2>Suppressed recipients</h2><p class="muted">Remove an entry only when the recipient has clearly asked to be contacted again or the address was added by mistake.</p></div><span class="record-count"><?=count($rows)?> entries</span></div>
<?php if(!$rows):?><p class="muted">No suppressed recipients.</p><?php else:?><div class="table-wrap"><table><thead><tr><th>Email</th><th>Reason</th><th>Added</th><th>Action</th></tr></thead><tbody><?php foreach($rows as $row):?><tr><td><?=e($row['email'])?></td><td><?=e($row['reason'])?></td><td><?=e($row['created_at'])?></td><td><form method="post" data-confirm="Remove this address from the suppression list?"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?=(int)$row['id']?>"><button class="btn small secondary" type="submit">Remove</button></form></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
</main></div></body></html>
