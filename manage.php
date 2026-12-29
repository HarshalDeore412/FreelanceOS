<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$modules = [
 'leads'=>['title'=>'Leads','table'=>'leads','fields'=>['name'=>['Contact name','text',true],'business'=>['Business','text',false],'email'=>['Email','email',false],'phone'=>['Phone','text',false],'source'=>['Source','text',false],'status'=>['Status','select',['new'=>'New','contacted'=>'Contacted','qualified'=>'Qualified','proposal'=>'Proposal','won'=>'Won','lost'=>'Lost']],'estimated_value'=>['Estimated value (₹)','number',false],'next_follow_up'=>['Next follow-up','date',false],'notes'=>['Notes','textarea',false]]],
 'clients'=>['title'=>'Clients','table'=>'clients','fields'=>['name'=>['Client name','text',true],'company'=>['Company','text',false],'email'=>['Email','email',false],'phone'=>['Phone','text',false],'address'=>['Address','textarea',false],'notes'=>['Notes','textarea',false]]],
 'projects'=>['title'=>'Projects','table'=>'projects','fields'=>['client_id'=>['Client','clients',true],'name'=>['Project name','text',true],'description'=>['Description','textarea',false],'status'=>['Status','select',['planned'=>'Planned','in_progress'=>'In progress','on_hold'=>'On hold','completed'=>'Completed','cancelled'=>'Cancelled']],'start_date'=>['Start date','date',false],'due_date'=>['Due date','date',false],'budget'=>['Budget (₹)','number',false]]],
 'tasks'=>['title'=>'Tasks','table'=>'tasks','fields'=>['project_id'=>['Project','projects',true],'title'=>['Task title','text',true],'details'=>['Details','textarea',false],'status'=>['Status','select',['todo'=>'To do','doing'=>'In progress','done'=>'Done']],'due_date'=>['Due date','date',false]]]
];
$key=$_GET['module']??'leads';
if(!isset($modules[$key])) $key='leads';
$m=$modules[$key]; $error='';

