<?php
require __DIR__ . '/auth.php';
require __DIR__ . '/storage.php';
require __DIR__ . '/layout.php';

$term = trim((string)($_GET['q'] ?? ''));
$category = (string)($_GET['category'] ?? '');
$results = [];
if ($term !== '' || $category !== '') {
    $sql = 'SELECT c.name AS category, b.url, b.title, b.comment FROM bookmarks b
        JOIN categories c ON c.id=b.category_id WHERE c.user_id=?';
    $params = [library_id()];
    if ($term !== '') {
        $like = '%' . addcslashes($term, '%_\\') . '%';
        $sql .= ' AND (b.url LIKE ? OR b.title LIKE ? OR b.comment LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    if ($category !== '') {
        $sql .= ' AND c.name=?';
        $params[] = $category;
    }
    $results = account_query($sql . ' ORDER BY c.sort_order, b.sort_order LIMIT 200', $params)->fetchAll();
}
page_start('Search', 'search.php');
?>
<h1>Search</h1>
<form method="get" class="panel">
    <label for="q">Words to find</label>
    <input type="search" id="q" name="q" value="<?= h($term) ?>" placeholder="Title, address or comment">
    <label for="category">Category</label>
    <select id="category" name="category">
        <option value="">All categories</option>
        <?php foreach (load_index()['order'] as $name): ?>
            <option<?= $name === $category ? ' selected' : '' ?>><?= h($name) ?></option>
        <?php endforeach; ?>
    </select>
    <p><button class="primary">Search</button></p>
</form>
<?php if ($term !== '' || $category !== ''): ?>
    <p role="status"><?= count($results) ?> <?= count($results) === 1 ? 'result' : 'results' ?><?= count($results) === 200 ? ' (first 200 shown)' : '' ?></p>
    <?php foreach ($results as $row): ?>
        <article class="panel">
            <small><?= h($row['category']) ?></small>
            <?php if ($row['url'] !== ''):
                $link = preg_match('#^https?://#i', $row['url']) ? $row['url'] : 'https://' . ltrim($row['url'], '/'); ?>
                <h2><?= h($row['title'] !== '' ? $row['title'] : $row['url']) ?></h2>
                <a href="<?= h($link) ?>" target="_blank" rel="noopener noreferrer"><?= h($row['url']) ?></a>
            <?php endif; ?>
            <?php if ($row['comment'] !== ''): ?><p><?= nl2br(h($row['comment'])) ?></p><?php endif; ?>
        </article>
    <?php endforeach; ?>
<?php endif; ?>
<?php page_end();
