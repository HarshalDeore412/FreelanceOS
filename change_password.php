<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $old = (string)($_POST['current_password'] ?? '');
    $new = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    if (strlen($new) < 12) {
        $error = 'Use at least 12 characters for the new password.';
    } elseif ($new !== $confirm) {
        $error = 'The new password confirmation does not match.';
    } else {
        $q = $pdo->prepare('SELECT password FROM users WHERE id=?');
        $q->execute([(int)$_SESSION['user_id']]);
        $hash = $q->fetchColumn();
        if (!is_string($hash) || !password_verify($old, $hash)) {
            $error = 'The current password is incorrect.';
        } elseif (password_verify($new, $hash)) {
            $error = 'Choose a password different from the current one.';
        } else {
            try {
                $pdo->beginTransaction();
                $q = $pdo->prepare('UPDATE users SET password=?,must_change_password=0 WHERE id=?');
                $q->execute([password_hash($new, PASSWORD_DEFAULT), (int)$_SESSION['user_id']]);
                log_activity($pdo, 'change_password', 'user', (int)$_SESSION['user_id'], 'Changed account password');
                $pdo->commit();
                session_regenerate_id(true);
                flash('Your password has been updated.');
                header('Location: index.php');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('[FreelanceOS] Account password update failed: ' . $e->getMessage());
                $error = 'Could not update the password. Please try again.';
            }
        }
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Change password · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><script defer src="assets/js/app.js"></script></head><body class="auth-page"><form class="auth-card" method="post" autocomplete="off"><div class="brand-mark">F</div><h1>Change your password</h1><p class="muted">Set a new password before continuing to your workspace.</p><?php if($error):?><div class="alert error" role="alert"><?=e($error)?></div><?php endif;?><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><label for="old-password">Current or temporary password</label><input id="old-password" type="password" name="current_password" required autocomplete="current-password"><label for="new-password">New password</label><input id="new-password" type="password" name="new_password" minlength="12" required autocomplete="new-password"><label for="confirm-password">Confirm new password</label><input id="confirm-password" type="password" name="confirm_password" minlength="12" required autocomplete="new-password"><p class="muted small">Use at least 12 characters and avoid reusing a password from another service.</p><button class="btn primary full" type="submit">Update password</button></form></body></html>
