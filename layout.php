<?php
// Common start and end of the simple pages.
function page_start($title, $file) {
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h($title) . ' · Pro Bookmark Manager</title>';
    require __DIR__ . '/theme.php';
    echo '</head><body>';
    site_header($file);
    echo '<main class="wrap page">';
}

function page_end() {
    echo '</main></body></html>';
}
