<?php
require __DIR__ . '/includes/bootstrap.php';
if (!empty($_SESSION['user_id'])) { header('Location: index.php'); exit; }
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf(); $email=trim($_POST['email']??''); $pass=$_POST['password']??'';
 $stmt=$pdo->prepare('SELECT id,name,password FROM users WHERE email=? LIMIT 1'); $stmt->execute([$email]); $user=$stmt->fetch();
 if ($user && password_verify($pass,$user['password'])) { session_regenerate_id(true); $_SESSION['user_id']=(int)$user['id']; $_SESSION['user_name']=$user['name']; header('Location: index.php'); exit; }
 $error='Email or password is incorrect.';
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sign in · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"></head><body class="auth-page"><form class="auth-card" method="post"><div class="brand-mark">F</div><h1>Welcome back</h1><p class="muted">Sign in to your workspace.</p><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><label>Email</label><input type="email" name="email" required autocomplete="username"><label>Password</label><input type="password" name="password" required autocomplete="current-password"><button class="btn primary full">Sign in</button><p class="muted small">First time? Open setup.php to create your administrator.</p></form></body></html>