if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 $action=$_POST['action']??'create';

 if($key==='leads' && $action==='import'){
  if(!isset($_FILES['leads_csv']) || $_FILES['leads_csv']['error']!==UPLOAD_ERR_OK){
   $error='Please choose a valid CSV file to import.';
  } elseif($_FILES['leads_csv']['size']>2*1024*1024){
   $error='CSV file must be 2 MB or smaller.';
  } else {
   $handle=fopen($_FILES['leads_csv']['tmp_name'],'r');
   if(!$handle){$error='Unable to read the uploaded CSV file.';}
   else {
    $headers=fgetcsv($handle);
    $allowed=['name','business','email','phone','source','status','estimated_value','next_follow_up','notes'];
    $headers=is_array($headers)?array_map(static fn($v)=>strtolower(trim((string)$v)), $headers):[];
    $headers=array_map(static fn($v)=>preg_replace('/[^a-z0-9_]/','_', $v),$headers);
    if(!in_array('name',$headers,true)) $error='CSV must include a name column. Use the sample header format shown in the import window.';
    else {
     $positions=[]; foreach($headers as $i=>$h){if(in_array($h,$allowed,true))$positions[$h]=$i;}
     $inserted=0; $skipped=0; $pdo->beginTransaction();
     try{
      $stmt=$pdo->prepare('INSERT INTO leads (name,business,email,phone,source,status,estimated_value,next_follow_up,notes) VALUES (?,?,?,?,?,?,?,?,?)');
      while(($data=fgetcsv($handle))!==false){
       if(count(array_filter($data,static fn($v)=>trim((string)$v)!==''))===0) continue;
       $record=[]; foreach($allowed as $field){$record[$field]=isset($positions[$field])?trim((string)($data[$positions[$field]]??'')):'';}
       if($record['name']===''){ $skipped++; continue; }
       if($record['email']!=='' && !filter_var($record['email'],FILTER_VALIDATE_EMAIL)){ $skipped++; continue; }
       if($record['estimated_value']!=='' && (!is_numeric($record['estimated_value'])||(float)$record['estimated_value']<0)){ $skipped++; continue; }
       if($record['status']==='' )$record['status']='new';
       if(!in_array($record['status'],['new','contacted','qualified','proposal','won','lost'],true))$record['status']='new';
       $stmt->execute([$record['name'],$record['business']?:null,$record['email']?:null,$record['phone']?:null,$record['source']?:null,$record['status'],$record['estimated_value']!==''?$record['estimated_value']:null,$record['next_follow_up']?:null,$record['notes']?:null]);
       $inserted++;
       if($inserted+$skipped>=1000) break;
      }
      $pdo->commit();
      flash("Imported {$inserted} leads".($skipped?", skipped {$skipped} invalid or incomplete rows.":'.'));
      fclose($handle); header('Location: manage.php?module=leads'); exit;
     }catch(Throwable $e){$pdo->rollBack();$error='Import failed. Check that your CSV columns and dates are valid.';}
    }
    if(is_resource($handle))fclose($handle);
   }
  }
 } else {
  $cols=[];$vals=[];
  foreach($m['fields'] as $field=>$meta){
   $value=trim((string)($_POST[$field]??''));
   if(($meta[2]??false)===true && $value===''){$error=$meta[0].' is required.';break;}
   if($value==='')continue;
   if($field==='email' && !filter_var($value,FILTER_VALIDATE_EMAIL)){$error='Enter a valid email address.';break;}
   if(in_array($field,['estimated_value','budget'],true) && (!is_numeric($value)||(float)$value<0)){$error='Enter a valid non-negative amount.';break;}
   if($meta[1]==='select' && !array_key_exists($value,$meta[2])){$error='Choose a valid '.$meta[0].'.';break;}
   $cols[]=$field;$vals[]=$value;
  }
  if(!$error && $cols){$sql='INSERT INTO '.$m['table'].' ('.implode(',',$cols).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).')';$stmt=$pdo->prepare($sql);$stmt->execute($vals);flash($m['title'].' record added.');header('Location: manage.php?module='.$key);exit;}
 }
}
$rows=$pdo->query('SELECT * FROM '.$m['table'].' ORDER BY id DESC LIMIT 100')->fetchAll();
$clients=$key==='projects'?$pdo->query('SELECT id,name,company FROM clients ORDER BY name')->fetchAll():[];
$projects=$key==='tasks'?$pdo->query('SELECT id,name FROM projects ORDER BY name')->fetchAll():[];
$flash=get_flash();
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($m['title'])?> · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><script src="assets/js/app.js" defer></script></head><body><div class="layout"><aside class="sidebar"><a class="brand" href="index.php"><span class="brand-mark">F</span><span>FreelanceOS<small>WORKSPACE</small></span></a><nav><a href="index.php">▦ <span>Overview</span></a><?php foreach($modules as $slug=>$item):?><a class="<?=$slug===$key?'active':''?>" href="manage.php?module=<?=$slug?>">◈ <span><?=e($item['title'])?></span></a><?php endforeach;?></nav><div class="sidebar-bottom"><div class="user-chip"><span class="avatar"><?=e(strtoupper(substr($_SESSION['user_name'],0,1)))?></span><span><?=e($_SESSION['user_name'])?><small>Administrator</small></span></div><a class="logout" href="logout.php">Sign out ↗</a></div></aside><main class="main"><header class="topbar"><div><p class="eyebrow">WORKSPACE / <?=e(strtoupper($key))?></p><h1><?=e($m['title'])?></h1><p class="muted">Manage and review your <?=strtolower(e($m['title']))?>.</p></div><div class="header-actions"><?php if($key==='leads'):?><button class="btn secondary" type="button" data-modal-open="import-leads-modal">⇧ Import leads</button><?php endif;?><?php if($key==='leads'):?><button class="btn primary" type="button" data-modal-open="add-record-modal">＋ Add Lead</button><?php else:?><a class="btn primary" href="#new-record">＋ Add <?=e(rtrim($m['title'],'s'))?></a><?php endif;?></div></header><?php if($flash):?><div class="alert"><?=e($flash['message'])?></div><?php endif;?><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?>
<?php if($key!=='leads'):?><section class="panel" id="new-record"><div class="panel-head"><div><h2>New <?=e(rtrim($m['title'],'s'))?></h2><p class="muted">Fields marked required must be completed.</p></div></div><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><?php foreach($m['fields'] as $field=>$meta):?><div class="field <?=$meta[1]==='textarea'?'wide':''?>"><label><?=e($meta[0])?><?=($meta[2]??false)===true?' *':''?></label><?php if($meta[1]==='select'):?><select name="<?=e($field)?>"><?php foreach($meta[2] as $v=>$label):?><option value="<?=e($v)?>"><?=e($label)?></option><?php endforeach;?></select><?php elseif($meta[1]==='clients'||$meta[1]==='projects'):$options=$meta[1]==='clients'?$clients:$projects;?><select name="<?=e($field)?>" required><option value="">Choose…</option><?php foreach($options as $o):?><option value="<?=$o['id']?>"><?=e($o['name'].(isset($o['company'])&&$o['company']?' · '.$o['company']:''))?></option><?php endforeach;?></select><?php elseif($meta[1]==='textarea'):?><textarea name="<?=e($field)?>" rows="3"></textarea><?php else:?><input type="<?=e($meta[1])?>" name="<?=e($field)?>" <?=$meta[1]==='number'?'min="0" step="0.01"':''?> <?=($meta[2]??false)===true?'required':''?>><?php endif;?></div><?php endforeach;?><div class="field wide"><button class="btn primary">Save <?=e(rtrim($m['title'],'s'))?></button></div></form></section><?php endif;?>
<section class="panel"><div class="panel-head"><div><h2>Recent <?=e($m['title'])?></h2><p class="muted">Showing up to 100 newest records.</p></div><span class="record-count"><?=count($rows)?> records</span></div><div class="table-wrap"><table><thead><tr><?php foreach(array_keys($m['fields']) as $col):?><th><?=e(str_replace('_',' ',$col))?></th><?php endforeach;?></tr></thead><tbody><?php foreach($rows as $row):?><tr><?php foreach(array_keys($m['fields']) as $col):?><td><?=e($row[$col]??'—')?></td><?php endforeach;?></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="<?=count($m['fields'])?>"><div class="empty compact"><b>No leads yet</b><p>Use Add <?=e(rtrim($m['title'],'s'))?> or import a CSV to get started.</p></div></td></tr><?php endif;?></tbody></table></div></section>
<?php if($key==='leads'):?><div class="modal-backdrop" id="add-record-modal" aria-hidden="true"><section class="modal-card" role="dialog" aria-modal="true" aria-labelledby="add-lead-title"><div class="modal-head"><div><h2 id="add-lead-title">Add a lead</h2><p class="muted">Enter the prospect details below.</p></div><button class="icon-button" type="button" data-modal-close aria-label="Close">×</button></div><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="create"><?php foreach($m['fields'] as $field=>$meta):?><div class="field <?=$meta[1]==='textarea'?'wide':''?>"><label><?=e($meta[0])?><?=($meta[2]??false)===true?' *':''?></label><?php if($meta[1]==='select'):?><select name="<?=e($field)?>"><?php foreach($meta[2] as $v=>$label):?><option value="<?=e($v)?>"><?=e($label)?></option><?php endforeach;?></select><?php elseif($meta[1]==='textarea'):?><textarea name="<?=e($field)?>" rows="3"></textarea><?php else:?><input type="<?=e($meta[1])?>" name="<?=e($field)?>" <?=$meta[1]==='number'?'min="0" step="0.01"':''?> <?=($meta[2]??false)===true?'required':''?>><?php endif;?></div><?php endforeach;?><div class="modal-actions wide"><button class="btn secondary" type="button" data-modal-close>Cancel</button><button class="btn primary" type="submit">Save lead</button></div></form></section></div>
<div class="modal-backdrop" id="import-leads-modal" aria-hidden="true"><section class="modal-card compact-modal" role="dialog" aria-modal="true" aria-labelledby="import-leads-title"><div class="modal-head"><div><h2 id="import-leads-title">Import leads from CSV</h2><p class="muted">Upload a CSV file containing your lead list.</p></div><button class="icon-button" type="button" data-modal-close aria-label="Close">×</button></div><div class="import-help"><strong>CSV column format</strong><code>name,business,email,phone,source,status,estimated_value,next_follow_up,notes</code><p>Required: <b>name</b>. Status values: new, contacted, qualified, proposal, won, lost. Maximum 2 MB and 1,000 rows per import.</p><a href="assets/sample-leads.csv" download>Download sample CSV</a></div><form method="post" enctype="multipart/form-data" class="import-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="import"><label class="upload-zone"><span>⇧</span><b>Choose a CSV file</b><small>CSV only · up to 2 MB</small><input type="file" name="leads_csv" accept=".csv,text/csv" required></label><div class="modal-actions"><button class="btn secondary" type="button" data-modal-close>Cancel</button><button class="btn primary" type="submit">Import leads</button></div></form></section></div><?php endif;?></main></div></body></html>
