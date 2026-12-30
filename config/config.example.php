<?php
return [
    'db' => [
        'host' => '127.0.0.1',
        'name' => 'freelanceos',
        'user' => 'root',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'name' => 'FreelanceOS',
        'timezone' => 'Asia/Kolkata',
        // Generate a private key with: php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
        // Add the generated value to your local config/config.php. Never commit it.
        'mail_encryption_key' => 'replace-with-a-private-64-character-hex-key',
    ],
];
