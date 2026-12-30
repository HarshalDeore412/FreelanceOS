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
function email_build_mime(string $fromName, string $fromEmail, ?string $replyTo, string $toEmail, string $subject, string $html, string $text): array {
    $boundary = '=_FreelanceOS_' . bin2hex(random_bytes(18));
    $headers = [
        'MIME-Version: 1.0',
        'From: ' . email_encode_header($fromName) . ' <' . $fromEmail . '>',
        'Date: ' . date(DATE_RFC2822),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . (parse_url('https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST) ?: 'localhost') . '>',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    if ($replyTo) $headers[] = 'Reply-To: ' . $replyTo;
    $body = '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text));
    $body .= '--' . $boundary . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html));
    $body .= '--' . $boundary . "--\r\n";
    return [implode("\r\n", $headers), $body];
}
function email_send_smtp(array $settings, string $to, string $subject, string $html, string $text): void {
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
        [$headers, $body] = email_build_mime((string)$settings['from_name'], (string)$settings['from_email'], $settings['reply_to'] ?: null, $to, $subject, $html, $text);
        $headers = 'To: <' . $to . ">\r\nSubject: " . email_encode_header($subject) . "\r\n" . $headers;
        $message = $headers . "\r\n\r\n" . $body;
        $message = preg_replace('/\r?\n\./', "\r\n..", $message);
        if (fwrite($socket, $message . "\r\n.\r\n") === false) throw new RuntimeException('Could not submit the email to the SMTP server.');
        email_smtp_expect($socket, [250]);
        try { email_smtp_command($socket, 'QUIT', [221]); } catch (Throwable $ignored) {}
    } finally { fclose($socket); }
}
function email_send_message(array $settings, string $to, string $subject, string $html, string $text): string {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Recipient email address is invalid.');
    $subject = email_header_value($subject);
    if ($subject === '' || strlen($subject) > 220) throw new RuntimeException('Subject is required and must be 220 characters or fewer.');
    $from = strtolower(trim((string)$settings['from_email']));
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Configure a valid sender email address first.');
    if ((string)$settings['transport'] === 'smtp') {
        email_send_smtp($settings, $to, $subject, $html, $text);
        return 'smtp';
    }
    [$headers, $body] = email_build_mime((string)$settings['from_name'], $from, $settings['reply_to'] ?: null, $to, $subject, $html, $text);
    $ok = mail($to, email_encode_header($subject), $body, $headers, '-f' . $from);
    if (!$ok) throw new RuntimeException('PHP mail() returned false. Check the server mail transport configuration.');
    return 'mail';
}
function email_log(PDO $pdo, int $workspaceId, string $to, ?string $name, string $subject, ?string $template, string $relatedType, ?int $relatedId, string $transport, string $status, ?string $error = null): void {
    $stmt = $pdo->prepare('INSERT INTO email_logs (workspace_id,recipient_email,recipient_name,subject,template_key,related_type,related_id,transport,status,error_message,sent_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$workspaceId, strtolower($to), $name, substr($subject, 0, 220), $template, $relatedType, $relatedId, $transport, $status, $error ? substr($error, 0, 500) : null, (int)($_SESSION['user_id'] ?? 0) ?: null]);
}
