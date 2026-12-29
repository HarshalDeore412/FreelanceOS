<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$modules = [
 'leads'=>['title'=>'Leads','table'=>'leads','fields'=>['name'=>['Contact name','text',true],'business'=>['Business','text',false],'email'=>['Email','email',false],'phone'=>['Phone','text',false],'source'=>['Source','text',false],'status'=>['Status','select',['new'=>'New','contacted'=>'Contacted','qualified'=>'Qualified','proposal'=>'Proposal','won'=>'Won','lost'=>'Lost']],'estimated_value'=>['Estimated value (₹)','number',false],'next_follow_up'=>['Next follow-up','date',false],'notes'=>['Notes','textarea',false]]],
 'clients'=>['title'=>'Clients','table'=>'clients','fields'=>['name'=>['Client name','text',true],'company'=>['Company','text',false],'email'=>['Email','email',false],'phone'=>['Phone','text',false],'address'=>['Address','textarea',false],'gstin'=>['GSTIN / tax number','text',false],'country_code'=>['Country','select',['IN'=>'India','US'=>'United States','GB'=>'United Kingdom','AU'=>'Australia','CA'=>'Canada','AE'=>'United Arab Emirates','SG'=>'Singapore','ZZ'=>'Other']],'state_region'=>['State / region','text',false],'state_code'=>['State code','text',false],'notes'=>['Notes','textarea',false]]],
 'projects'=>['title'=>'Projects','table'=>'projects','fields'=>['client_id'=>['Client','clients',true],'name'=>['Project name','text',true],'description'=>['Description','textarea',false],'status'=>['Status','select',['planned'=>'Planned','in_progress'=>'In progress','on_hold'=>'On hold','completed'=>'Completed','cancelled'=>'Cancelled']],'start_date'=>['Start date','date',false],'due_date'=>['Due date','date',false],'budget'=>['Budget (₹)','number',false]]],
 'tasks'=>['title'=>'Tasks','table'=>'tasks','fields'=>['project_id'=>['Project','projects',true],'title'=>['Task title','text',true],'details'=>['Details','textarea',false],'status'=>['Status','select',['todo'=>'To do','doing'=>'In progress','done'=>'Done']],'due_date'=>['Due date','date',false]]]
];
$key=$_GET['module']??'leads';
if(!isset($modules[$key])) $key='leads';
$m=$modules[$key]; $error='';

