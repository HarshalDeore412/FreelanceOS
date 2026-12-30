<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_permission('manage_team');

$workspaceId = current_workspace_id();
$isOwner = current_workspace_role() === 'owner';
$error = '';
$roles = $isOwner
    ? ['administrator' => 'Administrator', 'manager' => 'Manager', 'member' => 'Team member', 'read_only' => 'Read-only']
    : ['manager' => 'Manager', 'member' => 'Team member', 'read_only' => 'Read-only'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'add_member') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $role = (string)($_POST['role'] ?? 'member');

        if ($name === '' || strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $error = 'Enter a valid name and email address.';
        } elseif (!array_key_exists($role, $roles)) {
            $error = 'Choose a role you are allowed to assign.';
        } else {
            try {
                $pdo->beginTransaction();
                $findUser = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1 FOR UPDATE');
                $findUser->execute([$email]);
                $userId = $findUser->fetchColumn();
                $temporaryPassword = null;

                if (!$userId) {
                    $temporaryPassword = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
                    $createUser = $pdo->prepare('INSERT INTO users (name,email,password,must_change_password) VALUES (?,?,?,1)');
                    $createUser->execute([$name, $email, password_hash($temporaryPassword, PASSWORD_DEFAULT)]);
                    $userId = (int)$pdo->lastInsertId();
                } else {
                    $userId = (int)$userId;
                }

                $membership = $pdo->prepare('SELECT id,status FROM workspace_memberships WHERE workspace_id=? AND user_id=? FOR UPDATE');
                $membership->execute([$workspaceId, $userId]);
                $existing = $membership->fetch();

                if ($existing && $existing['status'] === 'active') {
                    throw new RuntimeException('This account is already an active member of this workspace.');
                } elseif ($existing) {
                    $restore = $pdo->prepare("UPDATE workspace_memberships SET role=?, status='active' WHERE id=?");
                    $restore->execute([$role, $existing['id']]);
                } else {
                    $add = $pdo->prepare("INSERT INTO workspace_memberships (workspace_id,user_id,role,status) VALUES (?,?,?,'active')");
                    $add->execute([$workspaceId, $userId, $role]);
                }

                log_activity($pdo, 'add_member', 'workspace_member', (int)$userId, 'Added workspace member', ['email' => $email, 'role' => $role]);
                $pdo->commit();

                if ($temporaryPassword !== null) {
                    $_SESSION['new_member_credentials'] = ['name' => $name, 'email' => $email, 'password' => $temporaryPassword];
                }
                flash('Team member added successfully.');
                header('Location: team.php');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $e instanceof RuntimeException ? $e->getMessage() : 'Could not add this team member. Check the email and try again.';
                if (!$e instanceof RuntimeException) error_log('[FreelanceOS] Team member add failed: ' . $e->getMessage());
            }
        }
    } elseif ($action === 'update_member') {
        $membershipId = filter_var($_POST['membership_id'] ?? null, FILTER_VALIDATE_INT);
        $newRole = (string)($_POST['role'] ?? '');
        $newStatus = (string)($_POST['status'] ?? '');
        if (!$membershipId || !array_key_exists($newRole, $roles) || !in_array($newStatus, ['active', 'inactive'], true)) {
            $error = 'Invalid team member update.';
        } else {
            try {
                $pdo->beginTransaction();
                $find = $pdo->prepare('SELECT wm.id,wm.user_id,wm.role,wm.status,u.name,u.email FROM workspace_memberships wm JOIN users u ON u.id=wm.user_id WHERE wm.id=? AND wm.workspace_id=? FOR UPDATE');
                $find->execute([$membershipId, $workspaceId]);
                $target = $find->fetch();
                if (!$target) throw new RuntimeException('Team member not found in this workspace.');
                if ($target['role'] === 'owner') throw new RuntimeException('Workspace ownership cannot be changed here.');
                if ((int)$target['user_id'] === (int)$_SESSION['user_id'] && $newStatus !== 'active') throw new RuntimeException('You cannot deactivate your own account.');
                if (!$isOwner && $target['role'] === 'administrator') throw new RuntimeException('Only the workspace owner can change an administrator.');
                if (!$isOwner && $newRole === 'administrator') throw new RuntimeException('Only the workspace owner can assign the Administrator role.');

                $update = $pdo->prepare('UPDATE workspace_memberships SET role=?,status=? WHERE id=? AND workspace_id=?');
                $update->execute([$newRole, $newStatus, $membershipId, $workspaceId]);
                log_activity($pdo, 'update_member', 'workspace_member', (int)$target['user_id'], 'Updated workspace member access', [
                    'email' => $target['email'], 'old_role' => $target['role'], 'new_role' => $newRole,
                    'old_status' => $target['status'], 'new_status' => $newStatus
                ]);
                $pdo->commit();
                flash('Team member access updated.');
                header('Location: team.php');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $e instanceof RuntimeException ? $e->getMessage() : 'Could not update this team member.';
                if (!$e instanceof RuntimeException) error_log('[FreelanceOS] Team member update failed: ' . $e->getMessage());
            }
        }
    } else {
        $error = 'Unknown team action.';
    }
}

