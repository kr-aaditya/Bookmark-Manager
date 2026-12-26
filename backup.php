<?php
require __DIR__ . '/auth.php';
require __DIR__ . '/xml.php';
require __DIR__ . '/storage.php';
require __DIR__ . '/layout.php';

$notice = $_SESSION['notice'] ?? '';
unset($_SESSION['notice']);
$xml = export_xml(load_index()['order']);
page_start('XML backup', 'backup.php');
?>
<h1>XML backup</h1>
<?php if ($notice): ?><p class="notice" role="status"><?= h($notice) ?></p><?php endif; ?>
<section class="panel">
    <h2>Export</h2>
    <p>Download all categories, links, titles and notes.</p>
    <p><a class="button primary" href="bookmarks.php?export=xml"><?= icon('download') ?> Download XML</a></p>
</section>
<section class="panel">
    <h2>Import</h2>
    <p>Choose a file exported by this app, or an XBEL bookmark file (10 MB maximum). Duplicates are skipped.</p>
    <form method="post" action="bookmarks.php" enctype="multipart/form-data">
        <?php csrf_field(); ?>
        <label for="backup">XML file</label>
        <input type="file" id="backup" name="backup" accept=".xml,.xbel,text/xml" required>
        <p><button class="primary" name="import"><?= icon('upload') ?> Import XML</button></p>
    </form>
</section>
<section class="panel">
    <h2>Preview</h2>
    <p><button type="button" id="copy">Copy XML</button></p>
    <pre id="xml"><?= h($xml) ?></pre>
</section>
<script>
document.getElementById('copy').onclick = async function () {
    try {
        await navigator.clipboard.writeText(document.getElementById('xml').textContent);
        this.textContent = 'Copied';
    } catch {
        this.textContent = 'Select the text below and copy it';
    }
};
</script>
<?php page_end();