if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 $action=$_POST['action']??'create';

 require_permission('create');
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
      $stmt=$pdo->prepare('INSERT INTO leads (workspace_id,name,business,email,phone,source,status,estimated_value,next_follow_up,notes) VALUES (?,?,?,?,?,?,?,?,?,?)');
      while(($data=fgetcsv($handle))!==false){
       if(count(array_filter($data,static fn($v)=>trim((string)$v)!==''))===0) continue;
       $record=[]; foreach($allowed as $field){$record[$field]=isset($positions[$field])?trim((string)($data[$positions[$field]]??'')):'';}
       if($record['name']===''){ $skipped++; continue; }
       if($record['email']!=='' && !filter_var($record['email'],FILTER_VALIDATE_EMAIL)){ $skipped++; continue; }
       if($record['estimated_value']!=='' && (!is_numeric($record['estimated_value'])||(float)$record['estimated_value']<0)){ $skipped++; continue; }
       if(!valid_date_or_empty($record['next_follow_up'])){ $skipped++; continue; }
       if($record['status']==='' )$record['status']='new';
       if(!in_array($record['status'],['new','contacted','qualified','proposal','won','lost'],true))$record['status']='new';
       $stmt->execute([current_workspace_id(),$record['name'],$record['business']?:null,$record['email']?:null,$record['phone']?:null,$record['source']?:null,$record['status'],$record['estimated_value']!==''?$record['estimated_value']:0,$record['next_follow_up']?:null,$record['notes']?:null]);
       $inserted++;
       if($inserted+$skipped>=1000) break;
      }
      $pdo->commit();
      if($inserted>0) log_activity($pdo,'import','lead',null,"Imported {$inserted} leads",['inserted'=>$inserted,'skipped'=>$skipped]);
      flash("Imported {$inserted} leads".($skipped?", skipped {$skipped} invalid or incomplete rows.":'.'));
      fclose($handle); header('Location: manage.php?module=leads'); exit;
     }catch(Throwable $e){$pdo->rollBack();$error='Import failed. Check that your CSV columns and dates are valid.';}
    }
    if(is_resource($handle))fclose($handle);
   }
  }
 } else {
  $cols=['workspace_id'];$vals=[current_workspace_id()];
  foreach($m['fields'] as $field=>$meta){
   $value=trim((string)($_POST[$field]??''));
   if($field==='gstin')$value=strtoupper($value);
   if($field==='state_code' && strtoupper((string)($_POST['country_code']??'IN'))==='IN' && $value!=='' && !preg_match('/^[0-9]{2}$/',$value)){$error='For Indian clients, state code must be the two-digit GST state code.';break;}
   if($field==='gstin' && $value!=='' && strtoupper((string)($_POST['country_code']??'IN'))==='IN' && (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',$value) || (!empty($_POST['state_code']) && substr($value,0,2)!==trim((string)$_POST['state_code'])))){$error='Enter the recipient GSTIN in the correct 15-character format and matching state code.';break;}
   if(($meta[2]??false)===true && $value===''){$error=$meta[0].' is required.';break;}
   if($value==='')continue;
   if($field==='email' && !filter_var($value,FILTER_VALIDATE_EMAIL)){$error='Enter a valid email address.';break;}
   if($field==='client_id' || $field==='project_id'){$relatedTable=$field==='client_id'?'clients':'projects';$check=$pdo->prepare("SELECT COUNT(*) FROM {$relatedTable} WHERE id=? AND workspace_id=?");$check->execute([(int)$value,current_workspace_id()]);if((int)$check->fetchColumn()!==1){$error='Choose a valid record from this workspace.';break;}}
   if(in_array($field,['estimated_value','budget'],true) && (!is_numeric($value)||(float)$value<0)){$error='Enter a valid non-negative amount.';break;}
   if(in_array($field,['next_follow_up','start_date','due_date'],true) && !valid_date_or_empty($value)){$error='Enter a valid date.';break;}
   if($meta[1]==='select' && !array_key_exists($value,$meta[2])){$error='Choose a valid '.$meta[0].'.';break;}
   $cols[]=$field;$vals[]=$value;
  }
  if(!$error && $cols){try{$sql='INSERT INTO '.$m['table'].' ('.implode(',',$cols).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).')';$stmt=$pdo->prepare($sql);$stmt->execute($vals);$entityId=(int)$pdo->lastInsertId();log_activity($pdo,'create',rtrim($key,'s'),$entityId,'Created '.$m['title'].' record');flash($m['title'].' record added.');header('Location: manage.php?module='.$key);exit;}catch(Throwable $e){error_log('[FreelanceOS] Record create failed: '.$e->getMessage());$error='Could not save this record. Check the selected related record and entered values, then try again.';}}
 }
}
if ($key === 'projects') {
 $stmt=$pdo->prepare("SELECT p.*,c.name AS client_display FROM projects p JOIN clients c ON c.id=p.client_id AND c.workspace_id=p.workspace_id WHERE p.workspace_id=? ORDER BY p.id DESC LIMIT 100");$stmt->execute([current_workspace_id()]);$rows=$stmt->fetchAll();
} elseif ($key === 'tasks') {
 $stmt=$pdo->prepare("SELECT t.*,p.name AS project_display FROM tasks t JOIN projects p ON p.id=t.project_id AND p.workspace_id=t.workspace_id WHERE t.workspace_id=? ORDER BY t.id DESC LIMIT 100");$stmt->execute([current_workspace_id()]);$rows=$stmt->fetchAll();
} else {
 $stmt=$pdo->prepare('SELECT * FROM '.$m['table'].' WHERE workspace_id=? ORDER BY id DESC LIMIT 100');$stmt->execute([current_workspace_id()]);$rows=$stmt->fetchAll();
}
$clients=[];if($key==='projects'){$stmt=$pdo->prepare('SELECT id,name,company FROM clients WHERE workspace_id=? ORDER BY name');$stmt->execute([current_workspace_id()]);$clients=$stmt->fetchAll();}
$projects=[];if($key==='tasks'){$stmt=$pdo->prepare('SELECT id,name FROM projects WHERE workspace_id=? ORDER BY name');$stmt->execute([current_workspace_id()]);$projects=$stmt->fetchAll();}
$flash=get_flash();
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($m['title'])?> · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><script src="assets/js/app.js" defer></script></head><body><div class="layout"><aside class="sidebar"><a class="brand" href="index.php"><span class="brand-mark">F</span><span>FreelanceOS<small>WORKSPACE</small></span></a><nav><a href="index.php">▦ <span>Overview</span></a><?php foreach($modules as $slug=>$item):?><a class="<?=$slug===$key?'active':''?>" href="manage.php?module=<?=$slug?>">◈ <span><?=e($item['title'])?></span></a><?php endforeach;?><a href="quotations.php">▧ <span>Quotations</span></a><a href="invoices.php">▤ <span>Invoices</span></a><a href="expenses.php">₹ <span>Expenses</span></a><a href="reports.php">▥ <span>Reports</span></a><?php if(can('manage_team')):?><a href="team.php">♧ <span>Team</span></a><?php endif;?><?php if(can('manage_workspace')):?><a href="settings.php">⚙ <span>Business settings</span></a><?php endif;?></nav><div class="sidebar-bottom"><div class="user-chip"><span class="avatar"><?=e(strtoupper(substr($_SESSION['user_name'],0,1)))?></span><span><?=e($_SESSION['user_name'])?><small><?=e(ucwords(str_replace('_',' ',current_workspace_role())))?></small></span></div><form method="post" action="logout.php" class="logout-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><button class="logout" type="submit">Sign out ↗</button></form></div></aside><main class="main"><header class="topbar"><div><p class="eyebrow"><?=e($_SESSION['workspace_name'] ?? 'WORKSPACE')?> / <?=e(strtoupper($key))?></p><h1><?=e($m['title'])?></h1><p class="muted">Manage and review your <?=strtolower(e($m['title']))?>.</p></div><div class="header-actions"><?php if($key==='leads' && can('create')):?><button class="btn secondary" type="button" data-modal-open="import-leads-modal">⇧ Import leads</button><?php endif;?><?php if(can('create')):?><button class="btn primary" type="button" data-modal-open="add-record-modal">＋ Add <?=e(rtrim($m['title'],'s'))?></button><?php endif;?></div></header><?php if($flash):?><div class="alert"><?=e($flash['message'])?></div><?php endif;?><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?>

