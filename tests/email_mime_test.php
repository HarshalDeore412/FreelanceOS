<?php
declare(strict_types=1);
require __DIR__ . '/../includes/mailer.php';
$checks=0;
function email_assert(bool $condition,string $message): void { global $checks; $checks++; if(!$condition){fwrite(STDERR,"FAIL: ".$message.PHP_EOL);exit(1);} }
email_assert(email_header_value("Hello\r\nBcc: victim@example.com")==='HelloBcc: victim@example.com','Header newlines are removed.');
$encoded=email_encode_header('FreelanceOS quotation');
email_assert(str_starts_with($encoded,'=?UTF-8?B?')&&str_ends_with($encoded,'?='),'UTF-8 headers use MIME encoded-word format.');
 $pdf=email_generate_document_pdf(['title'=>'Quotation','reference'=>'QUO-0001','issue_date'=>'2026-12-30','currency'=>'INR','business'=>['display_name'=>'FreelanceOS'],'client'=>['name'=>'Example Client'],'items'=>[['description'=>'Website development','quantity'=>'1 unit','unit_price'=>'10000.00','discount_amount'=>'0.00','tax_label'=>'No tax','tax_rate'=>'0.00','tax_amount'=>'0.00','line_total'=>'10000.00']],'totals'=>['Grand total'=>'INR 10000.00']]);
email_assert(str_starts_with($pdf,'%PDF-1.4')&&str_contains($pdf,'startxref'),'A valid PDF document is generated.');
[$headers,$body]=email_build_mime('FreelanceOS','sender@example.com','reply@example.com','recipient@example.com','A quotation','<h1>Quotation</h1>','Quotation details',[['filename'=>'QUO-0001.pdf','content_type'=>'application/pdf','content'=>$pdf]]);
email_assert(str_contains($headers,'From:')&&str_contains($headers,'Reply-To:'),'From and Reply-To headers are present.');
email_assert(str_contains($headers,'multipart/mixed'),'Message supports file attachments.');
email_assert(str_contains($body,'multipart/alternative'),'Plain-text and HTML alternatives are nested inside the message.');
email_assert(str_contains($body,'Content-Type: text/plain; charset=UTF-8'),'Plain-text alternative is included.');
email_assert(str_contains($body,'Content-Type: text/html; charset=UTF-8'),'HTML alternative is included.');
email_assert(str_contains($body,base64_encode('Quotation details')),'Plain-text content is base64 encoded.');
email_assert(str_contains($body,base64_encode('<h1>Quotation</h1>')),'HTML content is base64 encoded.');
email_assert(str_contains($body,'Content-Type: application/pdf; name="QUO-0001.pdf"'),'PDF attachment content type and filename are present.');
email_assert(str_contains($body,substr(base64_encode($pdf),0,68)),'PDF bytes are base64 encoded as an attachment.');
echo "PASS: {$checks} email MIME checks.".PHP_EOL;
