<?php
require __DIR__ . '/includes/bootstrap.php';
if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim((string)($_POST['email'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');
    $stmt = $pdo->prepare('SELECT id, name, password, must_change_password FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($pass, $user['password'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user_name'] = $user['name'];
        unset($_SESSION['csrf']);
        header('Location: ' . ((int)$user['must_change_password'] === 1 ? 'change_password.php' : 'index.php'));
        exit;
    }
    $error = 'Email or password is incorrect.';
}
?><!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sign in · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><script defer src="assets/js/app.js"></script></head>
<body class="auth-page">
<form class="auth-card" method="post" autocomplete="on">
    <div class="brand-mark">F</div><h1>Welcome back</h1><p class="muted">Sign in to your workspace.</p>
    <?php if ($error): ?><div class="alert error" role="alert"><?=e($error)?></div><?php endif; ?>
    <input type="hidden" name="_csrf" value="<?=e(csrf_token())?>">
    <label for="email">Email</label><input id="email" type="email" name="email" required maxlength="190" autocomplete="username">
    <label for="password">Password</label><input id="password" type="password" name="password" required autocomplete="current-password">
    <button class="btn primary full" type="submit">Sign in</button>
    <p class="muted small">If this is a fresh local installation, open setup.php to create the first administrator.</p>
</form>
</body></html>
