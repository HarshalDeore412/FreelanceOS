<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/mailer.php';
require_login();
require_permission('view');
$workspaceId=current_workspace_id();
$type=(string)($_GET['type']??$_POST['related_type']??'general');
$id=filter_var($_GET['id']??$_POST['related_id']??0,FILTER_VALIDATE_INT)?:0;
if(!in_array($type,['lead','quotation','invoice','general'],true))$type='general';
if(in_array($type,['lead','quotation','invoice'],true)&&!$id){http_response_code(400);exit('Choose a valid lead, quotation or invoice before composing this email.');}
$error='';$contextName='';$recipient='';$recipientName='';$subject='';$templateKey=$type==='lead'?'cold_outreach':($type==='quotation'?'quotation':($type==='invoice'?'invoice':'general'));
$documentHtml='';$documentText='';$documentPdf=null;$attachmentName='';
if($type==='lead'&&$id){
 $s=$pdo->prepare('SELECT id,name,business,email,status FROM leads WHERE id=? AND workspace_id=?');$s->execute([$id,$workspaceId]);$record=$s->fetch();
 if(!$record){http_response_code(404);exit('Lead not found in this workspace.');}
 $recipient=(string)($record['email']??'');$recipientName=(string)$record['name'];$contextName=(string)($record['business']?:$record['name']);
}elseif(in_array($type,['quotation','invoice'],true)&&$id){
 $table=$type==='quotation'?'quotations':'invoices';$number=$type==='quotation'?'quotation_number':'invoice_no';
 $s=$pdo->prepare("SELECT d.*,c.name AS client_name,c.email AS client_email FROM {$table} d JOIN clients c ON c.id=d.client_id AND c.workspace_id=d.workspace_id WHERE d.id=? AND d.workspace_id=?");$s->execute([$id,$workspaceId]);$record=$s->fetch();
 if(!$record){http_response_code(404);exit(ucfirst($type).' not found in this workspace.');}
 if(($type==='invoice'&&$record['status']==='cancelled')||($type==='quotation'&&in_array($record['status'],['cancelled','rejected'],true))){http_response_code(409);exit('Cancelled or rejected documents cannot be emailed.');}
 $recipient=(string)($record['client_email']??'');$recipientName=(string)$record['client_name'];$contextName=(string)$record[$number];
 $itemTable=$type==='quotation'?'quotation_items':'invoice_items';$foreign=$type.'_id';
 $s=$pdo->prepare("SELECT * FROM {$itemTable} WHERE {$foreign}=? ORDER BY sort_order,id");$s->execute([$id]);$items=$s->fetchAll();
 $rows='';foreach($items as $item){$desc=e($item['description']);$qty=number_format((float)$item['quantity'],2);$total=e($record['currency']).' '.number_format((float)$item['line_total'],2);$rows.='<tr><td style="padding:9px;border-bottom:1px solid #e5e7eb">'.$desc.'</td><td style="padding:9px;text-align:right;border-bottom:1px solid #e5e7eb">'.$qty.'</td><td style="padding:9px;text-align:right;border-bottom:1px solid #e5e7eb">'.$total.'</td></tr>';}
 $docLabel=$type==='quotation'?'Quotation':'Invoice';
 $documentHtml='<div style="margin:22px 0;padding:18px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px"><h2 style="margin:0 0 12px;font-size:18px">'.e($docLabel).' '.e($contextName).'</h2><p style="margin:4px 0;color:#475569">Issue date: '.e($record['issue_date']).' · Currency: '.e($record['currency']).'</p><table role="presentation" style="width:100%;border-collapse:collapse;margin-top:14px"><thead><tr><th style="text-align:left;padding:9px;border-bottom:1px solid #cbd5e1">Description</th><th style="text-align:right;padding:9px;border-bottom:1px solid #cbd5e1">Qty</th><th style="text-align:right;padding:9px;border-bottom:1px solid #cbd5e1">Total</th></tr></thead><tbody>'.$rows.'</tbody></table><p style="text-align:right;font-size:18px;font-weight:bold;margin:16px 0 0">Total: '.e($record['currency']).' '.number_format((float)$record['grand_total'],2).'</p></div>';
 $documentText=$docLabel.' '.$contextName."\nIssue date: ".$record['issue_date']."\n";foreach($items as $item)$documentText.=$item['description'].' | '.$item['quantity'].' | '.$record['currency'].' '.number_format((float)$item['line_total'],2)."\n";$documentText.="Total: ".$record['currency'].' '.number_format((float)$record['grand_total'],2);
 $businessSnapshot=json_decode((string)($record['business_snapshot']??''),true)?:[];$clientSnapshot=json_decode((string)($record['client_snapshot']??''),true)?:[];
 $taxLabels=['NONE'=>'No tax','CGST_SGST'=>'CGST + SGST','IGST'=>'IGST','VAT'=>'VAT','OTHER'=>'Other tax'];$pdfItems=[];
 foreach($items as $item){$label=$taxLabels[$item['tax_component']??'NONE']??'Tax';$qty=(string)$item['quantity'].' '.(string)$item['unit'];$pdfItems[]=['description'=>$item['description'],'hsn_sac'=>$item['hsn_sac']??'','quantity'=>$qty,'unit_price'=>number_format((float)$item['unit_price'],2),'discount_amount'=>number_format((float)$item['discount_amount'],2),'tax_label'=>$label,'tax_rate'=>number_format((float)$item['tax_rate'],2),'tax_amount'=>number_format((float)$item['tax_amount'],2),'line_total'=>number_format((float)$item['line_total'],2)];}
 $dateLabel=$type==='quotation'?'Valid until':'Due date';$secondaryDate=$type==='quotation'?($record['valid_until']??''):($record['due_date']??'');
 $taxValue=(float)($record[$type==='quotation'?'tax_total':'tax']??0);$summary=['Gross amount'=>$record['currency'].' '.number_format((float)$record['subtotal'],2),'Discount'=>$record['currency'].' '.number_format((float)$record['discount_total'],2),'Taxable value'=>$record['currency'].' '.number_format(max(0,(float)$record['grand_total']-$taxValue),2),'Tax total'=>$record['currency'].' '.number_format($taxValue,2),'Grand total'=>$record['currency'].' '.number_format((float)$record['grand_total'],2)];
 $paymentSummary=[];if($type==='invoice'){$paidStmt=$pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE invoice_id=? AND workspace_id=?');$paidStmt->execute([$id,$workspaceId]);$paid=(float)$paidStmt->fetchColumn();$paymentSummary=['Paid'=>$record['currency'].' '.number_format($paid,2),'Balance due'=>$record['currency'].' '.number_format(max(0,(float)$record['grand_total']-$paid),2)];$documentHtml.='<p>Paid: <strong>'.e($record['currency']).' '.number_format($paid,2).'</strong> · Balance due: <strong>'.e($record['currency']).' '.number_format(max(0,(float)$record['grand_total']-$paid),2).'</strong></p>';}
 $documentPdf=email_generate_document_pdf(['title'=>$docLabel,'reference'=>$contextName,'issue_date'=>$record['issue_date'],'secondary_date_label'=>$dateLabel,'secondary_date'=>$secondaryDate,'currency'=>$record['currency'],'business'=>$businessSnapshot,'client'=>$clientSnapshot,'meta'=>['Document type: '.ucwords(str_replace('_',' ',$record['document_type']??'commercial_invoice')),'Supply type: '.ucwords(str_replace('_',' ',$record['supply_type']??'domestic')),'Place of supply: '.($record['place_of_supply']??'Not specified')],'items'=>$pdfItems,'totals'=>$summary,'payment_summary'=>$paymentSummary,'terms'=>$record['terms']??'','notes'=>$record['notes']??'']);
 $attachmentName=(preg_replace('/[^A-Za-z0-9_-]/','-',(string)$contextName)?:'document').'.pdf';
 $detailRows='';foreach($items as $item){$label=$taxLabels[$item['tax_component']??'NONE']??'Tax';$detailRows.='<tr><td style="padding:7px;border-bottom:1px solid #e5e7eb">'.e($item['description']).(!empty($item['hsn_sac'])?'<br><small>HSN/SAC '.e($item['hsn_sac']).'</small>':'').'</td><td style="padding:7px;text-align:right;border-bottom:1px solid #e5e7eb">'.e($item['quantity'].' '.$item['unit']).'</td><td style="padding:7px;text-align:right;border-bottom:1px solid #e5e7eb">'.e($record['currency']).' '.number_format((float)$item['unit_price'],2).'</td><td style="padding:7px;text-align:right;border-bottom:1px solid #e5e7eb">'.e($record['currency']).' '.number_format((float)$item['discount_amount'],2).'</td><td style="padding:7px;text-align:right;border-bottom:1px solid #e5e7eb">'.e($label).' '.number_format((float)$item['tax_rate'],2).'% / '.e($record['currency']).' '.number_format((float)$item['tax_amount'],2).'</td><td style="padding:7px;text-align:right;border-bottom:1px solid #e5e7eb">'.e($record['currency']).' '.number_format((float)$item['line_total'],2).'</td></tr>';}
 $documentHtml.='<div style="display:flex;gap:24px;flex-wrap:wrap;margin:16px 0"><div style="flex:1;min-width:180px"><strong>Supplier</strong><br>'.e($businessSnapshot['display_name']??$businessSnapshot['legal_name']??'').'<br>'.e(implode(', ',array_filter([$businessSnapshot['address_line1']??'',$businessSnapshot['address_line2']??'',$businessSnapshot['city']??'',$businessSnapshot['state_region']??'',$businessSnapshot['postal_code']??'',$businessSnapshot['country_code']??'']))).(!empty($businessSnapshot['email'])?'<br>'.e($businessSnapshot['email']):'').(!empty($businessSnapshot['phone'])?'<br>'.e($businessSnapshot['phone']):'').'</div><div style="flex:1;min-width:180px"><strong>Client</strong><br>'.e($clientSnapshot['company']??$clientSnapshot['name']??$recipientName).'<br>'.e($clientSnapshot['name']??'').'<br>'.nl2br(e((string)($clientSnapshot['address']??''))).(!empty($clientSnapshot['email'])?'<br>'.e($clientSnapshot['email']):'').(!empty($clientSnapshot['phone'])?'<br>'.e($clientSnapshot['phone']):'').'</div></div>'; $documentHtml.='<h3>Complete line-item breakdown</h3><table style="width:100%;border-collapse:collapse;font-size:12px"><thead><tr><th>Description</th><th>Qty</th><th>Unit price</th><th>Discount</th><th>Tax</th><th>Line total</th></tr></thead><tbody>'.$detailRows.'</tbody></table><p>Valid until / due date: '.e($secondaryDate?:'Not specified').'</p><p>Taxable value: '.e($record['currency']).' '.number_format(max(0,(float)$record['grand_total']-$taxValue),2).' · Tax: '.e($record['currency']).' '.number_format($taxValue,2).'</p>';
 if(!empty($record['terms']))$documentHtml.='<h3>Terms and conditions</h3><p>'.nl2br(e($record['terms'])).'</p>';if(!empty($record['notes']))$documentHtml.='<h3>Notes</h3><p>'.nl2br(e($record['notes'])).'</p>';

}
$settingsStmt=$pdo->prepare('SELECT * FROM workspace_email_settings WHERE workspace_id=?');$settingsStmt->execute([$workspaceId]);$mailSettings=$settingsStmt->fetch();
$templateStmt=$pdo->prepare('SELECT * FROM email_templates WHERE workspace_id=? AND template_key=? LIMIT 1');
$templateStmt->execute([$workspaceId,$templateKey]);$template=$templateStmt->fetch();
if(!$template){
 $defs=[
 'cold_outreach'=>['Cold outreach','A quick website idea for {{business_name}}','<p>Hello {{recipient_name}},</p><p>{{content}}</p><p>Regards,<br>{{workspace_name}}</p>'],
 'quotation'=>['Quotation email','Quotation {{document_reference}} from {{workspace_name}}','<p>Hello {{recipient_name}},</p><p>Please find the quotation details below.</p>{{document_details}}<p>{{content}}</p><p>Regards,<br>{{workspace_name}}</p>'],
 'invoice'=>['Invoice email','Invoice {{document_reference}} from {{workspace_name}}','<p>Hello {{recipient_name}},</p><p>Please find the invoice details below.</p>{{document_details}}<p>{{content}}</p><p>Regards,<br>{{workspace_name}}</p>'],
 'general'=>['General email','Message from {{workspace_name}}','<p>Hello {{recipient_name}},</p><p>{{content}}</p><p>Regards,<br>{{workspace_name}}</p>']
 ];
 $def=$defs[$templateKey];$insert=$pdo->prepare('INSERT IGNORE INTO email_templates(workspace_id,template_key,name,subject,html_body,text_body) VALUES(?,?,?,?,?,?)');
 $insert->execute([$workspaceId,$templateKey,$def[0],$def[1],'<div style="font-family:Arial,sans-serif;max-width:640px;margin:24px auto;padding:28px;color:#172033;line-height:1.65;background:#fff;border:1px solid #e2e8f0;border-radius:14px"><div style="font-weight:700;font-size:18px;margin-bottom:22px">{{workspace_name}}</div>'.$def[2].'<hr style="border:0;border-top:1px solid #e2e8f0;margin-top:26px"><small style="color:#64748b">Sent using FreelanceOS</small></div>',$def[1]]);
 $templateStmt->execute([$workspaceId,$templateKey]);$template=$templateStmt->fetch();
}
$defaultSubject=(string)($template['subject']??'Message from FreelanceOS');
$defaultBody=$type==='lead'?'Hello, I’m Harshal Deore, an independent freelance website developer. I came across your business and wanted to reach out. A clear, professional website can help customers understand your services and contact you. If you are considering a website, I would be happy to share a few ideas.\n\nPortfolio: https://harshaldeore412.github.io/PortFolio-website/\n\nIf you prefer not to receive further emails, reply and let me know.':($type==='quotation'?'Please review the quotation details and let me know if you have any questions.':($type==='invoice'?'Please review the invoice details. If you have already made the payment, you can disregard this reminder.':''));
$defaultBody=str_replace('\\n', "\n", $defaultBody);
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();require_permission('create');
 $to=strtolower(trim((string)($_POST['recipient_email']??$recipient)));$toName=trim((string)($_POST['recipient_name']??$recipientName));
 $subject=trim((string)($_POST['subject']??''));$message=trim((string)($_POST['message']??''));
 if(!filter_var($to,FILTER_VALIDATE_EMAIL))$error='Enter a valid recipient email address.';
 elseif(strlen($toName)>160)$error='Recipient name must be 160 characters or fewer.';
 elseif(strlen($message)>20000)$error='Email message must be 20,000 characters or fewer.';
 elseif($subject===''||strlen($subject)>220)$error='Subject is required and must be 220 characters or fewer.';
 elseif($message===''&&$type!=='quotation'&&$type!=='invoice')$error='Enter an email message.';
 elseif(!$template||(int)$template['is_active']!==1)$error='The HTML template for this email type is inactive. Activate it in Email templates first.';
 elseif(!$mailSettings)$error='Configure email delivery in Email settings before sending.';
 else{
  $sup=$pdo->prepare('SELECT id FROM email_suppressions WHERE workspace_id=? AND email=?');$sup->execute([$workspaceId,$to]);
  if($sup->fetch())$error='This recipient is on your workspace suppression list. Remove the suppression only if you have a valid reason to contact them.';
  else{
   $daily=$pdo->prepare("SELECT COUNT(*) FROM email_logs WHERE workspace_id=? AND status='accepted' AND created_at>=CURDATE()");
   $daily->execute([$workspaceId]);
   if((int)$daily->fetchColumn()>=50)$error='The workspace daily sending limit of 50 emails has been reached.';
   $recent=false;
   if(!$error&&$type==='lead'){$recentStmt=$pdo->prepare("SELECT id FROM email_logs WHERE workspace_id=? AND related_type='lead' AND related_id=? AND status='accepted' AND created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR) LIMIT 1");$recentStmt->execute([$workspaceId,$id]);$recent=(bool)$recentStmt->fetchColumn();if($recent)$error='A cold email was already accepted for this lead in the last 24 hours.';}
   if(!$error){
    try{
     $bodyHtml=nl2br(e($message));
     $replacements=['{{recipient_name}}'=>e($toName?:'there'),'{{business_name}}'=>e($contextName?:$toName),'{{workspace_name}}'=>e((string)($_SESSION['workspace_name']??'FreelanceOS')),'{{document_reference}}'=>e($contextName),'{{document_details}}'=>$documentHtml,'{{content}}'=>$bodyHtml];
     $templateHtml=(string)$template['html_body'];$html=strtr($templateHtml,$replacements);if($documentHtml!==''&&!str_contains($templateHtml,'{{document_details}}'))$html.=$documentHtml;
     $textTemplate=(string)($template['text_body']??'');$text=strtr($textTemplate,['{{recipient_name}}'=>$toName?:'there','{{business_name}}'=>$contextName?:$toName,'{{workspace_name}}'=>(string)($_SESSION['workspace_name']??'FreelanceOS'),'{{document_reference}}'=>$contextName,'{{document_details}}'=>$documentText,'{{content}}'=>$message]);
     if($text==='')$text="Hello ".($toName?:'there').",\n\n".$message;if($documentText!==''&&!str_contains($textTemplate,'{{document_details}}'))$text.="\n\n".$documentText;
     $text.="\n\nA PDF copy of ".$contextName." is attached.";
     $attachments=[['filename'=>$attachmentName,'content_type'=>'application/pdf','content'=>$documentPdf]];
     $transport=email_send_message($mailSettings,$to,$subject,$html,$text,$attachments);
          email_log($pdo,$workspaceId,$to,$toName?:null,$subject,$templateKey,$type,$id?:null,$transport,'accepted');
     if($type==='quotation'&&$record['status']==='draft'){$up=$pdo->prepare("UPDATE quotations SET status='sent' WHERE id=? AND workspace_id=? AND status='draft'");$up->execute([$id,$workspaceId]);}
     if($type==='invoice'&&$record['status']==='draft'){$up=$pdo->prepare("UPDATE invoices SET status='sent' WHERE id=? AND workspace_id=? AND status='draft'");$up->execute([$id,$workspaceId]);}
     log_activity($pdo,'email_sent',$type,$id?:null,'Sent email to '.$to,['subject'=>$subject,'transport'=>$transport]);
     flash('Email accepted by '.$transport.'. This does not confirm inbox delivery.');
     header('Location: email.php?sent=1');exit;
    }catch(Throwable $e){error_log('[FreelanceOS] Email send failed: '.$e->getMessage());try{email_log($pdo,$workspaceId,$to,$toName?:null,$subject,$templateKey,$type,$id?:null,(string)$mailSettings['transport'],'failed',$e->getMessage());}catch(Throwable $ignored){}$error=$e->getMessage();}
   }
  }
 }
}
if($subject==='')$subject=strtr($defaultSubject,['{{business_name}}'=>$contextName?:$recipientName,'{{document_reference}}'=>$contextName,'{{workspace_name}}'=>(string)($_SESSION['workspace_name']??'FreelanceOS')]);
$logsStmt=$pdo->prepare('SELECT id,recipient_email,recipient_name,subject,related_type,status,transport,error_message,created_at FROM email_logs WHERE workspace_id=? ORDER BY id DESC LIMIT 50');$logsStmt->execute([$workspaceId]);$logs=$logsStmt->fetchAll();
$flash=get_flash();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mail Center · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><script defer src="assets/js/app.js"></script></head><body><div class="layout">
<aside class="sidebar"><a class="brand" href="index.php"><span class="brand-mark">F</span><span>FreelanceOS<small>WORKSPACE</small></span></a><nav>
<a href="index.php">▦ <span>Overview</span></a><a href="manage.php?module=leads">◎ <span>Leads</span></a><a href="manage.php?module=clients">♙ <span>Clients</span></a><a href="manage.php?module=projects">▤ <span>Projects</span></a><a href="manage.php?module=tasks">☑ <span>Tasks</span></a><a href="quotations.php">▧ <span>Quotations</span></a><a href="invoices.php">▤ <span>Invoices</span></a><a href="expenses.php">₹ <span>Expenses</span></a><a href="reports.php">▥ <span>Reports</span></a><a class="active" href="email.php">✉ <span>Mail Center</span></a><?php if(can('manage_workspace')):?><a href="email_settings.php">⚙ <span>Email settings</span></a><?php endif;?>
</nav><div class="sidebar-bottom"><div class="user-chip"><span class="avatar"><?=e(strtoupper(substr($_SESSION['user_name'],0,1)))?></span><span><?=e($_SESSION['user_name'])?><small><?=e(ucwords(str_replace('_',' ',current_workspace_role())))?></small></span></div><form method="post" action="logout.php" class="logout-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><button class="logout" type="submit">Sign out ↗</button></form></div></aside>
<main class="main"><header class="topbar"><div><p class="eyebrow">WORKSPACE / COMMUNICATIONS</p><h1>Mail Center</h1><p class="muted">Send branded emails and review recent sending activity.</p></div><div class="header-actions"><?php if(can('update')):?><a class="btn secondary" href="email_suppressions.php">Suppressions</a><?php endif;?><?php if(can('manage_workspace')):?><a class="btn secondary" href="email_templates.php">HTML templates</a><a class="btn secondary" href="email_settings.php">Email settings</a><?php endif;?></div></header>
<?php if($flash):?><div class="alert success"><?=e($flash['message'])?></div><?php endif;?><?php if($error):?><div class="alert error" role="alert"><?=e($error)?></div><?php endif;?>
<?php if(!$mailSettings):?><div class="alert error">Email delivery is not configured. <a href="email_settings.php">Open Email settings</a> to get started.</div><?php endif;?>
<section class="panel"><div class="section-heading"><div><h2>Compose email</h2><p class="muted">The recipient and related record are checked again on the server before sending.</p></div></div>
<form method="post"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="related_type" value="<?=e($type)?>"><input type="hidden" name="related_id" value="<?=$id?>"><input type="hidden" name="template_key" value="<?=e($templateKey)?>">
<div class="form-grid"><div class="field"><label>Recipient name</label><input name="recipient_name" maxlength="160" value="<?=e($_POST['recipient_name']??$recipientName)?>"></div><div class="field"><label>Recipient email</label><input type="email" name="recipient_email" required maxlength="190" value="<?=e($_POST['recipient_email']??$recipient)?>"></div><div class="field full"><label>Subject</label><input name="subject" required maxlength="220" value="<?=e($_POST['subject']??$subject)?>"></div><div class="field full"><label>Email message</label><textarea name="message" rows="8" required><?=e($_POST['message']??$defaultBody)?></textarea><small class="muted">Your message is inserted into a responsive HTML email template. Document line items and totals are included automatically for quotations and invoices.</small></div></div>
<div class="form-actions"><button class="btn primary" type="submit" <?=$mailSettings?'':'disabled'?>>Send email</button><span class="muted small">One recipient per send · maximum 50 accepted emails per workspace per day.</span></div></form></section>
<section class="panel"><div class="section-heading"><div><h2>Recent email activity</h2><p class="muted">Accepted means the mail transport accepted the message, not confirmed delivery.</p></div></div>
<?php if(!$logs):?><p class="muted">No emails have been recorded yet.</p><?php else:?><div class="table-wrap"><table><thead><tr><th>Recipient</th><th>Subject</th><th>Related to</th><th>Method</th><th>Status</th><th>Date</th></tr></thead><tbody><?php foreach($logs as $log):?><tr><td><?=e($log['recipient_name']?:$log['recipient_email'])?><small><?=e($log['recipient_email'])?></small></td><td><?=e($log['subject'])?></td><td><?=e(ucfirst($log['related_type']))?></td><td><?=e(strtoupper($log['transport']))?></td><td><span class="status-pill <?=e($log['status'])?>"><?=e(ucfirst($log['status']))?></span><?php if($log['error_message']):?><small><?=e($log['error_message'])?></small><?php endif;?></td><td><?=e($log['created_at'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
</main></div></body></html>
