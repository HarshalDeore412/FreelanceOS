<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$workspaceId = current_workspace_id();

// Current calendar reporting period.
$period=(string)($_GET['period']??'monthly');
if(!in_array($period,['monthly','quarterly','yearly'],true))$period='monthly';
$today=new DateTimeImmutable('today');
if($period==='quarterly'){
 $qm=(int)(floor(((int)$today->format('n')-1)/3)*3+1);
 $periodStart=$today->setDate((int)$today->format('Y'),$qm,1);
 $periodEnd=$periodStart->modify('+3 months')->modify('-1 day');
 $periodLabel='Q'.(int)ceil((int)$today->format('n')/3).' '.$today->format('Y');
}elseif($period==='yearly'){
 $periodStart=$today->setDate((int)$today->format('Y'),1,1);$periodEnd=$today->setDate((int)$today->format('Y'),12,31);$periodLabel=$today->format('Y');
}else{$periodStart=$today->modify('first day of this month');$periodEnd=$today->modify('last day of this month');$periodLabel=$today->format('F Y');}
$periodFrom=$periodStart->format('Y-m-d');$periodTo=$periodEnd->format('Y-m-d');

$statsStmt = $pdo->prepare("SELECT
    (SELECT COUNT(*) FROM leads WHERE workspace_id = ? AND status NOT IN ('won','lost')) AS leads,
    (SELECT COUNT(*) FROM clients WHERE workspace_id = ?) AS clients,
    (SELECT COUNT(*) FROM projects WHERE workspace_id = ? AND status IN ('planned','in_progress','on_hold')) AS projects,
    (SELECT COUNT(*) FROM tasks WHERE workspace_id = ? AND status <> 'done') AS tasks");
$statsStmt->execute(array_fill(0, 4, $workspaceId));
$stats = $statsStmt->fetch();

// Period-based finance summaries. Different currencies are never combined.
$invoiceStmt=$pdo->prepare("SELECT currency,SUM(grand_total) AS invoiced FROM invoices WHERE workspace_id=? AND issue_date BETWEEN ? AND ? AND status NOT IN ('draft','cancelled') GROUP BY currency");
$invoiceStmt->execute([$workspaceId,$periodFrom,$periodTo]);$invoiceRows=$invoiceStmt->fetchAll();
$paymentStmt=$pdo->prepare("SELECT i.currency,SUM(p.amount) AS received FROM payments p INNER JOIN invoices i ON i.id=p.invoice_id AND i.workspace_id=p.workspace_id WHERE p.workspace_id=? AND p.paid_on BETWEEN ? AND ? AND i.status<>'cancelled' GROUP BY i.currency");
$paymentStmt->execute([$workspaceId,$periodFrom,$periodTo]);$paymentRows=$paymentStmt->fetchAll();
$expenseStmt=$pdo->prepare("SELECT currency,SUM(CASE WHEN status='paid' THEN amount ELSE 0 END) AS paid_expenses,SUM(CASE WHEN status='unpaid' THEN amount ELSE 0 END) AS unpaid_expenses FROM expenses WHERE workspace_id=? AND spent_on BETWEEN ? AND ? AND status<>'cancelled' GROUP BY currency");
$expenseStmt->execute([$workspaceId,$periodFrom,$periodTo]);$expenseRows=$expenseStmt->fetchAll();
$balanceStmt=$pdo->prepare("SELECT i.currency,SUM(GREATEST(i.grand_total-COALESCE(p.paid,0),0)) AS outstanding FROM invoices i LEFT JOIN (SELECT workspace_id,invoice_id,SUM(amount) AS paid FROM payments WHERE paid_on<=? GROUP BY workspace_id,invoice_id) p ON p.workspace_id=i.workspace_id AND p.invoice_id=i.id WHERE i.workspace_id=? AND i.issue_date<=? AND i.status NOT IN ('draft','cancelled') GROUP BY i.currency");
$balanceStmt->execute([$periodTo,$workspaceId,$periodTo]);$balanceRows=$balanceStmt->fetchAll();
$financeMap=[];
foreach([$invoiceRows,$paymentRows,$expenseRows,$balanceRows] as $rows){foreach($rows as $row){$cur=$row['currency'];if(!isset($financeMap[$cur]))$financeMap[$cur]=['currency'=>$cur,'invoiced'=>0.0,'received'=>0.0,'paid_expenses'=>0.0,'unpaid_expenses'=>0.0,'outstanding'=>0.0];foreach(['invoiced','received','paid_expenses','unpaid_expenses','outstanding'] as $f)if(isset($row[$f]))$financeMap[$cur][$f]=(float)$row[$f];}}
ksort($financeMap);$financeRows=array_values($financeMap);
$currencyStmt=$pdo->prepare('SELECT default_currency FROM business_profiles WHERE workspace_id=? LIMIT 1');$currencyStmt->execute([$workspaceId]);$defaultCurrency=(string)($currencyStmt->fetchColumn()?:'INR');
$pipelineStmt=$pdo->prepare("SELECT COUNT(*) AS lead_count,COALESCE(SUM(estimated_value),0) AS projected_value FROM leads WHERE workspace_id=? AND status NOT IN ('won','lost')");$pipelineStmt->execute([$workspaceId]);$pipeline=$pipelineStmt->fetch();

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

    <section class="panel dashboard-period-panel">
        <div class="panel-head"><div><h2>Business performance</h2><p class="muted">Choose a monthly, quarterly or yearly view.</p></div></div>
        <form method="get" class="dashboard-period-form"><label class="field"><span>Reporting period</span><select name="period" onchange="this.form.submit()"><option value="monthly" <?=$period==='monthly'?'selected':''?>>Monthly</option><option value="quarterly" <?=$period==='quarterly'?'selected':''?>>Quarterly</option><option value="yearly" <?=$period==='yearly'?'selected':''?>>Yearly</option></select></label><span class="muted"><?=e($periodLabel)?> · <?=e($periodFrom)?> to <?=e($periodTo)?></span></form>
    </section>
    <section class="stats-grid business-finance-stats" id="billing">
        <article class="stat-card"><span>Invoiced</span><?php if(!$financeRows):?><strong>—</strong><?php else:foreach($financeRows as $fr):?><strong><?=e($formatDashboardMoney($fr['invoiced'],$fr['currency']))?></strong><?php endforeach;endif;?><small>Issued in selected period</small></article>
        <article class="stat-card"><span>Received</span><?php if(!$financeRows):?><strong>—</strong><?php else:foreach($financeRows as $fr):?><strong><?=e($formatDashboardMoney($fr['received'],$fr['currency']))?></strong><?php endforeach;endif;?><small>Payments collected</small></article>
        <article class="stat-card"><span>Paid expenses</span><?php if(!$financeRows):?><strong>—</strong><?php else:foreach($financeRows as $fr):?><strong><?=e($formatDashboardMoney($fr['paid_expenses'],$fr['currency']))?></strong><?php endforeach;endif;?><small>Business costs paid</small></article>
        <article class="stat-card"><span>Net cash movement</span><?php if(!$financeRows):?><strong>—</strong><?php else:foreach($financeRows as $fr):?><strong><?=e($formatDashboardMoney($fr['received']-$fr['paid_expenses'],$fr['currency']))?></strong><?php endforeach;endif;?><small>Received minus paid expenses</small></article>
        <article class="stat-card"><span>Outstanding invoices</span><?php if(!$financeRows):?><strong>—</strong><?php else:foreach($financeRows as $fr):?><strong><?=e($formatDashboardMoney($fr['outstanding'],$fr['currency']))?></strong><?php endforeach;endif;?><small>Balance at period end</small></article>
        <article class="stat-card"><span>Unpaid expenses</span><?php if(!$financeRows):?><strong>—</strong><?php else:foreach($financeRows as $fr):?><strong><?=e($formatDashboardMoney($fr['unpaid_expenses'],$fr['currency']))?></strong><?php endforeach;endif;?><small>Expenses still due</small></article>
    </section>
    <section class="panel projected-business-panel"><div class="panel-head"><div><h2>Projected business</h2><p class="muted">Estimated value of all active lead opportunities.</p></div><a href="manage.php?module=leads">Review leads</a></div><div class="projected-business-value"><strong><?=e($formatDashboardMoney($pipeline['projected_value']??0,$defaultCurrency))?></strong><span class="muted"><?= (int)($pipeline['lead_count']??0) ?> active leads · <?=e($defaultCurrency)?></span></div><p class="muted small">Unweighted estimate, not confirmed revenue. Won and lost leads are excluded. Lead estimates use the workspace default currency.</p></section>

    <section class="panel" id="recent-expenses">
        <div class="panel-head"><div><h2>Expenses in <?=e($periodLabel)?></h2><p class="muted">Business costs recorded in the selected period.</p></div><a href="expenses.php">View all expenses</a></div>
        <?php $periodExpensesStmt=$pdo->prepare("SELECT title,amount,currency,spent_on,category,status FROM expenses WHERE workspace_id=? AND spent_on BETWEEN ? AND ? AND status<>'cancelled' ORDER BY spent_on DESC,id DESC LIMIT 8");$periodExpensesStmt->execute([$workspaceId,$periodFrom,$periodTo]);$periodExpenses=$periodExpensesStmt->fetchAll();?>
        <?php if(!$periodExpenses):?><div class="empty compact"><b>No expenses in this period</b><p>Recorded expenses will appear here.</p></div><?php else:?><div class="table-wrap"><table><thead><tr><th>Expense</th><th>Date</th><th>Amount</th><th>Status</th></tr></thead><tbody><?php foreach($periodExpenses as $expense):?><tr><td><b><?=e($expense['title'])?></b><small><?=e($expense['category']?:'General')?></small></td><td><?=e($expense['spent_on'])?></td><td><?=e($formatDashboardMoney($expense['amount'],$expense['currency']))?></td><td><span class="pill"><?=e(ucfirst($expense['status']))?></span></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
    </section>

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

    
</main>
</div>
</body>
</html>
