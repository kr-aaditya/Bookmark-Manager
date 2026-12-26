<?php
require __DIR__ . '/auth.php';
require __DIR__ . '/storage.php';
require __DIR__ . '/layout.php';

$categories = account_query('SELECT c.name, COUNT(b.id) AS total FROM categories c
    LEFT JOIN bookmarks b ON b.category_id=c.id WHERE c.user_id=?
    GROUP BY c.id, c.name, c.sort_order ORDER BY total DESC, c.sort_order', [library_id()])->fetchAll();
$rows = account_query('SELECT b.url FROM bookmarks b JOIN categories c ON c.id=b.category_id
    WHERE c.user_id=?', [library_id()])->fetchAll(PDO::FETCH_COLUMN);

$sites = [];
$links = 0;
foreach ($rows as $url) {
    if ($url === '') continue;
    $links++;
    $host = parse_url(preg_match('#^https?://#i', $url) ? $url : 'https://' . $url, PHP_URL_HOST);
    if ($host) {
        $host = preg_replace('/^www\./', '', strtolower($host));
        $sites[$host] = ($sites[$host] ?? 0) + 1;
    }
}
arsort($sites);
$siteCount = count($sites);
$sites = array_slice($sites, 0, 5, true);

function bars($data) {
    if (!$data) { echo '<p>Nothing saved yet.</p>'; return; }
    $peak = max(1, max($data));
    foreach ($data as $label => $count) {
        echo '<div class="bar-row"><span>' . h($label) . '</span><span class="track"><i style="width:'
            . round(100 * $count / $peak) . '%"></i></span><strong>' . (int)$count . '</strong></div>';
    }
}
page_start('Statistics', 'stats.php');
?>
<h1>Statistics</h1>
<div class="metrics">
    <div><small>Categories</small><strong><?= count($categories) ?></strong></div>
    <div><small>Links</small><strong><?= $links ?></strong></div>
    <div><small>Notes</small><strong><?= count($rows) - $links ?></strong></div>
    <div><small>Different sites</small><strong><?= $siteCount ?></strong></div>
</div>
<section class="panel"><h2>Items per category</h2><?php bars(array_column($categories, 'total', 'name')); ?></section>
<section class="panel"><h2>Most saved sites</h2><?php bars($sites); ?></section>
<?php page_end();
