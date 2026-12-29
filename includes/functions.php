<?php
declare(strict_types=1);

function e(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verify_csrf(): void {
    $submitted = $_POST['_csrf'] ?? '';
    if (!is_string($submitted) || !isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $submitted)) {
        http_response_code(419);
        exit('Your session expired or the request could not be verified. Refresh the page and try again.');
    }
}

function require_login(): void {
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

function flash(string $message, string $type = 'success'): void {
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function get_flash(): ?array {
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function money(float|string $amount, string $currency = 'INR'): string {
    $formatted = number_format((float)$amount, 2);
    return ($currency === 'INR' ? '₹' : $currency . ' ') . $formatted;
}

function valid_date_or_empty(string $value): bool {
    if ($value === '') return true;
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}
