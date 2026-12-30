<?php
declare(strict_types=1);

/**
 * Lightweight email delivery for FreelanceOS.
 * Supports PHP mail() and SMTP (SSL or STARTTLS), with no third-party package.
 * A successful result means the transport accepted the message, not that it reached the inbox.
 */
function email_header_value(string $value): string {
    return trim(str_replace(["\r", "\n"], '', $value));
}
function email_encode_header(string $value): string {
    return '=?UTF-8?B?' . base64_encode(email_header_value($value)) . '?=';
}
function email_encrypt_password(string $plain): string {
    global $config;
    $keyText = (string)($config['app']['mail_encryption_key'] ?? getenv('FREELANCEOS_MAIL_KEY') ?: '');
    if (strlen($keyText) < 32 || str_contains($keyText, 'replace-with-')) throw new RuntimeException('SMTP password encryption is not configured. Add a 32+ character app.mail_encryption_key to config/config.php.');
    $key = hash('sha256', $keyText, true);
    $iv = random_bytes(12); $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) throw new RuntimeException('Could not encrypt the SMTP password.');
    return base64_encode($iv . $tag . $cipher);
}
function email_decrypt_password(?string $encoded): string {
    global $config;
    if (!$encoded) return '';
    $keyText = (string)($config['app']['mail_encryption_key'] ?? getenv('FREELANCEOS_MAIL_KEY') ?: '');
    if (strlen($keyText) < 32) throw new RuntimeException('SMTP password encryption key is missing from config/config.php.');
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29) throw new RuntimeException('Stored SMTP password is invalid.');
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hash('sha256', $keyText, true), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    if ($plain === false) throw new RuntimeException('Could not decrypt the SMTP password. Check the mail encryption key.');
    return $plain;
}
function email_smtp_read($socket): array {
    $response = ''; $code = 0;
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (preg_match('/^(\d{3}) /', $line, $m)) { $code = (int)$m[1]; break; }
        if (!preg_match('/^\d{3}-/', $line)) break;
    }
    return [$code, trim($response)];
}
function email_smtp_expect($socket, array $accepted): string {
    [$code, $response] = email_smtp_read($socket);
    if (!in_array($code, $accepted, true)) throw new RuntimeException('SMTP server rejected a command: ' . substr($response, 0, 350));
    return $response;
}
function email_smtp_command($socket, string $command, array $accepted): string {
    if (fwrite($socket, $command . "\r\n") === false) throw new RuntimeException('Could not write to the SMTP server.');
    return email_smtp_expect($socket, $accepted);
}
function email_pdf_ascii(string $value): string {
    $value = str_replace(["₹", "—", "–", "·", "×"], ["INR ", "-", "-", "|", "x"], $value);
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($converted !== false) $value = $converted;
    }
    $value = preg_replace('/[^\x20-\x7E]/', '', $value) ?? '';
    return trim($value);
}
function email_generate_document_pdf(array $document): string {
    $pages=[]; $ops=[]; $y=0;
    $esc=static fn(string $v):string=>str_replace(['\\','(',')'],['\\\\','\\(','\\)'],email_pdf_ascii($v));
    $txt=static function(float $x,float $y,string $v,int $size=9,bool $bold=false,array $c=[.12,.16,.22])use(&$ops,$esc):void{$ops[]=sprintf("q %.3f %.3f %.3f rg BT /%s %d Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET Q\n",$c[0],$c[1],$c[2],$bold?'F2':'F1',$size,$x,$y,$esc($v));};
    $rect=static function(float $x,float $y,float $w,float $h,array $c)use(&$ops):void{$ops[]=sprintf("q %.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re f Q\n",$c[0],$c[1],$c[2],$x,$y,$w,$h);};
    $rule=static function(float $y)use(&$ops):void{$ops[]=sprintf("q .87 .89 .92 RG .6 w 42 %.2f m 553 %.2f l S Q\n",$y,$y);};
    $new=static function(bool $first=false)use(&$pages,&$ops,&$y,$document,$txt,$rect,$rule):void{
        if($ops)$pages[]=implode('',$ops);$ops=[];$y=790;
        if($first){$rect(0,680,595,162,[.09,.15,.25]);$txt(42,790,strtoupper((string)($document['title']??'DOCUMENT')),23,true,[1,1,1]);$txt(42,765,(string)($document['reference']??''),11,true,[.83,.88,.95]);$txt(42,740,'Prepared by '.(string)($document['business']['display_name']??$document['business']['legal_name']??'FreelanceOS'),9,false,[1,1,1]);$txt(420,790,'ISSUE DATE',7,true,[.75,.81,.89]);$txt(420,773,(string)($document['issue_date']??'—'),10,true,[1,1,1]);$txt(420,746,'CURRENCY',7,true,[.75,.81,.89]);$txt(420,729,(string)($document['currency']??'INR'),10,true,[1,1,1]);if(!empty($document['secondary_date_label']))$txt(420,706,(string)$document['secondary_date_label'].': '.(string)($document['secondary_date']??'—'),8,false,[1,1,1]);$y=655;}
        else{$txt(42,805,(string)($document['title']??'DOCUMENT').' · '.(string)($document['reference']??''),10,true,[.09,.15,.25]);$rule(792);$y=770;}
    };
    $new(true);$business=(array)($document['business']??[]);$client=(array)($document['client']??[]);
    $txt(42,$y,'FROM',7,true,[.38,.43,.51]);$txt(315,$y,'BILL TO',7,true,[.38,.43,.51]);$y-=18;
    $txt(42,$y,(string)($business['display_name']??$business['legal_name']??''),10,true);$txt(315,$y,(string)($client['company']??$client['name']??''),10,true);$y-=16;
    $left=[];foreach(['legal_name','address_line1','address_line2','city','state_region','postal_code','country_code'] as $k)if(!empty($business[$k])&&$business[$k]!==($business['display_name']??''))$left[]=(string)$business[$k];foreach(['email'=>'Email','phone'=>'Phone','website'=>'Website'] as $k=>$v)if(!empty($business[$k]))$left[]=$v.': '.$business[$k];if(!empty($business['gstin'])&&in_array(($business['tax_registration_type']??''),['regular','composition'],true))$left[]='GSTIN: '.$business['gstin'];
    $right=[];foreach(preg_split('/\r\n|\r|\n/',(string)($client['address']??''))?:[] as $v)if(trim($v)!=='')$right[]=trim($v);foreach(['email'=>'Email','phone'=>'Phone'] as $k=>$v)if(!empty($client[$k]))$right[]=$v.': '.$client[$k];if(!empty($client['gstin']))$right[]='GSTIN / Tax ID: '.$client['gstin'];
    for($i=0;$i<max(count($left),count($right));$i++){if(isset($left[$i]))$txt(42,$y,$left[$i],8,false,[.38,.43,.51]);if(isset($right[$i]))$txt(315,$y,$right[$i],8,false,[.38,.43,.51]);$y-=12;}
    $y-=8;foreach((array)($document['meta']??[]) as $m){$txt(42,$y,(string)$m,8,false,[.38,.43,.51]);$y-=12;}
    $y-=8;$rect(42,$y-8,511,24,[.94,.96,.98]);$txt(50,$y,'DESCRIPTION',7,true,[.38,.43,.51]);$txt(365,$y,'QTY',7,true,[.38,.43,.51]);$txt(415,$y,'UNIT PRICE',7,true,[.38,.43,.51]);$txt(500,$y,'AMOUNT',7,true,[.38,.43,.51]);$y-=28;
    foreach((array)($document['items']??[]) as $it){$desc=(string)($it['description']??'');if(!empty($it['hsn_sac']))$desc.=' | HSN/SAC '.$it['hsn_sac'];$parts=explode("\n",wordwrap(email_pdf_ascii($desc),48,"\n",true));$need=count($parts)*12+30;if($y-$need<100){$new();$rect(42,$y-8,511,24,[.94,.96,.98]);$txt(50,$y,'DESCRIPTION',7,true,[.38,.43,.51]);$txt(365,$y,'QTY',7,true,[.38,.43,.51]);$txt(415,$y,'UNIT PRICE',7,true,[.38,.43,.51]);$txt(500,$y,'AMOUNT',7,true,[.38,.43,.51]);$y-=28;}foreach($parts as $i=>$p)$txt(50,$y-($i*12),$p,8,$i===0);$txt(365,$y,(string)($it['quantity']??''),8);$txt(415,$y,(string)($it['unit_price']??''),8);$txt(500,$y,(string)($it['line_total']??''),8,true);$dy=$y-count($parts)*12-2;$txt(50,$dy,'Discount: '.(string)($it['discount_amount']??'0').' | '.(string)($it['tax_label']??'No tax').' '.(string)($it['tax_rate']??'0').'% | Tax: '.(string)($it['tax_amount']??'0'),7,false,[.38,.43,.51]);$y=$dy-15;$rule($y+6);$y-=5;}
    if($y<180)$new();$y-=8;$txt(42,$y,'TOTAL SUMMARY',8,true,[.38,.43,.51]);$y-=18;
    foreach((array)($document['totals']??[]) as $label=>$value){if(strtolower((string)$label)==='grand total'){$rect(320,$y-7,233,24,[.09,.15,.25]);$txt(330,$y,(string)$label,9,true,[1,1,1]);$txt(455,$y,(string)$value,9,true,[1,1,1]);}else{$txt(330,$y,(string)$label,8,false,[.38,.43,.51]);$txt(455,$y,(string)$value,8,true);}$y-=19;}
    foreach((array)($document['payment_summary']??[]) as $k=>$v){$txt(330,$y,(string)$k,8,true,[.38,.43,.51]);$txt(455,$y,(string)$v,8,true);$y-=18;}
    foreach(['terms'=>'TERMS & CONDITIONS','notes'=>'NOTES'] as $k=>$label){$content=trim((string)($document[$k]??''));if($content==='')continue;$wrapped=[];foreach(preg_split('/\r\n|\r|\n/',$content)?:[] as $p)foreach(explode("\n",wordwrap(email_pdf_ascii($p),90,"\n",true)) as $line)$wrapped[]=$line;if($y-count($wrapped)*12-25<55)$new();$y-=8;$txt(42,$y,$label,7,true,[.38,.43,.51]);$y-=15;foreach($wrapped as $line){if($y<55)$new();$txt(42,$y,$line,8);$y-=12;}}
    if($ops)$pages[]=implode('',$ops);$objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>'];$kids=[];$next=5;$count=count($pages);
    foreach($pages as $i=>$stream){$cid=$next++;$pid=$next++;$kids[]=$pid.' 0 R';$stream.="q .87 .89 .92 RG .6 w 42 38 m 553 38 l S Q\n";$stream.="q .38 .43 .51 rg BT /F1 7 Tf 1 0 0 1 42 24 Tm (Generated by FreelanceOS) Tj ET Q\n";$stream.="q .38 .43 .51 rg BT /F1 7 Tf 1 0 0 1 500 24 Tm (Page ".($i+1)." of ".$count.") Tj ET Q\n";$objects[$cid]='<< /Length '.strlen($stream)." >>\nstream\n".$stream."endstream";$objects[$pid]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.$cid.' 0 R >>';}
    $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . (string)$count . ' >>';
    ksort($objects);
    $pdf = '%PDF-1.4' . "\n" . '%' . chr(226) . chr(227) . chr(207) . chr(211) . "\n";
    $offsets = [0];
    $max = max(array_keys($objects));
    for ($i = 1; $i <= $max; $i++) {
        $offsets[$i] = strlen($pdf);
        $pdf .= $i . " 0 obj\n" . $objects[$i] . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= $max; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
    return $pdf;
}
function email_build_mime(string $fromName, string $fromEmail, ?string $replyTo, string $toEmail, string $subject, string $html, string $text, array $attachments = [], array $inlineAssets = []): array {
    $mixedBoundary = '=_FreelanceOS_Mixed_' . bin2hex(random_bytes(18));
    $altBoundary = '=_FreelanceOS_Alt_' . bin2hex(random_bytes(18));
    $relatedBoundary = '=_FreelanceOS_Related_' . bin2hex(random_bytes(18));
    $messageDomain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
    $headers = [
        'MIME-Version: 1.0',
        'From: ' . email_encode_header($fromName) . ' <' . $fromEmail . '>',
        'Date: ' . date(DATE_RFC2822),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $messageDomain . '>',
        'Content-Type: multipart/mixed; boundary="' . $mixedBoundary . '"',
    ];
    if ($replyTo) $headers[] = 'Reply-To: ' . $replyTo;
    $body = '--' . $mixedBoundary . "\r\n";
    $body .= 'Content-Type: multipart/related; boundary="' . $relatedBoundary . '"' . "\r\n\r\n";
    $body .= '--' . $relatedBoundary . "\r\n";
    $body .= 'Content-Type: multipart/alternative; boundary="' . $altBoundary . '"' . "\r\n\r\n";
    $body .= '--' . $altBoundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text));
    $body .= '--' . $altBoundary . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html));
    $body .= '--' . $altBoundary . "--\r\n";
    foreach ($inlineAssets as $asset) {
        $cid = preg_replace('/[^A-Za-z0-9._-]/', '', (string)($asset['cid'] ?? ''));
        $contentType = (string)($asset['content_type'] ?? '');
        $content = (string)($asset['content'] ?? '');
        if ($cid === '' || !preg_match('#^image/(?:png|jpeg|webp)$#i', $contentType) || $content === '') continue;
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)($asset['filename'] ?? 'business-logo')) ?: 'business-logo';
        $body .= '--' . $relatedBoundary . "\r\n";
        $body .= 'Content-Type: ' . $contentType . '; name="' . $filename . '"' . "\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n";
        $body .= 'Content-ID: <' . $cid . '>' . "\r\n";
        $body .= 'Content-Disposition: inline; filename="' . $filename . '"' . "\r\n\r\n";
        $body .= chunk_split(base64_encode($content));
    }
    $body .= '--' . $relatedBoundary . "--\r\n";
    foreach ($attachments as $attachment) {
        if (!isset($attachment['content']) || !is_string($attachment['content']) || $attachment['content'] === '') continue;
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)($attachment['filename'] ?? 'attachment.bin')) ?: 'attachment.bin';
        $contentType = (string)($attachment['content_type'] ?? 'application/octet-stream');
        if (!preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#i', $contentType)) $contentType = 'application/octet-stream';
        $content = (string)($attachment['content'] ?? '');
        $body .= '--' . $mixedBoundary . "\r\n";
        $body .= 'Content-Type: ' . $contentType . '; name="' . $filename . '"' . "\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n";
        $body .= 'Content-Disposition: attachment; filename="' . $filename . '"' . "\r\n\r\n";
        $body .= chunk_split(base64_encode($content));
    }
    $body .= '--' . $mixedBoundary . "--\r\n";
    return [implode("\r\n", $headers), $body];
}
function email_send_smtp(array $settings, string $to, string $subject, string $html, string $text, array $attachments = [], array $inlineAssets = []): void {
    $host = trim((string)$settings['smtp_host']); $port = (int)$settings['smtp_port']; $security = (string)$settings['smtp_security'];
    if ($host === '' || !preg_match('/^(?=.{1,190}$)[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?$/', $host) || $port < 1 || $port > 65535) throw new RuntimeException('SMTP host or port is invalid.');
    $target = ($security === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false]]);
    $socket = @stream_socket_client($target, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) throw new RuntimeException('SMTP connection failed: ' . $errstr . ' (' . $errno . ').');
    stream_set_timeout($socket, 20);
    try {
        email_smtp_expect($socket, [220]);
        $hello = preg_replace('/[^a-z0-9.-]/i', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
        email_smtp_command($socket, 'EHLO ' . $hello, [250]);
        if ($security === 'tls') {
            email_smtp_command($socket, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('Could not establish SMTP STARTTLS encryption.');
            email_smtp_command($socket, 'EHLO ' . $hello, [250]);
        }
        if (!empty($settings['smtp_auth'])) {
            $username = (string)($settings['smtp_username'] ?? '');
            $password = email_decrypt_password($settings['smtp_password_encrypted'] ?? null);
            if ($username === '' || $password === '') throw new RuntimeException('SMTP authentication is enabled but the username or password is missing.');
            email_smtp_command($socket, 'AUTH LOGIN', [334]);
            email_smtp_command($socket, base64_encode($username), [334]);
            email_smtp_command($socket, base64_encode($password), [235]);
        }
        email_smtp_command($socket, 'MAIL FROM:<' . $settings['from_email'] . '>', [250]);
        email_smtp_command($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
        email_smtp_command($socket, 'DATA', [354]);
        [$headers, $body] = email_build_mime((string)$settings['from_name'], (string)$settings['from_email'], $settings['reply_to'] ?: null, $to, $subject, $html, $text, $attachments, $inlineAssets);
        $headers = 'To: <' . $to . ">\r\nSubject: " . email_encode_header($subject) . "\r\n" . $headers;
        $message = $headers . "\r\n\r\n" . $body;
        $message = preg_replace('/\r?\n\./', "\r\n..", $message);
        if (fwrite($socket, $message . "\r\n.\r\n") === false) throw new RuntimeException('Could not submit the email to the SMTP server.');
        email_smtp_expect($socket, [250]);
        try { email_smtp_command($socket, 'QUIT', [221]); } catch (Throwable $ignored) {}
    } finally { fclose($socket); }
}
function email_send_message(array $settings, string $to, string $subject, string $html, string $text, array $attachments = [], array $inlineAssets = []): string {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Recipient email address is invalid.');
    $subject = email_header_value($subject);
    if ($subject === '' || strlen($subject) > 220) throw new RuntimeException('Subject is required and must be 220 characters or fewer.');
    $from = strtolower(trim((string)$settings['from_email']));
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Configure a valid sender email address first.');
    if ((string)$settings['transport'] === 'smtp') {
        email_send_smtp($settings, $to, $subject, $html, $text, $attachments, $inlineAssets);
        return 'smtp';
    }
    [$headers, $body] = email_build_mime((string)$settings['from_name'], $from, $settings['reply_to'] ?: null, $to, $subject, $html, $text, $attachments, $inlineAssets);
    $ok = mail($to, email_encode_header($subject), $body, $headers, '-f' . $from);
    if (!$ok) throw new RuntimeException('PHP mail() returned false. Check the server mail transport configuration.');
    return 'mail';
}
function email_log(PDO $pdo, int $workspaceId, string $to, ?string $name, string $subject, ?string $template, string $relatedType, ?int $relatedId, string $transport, string $status, ?string $error = null): void {
    $stmt = $pdo->prepare('INSERT INTO email_logs (workspace_id,recipient_email,recipient_name,subject,template_key,related_type,related_id,transport,status,error_message,sent_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$workspaceId, strtolower($to), $name, substr($subject, 0, 220), $template, $relatedType, $relatedId, $transport, $status, $error ? substr($error, 0, 500) : null, (int)($_SESSION['user_id'] ?? 0) ?: null]);
}
