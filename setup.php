<?php
require __DIR__ . '/includes/bootstrap.php';
$count = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($count > 0) { http_response_code(403); exit('An administrator already exists. Delete setup.php now.'); }
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $name=trim($_POST['name']??''); $email=filter_var(trim($_POST['email']??''),FILTER_VALIDATE_EMAIL); $pass=$_POST['password']??'';
    if ($name==='' || !$email || strlen($pass)<12) $error='Enter a name, valid email and password of at least 12 characters.';
    else {
        $stmt=$pdo->prepare('INSERT INTO users(name,email,password) VALUES(?,?,?)');
        $stmt->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT)]);
        session_regenerate_id(true); $_SESSION['user_id']=(int)$pdo->lastInsertId(); $_SESSION['user_name']=$name;
        header('Location: index.php'); exit;
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Set up FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><script defer src="assets/js/app.js"></script></head><body class="auth-page"><form class="auth-card" method="post"><div class="brand-mark">F</div><h1>Create your workspace</h1><p class="muted">Create the first administrator account.</p><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><label>Your name</label><input name="name" required maxlength="120"><label>Email</label><input type="email" name="email" required><label>Password (12+ characters)</label><input type="password" name="password" minlength="12" required><button class="btn primary full">Create account</button></form></body></html>
