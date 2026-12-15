<?php
require __DIR__ . '/auth.php';
if (!$admin) {
    http_response_code(403);
    exit('Administrator access required.');
}

if ($post) {
    $id = filter_var($_POST['target'] ?? '', FILTER_VALIDATE_INT);
    $target = $id ? account_by_id($id) : false;
    $action = $_POST['operation'] ?? '';
    if (!$target || ($id === 1 && $action !== 'manage')) {
        http_response_code(400);
        exit('Invalid account action.');
    }
    if ($action === 'manage') {
        // Rotate the form token so an older tab cannot write to the wrong library.
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $_SESSION['manage'] = $id;
        unset($_SESSION['notice']);
        redirect_to();
    } elseif ($action === 'disable' || $action === 'enable') {
        account_query('UPDATE users SET enabled=?, version=version+1, temporary=NULL,
            expires=NULL WHERE id=? AND id<>1', [$action === 'enable' ? 1 : 0, $id]);
        $_SESSION['admin_notice'] = $target['name'] . ($action === 'enable' ? ' enabled.' : ' disabled. Existing sessions revoked.');
    } elseif ($action === 'recover' && $target['enabled']) {
        $_SESSION['admin_notice'] = 'Temporary code for ' . $target['name'] . ' · ' . issue_temporary_code($id)
            . ' · Valid for 30 minutes. Share privately after verifying identity.';
    } else {
        http_response_code(400);
        exit('Invalid operation.');
    }
    redirect_to('admin.php');
}

require __DIR__ . '/monitoring.php';
$summary = member_summary(time());
if (isset($_GET['monitor'])) {
    header('Content-Type: application/json');
    echo json_encode($summary, JSON_THROW_ON_ERROR);
    exit;
}
date_default_timezone_set('Asia/Kolkata');

$rows = account_query('SELECT u.id, u.name, u.library, u.enabled, u.created, u.logins, u.last_login, u.last_seen,
    (SELECT COUNT(*) FROM categories c WHERE c.user_id=u.id) AS categories,
    (SELECT COUNT(*) FROM bookmarks b JOIN categories c ON c.id=b.category_id WHERE c.user_id=u.id) AS items,
    (SELECT COALESCE(SUM(LENGTH(b.url)+LENGTH(b.title)+LENGTH(b.comment)),0)
        FROM bookmarks b JOIN categories c ON c.id=b.category_id WHERE c.user_id=u.id) AS bytes
    FROM users u ORDER BY u.id')->fetchAll();
foreach ($rows as $i => $row) $rows[$i]['bytes'] = (int)$row['bytes'];
$stats = [
    'All accounts' => count($rows),
    'Saved items' => array_sum(array_column($rows, 'items')),
    'Sign-ins' => array_sum(array_column($rows, 'logins')),
    'Library storage' => number_format(array_sum(array_column($rows, 'bytes')) / 1024, 1) . ' KB',
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administration · Pro Bookmark Manager</title>
    <?php require __DIR__ . '/theme.php'; ?>
</head>
<body>
<header><div class="wrap bar">
    <?= brand() ?>
    <nav><a class="button" href="bookmarks.php">Back to library</a><?= theme_button() ?>
        <form method="post"><?php csrf_field(); ?><button name="logout">Sign out</button></form>
    </nav>
</div></header>
<main class="wrap admin-panel">
    <div class="intro"><div><h1>Administration</h1>
        <p>Signed in as <?= h($user['name']) ?> · Times in IST</p></div></div>
    <?php if (isset($_SESSION['admin_notice'])): ?>
        <p class="notice" role="status"><?= h($_SESSION['admin_notice']) ?></p>
        <?php unset($_SESSION['admin_notice']); ?>
    <?php endif; ?>
    <section aria-labelledby="monitor-title">
        <div class="section-heading">
            <h2 id="monitor-title">Member activity</h2>
            <small id="sync">Updated <?= $summary['updated'] ?> IST · Refreshes every 30 seconds</small>
        </div>
        <p>Excludes the administrator. Recent activity counts enabled members who made a request in the last five minutes.</p>
        <div class="metrics member-metrics">
            <?php foreach (['members' => 'Registered members', 'today' => 'Joined today',
                'recent' => 'Recently active', 'disabled' => 'Disabled members'] as $key => $label): ?>
                <div><small><?= $label ?></small><strong data-count="<?= $key ?>"><?= $summary[$key] ?></strong></div>
            <?php endforeach; ?>
        </div>
        <figure class="registrations">
            <figcaption>New members · Last 7 days</figcaption>
            <div class="chart">
                <?php $peak = max(1, max(array_column($summary['days'], 'count'))); ?>
                <?php foreach ($summary['days'] as $day): ?>
                    <div>
                        <strong><?= $day['count'] ?></strong>
                        <span style="height: <?= 76 * $day['count'] / $peak ?>px"></span>
                        <small><?= $day['label'] ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        </figure>
    </section>
    <div class="section-heading">
        <h2>Usage including administrator</h2>
        <a href="admin.php" id="reloadAccounts">Refresh account list and usage</a>
    </div>
    <div class="metrics">
        <?php foreach ($stats as $label => $value): ?>
            <div><small><?= $label ?></small><strong><?= $value ?></strong></div>
        <?php endforeach; ?>
    </div>
    <h2>Accounts and usage</h2>
    <p>Manage opens the full library in your administrator session. Disabling an account preserves its data.</p>
    <?php foreach ($rows as $row): $owner = (int)$row['id'] === 1; ?>
        <article class="account-row">
            <section>
                <h2><?= h($row['name']) ?> <small><?= $owner ? 'Administrator' : ($row['enabled'] ? 'Enabled' : 'Disabled') ?></small></h2>
                <p><?= $row['items'] ?> items · <?= $row['categories'] ?> categories · <?= number_format($row['bytes']/1024, 1) ?> KB</p>
                <small>Joined <?= date('Y-m-d', $row['created']) ?> · <?= $row['logins'] ?> sign-ins</small>
                <small>Last sign-in <?= $row['last_login'] ? date('Y-m-d H:i', $row['last_login']) : '—' ?>
                  · Last activity <?= $row['last_seen'] ? date('Y-m-d H:i', $row['last_seen']) : '—' ?></small>
            </section>
            <form method="post" class="actions">
                <?php csrf_field(); ?>
                <input type="hidden" name="target" value="<?= $row['id'] ?>">
                <button class="primary" name="operation" value="manage">Manage library</button>
                <?php if (!$owner && $row['enabled']): ?>
                    <button name="operation" value="recover">Issue reset code</button>
                    <button class="btn-outline-danger" name="operation" value="disable"
                        onclick="return confirm('Disable this user and revoke all sessions?')">Disable</button>
                <?php elseif (!$owner): ?>
                    <button name="operation" value="enable">Enable</button>
                <?php endif; ?>
            </form>
        </article>
    <?php endforeach; ?>
</main>
<script src="monitor.js"></script>
</body></html>
