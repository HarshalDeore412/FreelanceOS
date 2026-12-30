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
    $lines = [];
    $add = static function (string $line = '') use (&$lines): void {
        $line = email_pdf_ascii($line);
        if ($line === '') { $lines[] = ''; return; }
        foreach (explode("\n", wordwrap($line, 88, "\n", true)) as $part) $lines[] = $part;
    };
    $add(strtoupper((string)($document['title'] ?? 'DOCUMENT')));
    $add((string)($document['reference'] ?? ''));
    $add('Issue date: '.(string)($document['issue_date'] ?? '—'));
    if (!empty($document['secondary_date_label']) && !empty($document['secondary_date'])) $add((string)$document['secondary_date_label'].': '.(string)$document['secondary_date']);
    $add('Currency: '.(string)($document['currency'] ?? 'INR'));
    $add();
    $business = (array)($document['business'] ?? []);
    $add('FROM');
    $add((string)($business['display_name'] ?? $business['legal_name'] ?? ''));
    if (!empty($business['legal_name']) && ($business['legal_name'] ?? '') !== ($business['display_name'] ?? '')) $add((string)$business['legal_name']);
    foreach (['address_line1','address_line2','city','state_region','postal_code','country_code'] as $key) if (!empty($business[$key])) $add((string)$business[$key]);
    foreach (['email'=>'Email','phone'=>'Phone','website'=>'Website'] as $key=>$label) if (!empty($business[$key])) $add($label.': '.(string)$business[$key]);
    if (!empty($business['gstin']) && in_array(($business['tax_registration_type'] ?? ''), ['regular','composition'], true)) $add('GSTIN: '.(string)$business['gstin']);
    $add();
    $client = (array)($document['client'] ?? []);
    $add('BILL TO');
    $add((string)($client['company'] ?? $client['name'] ?? ''));
    if (!empty($client['name']) && !empty($client['company'])) $add((string)$client['name']);
    foreach (preg_split('/\r\n|\r|\n/', (string)($client['address'] ?? '')) ?: [] as $addressLine) if (trim($addressLine) !== '') $add($addressLine);
    foreach (['email'=>'Email','phone'=>'Phone'] as $key=>$label) if (!empty($client[$key])) $add($label.': '.(string)$client[$key]);
    if (!empty($client['gstin'])) $add('Recipient GSTIN / Tax ID: '.(string)$client['gstin']);
    $add();
    foreach ((array)($document['meta'] ?? []) as $meta) $add((string)$meta);
    $add();
    $add('ITEM DETAILS');
    $add(str_pad('Description', 35).str_pad('Qty', 9).str_pad('Unit price', 15).'Line total');
    $add(str_repeat('-', 84));
    foreach ((array)($document['items'] ?? []) as $item) {
        $desc = (string)($item['description'] ?? '');
        if (!empty($item['hsn_sac'])) $desc .= ' [HSN/SAC '.(string)$item['hsn_sac'].']';
        $qty = (string)($item['quantity'] ?? '1').' '.(string)($item['unit'] ?? '');
        $price = (string)($item['unit_price'] ?? '0');
        $total = (string)($item['line_total'] ?? '0');
        $add($desc);
        $add('  Qty: '.$qty.' | Unit price: '.$price.' | Discount: '.(string)($item['discount_amount'] ?? '0').' | '.$total);
        $add('  Tax: '.(string)($item['tax_label'] ?? 'No tax').' '.(string)($item['tax_rate'] ?? '0').'% | Tax amount: '.(string)($item['tax_amount'] ?? '0'));
    }
    $add();
    $add('TOTALS');
    foreach ((array)($document['totals'] ?? []) as $label=>$value) $add((string)$label.': '.(string)$value);
    foreach ((array)($document['payment_summary'] ?? []) as $label=>$value) $add((string)$label.': '.(string)$value);
    if (!empty($document['terms'])) { $add(); $add('TERMS AND CONDITIONS'); foreach (preg_split('/\r\n|\r|\n/', (string)$document['terms']) ?: [] as $line) $add($line); }
    if (!empty($document['notes'])) { $add(); $add('NOTES'); foreach (preg_split('/\r\n|\r|\n/', (string)$document['notes']) ?: [] as $line) $add($line); }
    $add(); $add('Generated by FreelanceOS. Please contact the sender if you have questions.');
    $pages = array_chunk($lines, 51);
    if (!$pages) $pages = [['DOCUMENT']];
    $objects = [];
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
    $kids = [];
    $next = 4;
    foreach ($pages as $pageLines) {
        $contentId = $next++;
        $pageId = $next++;
        $kids[] = $pageId.' 0 R';
        $stream = '';
        $y = 790;
        foreach ($pageLines as $index=>$line) {
            $fontSize = ($index === 0 && count($pages) === 1) ? 15 : 9;
            $stream .= "BT /F1 ".$fontSize." Tf 50 ".$y." Td (".str_replace(['\\','(',')'],['\\\\','\\(','\\)'],email_pdf_ascii($line)).") Tj ET\n";
            $y -= 14;
        }
        $objects[$contentId] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."endstream";
        $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.$contentId.' 0 R >>';
    }
    $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0];
    $max = max(array_keys($objects));
    for ($i=1; $i<=$max; $i++) {
        $offsets[$i] = strlen($pdf);
        $pdf .= $i." 0 obj\n".$objects[$i]."\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 ".($max+1)."\n0000000000 65535 f \n";
    for ($i=1; $i<=$max; $i++) $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    $pdf .= "trailer\n<< /Size ".($max+1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
    return $pdf;
}

function email_build_mime(string $fromName, string $fromEmail, ?string $replyTo, string $toEmail, string $subject, string $html, string $text, array $attachments = []): array {
    $mixedBoundary = '=_FreelanceOS_Mixed_' . bin2hex(random_bytes(18));
    $altBoundary = '=_FreelanceOS_Alt_' . bin2hex(random_bytes(18));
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
    $body .= 'Content-Type: multipart/alternative; boundary="' . $altBoundary . '"' . "\r\n\r\n";
    $body .= '--' . $altBoundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text));
    $body .= '--' . $altBoundary . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html));
    $body .= '--' . $altBoundary . "--\r\n";
    foreach ($attachments as $attachment) {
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
function email_send_smtp(array $settings, string $to, string $subject, string $html, string $text, array $attachments = []): void {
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
        [$headers, $body] = email_build_mime((string)$settings['from_name'], (string)$settings['from_email'], $settings['reply_to'] ?: null, $to, $subject, $html, $text, $attachments);
        $headers = 'To: <' . $to . ">\r\nSubject: " . email_encode_header($subject) . "\r\n" . $headers;
        $message = $headers . "\r\n\r\n" . $body;
        $message = preg_replace('/\r?\n\./', "\r\n..", $message);
        if (fwrite($socket, $message . "\r\n.\r\n") === false) throw new RuntimeException('Could not submit the email to the SMTP server.');
        email_smtp_expect($socket, [250]);
        try { email_smtp_command($socket, 'QUIT', [221]); } catch (Throwable $ignored) {}
    } finally { fclose($socket); }
}
function email_send_message(array $settings, string $to, string $subject, string $html, string $text, array $attachments = []): string {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Recipient email address is invalid.');
    $subject = email_header_value($subject);
    if ($subject === '' || strlen($subject) > 220) throw new RuntimeException('Subject is required and must be 220 characters or fewer.');
    $from = strtolower(trim((string)$settings['from_email']));
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Configure a valid sender email address first.');
    if ((string)$settings['transport'] === 'smtp') {
        email_send_smtp($settings, $to, $subject, $html, $text, $attachments);
        return 'smtp';
    }
    [$headers, $body] = email_build_mime((string)$settings['from_name'], $from, $settings['reply_to'] ?: null, $to, $subject, $html, $text, $attachments);
    $ok = mail($to, email_encode_header($subject), $body, $headers, '-f' . $from);
    if (!$ok) throw new RuntimeException('PHP mail() returned false. Check the server mail transport configuration.');
    return 'mail';
}
function email_log(PDO $pdo, int $workspaceId, string $to, ?string $name, string $subject, ?string $template, string $relatedType, ?int $relatedId, string $transport, string $status, ?string $error = null): void {
    $stmt = $pdo->prepare('INSERT INTO email_logs (workspace_id,recipient_email,recipient_name,subject,template_key,related_type,related_id,transport,status,error_message,sent_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$workspaceId, strtolower($to), $name, substr($subject, 0, 220), $template, $relatedType, $relatedId, $transport, $status, $error ? substr($error, 0, 500) : null, (int)($_SESSION['user_id'] ?? 0) ?: null]);
}