$stmt = $pdo->prepare('SELECT wm.id AS membership_id,wm.user_id,wm.role,wm.status,wm.joined_at,u.name,u.email FROM workspace_memberships wm JOIN users u ON u.id=wm.user_id WHERE wm.workspace_id=? ORDER BY FIELD(wm.role,"owner","administrator","manager","member","read_only"),u.name');
$stmt->execute([$workspaceId]);
$members = $stmt->fetchAll();
$flash = get_flash();
$newCredentials = $_SESSION['new_member_credentials'] ?? null;
unset($_SESSION['new_member_credentials']);
?><!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Team · FreelanceOS</title><link rel="stylesheet" href="assets/css/app.css"><script src="assets/js/app.js" defer></script></head>
<body><div class="layout">
<aside class="sidebar"><a class="brand" href="index.php"><span class="brand-mark">F</span><span>FreelanceOS<small>WORKSPACE</small></span></a><nav>
<a href="index.php">▦ <span>Dashboard</span></a><a href="manage.php?module=leads">◎ <span>Leads</span></a><a href="manage.php?module=clients">♙ <span>Clients</span></a><a href="manage.php?module=projects">▤ <span>Projects</span></a><a href="manage.php?module=tasks">☑ <span>Tasks</span></a><a href="quotations.php">▧ <span>Quotations</span></a><a href="invoices.php">▤ <span>Invoices</span></a><a href="expenses.php">₹ <span>Expenses</span></a><a href="reports.php">▥ <span>Reports</span></a><a href="email.php">✉ <span>Mail Center</span></a><?php if(can('manage_team')):?><a class="active" href="team.php">♧ <span>Team</span></a><?php endif;?><?php if(can('manage_workspace')):?><a href="settings.php">⚙ <span>Business settings</span></a><?php endif;?>
</nav><div class="sidebar-bottom"><div class="user-chip"><span class="avatar"><?=e(strtoupper(substr($_SESSION['user_name'],0,1)))?></span><span><?=e($_SESSION['user_name'])?><small><?=e(ucwords(str_replace('_',' ',current_workspace_role())))?></small></span></div><form method="post" action="logout.php" class="logout-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><button class="logout" type="submit">Sign out ↗</button></form></div></aside>
<main class="main"><header class="topbar"><div><p class="eyebrow"><?=e($_SESSION['workspace_name'] ?? 'WORKSPACE')?> / ADMINISTRATION</p><h1>Team</h1><p class="muted">Manage who can access this workspace and what they can do.</p></div><button class="btn primary" type="button" data-modal-open="add-member-modal">＋ Add member</button></header>
<?php if($flash):?><div class="alert"><?=e($flash['message'])?></div><?php endif;?>
<?php if($error):?><div class="alert error" role="alert"><?=e($error)?></div><?php endif;?>
<?php if($newCredentials):?><section class="panel credential-panel"><h2>New account created — share these credentials securely</h2><p class="muted">This temporary password is shown only once. The member must replace it on first sign-in before using the workspace. Do not send it in a public channel.</p><p><b>Email:</b> <?=e($newCredentials['email'])?></p><p><b>Temporary password:</b> <code><?=e($newCredentials['password'])?></code></p><button class="btn secondary" type="button" data-copy-password="<?=e($newCredentials['password'])?>">Copy temporary password</button></section><?php endif;?>
<section class="panel"><div class="panel-head"><div><h2>Workspace members</h2><p class="muted">Access is limited to this workspace.</p></div><span class="record-count"><?=count($members)?> members</span></div>
<div class="table-wrap"><table><thead><tr><th>Member</th><th>Email</th><th>Role</th><th>Status</th><th>Joined</th><?php if($isOwner):?><th>Actions</th><?php else:?><th>Actions</th><?php endif;?></tr></thead><tbody>
<?php foreach($members as $member):?><tr><td><b><?=e($member['name'])?></b><?=((int)$member['user_id']===(int)$_SESSION['user_id'])?' (you)':''?></td><td><?=e($member['email'])?></td><td><?=e(ucwords(str_replace('_',' ',$member['role'])))?></td><td><span class="pill"><?=e($member['status'])?></span></td><td><?=e(date('d M Y',strtotime($member['joined_at'])))?></td><td>
<?php if($member['role']!=='owner' && ($isOwner || $member['role']!=='administrator')):?><form method="post" class="member-action-form"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="update_member"><input type="hidden" name="membership_id" value="<?=(int)$member['membership_id']?>"><select name="role" aria-label="Role for <?=e($member['name'])?>"><?php foreach($roles as $value=>$label):?><option value="<?=e($value)?>" <?=$member['role']===$value?'selected':''?>><?=e($label)?></option><?php endforeach;?></select><select name="status" aria-label="Status for <?=e($member['name'])?>"><option value="active" <?=$member['status']==='active'?'selected':''?>>Active</option><option value="inactive" <?=$member['status']==='inactive'?'selected':''?>>Inactive</option></select><button class="btn secondary" type="submit">Save</button></form><?php else:?><span class="muted small"><?= $member['role']==='owner'?'Workspace owner':'Owner-only access' ?></span><?php endif;?>
</td></tr><?php endforeach;?>
</tbody></table></div></section>
<div class="panel role-guide"><h2>Role permissions</h2><div class="role-grid"><div><b>Owner</b><p>Full workspace control, including team and workspace administration.</p></div><div><b>Administrator</b><p>Manage records and team access. Only the owner can assign or change administrator access.</p></div><div><b>Manager</b><p>View, create and update operational records.</p></div><div><b>Team member</b><p>View, create and update current workspace records.</p></div><div><b>Read-only</b><p>View records without creating or changing them.</p></div></div><p class="muted small">Project/task assignment restrictions and per-module financial permissions are not implemented yet.</p></div>
</main></div>
<div class="modal-backdrop" id="add-member-modal" aria-hidden="true"><section class="modal-card compact-modal" role="dialog" aria-modal="true" aria-labelledby="add-member-title"><div class="modal-head"><div><h2 id="add-member-title">Add team member</h2><p class="muted">Use an existing FreelanceOS account or create a new one.</p></div><button class="icon-button" type="button" data-modal-close aria-label="Close">×</button></div><form method="post" class="form-grid"><input type="hidden" name="_csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="add_member"><div class="field wide"><label for="member-name">Full name</label><input id="member-name" name="name" maxlength="120" required></div><div class="field wide"><label for="member-email">Email address</label><input id="member-email" name="email" type="email" maxlength="190" required></div><div class="field wide"><label for="member-role">Workspace role</label><select id="member-role" name="role"><?php foreach($roles as $value=>$label):?><option value="<?=e($value)?>" <?=$value==='member'?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></div><div class="field wide"><p class="muted small">For a new email address, FreelanceOS creates a random temporary password and displays it once. The new member must change it at first sign-in. Existing accounts keep their current password.</p></div><div class="modal-actions wide"><button class="btn secondary" type="button" data-modal-close>Cancel</button><button class="btn primary" type="submit">Add member</button></div></form></section></div>
</body></html>