<section class="panel"><div class="panel-head"><div><h2><?=e($m['title'])?> register</h2><p class="muted">Showing up to 100 newest records. Search filters this current view.</p></div><span class="record-count" id="visible-record-count"><?=count($rows)?> records</span></div><div class="register-toolbar"><div class="field"><label for="record-search">Search <?=e(strtolower($m['title']))?></label><input id="record-search" type="search" placeholder="Search names, contact details, status…" autocomplete="off"></div><span class="register-result-count" id="record-search-status" aria-live="polite"><?=count($rows)?> records shown</span></div><div class="table-wrap"><table id="records-table"><thead><tr><?php foreach($m['fields'] as $col=>$meta):?><th><?=e($meta[0])?></th><?php endforeach;?></tr></thead><tbody><?php foreach($rows as $row):?><tr data-record-row><?php foreach(array_keys($m['fields']) as $col):?><td><?php if($col==='status'):?><span class="pill"><?=e(ucwords(str_replace('_',' ',(string)($row[$col]??''))))?></span><?php elseif($col==='client_id'):?><?=e($row['client_display']??'—')?><?php elseif($col==='project_id'):?><?=e($row['project_display']??'—')?><?php else:?><?=e($row[$col]??'—')?><?php endif;?></td><?php endforeach;?></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="<?=count($m['fields'])?>"><div class="empty compact"><b>No <?=e(strtolower($m['title']))?> yet</b><p>Use Add <?=e(rtrim($m['title'],'s'))?><?= $key==='leads' ? ' or import a CSV' : '' ?> to get started.</p></div></td></tr><?php endif;?></tbody></table><div class="empty compact" id="record-search-empty" hidden><b>No matching records</b><p>Try another search term or clear the search.</p></div></div></section>
<?php
$singular=['leads'=>'Lead','clients'=>'Client','projects'=>'Project','tasks'=>'Task'][$key]??'Record';
?>
<?php if(can('create')): ?><div class="modal-backdrop" id="add-record-modal" aria-hidden="true"><section class="modal-card" role="dialog" aria-modal="true" aria-labelledby="add-record-title"><div class="modal-head"><div><h2 id="add-record-title">Add <?=e(strtolower($singular))?></h2><p class="muted">Enter the details below. Required fields are marked.</p></div><button class="icon-button" type="button" data-modal-close aria-label="Close">×</button></div><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="create"><?php foreach($m['fields'] as $field=>$meta):?><div class="field <?=$meta[1]==='textarea'?'wide':''?>"><label><?=e($meta[0])?><?=($meta[2]??false)===true?' *':''?></label><?php if($meta[1]==='select'):?><select name="<?=e($field)?>"><?php foreach($meta[2] as $v=>$label):?><option value="<?=e($v)?>"><?=e($label)?></option><?php endforeach;?></select><?php elseif($meta[1]==='clients'||$meta[1]==='projects'):$options=$meta[1]==='clients'?$clients:$projects;?><select name="<?=e($field)?>" required><option value="">Choose…</option><?php foreach($options as $o):?><option value="<?=$o['id']?>"><?=e($o['name'].(isset($o['company'])&&$o['company']?' · '.$o['company']:''))?></option><?php endforeach;?></select><?php elseif($meta[1]==='textarea'):?><textarea name="<?=e($field)?>" rows="3"></textarea><?php else:?><input type="<?=e($meta[1])?>" name="<?=e($field)?>" <?=$meta[1]==='number'?'min="0" step="0.01"':''?> <?=($meta[2]??false)===true?'required':''?>><?php endif;?></div><?php endforeach;?><div class="modal-actions wide"><button class="btn secondary" type="button" data-modal-close>Cancel</button><button class="btn primary" type="submit">Save <?=e(strtolower($singular))?></button></div></form></section></div><?php endif; ?>
<?php if($key==='leads' && can('create')):?><div class="modal-backdrop" id="import-leads-modal" aria-hidden="true"><section class="modal-card compact-modal" role="dialog" aria-modal="true" aria-labelledby="import-leads-title"><div class="modal-head"><div><h2 id="import-leads-title">Import leads from CSV</h2><p class="muted">Upload a CSV file containing your lead list.</p></div><button class="icon-button" type="button" data-modal-close aria-label="Close">×</button></div><div class="import-help"><strong>CSV column format</strong><code>name,business,email,phone,source,status,estimated_value,next_follow_up,notes</code><p>Required: <b>name</b>. Status values: new, contacted, qualified, proposal, won, lost. Maximum 2 MB and 1,000 rows per import.</p><a href="assets/sample-leads.csv" download>Download sample CSV</a></div><form method="post" enctype="multipart/form-data" class="import-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="import"><label class="upload-zone"><span>⇧</span><b>Choose a CSV file</b><small>CSV only · up to 2 MB</small><input type="file" name="leads_csv" accept=".csv,text/csv" required></label><div class="modal-actions"><button class="btn secondary" type="button" data-modal-close>Cancel</button><button class="btn primary" type="submit">Import leads</button></div></form></section></div><?php endif;?></main></div><script>
document.addEventListener('DOMContentLoaded',function(){
 const input=document.getElementById('record-search');
 const table=document.getElementById('records-table');
 if(!input||!table)return;
 const rows=Array.from(table.querySelectorAll('tbody tr[data-record-row]'));
 const count=document.getElementById('visible-record-count');
 const status=document.getElementById('record-search-status');
 const empty=document.getElementById('record-search-empty');
 function filterRows(){
  const query=input.value.trim().toLocaleLowerCase();
  let visible=0;
  rows.forEach(row=>{const match=!query||row.textContent.toLocaleLowerCase().includes(query);row.hidden=!match;if(match)visible++;});
  if(count)count.textContent=visible+' of '+rows.length+' records';
  if(status)status.textContent=visible+' records shown';
  if(empty)empty.hidden=visible!==0||rows.length===0;
 }
 input.addEventListener('input',filterRows);
});
</script></body></html>
