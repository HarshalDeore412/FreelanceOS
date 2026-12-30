<?php
declare(strict_types=1);
require __DIR__ . '/../includes/mailer.php';
$checks=0;
function email_assert(bool $condition,string $message): void { global $checks; $checks++; if(!$condition){fwrite(STDERR,"FAIL: ".$message.PHP_EOL);exit(1);} }
email_assert(email_header_value("Hello\r\nBcc: victim@example.com")==='HelloBcc: victim@example.com','Header newlines are removed.');
$encoded=email_encode_header('FreelanceOS quotation');
email_assert(str_starts_with($encoded,'=?UTF-8?B?')&&str_ends_with($encoded,'?='),'UTF-8 headers use MIME encoded-word format.');
[$headers,$body]=email_build_mime('FreelanceOS','sender@example.com','reply@example.com','recipient@example.com','A quotation','<h1>Quotation</h1>','Quotation details');
email_assert(str_contains($headers,'From:')&&str_contains($headers,'Reply-To:'),'From and Reply-To headers are present.');
email_assert(str_contains($headers,'multipart/alternative'),'Message is multipart/alternative.');
email_assert(str_contains($body,'Content-Type: text/plain; charset=UTF-8'),'Plain-text alternative is included.');
email_assert(str_contains($body,'Content-Type: text/html; charset=UTF-8'),'HTML alternative is included.');
email_assert(str_contains($body,base64_encode('Quotation details')),'Plain-text content is base64 encoded.');
email_assert(str_contains($body,base64_encode('<h1>Quotation</h1>')),'HTML content is base64 encoded.');
echo "PASS: {$checks} email MIME checks.".PHP_EOL;
