<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$modules = [
 'leads'=>['title'=>'Leads','table'=>'leads','fields'=>['name'=>['Contact name','text',true],'business'=>['Business','text',false],'email'=>['Email','email',false],'phone'=>['Phone','text',false],'source'=>['Source','text',false],'status'=>['Status','select',['new'=>'New','contacted'=>'Contacted','qualified'=>'Qualified','proposal'=>'Proposal','won'=>'Won','lost'=>'Lost']],'estimated_value'=>['Estimated value','number',false],'next_follow_up'=>['Next follow-up','date',false],'notes'=>['Notes','textarea',false]]],
 'clients'=>['title'=>'Clients','table'=>'clients','fields'=>['name'=>['Client name','text',true],'company'=>['Company','text',false],'email'=>['Email','email',false],'phone'=>['Phone','text',false],'address'=>['Address','textarea',false],'gstin'=>['GSTIN / tax number','text',false],'country_code'=>['Country','select',['IN'=>'India','US'=>'United States','GB'=>'United Kingdom','AU'=>'Australia','CA'=>'Canada','AE'=>'United Arab Emirates','SG'=>'Singapore','ZZ'=>'Other']],'state_region'=>['State / region','text',false],'state_code'=>['State code','text',false],'notes'=>['Notes','textarea',false]]],
 'projects'=>['title'=>'Projects','table'=>'projects','fields'=>['client_id'=>['Client','clients',true],'name'=>['Project name','text',true],'description'=>['Description','textarea',false],'status'=>['Status','select',['planned'=>'Planned','in_progress'=>'In progress','on_hold'=>'On hold','completed'=>'Completed','cancelled'=>'Cancelled']],'start_date'=>['Start date','date',false],'due_date'=>['Due date','date',false],'budget'=>['Budget','number',false]]],
 'tasks'=>['title'=>'Tasks','table'=>'tasks','fields'=>['project_id'=>['Project','projects',true],'title'=>['Task title','text',true],'details'=>['Details','textarea',false],'status'=>['Status','select',['todo'=>'To do','doing'=>'In progress','done'=>'Done']],'due_date'=>['Due date','date',false]]]
];
$key=$_GET['module']??'leads';
if(!isset($modules[$key])) $key='leads';
$m=$modules[$key]; $error=''; $workspaceId=current_workspace_id();

$clients=[];$projects=[];
if($key==='projects'){$s=$pdo->prepare('SELECT id,name,company FROM clients WHERE workspace_id=? ORDER BY name');$s->execute([$workspaceId]);$clients=$s->fetchAll();}
if($key==='tasks'){$s=$pdo->prepare('SELECT id,name FROM projects WHERE workspace_id=? ORDER BY name');$s->execute([$workspaceId]);$projects=$s->fetchAll();}

