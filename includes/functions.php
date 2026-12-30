<?php
declare(strict_types=1);
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verify_csrf(): void {
    $submitted = $_POST['_csrf'] ?? '';
    if (!is_string($submitted) || !isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $submitted)) {
        http_response_code(419); exit('Your session expired or the request could not be verified. Refresh the page and try again.');
    }
}
function require_login(): void {
    global $pdo;
    if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }
    $stmt = $pdo->prepare("SELECT wm.workspace_id, wm.role, w.name AS workspace_name FROM workspace_memberships wm INNER JOIN workspaces w ON w.id=wm.workspace_id WHERE wm.user_id=? AND wm.status='active' ORDER BY (wm.workspace_id=?) DESC, wm.joined_at ASC");
    $stmt->execute([(int)$_SESSION['user_id'], (int)($_SESSION['workspace_id'] ?? 0)]);
    $memberships = $stmt->fetchAll();
    if (!$memberships) { $_SESSION=[]; session_destroy(); http_response_code(403); exit('Your account does not have an active workspace membership. Contact the workspace owner.'); }
    $membership=$memberships[0];
    $_SESSION['workspace_id']=(int)$membership['workspace_id'];
    $_SESSION['workspace_name']=$membership['workspace_name'];
    $_SESSION['workspace_role']=$membership['role'];

    $passwordStmt = $pdo->prepare('SELECT must_change_password FROM users WHERE id=?');
    $passwordStmt->execute([(int)$_SESSION['user_id']]);
    $mustChangePassword = (int)$passwordStmt->fetchColumn() === 1;
    $currentScript = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($mustChangePassword && $currentScript !== 'change_password.php') {
        header('Location: change_password.php');
        exit;
    }
}
function current_workspace_id(): int {
    if (empty($_SESSION['workspace_id'])) { http_response_code(403); exit('No active workspace is selected.'); }
    return (int)$_SESSION['workspace_id'];
}
function current_workspace_role(): string { return (string)($_SESSION['workspace_role'] ?? ''); }
function can(string $permission): bool {
    $permissions=[
        'owner'=>['view','create','update','delete','manage_team','manage_workspace'],
        'administrator'=>['view','create','update','delete','manage_team','manage_workspace'],
        'manager'=>['view','create','update'],
        'member'=>['view','create','update'],
        'read_only'=>['view']
    ];
    return in_array($permission,$permissions[current_workspace_role()] ?? [],true);
}
function require_permission(string $permission): void {
    if (!can($permission)) { http_response_code(403); exit('You do not have permission to perform this action in the active workspace.'); }
}
function log_activity(PDO $pdo,string $action,string $entityType,?int $entityId=null,?string $description=null,array $metadata=[]): void {
    $stmt=$pdo->prepare('INSERT INTO activity_logs (workspace_id,actor_user_id,action,entity_type,entity_id,description,metadata,ip_address) VALUES (?,?,?,?,?,?,?,?)');
    $stmt->execute([current_workspace_id(),(int)($_SESSION['user_id'] ?? 0),$action,$entityType,$entityId,$description,$metadata ? json_encode($metadata,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) : null,$_SERVER['REMOTE_ADDR'] ?? null]);
}
function flash(string $message,string $type='success'): void { $_SESSION['flash']=['message'=>$message,'type'=>$type]; }
function get_flash(): ?array { $f=$_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
function money(float|string $amount,string $currency='INR'): string { $formatted=number_format((float)$amount,2); return ($currency==='INR' ? '₹' : $currency.' ').$formatted; }
function valid_date_or_empty(string $value): bool {
    if ($value==='') return true;
    $date=DateTime::createFromFormat('!Y-m-d',$value);
    return $date!==false && $date->format('Y-m-d')===$value;
}


/** Return the current workspace logo URL, if one has been configured. */
function business_logo_url(?int $workspaceId = null): ?string {
    global $pdo;
    $workspaceId = $workspaceId ?? current_workspace_id();
    static $cache = [];
    if (array_key_exists($workspaceId, $cache)) return $cache[$workspaceId];
    $stmt = $pdo->prepare('SELECT logo_path FROM business_profiles WHERE workspace_id=? LIMIT 1');
    $stmt->execute([$workspaceId]);
    $path = $stmt->fetchColumn();
    if (!is_string($path) || $path === '' || str_contains($path, '..') || !preg_match('#^uploads/business-logos/[a-f0-9]{32}\\.(?:png|jpe?g|webp)$#i', $path)) {
        return $cache[$workspaceId] = null;
    }
    return $cache[$workspaceId] = $path;
}
function business_brand_mark_html(): string {
    $logo = business_logo_url();
    return $logo
        ? '<span class="brand-mark brand-mark-image"><img src="' . e($logo) . '" alt="Business logo"></span>'
        : '<span class="brand-mark">F</span>';
}
function business_document_logo_html(string $class = 'business-document-logo'): string {
    $logo = business_logo_url();
    return $logo ? '<img class="' . e($class) . '" src="' . e($logo) . '" alt="Business logo">' : '';
}


/** Return the current workspace logo URL, if one has been configured. */
function business_logo_url(?int $workspaceId = null): ?string {
    global $pdo;
    $workspaceId = $workspaceId ?? current_workspace_id();
    static $cache = [];
    if (array_key_exists($workspaceId, $cache)) return $cache[$workspaceId];
    $stmt = $pdo->prepare('SELECT logo_path FROM business_profiles WHERE workspace_id=? LIMIT 1');
    $stmt->execute([$workspaceId]);
    $path = $stmt->fetchColumn();
    if (!is_string($path) || $path === '' || str_contains($path, '..') || !preg_match('#^uploads/business-logos/[a-f0-9]{32}\\.(?:png|jpe?g|webp)$#i', $path)) return $cache[$workspaceId] = null;
    return $cache[$workspaceId] = $path;
}
function business_brand_mark_html(): string {
    $logo = business_logo_url();
    return $logo ? '<span class="brand-mark brand-mark-image"><img src="' . e($logo) . '" alt="Business logo"></span>' : '<span class="brand-mark">F</span>';
}
function business_document_logo_html(string $class = 'business-document-logo'): string {
    $logo = business_logo_url();
    return $logo ? '<img class="' . e($class) . '" src="' . e($logo) . '" alt="Business logo">' : '';
}
