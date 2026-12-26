<?php
define('PUBLIC_PAGE', true);
require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';

$help = simplexml_load_file(__DIR__ . '/help.xml'); // the questions live in help.xml
page_start('Help', 'help.php');
?>
<h1>Help</h1>
<label for="filter">Filter questions</label>
<input type="search" id="filter">
<?php foreach ($help->topic as $topic): ?>
    <details class="panel">
        <summary><?= h($topic->question) ?></summary>
        <p><?= h($topic->answer) ?></p>
    </details>
<?php endforeach; ?>
<script>
document.getElementById('filter').addEventListener('input', function () {
    const term = this.value.trim().toLowerCase();
    document.querySelectorAll('details').forEach(item => {
        item.hidden = !item.textContent.toLowerCase().includes(term);
    });
});
</script>
<?php page_end();
