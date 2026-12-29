<?php
declare(strict_types=1);

// Harden PHP sessions before starting the session.
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

$configFile = dirname(__DIR__) . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(503);
    exit('Configuration missing. Copy config/config.example.php to config/config.php and add your database settings.');
}
$config = require $configFile;
if (!is_array($config) || empty($config['db']['host']) || empty($config['db']['name']) || !array_key_exists('user', $config['db']) || !array_key_exists('pass', $config['db'])) {
    http_response_code(503);
    exit('Configuration is incomplete. Check config/config.php.');
}

date_default_timezone_set($config['app']['timezone'] ?? 'Asia/Kolkata');
$dsn = sprintf(
    'mysql:host=%s;dbname=%s;charset=%s',
    $config['db']['host'],
    $config['db']['name'],
    $config['db']['charset'] ?? 'utf8mb4'
);
try {
    $pdo = new PDO($dsn, $config['db']['user'], $config['db']['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    error_log('[FreelanceOS] Database connection failed: ' . $e->getMessage());
    http_response_code(503);
    exit('Database connection failed. Check your local database settings and ensure MySQL is running.');
}
require_once __DIR__ . '/functions.php';
