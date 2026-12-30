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
    try {
        $stmt = $pdo->prepare('SELECT logo_path FROM business_profiles WHERE workspace_id=? LIMIT 1');
        $stmt->execute([$workspaceId]);
        $path = $stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('[FreelanceOS] Business logo lookup failed: ' . $e->getMessage());
        return $cache[$workspaceId] = null;
    }
    if (!is_string($path) || $path === '' || str_contains($path, '..') || !preg_match('#^uploads/business-logos/[a-f0-9]{32}\\.(?:png|jpe?g|webp)$#i', $path)) {
        return $cache[$workspaceId] = null;
    }
    if (!is_file(dirname(__DIR__) . '/' . $path)) return $cache[$workspaceId] = null;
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


function sidebar_icon(string $name): string {
    $paths = [
        'dashboard'=>'<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'leads'=>'<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-5.5 6-5.5s6 2.2 6 5.5M17 8h4m-2-2v4M17 16h4"/>',
        'clients'=>'<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 2.8-5.5 6.5-5.5s6.5 2 6.5 5.5M17 11a3 3 0 1 0 0-6M17 15c2.8.2 4.5 1.8 4.5 4"/>',
        'projects'=>'<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M8 4v5m8-5v5M7 13h4m-4 3h7"/>',
        'tasks'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="m8 9 1.5 1.5L12 8m2 1h2m-8 6 1.5 1.5L12 14m2 1h2"/>',
        'quotations'=>'<path d="M7 3h8l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path d="M15 3v5h5M9 13h6m-6 4h6"/>',
        'invoices'=>'<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z"/><path d="M9 8h6m-6 4h6m-6 4h3"/>',
        'expenses'=>'<circle cx="12" cy="12" r="9"/><path d="M15 8.5c-.7-.7-1.7-1-3-1-1.6 0-2.7.8-2.7 2s1.1 1.8 2.7 2.2 2.7 1 2.7 2.2-1.1 2-2.7 2c-1.3 0-2.4-.4-3.1-1.1M12 5.5v13"/>',
        'reports'=>'<path d="M4 20V10m5 10V4m5 16v-7m5 7V7"/>',
        'mail'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'team'=>'<circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M2.5 20c0-3.5 2.7-5.5 6.5-5.5s6.5 2 6.5 5.5M15 15c3.5 0 5.5 1.8 5.5 5"/>',
        'settings'=>'<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.7a8 8 0 0 1-1.7 1l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.7-1l-1.7.7-1.4-2.4 1.4-1.1a7 7 0 0 1 0-2l-1.4-1.1 1.4-2.4 1.7.7a8 8 0 0 1 1.7-1l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.7 1l1.7-.7 1.4 2.4-1.4 1.1a7 7 0 0 1 0 2Z"/>',
        'workspace'=>'<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M8 4v16M8 9h13M12 13h5m-5 3h5"/>',
        'billing'=>'<path d="M4 6h16M4 12h16M4 18h10"/>'
    ];
    return '<svg class="sidebar-icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">'.($paths[$name] ?? $paths['dashboard']).'</svg>';
}
function render_app_sidebar(): void {
    $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $module = (string)($_GET['module'] ?? '');
    $active = match ($script) {
        'index.php' => 'dashboard',
        'manage.php' => in_array($module, ['leads','clients','projects','tasks'], true) ? $module : 'dashboard',
        'quotations.php','quotation_view.php','quotation_edit.php' => 'quotations',
        'invoices.php','invoice_view.php' => 'invoices',
        'expenses.php' => 'expenses',
        'reports.php' => 'reports',
        'email.php','email_settings.php','email_templates.php','email_suppressions.php' => 'mail',
        'team.php' => 'team',
        'settings.php' => 'workspace',
        default => ''
    };
    $link = static function(string $key,string $href,string $label) use ($active): string {
        return '<a class="sidebar-link'.($active===$key?' active':'').'" href="'.e($href).'"'.($active===$key?' aria-current="page"':'').' title="'.e($label).'">'.sidebar_icon($key).'<span>'.e($label).'</span></a>';
    };
    echo '<aside class="sidebar" id="app-sidebar">';
    echo '<div class="sidebar-brand-row"><a class="brand" href="index.php">'.business_brand_mark_html().'<span class="brand-copy">'.e((string)($_SESSION['workspace_name'] ?? 'FreelanceOS')).'<small>FREELANCEOS WORKSPACE</small></span></a><button class="sidebar-collapse" type="button" data-sidebar-collapse aria-label="Collapse sidebar" aria-expanded="true" title="Collapse sidebar"><span>‹</span></button></div>';
    echo '<nav class="sidebar-nav" aria-label="Main navigation">';
    echo '<div class="sidebar-group"><span class="sidebar-group-label">OVERVIEW</span>'.$link('dashboard','index.php','Dashboard').'</div>';
    echo '<div class="sidebar-group"><span class="sidebar-group-label">WORKSPACE</span>'.$link('leads','manage.php?module=leads','Leads').$link('clients','manage.php?module=clients','Clients').$link('projects','manage.php?module=projects','Projects').$link('tasks','manage.php?module=tasks','Tasks').'</div>';
    echo '<div class="sidebar-group"><span class="sidebar-group-label">FINANCE</span>'.$link('quotations','quotations.php','Quotations').$link('invoices','invoices.php','Invoices').$link('expenses','expenses.php','Expenses').$link('reports','reports.php','Reports').$link('billing','index.php#billing','Billing overview').'</div>';
    echo '<div class="sidebar-group"><span class="sidebar-group-label">COMMUNICATIONS</span>'.$link('mail','email.php','Mail Center');
    if (can('manage_workspace')) {
        echo '<div class="sidebar-subnav"><a href="email_settings.php"'.($script==='email_settings.php'?' class="sub-active"':'').'>Email settings</a><a href="email_templates.php"'.($script==='email_templates.php'?' class="sub-active"':'').'>Email templates</a><a href="email_suppressions.php"'.($script==='email_suppressions.php'?' class="sub-active"':'').'>Suppressions</a></div>';
    }
    echo '</div><div class="sidebar-group"><span class="sidebar-group-label">ADMINISTRATION</span>';
    if (can('manage_team')) echo $link('team','team.php','Team');
    if (can('manage_workspace')) echo $link('workspace','settings.php','Workspace details');
    echo '</div></nav>';
    echo '<div class="sidebar-bottom"><div class="user-chip"><span class="avatar">'.e(strtoupper(substr((string)($_SESSION['user_name'] ?? 'U'),0,1))).'</span><span class="user-details">'.e((string)($_SESSION['user_name'] ?? 'User')).'<small>'.e(ucwords(str_replace('_',' ',current_workspace_role()))).'</small></span></div><form method="post" action="logout.php" class="logout-form"><input type="hidden" name="_csrf" value="'.e(csrf_token()).'"><button class="logout" type="submit">'.sidebar_icon('settings').'<span>Sign out</span><span class="logout-arrow">↗</span></button></form></div>';
    echo '</aside>';
}