function module_related_record_exists(PDO $pdo,string $table,int $id,int $workspaceId): bool {
    if(!in_array($table,['clients','projects'],true))return false;
    $s=$pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE id=? AND workspace_id=?");$s->execute([$id,$workspaceId]);return (int)$s->fetchColumn()===1;
}
function module_record_values(array $fields,array $input,int $workspaceId,PDO $pdo): array {
    $values=[];$errors=[];
    foreach($fields as $field=>$meta){
        $value=trim((string)($input[$field]??''));
        if($field==='gstin')$value=strtoupper($value);
        if(($meta[2]??false)===true && $value===''){$errors[]=$meta[0].' is required.';continue;}
        if($field==='email' && $value!=='' && !filter_var($value,FILTER_VALIDATE_EMAIL)){$errors[]='Enter a valid email address.';continue;}
        if(in_array($field,['client_id','project_id'],true) && $value!=='' ){
            $table=$field==='client_id'?'clients':'projects';
            if(!module_related_record_exists($pdo,$table,(int)$value,$workspaceId)){$errors[]='Choose a valid related record from this workspace.';continue;}
            $value=(string)(int)$value;
        }
        if(in_array($field,['estimated_value','budget'],true) && ($value!=='' && (!is_numeric($value)||(float)$value<0))){$errors[]='Enter a valid non-negative amount.';continue;}
        if(in_array($field,['estimated_value','budget'],true) && $value==='')$value='0';
        if(in_array($field,['next_follow_up','start_date','due_date'],true) && !valid_date_or_empty($value)){$errors[]='Enter a valid date.';continue;}
        if($meta[1]==='select' && $value==='' && in_array($field,['status'],true))$value=(string)array_key_first($meta[2]);
        if($meta[1]==='select' && $value!=='' && !array_key_exists($value,$meta[2])){$errors[]='Choose a valid '.$meta[0].'.';continue;}
        if($field==='state_code' && strtoupper((string)($input['country_code']??'IN'))==='IN' && $value!=='' && !preg_match('/^[0-9]{2}$/',$value)){$errors[]='For Indian clients, state code must be the two-digit GST state code.';continue;}
        if($field==='gstin' && $value!=='' && strtoupper((string)($input['country_code']??'IN'))==='IN' && (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',$value) || (!empty($input['state_code']) && substr($value,0,2)!==trim((string)$input['state_code'])))){$errors[]='Enter a recipient GSTIN in the correct 15-character format and matching state code.';continue;}
        $values[$field]=$value===''?null:$value;
    }
    return [$values,$errors];
}

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $action=(string)($_POST['action']??'create');
    if($action==='import' && $key==='leads'){
        require_permission('create');
        if(!isset($_FILES['leads_csv']) || $_FILES['leads_csv']['error']!==UPLOAD_ERR_OK){$error='Please choose a valid CSV file to import.';}
        elseif($_FILES['leads_csv']['size']>2*1024*1024){$error='CSV file must be 2 MB or smaller.';}
        else{
            $handle=fopen($_FILES['leads_csv']['tmp_name'],'r');
            if(!$handle)$error='Unable to read the uploaded CSV file.';
            else{
                $headers=fgetcsv($handle);$allowed=['name','business','email','phone','source','status','estimated_value','next_follow_up','notes'];
                $headers=is_array($headers)?array_map(static fn($v)=>preg_replace('/[^a-z0-9_]/','_',strtolower(trim((string)$v))),$headers):[];
                if(!in_array('name',$headers,true))$error='CSV must include a name column.';
                else{
                    $positions=[];foreach($headers as $i=>$h){if(in_array($h,$allowed,true))$positions[$h]=$i;}
                    $inserted=0;$skipped=0;$pdo->beginTransaction();
                    try{
                        $stmt=$pdo->prepare('INSERT INTO leads (workspace_id,name,business,email,phone,source,status,estimated_value,next_follow_up,notes) VALUES (?,?,?,?,?,?,?,?,?,?)');
                        while(($data=fgetcsv($handle))!==false){
                            if(count(array_filter($data,static fn($v)=>trim((string)$v)!==''))===0)continue;
                            $r=[];foreach($allowed as $field)$r[$field]=isset($positions[$field])?trim((string)($data[$positions[$field]]??'')):'';
                            if($r['name']===''||($r['email']!==''&&!filter_var($r['email'],FILTER_VALIDATE_EMAIL))||($r['estimated_value']!==''&&(!is_numeric($r['estimated_value'])||(float)$r['estimated_value']<0))||!valid_date_or_empty($r['next_follow_up'])){$skipped++;continue;}
                            if(!in_array($r['status'],['new','contacted','qualified','proposal','won','lost'],true))$r['status']='new';
                            $stmt->execute([$workspaceId,$r['name'],$r['business']?:null,$r['email']?:null,$r['phone']?:null,$r['source']?:null,$r['status']?:'new',$r['estimated_value']!==''?$r['estimated_value']:0,$r['next_follow_up']?:null,$r['notes']?:null]);$newLeadId=(int)$pdo->lastInsertId();log_activity($pdo,'import','lead',$newLeadId,'Imported lead from CSV',['source'=>'csv']);$inserted++;
                            if($inserted+$skipped>=1000)break;
                        }
                        $pdo->commit();if($inserted)log_activity($pdo,'import','lead',null,"Imported {$inserted} leads",['inserted'=>$inserted,'skipped'=>$skipped]);
                        flash("Imported {$inserted} leads".($skipped?", skipped {$skipped} invalid rows.":'.'));fclose($handle);header('Location: manage.php?module=leads');exit;
                    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[FreelanceOS] Lead import failed: '.$e->getMessage());$error='Import failed. Check the CSV columns and values.';}
                }
                if(is_resource($handle))fclose($handle);
            }
        }
    }elseif($action==='convert' && $key==='leads'){
        require_permission('create');
        require_permission('update');
        $leadId=(int)($_POST['id']??0);
        try{
            $pdo->beginTransaction();
            $s=$pdo->prepare('SELECT * FROM leads WHERE id=? AND workspace_id=? FOR UPDATE');$s->execute([$leadId,$workspaceId]);$lead=$s->fetch();
            if(!$lead)throw new RuntimeException('Lead not found in this workspace.');
            if(!empty($lead['converted_client_id']))throw new RuntimeException('This lead has already been converted into a client.');
            $existing=null;
            if(!empty($lead['email'])){$s=$pdo->prepare('SELECT id,name FROM clients WHERE workspace_id=? AND LOWER(email)=LOWER(?) LIMIT 1');$s->execute([$workspaceId,$lead['email']]);$existing=$s->fetch();}
            if($existing)throw new RuntimeException('A client with this email already exists ('.$existing['name'].'). Review that client before converting this lead.');
            $s=$pdo->prepare('INSERT INTO clients (workspace_id,name,company,email,phone,notes) VALUES (?,?,?,?,?,?)');
            $s->execute([$workspaceId,$lead['name'],$lead['business']?:null,$lead['email']?:null,$lead['phone']?:null,$lead['notes']?:null]);
            $clientId=(int)$pdo->lastInsertId();
            $s=$pdo->prepare("UPDATE leads SET converted_client_id=?,converted_at=NOW(),status='won' WHERE id=? AND workspace_id=? AND converted_client_id IS NULL");
            $s->execute([$clientId,$leadId,$workspaceId]);
            if($s->rowCount()!==1)throw new RuntimeException('Lead conversion could not be completed. Refresh and try again.');
            log_activity($pdo,'convert','lead',$leadId,'Converted lead into client',['client_id'=>$clientId]);
            log_activity($pdo,'create','client',$clientId,'Created from lead',['lead_id'=>$leadId]);
            $pdo->commit();flash('Lead converted into a client successfully.');
            header('Location: manage.php?module=clients');exit;
        }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof RuntimeException?$e->getMessage():'Could not convert this lead. Please try again.';if(!($e instanceof RuntimeException))error_log('[FreelanceOS] Lead conversion failed: '.$e->getMessage());}
    }elseif(in_array($action,['create','update','delete'],true)){
        $permission=$action==='create'?'create':($action==='update'?'update':'delete');require_permission($permission);
        $id=(int)($_POST['id']??0);
        if($action==='delete'){
            try{
                $pdo->beginTransaction();
                $s=$pdo->prepare('SELECT id FROM '.$m['table'].' WHERE id=? AND workspace_id=? FOR UPDATE');$s->execute([$id,$workspaceId]);
                if(!$s->fetch())throw new RuntimeException('Record not found in this workspace.');
                $dependencies=[];
                if($key==='clients'){
                    foreach(['projects'=>'projects','quotations'=>'quotations','invoices'=>'invoices'] as $table=>$label){$q=$pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE client_id=? AND workspace_id=?");$q->execute([$id,$workspaceId]);if((int)$q->fetchColumn()>0)$dependencies[]=$label;}
                }elseif($key==='projects'){
                    foreach(['tasks'=>'tasks','quotations'=>'quotations','invoices'=>'invoices','expenses'=>'expenses'] as $table=>$label){$q=$pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE project_id=? AND workspace_id=?");$q->execute([$id,$workspaceId]);if((int)$q->fetchColumn()>0)$dependencies[]=$label;}
                }
                if($dependencies)throw new RuntimeException('Cannot delete this record because it is linked to '.implode(', ',$dependencies).'. Remove or reassign those records first.');
                $s=$pdo->prepare('DELETE FROM '.$m['table'].' WHERE id=? AND workspace_id=?');$s->execute([$id,$workspaceId]);
                log_activity($pdo,'delete',rtrim($key,'s'),$id,'Deleted '.$m['title'].' record');$pdo->commit();flash($m['title'].' record deleted.');
                header('Location: manage.php?module='.$key);exit;
            }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof RuntimeException?$e->getMessage():'Could not delete this record. It may still be linked to another record.';if(!($e instanceof RuntimeException))error_log('[FreelanceOS] Record delete failed: '.$e->getMessage());}
        }else{
            [$values,$validationErrors]=module_record_values($m['fields'],$_POST,$workspaceId,$pdo);
            if($validationErrors)$error=implode(' ',$validationErrors);
            else{
                try{
                    if($action==='create'){
                        $cols=array_merge(['workspace_id'],array_keys($values));$vals=array_merge([$workspaceId],array_values($values));
                        $sql='INSERT INTO '.$m['table'].' ('.implode(',',$cols).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).')';$s=$pdo->prepare($sql);$s->execute($vals);$id=(int)$pdo->lastInsertId();
                        log_activity($pdo,'create',rtrim($key,'s'),$id,'Created '.$m['title'].' record');flash($m['title'].' record added.');
                    }else{
                        if($id<1)throw new RuntimeException('Invalid record selected.');
                        $set=implode(',',array_map(static fn($f)=>$f.'=?',array_keys($values)));
                        $leadChanges=[];if($key==='leads'){$beforeStmt=$pdo->prepare('SELECT * FROM leads WHERE id=? AND workspace_id=?');$beforeStmt->execute([$id,$workspaceId]);$beforeLead=$beforeStmt->fetch()?:[];foreach($values as $field=>$newValue){$oldValue=$beforeLead[$field]??null;if((string)($oldValue??'')!==(string)($newValue??''))$leadChanges[]=$m['fields'][$field][0]??$field;}}
                        $s=$pdo->prepare('UPDATE '.$m['table'].' SET '.$set.' WHERE id=? AND workspace_id=?');$s->execute(array_merge(array_values($values),[$id,$workspaceId]));
                        if($s->rowCount()===0){$check=$pdo->prepare('SELECT COUNT(*) FROM '.$m['table'].' WHERE id=? AND workspace_id=?');$check->execute([$id,$workspaceId]);if((int)$check->fetchColumn()!==1)throw new RuntimeException('Record not found in this workspace.');}
                        log_activity($pdo,'update',rtrim($key,'s'),$id,'Updated '.$m['title'].' record',$key==='leads'&&$leadChanges?['changed_fields'=>$leadChanges]:[]);flash($m['title'].' record updated.');
                    }
                    header('Location: manage.php?module='.$key);exit;
                }catch(Throwable $e){$error=$e instanceof RuntimeException?$e->getMessage():'Could not save this record. Check the entered values and try again.';if(!($e instanceof RuntimeException))error_log('[FreelanceOS] Record save failed: '.$e->getMessage());}
            }
        }
    }else{$error='Unsupported action.';}
}

if($key==='projects'){$s=$pdo->prepare("SELECT p.*,c.name AS client_display FROM projects p JOIN clients c ON c.id=p.client_id AND c.workspace_id=p.workspace_id WHERE p.workspace_id=? ORDER BY p.id DESC LIMIT 100");$s->execute([$workspaceId]);$rows=$s->fetchAll();}
elseif($key==='tasks'){$s=$pdo->prepare("SELECT t.*,p.name AS project_display FROM tasks t JOIN projects p ON p.id=t.project_id AND p.workspace_id=t.workspace_id WHERE t.workspace_id=? ORDER BY t.id DESC LIMIT 100");$s->execute([$workspaceId]);$rows=$s->fetchAll();}
else{$s=$pdo->prepare('SELECT * FROM '.$m['table'].' WHERE workspace_id=? ORDER BY id DESC LIMIT 100');$s->execute([$workspaceId]);$rows=$s->fetchAll();}
$leadTimelines=[];$leadEmailCounts=[];
if($key==='leads'&&$rows){
 $leadIds=array_values(array_filter(array_map(static fn($r)=>(int)$r['id'],$rows)));
 $marks=implode(',',array_fill(0,count($leadIds),'?'));
 $activityStmt=$pdo->prepare("SELECT entity_id,action,description,metadata,created_at FROM activity_logs WHERE workspace_id=? AND entity_type='lead' AND entity_id IN ($marks) ORDER BY created_at DESC,id DESC");
 $activityStmt->execute(array_merge([$workspaceId],$leadIds));
 foreach($activityStmt->fetchAll() as $event){$lid=(int)$event['entity_id'];$description=(string)($event['description']??'');$metadata=json_decode((string)($event['metadata']??''),true);if(is_array($metadata)&&!empty($metadata['changed_fields'])&&is_array($metadata['changed_fields']))$description.=' · Changed: '.implode(', ',array_map('strval',$metadata['changed_fields']));$leadTimelines[$lid][]=['kind'=>'activity','title'=>ucwords(str_replace('_',' ',(string)$event['action'])),'description'=>$description,'created_at'=>(string)$event['created_at'],'status'=>''];}
 $emailStmt=$pdo->prepare("SELECT related_id,recipient_email,subject,status,transport,error_message,created_at FROM email_logs WHERE workspace_id=? AND related_type='lead' AND related_id IN ($marks) ORDER BY created_at DESC,id DESC");
 $emailStmt->execute(array_merge([$workspaceId],$leadIds));
 foreach($emailStmt->fetchAll() as $event){$lid=(int)$event['related_id'];$status=(string)$event['status'];$leadEmailCounts[$lid][$status]=($leadEmailCounts[$lid][$status]??0)+1;$leadTimelines[$lid][]=['kind'=>'email','title'=>$status==='accepted'?'Email accepted by transport':ucfirst($status).' email','description'=>(string)$event['subject'].' · '.(string)$event['recipient_email'].(!empty($event['error_message'])?' · '.$event['error_message']:''),'created_at'=>(string)$event['created_at'],'status'=>$status];}
 foreach($leadTimelines as &$events){usort($events,static fn($a,$b)=>strcmp($b['created_at'],$a['created_at']));}unset($events);
}
$flash=get_flash();
$singular=['leads'=>'Lead','clients'=>'Client','projects'=>'Project','tasks'=>'Task'][$key];
function render_module_field(string $field,array $meta,array $clients,array $projects,string $prefix=''): void {
    $name=$prefix.$field;$required=($meta[2]??false)===true;
    echo '<div class="field '.($meta[1]==='textarea'?'wide':'').'"><label for="'.e($name).'">'.e($meta[0]).($required?' *':'').'</label>';
    if($meta[1]==='select'){echo '<select id="'.e($name).'" name="'.e($field).'" '.($required?'required':'').'><option value="">Choose…</option>';foreach($meta[2] as $v=>$label)echo '<option value="'.e($v).'">'.e($label).'</option>';echo '</select>';}
    elseif($meta[1]==='clients'||$meta[1]==='projects'){$options=$meta[1]==='clients'?$clients:$projects;echo '<select id="'.e($name).'" name="'.e($field).'" '.($required?'required':'').'><option value="">Choose…</option>';foreach($options as $o)echo '<option value="'.(int)$o['id'].'">'.e($o['name'].(!empty($o['company'])?' · '.$o['company']:'')).'</option>';echo '</select>';}
    elseif($meta[1]==='textarea')echo '<textarea id="'.e($name).'" name="'.e($field).'" rows="3"></textarea>';
    else echo '<input id="'.e($name).'" type="'.e($meta[1]).'" name="'.e($field).'" '.($meta[1]==='number'?'min="0" step="0.01"':'').' '.($required?'required':'').'>';
    echo '</div>';
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($m['title'])?> · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><script src="assets/js/app.js" defer></script></head><body><div class="layout"><?php render_app_sidebar(); ?>
<main class="main"><header class="topbar"><div><p class="eyebrow"><?=e($_SESSION['workspace_name']??'WORKSPACE')?> / <?=e(strtoupper($key))?></p><h1><?=e($m['title'])?></h1><p class="muted">Manage and review your <?=e(strtolower($m['title']))?>.</p></div><div class="header-actions"><?php if($key==='leads'&&can('create')):?><button class="btn secondary" type="button" data-modal-open="import-leads-modal">⇧ Import leads</button><?php endif;?><?php if(can('create')):?><button class="btn primary" type="button" data-modal-open="add-record-modal">＋ Add <?=e(strtolower($singular))?></button><?php endif;?></div></header>
<?php if($flash):?><div class="alert"><?=e($flash['message'])?></div><?php endif;?><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?>
<section class="panel"><div class="panel-head"><div><h2><?=e($m['title'])?> register</h2><p class="muted">Showing up to 100 newest records. Use Actions to edit, delete or convert.</p></div><span class="record-count" id="visible-record-count"><?=count($rows)?> records</span></div><div class="register-toolbar"><div class="field"><label for="record-search">Search <?=e(strtolower($m['title']))?></label><input id="record-search" type="search" placeholder="Search names, contact details, status…" autocomplete="off"></div><span class="register-result-count" id="record-search-status" aria-live="polite"><?=count($rows)?> records shown</span></div><div class="table-wrap"><table id="records-table"><thead><tr><?php foreach($m['fields'] as $meta):?><th><?=e($meta[0])?></th><?php endforeach;?><th>Actions</th></tr></thead><tbody>
<?php foreach($rows as $row):?><tr data-record-row><?php foreach(array_keys($m['fields']) as $col):?><td><?php if($col==='status'):?><span class="pill"><?=e(ucwords(str_replace('_',' ',(string)($row[$col]??''))))?></span><?php elseif($col==='client_id'):?><?=e($row['client_display']??'—')?><?php elseif($col==='project_id'):?><?=e($row['project_display']??'—')?><?php elseif($key==='leads'&&$col==='name'):?><button type="button" class="lead-name-link" data-lead-timeline="<?=(int)$row['id']?>"><?=e($row[$col])?></button><?php else:?><?=e(($row[$col]??'')!==''?$row[$col]:'—')?><?php endif;?></td><?php endforeach;?>
<td><div class="row-actions"><?php if($key==='leads'&&!empty($row['email'])&&can('create')):?><a class="crud-icon convert" href="email.php?type=lead&amp;id=<?=(int)$row['id']?>" aria-label="Email lead" title="Email lead"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></a><?php endif;?><?php if(can('update')):?><button class="crud-icon edit" type="button" data-edit-record data-record="<?=e(json_encode($row,JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_HEX_TAG))?>" aria-label="Edit <?=e(strtolower($singular))?>" title="Edit"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z"/></svg></button><?php endif;?><?php if($key==='leads'&&can('create')):?><?php if(!empty($row['converted_client_id'])):?><span class="pill">Converted</span><?php else:?><form method="post" data-confirm="Convert this lead into a new client? The lead will remain in the register and be marked Won."><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="convert"><input type="hidden" name="id" value="<?=(int)$row['id']?>"><button class="crud-icon convert" type="submit" aria-label="Convert lead to client" title="Convert to client"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M19 8v6m-3-3h6"/></svg></button></form><?php endif;?><?php endif;?><?php if(can('delete')):?><form method="post" data-confirm="Permanently delete this <?=e(strtolower($singular))?>? This cannot be undone."><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$row['id']?>"><button class="crud-icon delete" type="submit" aria-label="Delete <?=e(strtolower($singular))?>" title="Delete"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m4 4v6m6-6v6"/></svg></button></form><?php endif;?></div></td></tr><?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="<?=count($m['fields'])+1?>"><div class="empty compact"><b>No <?=e(strtolower($m['title']))?> yet</b><p>Use Add <?=e(strtolower($singular))?><?= $key==='leads'?' or import a CSV':'' ?> to get started.</p></div></td></tr><?php endif;?></tbody></table><div class="empty compact" id="record-search-empty" hidden><b>No matching records</b><p>Try another search term or clear the search.</p></div></div></section>
<?php if($key==='leads'):?><div class="modal-backdrop" id="lead-timeline-modal" aria-hidden="true"><section class="modal-card lead-timeline-card" role="dialog" aria-modal="true" aria-labelledby="lead-timeline-title"><div class="modal-head"><div><h2 id="lead-timeline-title">Lead history</h2><p class="muted" id="lead-timeline-subtitle">Complete activity and email history</p></div><button class="icon-button" type="button" data-lead-timeline-close aria-label="Close">×</button></div><div class="lead-mail-count" id="lead-mail-count"></div><div class="lead-timeline-list" id="lead-timeline-list"></div></section></div><?php endif;?>
<?php if(can('create')):?><div class="modal-backdrop" id="add-record-modal" aria-hidden="true"><section class="modal-card" role="dialog" aria-modal="true" aria-labelledby="add-record-title"><div class="modal-head"><div><h2 id="add-record-title">Add <?=e(strtolower($singular))?></h2><p class="muted">Enter the details below. Required fields are marked.</p></div><button class="icon-button" type="button" data-modal-close aria-label="Close">×</button></div><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="create"><?php foreach($m['fields'] as $field=>$meta)render_module_field($field,$meta,$clients,$projects);?><div class="modal-actions wide"><button class="btn secondary" type="button" data-modal-close>Cancel</button><button class="btn primary" type="submit">Save <?=e(strtolower($singular))?></button></div></form></section></div><?php endif;?>
<?php if(can('update')):?><div class="modal-backdrop" id="edit-record-modal" aria-hidden="true"><section class="modal-card" role="dialog" aria-modal="true" aria-labelledby="edit-record-title"><div class="modal-head"><div><h2 id="edit-record-title">Edit <?=e(strtolower($singular))?></h2><p class="muted">Update the selected record.</p></div><button class="icon-button" type="button" data-modal-close aria-label="Close">×</button></div><form method="post" class="form-grid" id="edit-record-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="update"><input type="hidden" name="id" id="edit-record-id"><?php foreach($m['fields'] as $field=>$meta)render_module_field($field,$meta,$clients,$projects,'edit_');?><div class="modal-actions wide"><button class="btn secondary" type="button" data-modal-close>Cancel</button><button class="btn primary" type="submit">Save changes</button></div></form></section></div><?php endif;?>
<?php if($key==='leads'&&can('create')):?><div class="modal-backdrop" id="import-leads-modal" aria-hidden="true"><section class="modal-card compact-modal" role="dialog" aria-modal="true" aria-labelledby="import-leads-title"><div class="modal-head"><div><h2 id="import-leads-title">Import leads from CSV</h2><p class="muted">Upload a CSV file containing your lead list.</p></div><button class="icon-button" type="button" data-modal-close aria-label="Close">×</button></div><div class="import-help"><strong>CSV column format</strong><code>name,business,email,phone,source,status,estimated_value,next_follow_up,notes</code><p>Required: <b>name</b>. Status values: new, contacted, qualified, proposal, won, lost. Maximum 2 MB and 1,000 rows per import.</p><a href="assets/sample-leads.csv" download>Download sample CSV</a></div><form method="post" enctype="multipart/form-data" class="import-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="import"><label class="upload-zone"><span>⇧</span><b>Choose a CSV file</b><small>CSV only · up to 2 MB</small><input type="file" name="leads_csv" accept=".csv,text/csv" required></label><div class="modal-actions"><button class="btn secondary" type="button" data-modal-close>Cancel</button><button class="btn primary" type="submit">Import leads</button></div></form></section></div><?php endif;?>
</main></div><script>
document.addEventListener('DOMContentLoaded',function(){
 const input=document.getElementById('record-search'),table=document.getElementById('records-table');
 if(input&&table){const rows=Array.from(table.querySelectorAll('tbody tr[data-record-row]'));const count=document.getElementById('visible-record-count'),status=document.getElementById('record-search-status'),empty=document.getElementById('record-search-empty');function filterRows(){const query=input.value.trim().toLocaleLowerCase();let visible=0;rows.forEach(row=>{const match=!query||row.textContent.toLocaleLowerCase().includes(query);row.hidden=!match;if(match)visible++;});if(count)count.textContent=visible+' of '+rows.length+' records';if(status)status.textContent=visible+' records shown';if(empty)empty.hidden=visible!==0||rows.length===0;}input.addEventListener('input',filterRows);}
 const leadTimelineData=<?=json_encode(['events'=>$leadTimelines,'counts'=>$leadEmailCounts],JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP|JSON_HEX_TAG)?>;
 const timelineModal=document.getElementById('lead-timeline-modal'),timelineList=document.getElementById('lead-timeline-list'),mailCount=document.getElementById('lead-mail-count');
 const escHtml=value=>String(value??'').replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch]));
 document.querySelectorAll('[data-lead-timeline]').forEach(button=>button.addEventListener('click',()=>{
  const id=button.dataset.leadTimeline,counts=leadTimelineData.counts[id]||{},sent=Number(counts.accepted||0),failed=Number(counts.failed||0),suppressed=Number(counts.suppressed||0);
  document.getElementById('lead-timeline-title').textContent=button.textContent.trim()+' · Timeline';
  document.getElementById('lead-timeline-subtitle').textContent='Lead activity, changes and communication history';
  mailCount.innerHTML='<strong>'+sent+'</strong> email'+(sent===1?'':'s')+' accepted/sent <span>· '+failed+' failed · '+suppressed+' suppressed</span>';
  const events=leadTimelineData.events[id]||[];
  timelineList.innerHTML=events.length?events.map(event=>'<article class="lead-timeline-event"><span class="lead-timeline-dot '+(event.kind==='email'?'email':'activity')+'"></span><div><div class="lead-timeline-event-head"><strong>'+escHtml(event.title)+'</strong><time>'+escHtml(event.created_at)+'</time></div><p>'+escHtml(event.description||'Activity recorded')+'</p></div></article>').join(''):'<div class="empty compact"><b>No history recorded yet</b><p>New activity and emails will appear here.</p></div>';
  timelineModal.classList.add('is-open');timelineModal.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');
 }));
 document.querySelectorAll('[data-lead-timeline-close]').forEach(button=>button.addEventListener('click',()=>{timelineModal.classList.remove('is-open');timelineModal.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');}));
 timelineModal?.addEventListener('click',event=>{if(event.target===timelineModal){timelineModal.classList.remove('is-open');timelineModal.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');}});
 const form=document.getElementById('edit-record-form');
 document.querySelectorAll('[data-edit-record]').forEach(button=>button.addEventListener('click',function(){if(!form)return;let record;try{record=JSON.parse(this.dataset.record||'{}')}catch(e){return;}form.elements.namedItem('id').value=record.id||'';form.querySelectorAll('[name]').forEach(control=>{if(control.name==='_csrf'||control.name==='action'||control.name==='id')return;const field=control.name;if(Object.prototype.hasOwnProperty.call(record,field))control.value=record[field]??'';});const modal=document.getElementById('edit-record-modal');if(modal){modal.classList.add('is-open');modal.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');}}));
});
</script></body></html>
