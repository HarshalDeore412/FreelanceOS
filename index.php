<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$workspaceId = current_workspace_id();

$statsStmt = $pdo->prepare("SELECT
    (SELECT COUNT(*) FROM leads WHERE workspace_id = ? AND status NOT IN ('won','lost')) AS leads,
    (SELECT COUNT(*) FROM clients WHERE workspace_id = ?) AS clients,
    (SELECT COUNT(*) FROM projects WHERE workspace_id = ? AND status IN ('planned','in_progress','on_hold')) AS projects,
    (SELECT COUNT(*) FROM tasks WHERE workspace_id = ? AND status <> 'done') AS tasks");
$statsStmt->execute(array_fill(0, 4, $workspaceId));
$stats = $statsStmt->fetch();

// Keep financial summaries separated by invoice currency.
$financeStmt = $pdo->prepare("SELECT
    i.currency,
    SUM(CASE WHEN i.status NOT IN ('draft','cancelled') THEN i.grand_total ELSE 0 END) AS invoiced,
    SUM(COALESCE(p.paid, 0)) AS received
FROM invoices i
LEFT JOIN (
    SELECT workspace_id, invoice_id, SUM(amount) AS paid
    FROM payments
    GROUP BY workspace_id, invoice_id
) p ON p.workspace_id = i.workspace_id AND p.invoice_id = i.id
WHERE i.workspace_id = ?
GROUP BY i.currency
ORDER BY i.currency");
$financeStmt->execute([$workspaceId]);
$financeRows = $financeStmt->fetchAll();

foreach ($financeRows as &$financeRow) {
    $financeRow['outstanding'] = max(0, (float)$financeRow['invoiced'] - (float)$financeRow['received']);
}
unset($financeRow);

// Expense overview: paid and unpaid spending for the current calendar month.
// Keep amounts grouped by currency; never add unlike currencies together.
$monthStart = date('Y-m-01');
$nextMonthStart = date('Y-m-01', strtotime('+1 month'));
$expenseSummaryStmt = $pdo->prepare("SELECT currency,
    SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) AS paid,
    SUM(CASE WHEN status = 'unpaid' THEN amount ELSE 0 END) AS unpaid,
    COUNT(*) AS records
FROM expenses
WHERE workspace_id = ? AND status IN ('paid','unpaid')
  AND spent_on >= ? AND spent_on < ?
GROUP BY currency ORDER BY currency");
$expenseSummaryStmt->execute([$workspaceId, $monthStart, $nextMonthStart]);
$expenseSummary = $expenseSummaryStmt->fetchAll();

$recentExpensesStmt = $pdo->prepare("SELECT e.id, e.title, e.vendor, e.amount, e.currency,
    e.spent_on, e.category, e.status, p.name AS project_name
FROM expenses e
LEFT JOIN projects p ON p.id = e.project_id AND p.workspace_id = e.workspace_id
WHERE e.workspace_id = ? AND e.status <> 'cancelled'
ORDER BY e.spent_on DESC, e.id DESC LIMIT 5");
$recentExpensesStmt->execute([$workspaceId]);
$recentExpenses = $recentExpensesStmt->fetchAll();

$formatDashboardMoney = static function ($amount, $currency) {
    $symbols = ['INR' => '₹', 'USD' => '$', 'GBP' => '£', 'EUR' => '€', 'AUD' => 'A$'];
    $symbol = $symbols[$currency] ?? ($currency . ' ');
    return $symbol . number_format((float)$amount, 2);
};

$projectsStmt = $pdo->prepare("SELECT p.*, c.name AS client_name
    FROM projects p
    JOIN clients c ON c.id = p.client_id AND c.workspace_id = p.workspace_id
    WHERE p.workspace_id = ?
    ORDER BY p.due_date IS NULL, p.due_date
    LIMIT 6");
$projectsStmt->execute([$workspaceId]);
$projects = $projectsStmt->fetchAll();

$tasksStmt = $pdo->prepare("SELECT t.*, p.name AS project_name
    FROM tasks t
    JOIN projects p ON p.id = t.project_id AND p.workspace_id = t.workspace_id
    WHERE t.workspace_id = ? AND t.status <> 'done'
    ORDER BY t.due_date IS NULL, t.due_date
    LIMIT 6");
$tasksStmt->execute([$workspaceId]);
$tasks = $tasksStmt->fetchAll();

$flash = get_flash();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard · FreelanceOS</title>
<link rel="stylesheet" href="assets/css/app.css">
<script defer src="assets/js/app.js"></script>
</head>
<body>
<div class="layout">
<aside class="sidebar">
    <a class="brand" href="index.php"><span class="brand-mark">F</span><span>FreelanceOS<small>WORKSPACE</small></span></a>
    <nav>
        <a class="active" href="index.php">▦ <span>Dashboard</span></a>
        <a href="manage.php?module=leads">◎ <span>Leads</span></a>
        <a href="manage.php?module=clients">♙ <span>Clients</span></a>
        <a href="manage.php?module=projects">▤ <span>Projects</span></a>
        <a href="manage.php?module=tasks">☑ <span>Tasks</span></a>
        <a href="quotations.php">▧ <span>Quotations</span></a>
        <a href="invoices.php">▤ <span>Invoices</span></a>
        <a href="expenses.php">₹ <span>Expenses</span></a>
        <a href="reports.php">▥ <span>Reports</span></a><a href="email.php">✉ <span>Mail Center</span></a>
        <a href="index.php#billing">₹ <span>Billing</span></a>
        <?php if (can('manage_team')): ?><a href="team.php">♧ <span>Team</span></a><?php endif; ?>
        <?php if (can('manage_workspace')): ?><a href="settings.php">⚙ <span>Business settings</span></a><?php endif; ?>
    </nav>
    <div class="sidebar-bottom">
        <div class="user-chip">
            <span class="avatar"><?= e(strtoupper(substr($_SESSION['user_name'], 0, 1))) ?></span>
            <span><?= e($_SESSION['user_name']) ?><small><?= e(ucwords(str_replace('_', ' ', current_workspace_role()))) ?></small></span>
        </div>
        <form method="post" action="logout.php" class="logout-form">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <button class="logout" type="submit">Sign out ↗</button>
        </form>
    </div>
</aside>

<main class="main">
    <header class="topbar">
        <div>
            <p class="eyebrow"><?= e($_SESSION['workspace_name'] ?? 'YOUR WORKSPACE') ?></p>
            <h1>Good day, <?= e(explode(' ', $_SESSION['user_name'])[0]) ?>.</h1>
            <p class="muted">Here's what's happening with your business.</p>
        </div>
        <a class="btn primary" href="#quick-actions">＋ Quick add</a>
    </header>

    <?php if ($flash): ?>
        <div class="alert <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>

    <section class="stats-grid">
        <article class="stat-card"><span>Active leads</span><strong><?= (int)$stats['leads'] ?></strong><small>Potential opportunities</small></article>
        <article class="stat-card"><span>Clients</span><strong><?= (int)$stats['clients'] ?></strong><small>Your client directory</small></article>
        <article class="stat-card"><span>Active projects</span><strong><?= (int)$stats['projects'] ?></strong><small>In progress or planned</small></article>
        <article class="stat-card"><span>Open tasks</span><strong><?= (int)$stats['tasks'] ?></strong><small>Still to be completed</small></article>
    </section>

    <section class="finance-grid" id="billing">
        <article class="panel finance-panel">
            <div class="finance-copy">
                <p class="eyebrow">TOTAL RECEIVED</p>
                <?php if (!$financeRows): ?>
                    <h2>—</h2><span class="muted">No invoice payments recorded</span>
                <?php else: ?>
                    <div class="finance-currency-list">
                        <?php foreach ($financeRows as $fr): ?>
                            <div><strong><?= e($formatDashboardMoney($fr['received'], $fr['currency'])) ?></strong><small><?= e($fr['currency']) ?></small></div>
                        <?php endforeach; ?>
                    </div>
                    <span class="muted">Payments recorded, grouped by currency</span>
                <?php endif; ?>
            </div>
            <div class="finance-icon">↗</div>
        </article>
        <article class="panel finance-panel">
            <div class="finance-copy">
                <p class="eyebrow">OUTSTANDING</p>
                <?php if (!$financeRows): ?>
                    <h2>—</h2><span class="muted">No outstanding invoices</span>
                <?php else: ?>
                    <div class="finance-currency-list">
                        <?php foreach ($financeRows as $fr): ?>
                            <div><strong><?= e($formatDashboardMoney($fr['outstanding'], $fr['currency'])) ?></strong><small><?= e($fr['currency']) ?></small></div>
                        <?php endforeach; ?>
                    </div>
                    <span class="muted">Issued invoice balance, grouped by currency</span>
                <?php endif; ?>
            </div>
            <div class="finance-icon amber">₹</div>
        </article>
    </section>

    <div class="content-grid">
        <section class="panel" id="expense-overview">
            <div class="panel-head"><div><h2>Expenses this month</h2><p class="muted"><?= e(date('F Y')) ?> · Paid and unpaid business spending</p></div><a href="expenses.php">View all expenses</a></div>
            <?php if (!$expenseSummary): ?>
                <div class="empty compact"><span>₹</span><b>No expenses recorded this month</b><p>Record business costs to keep your cash position visible.</p></div>
            <?php else: ?>
                <div class="finance-currency-list expense-summary-list">
                    <?php foreach ($expenseSummary as $expenseRow): ?>
                        <div>
                            <strong><?= e($formatDashboardMoney($expenseRow['paid'], $expenseRow['currency'])) ?></strong>
                            <small><?= e($expenseRow['currency']) ?> · Paid</small>
                            <span class="muted">Unpaid: <?= e($formatDashboardMoney($expenseRow['unpaid'], $expenseRow['currency'])) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="muted">Each currency is shown separately. Cancelled expenses are excluded.</p>
            <?php endif; ?>
        </section>
        <section class="panel" id="recent-expenses">
            <div class="panel-head"><div><h2>Recent expenses</h2><p class="muted">Latest recorded business costs.</p></div><a href="expenses.php">Expense register</a></div>
            <?php if (!$recentExpenses): ?>
                <div class="empty compact"><span>₹</span><b>No expense records yet</b><p>Your latest expenses will appear here.</p></div>
            <?php else: ?>
                <div class="table-wrap"><table><thead><tr><th>Expense</th><th>Date</th><th>Amount</th><th>Status</th></tr></thead><tbody>
                <?php foreach ($recentExpenses as $expense): ?>
                    <tr>
                        <td><b><?= e($expense['title']) ?></b><small><?= e($expense['category'] ?: ($expense['project_name'] ?: 'General')) ?></small></td>
                        <td><?= e($expense['spent_on']) ?></td>
                        <td><?= e($formatDashboardMoney($expense['amount'], $expense['currency'])) ?></td>
                        <td><span class="pill"><?= e(ucfirst($expense['status'])) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        </section>
    </div>

    <div class="content-grid">
        <section class="panel" id="projects">
            <div class="panel-head"><div><h2>Recent projects</h2><p class="muted">Keep an eye on delivery.</p></div><a href="manage.php?module=projects">View projects</a></div>
            <?php if (!$projects): ?>
                <div class="empty"><span>▤</span><b>No projects yet</b><p>Your projects will appear here once you add one.</p></div>
            <?php else: ?>
                <div class="table-wrap"><table><thead><tr><th>Project</th><th>Client</th><th>Status</th><th>Due date</th></tr></thead><tbody>
                <?php foreach ($projects as $p): ?>
                    <tr><td><b><?= e($p['name']) ?></b></td><td><?= e($p['client_name']) ?></td><td><span class="pill"><?= e(str_replace('_', ' ', $p['status'])) ?></span></td><td><?= e($p['due_date'] ?: '—') ?></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        </section>

        <section class="panel" id="tasks">
            <div class="panel-head"><div><h2>Upcoming tasks</h2><p class="muted">What needs your attention.</p></div><a href="manage.php?module=tasks">View tasks</a></div>
            <?php if (!$tasks): ?>
                <div class="empty compact"><span>☑</span><b>Nothing pending</b><p>Add tasks to track your work.</p></div>
            <?php else: ?>
                <ul class="task-list">
                <?php foreach ($tasks as $t): ?>
                    <li><span class="task-dot"></span><div><b><?= e($t['title']) ?></b><small><?= e($t['project_name']) ?> · <?= e($t['due_date'] ?: 'No due date') ?></small></div></li>
                <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <section class="panel quick-panel" id="quick-actions">
        <div class="panel-head"><div><h2>Quick add</h2><p class="muted">Capture important details as they come in.</p></div></div>
        <div class="quick-grid">
            <a href="quotations.php">＋ Create quotation</a>
            <a href="manage.php?module=leads">＋ New lead</a>
            <a href="manage.php?module=clients">＋ New client</a>
            <a href="manage.php?module=projects">＋ New project</a>
            <a href="manage.php?module=tasks">＋ New task</a>
            <a href="expenses.php">＋ Record expense</a>
        </div>
    </section>
</main>
</div>
</body>
</html>
