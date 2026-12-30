<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_permission('view');

$workspaceId = current_workspace_id();
$today = date('Y-m-d');
$defaultStart = date('Y-m-01');
$startDate = (string)($_GET['from'] ?? $defaultStart);
$endDate = (string)($_GET['to'] ?? $today);
$error = '';

if (!valid_date_or_empty($startDate) || $startDate === '' || !valid_date_or_empty($endDate) || $endDate === '') {
    $error = 'Choose valid report dates.';
    $startDate = $defaultStart;
    $endDate = $today;
} elseif ($startDate > $endDate) {
    $error = 'The start date must be on or before the end date.';
    $startDate = $defaultStart;
    $endDate = $today;
}

$money = static function ($amount, $currency) {
    $symbols = ['INR' => '₹', 'USD' => '$', 'GBP' => '£', 'EUR' => '€', 'AUD' => 'A$'];
    return ($symbols[$currency] ?? ($currency . ' ')) . number_format((float)$amount, 2);
};

// Each figure is grouped by currency. Different currencies are never combined.
$invoiceStmt = $pdo->prepare("SELECT currency, COUNT(*) AS invoice_count, SUM(grand_total) AS invoiced
    FROM invoices
    WHERE workspace_id = ? AND issue_date BETWEEN ? AND ? AND status NOT IN ('draft','cancelled')
    GROUP BY currency");
$invoiceStmt->execute([$workspaceId, $startDate, $endDate]);
$invoiceRows = $invoiceStmt->fetchAll();

$paymentStmt = $pdo->prepare("SELECT i.currency, COUNT(p.id) AS payment_count, SUM(p.amount) AS received
    FROM payments p
    INNER JOIN invoices i ON i.id = p.invoice_id AND i.workspace_id = p.workspace_id
    WHERE p.workspace_id = ? AND p.paid_on BETWEEN ? AND ? AND i.status <> 'cancelled'
    GROUP BY i.currency");
$paymentStmt->execute([$workspaceId, $startDate, $endDate]);
$paymentRows = $paymentStmt->fetchAll();

$expenseStmt = $pdo->prepare("SELECT currency,
    COUNT(*) AS expense_count,
    SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) AS paid_expenses,
    SUM(CASE WHEN status = 'unpaid' THEN amount ELSE 0 END) AS unpaid_expenses
    FROM expenses
    WHERE workspace_id = ? AND spent_on BETWEEN ? AND ? AND status <> 'cancelled'
    GROUP BY currency");
$expenseStmt->execute([$workspaceId, $startDate, $endDate]);
$expenseRows = $expenseStmt->fetchAll();

$balanceStmt = $pdo->prepare("SELECT i.currency,
    SUM(GREATEST(i.grand_total - COALESCE(p.paid, 0), 0)) AS outstanding
    FROM invoices i
    LEFT JOIN (
        SELECT workspace_id, invoice_id, SUM(amount) AS paid
        FROM payments
        WHERE paid_on <= ?
        GROUP BY workspace_id, invoice_id
    ) p ON p.workspace_id = i.workspace_id AND p.invoice_id = i.id
    WHERE i.workspace_id = ? AND i.issue_date <= ? AND i.status NOT IN ('draft','cancelled')
    GROUP BY i.currency");
$balanceStmt->execute([$endDate, $workspaceId, $endDate]);
$balanceRows = $balanceStmt->fetchAll();

$report = [];
foreach ([$invoiceRows, $paymentRows, $expenseRows, $balanceRows] as $rows) {
    foreach ($rows as $row) {
        $currency = $row['currency'];
        if (!isset($report[$currency])) {
            $report[$currency] = [
                'invoice_count' => 0, 'invoiced' => 0.0,
                'payment_count' => 0, 'received' => 0.0,
                'expense_count' => 0, 'paid_expenses' => 0.0,
                'unpaid_expenses' => 0.0, 'outstanding' => 0.0,
            ];
        }
        foreach (['invoice_count','invoiced','payment_count','received','expense_count','paid_expenses','unpaid_expenses','outstanding'] as $field) {
            if (isset($row[$field])) $report[$currency][$field] = (float)$row[$field];
        }
    }
}
ksort($report);

$categoryStmt = $pdo->prepare("SELECT currency, COALESCE(NULLIF(category,''),'Uncategorised') AS category,
    SUM(amount) AS total, COUNT(*) AS item_count
    FROM expenses
    WHERE workspace_id = ? AND spent_on BETWEEN ? AND ? AND status = 'paid'
    GROUP BY currency, category
    ORDER BY currency, total DESC");
$categoryStmt->execute([$workspaceId, $startDate, $endDate]);
$categoryRows = $categoryStmt->fetchAll();

$recentPaymentsStmt = $pdo->prepare("SELECT p.paid_on, p.amount, p.method, p.reference, i.currency, i.invoice_no, c.name AS client_name
    FROM payments p
    INNER JOIN invoices i ON i.id = p.invoice_id AND i.workspace_id = p.workspace_id
    INNER JOIN clients c ON c.id = i.client_id AND c.workspace_id = i.workspace_id
    WHERE p.workspace_id = ? AND p.paid_on BETWEEN ? AND ?
    ORDER BY p.paid_on DESC, p.id DESC LIMIT 10");
$recentPaymentsStmt->execute([$workspaceId, $startDate, $endDate]);
$recentPayments = $recentPaymentsStmt->fetchAll();

$flash = get_flash();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Reports · FreelanceOS</title>
<link rel="stylesheet" href="assets/css/app.css">
<script defer src="assets/js/app.js"></script>
</head>
<body>
<div class="layout">
<aside class="sidebar">
    <a class="brand" href="index.php"><span class="brand-mark">F</span><span>FreelanceOS<small>WORKSPACE</small></span></a>
    <nav>
        <a href="index.php">▦ <span>Dashboard</span></a>
        <a href="manage.php?module=leads">◎ <span>Leads</span></a>
        <a href="manage.php?module=clients">♙ <span>Clients</span></a>
        <a href="manage.php?module=projects">▤ <span>Projects</span></a>
        <a href="manage.php?module=tasks">☑ <span>Tasks</span></a>
        <a href="quotations.php">▧ <span>Quotations</span></a>
        <a href="invoices.php">▤ <span>Invoices</span></a>
        <a href="expenses.php">₹ <span>Expenses</span></a>
        <a class="active" href="reports.php">▥ <span>Reports</span></a><a href="email.php">✉ <span>Mail Center</span></a>
        <?php if (can('manage_team')): ?><a href="team.php">♧ <span>Team</span></a><?php endif; ?>
        <?php if (can('manage_workspace')): ?><a href="settings.php">⚙ <span>Business settings</span></a><?php endif; ?>
    </nav>
    <div class="sidebar-bottom">
        <div class="user-chip"><span class="avatar"><?= e(strtoupper(substr($_SESSION['user_name'], 0, 1))) ?></span><span><?= e($_SESSION['user_name']) ?><small><?= e(ucwords(str_replace('_', ' ', current_workspace_role()))) ?></small></span></div>
        <form method="post" action="logout.php" class="logout-form"><input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><button class="logout" type="submit">Sign out ↗</button></form>
    </div>
</aside>

<main class="main">
    <header class="topbar">
        <div><p class="eyebrow">BUSINESS OVERVIEW</p><h1>Reports</h1><p class="muted">Track invoices, collections, expenses and outstanding balances.</p></div>
        <button class="btn secondary" type="button" onclick="window.print()">Print report</button>
    </header>

    <?php if ($flash): ?><div class="alert <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

    <section class="panel report-filter">
        <form method="get" class="report-filter-form">
            <label class="field"><span>From date</span><input type="date" name="from" value="<?= e($startDate) ?>" required></label>
            <label class="field"><span>To date</span><input type="date" name="to" value="<?= e($endDate) ?>" required></label>
            <button class="btn primary" type="submit">Apply filters</button>
            <a class="btn secondary" href="reports.php">This month</a>
        </form>
        <p class="muted small">Period: <?= e(date('d M Y', strtotime($startDate))) ?> – <?= e(date('d M Y', strtotime($endDate))) ?>. Outstanding balances are calculated as of the end date.</p>
    </section>

    <section class="panel">
        <div class="panel-head"><div><h2>Financial summary</h2><p class="muted">Amounts are kept separate by currency.</p></div></div>
        <?php if (!$report): ?>
            <div class="empty compact"><span>▥</span><b>No financial activity found</b><p>Invoices, payments and expenses for this period will appear here.</p></div>
        <?php else: ?>
            <div class="table-wrap"><table>
                <thead><tr><th>Currency</th><th>Invoiced in period</th><th>Received in period</th><th>Paid expenses</th><th>Unpaid expenses</th><th>Outstanding at end</th><th>Net cash movement*</th></tr></thead>
                <tbody>
                <?php foreach ($report as $currency => $row): ?>
                    <tr>
                        <td><b><?= e($currency) ?></b></td>
                        <td><?= e($money($row['invoiced'], $currency)) ?></td>
                        <td><?= e($money($row['received'], $currency)) ?></td>
                        <td><?= e($money($row['paid_expenses'], $currency)) ?></td>
                        <td><?= e($money($row['unpaid_expenses'], $currency)) ?></td>
                        <td><b><?= e($money($row['outstanding'], $currency)) ?></b></td>
                        <td><?= e($money($row['received'] - $row['paid_expenses'], $currency)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <p class="muted small">*Net cash movement = payments received during the selected period minus expenses marked paid during the same period. It is not accounting profit.</p>
        <?php endif; ?>
    </section>

    <div class="content-grid">
        <section class="panel">
            <div class="panel-head"><div><h2>Paid expenses by category</h2><p class="muted">Grouped by currency and category.</p></div></div>
            <?php if (!$categoryRows): ?>
                <div class="empty compact"><b>No paid expenses in this period</b></div>
            <?php else: ?>
                <div class="table-wrap"><table><thead><tr><th>Category</th><th>Currency</th><th>Entries</th><th>Total paid</th></tr></thead><tbody>
                <?php foreach ($categoryRows as $row): ?>
                    <tr><td><?= e($row['category']) ?></td><td><?= e($row['currency']) ?></td><td><?= (int)$row['item_count'] ?></td><td><b><?= e($money($row['total'], $row['currency'])) ?></b></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head"><div><h2>Recent collections</h2><p class="muted">Latest payments in this period.</p></div><a href="invoices.php">Invoices</a></div>
            <?php if (!$recentPayments): ?>
                <div class="empty compact"><b>No payments in this period</b></div>
            <?php else: ?>
                <div class="table-wrap"><table><thead><tr><th>Date</th><th>Client / invoice</th><th>Amount</th></tr></thead><tbody>
                <?php foreach ($recentPayments as $payment): ?>
                    <tr><td><?= e(date('d M', strtotime($payment['paid_on']))) ?></td><td><b><?= e($payment['client_name']) ?></b><small class="muted"><?= e($payment['invoice_no']) ?></small></td><td><?= e($money($payment['amount'], $payment['currency'])) ?></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        </section>
    </div>
</main>
</div>
</body>
</html>
