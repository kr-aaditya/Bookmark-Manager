<?php
define('PUBLIC_PAGE', true);
require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
page_start('Home', 'index.php');
$features = [
    ['bookmarks.php', 'folder', 'Organise', 'Save links and notes in your own categories.'],
    ['search.php', 'search', 'Find', 'Search titles, addresses and comments.'],
    ['stats.php', 'mark', 'Review', 'See counts per category and your most saved sites.'],
    ['backup.php', 'download', 'Back up', 'Export and import your library as XML.'],
];
?>
<section class="hero">
    <h1>Keep every useful link in one place</h1>
    <p>A small bookmark manager built with HTML, CSS, JavaScript, XML, PHP and SQL.</p>
    <p>
        <?php if ($user): ?>
            <a class="button primary" href="bookmarks.php">Open my library</a>
        <?php else: ?>
            <a class="button primary" href="bookmarks.php">Sign in</a>
            <a class="button" href="bookmarks.php?account=register">Create account</a>
        <?php endif; ?>
    </p>
</section>
<div class="grid">
    <?php foreach ($features as [$file, $symbol, $title, $text]): ?>
        <a class="panel" href="<?= $file ?>">
            <span class="tile"><?= icon($symbol) ?></span>
            <h2><?= $title ?></h2>
            <p><?= $text ?></p>
        </a>
    <?php endforeach; ?>
</div>
<?php page_end();
