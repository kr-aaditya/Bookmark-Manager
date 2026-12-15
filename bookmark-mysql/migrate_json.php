<?php
// One-time migration from the old file-based version to MySQL.
// Run from the project folder:  php migrate_json.php
// Imports: private/accounts.sqlite (users), bookmarks/ (administrator library) and
// private/<library>/ folders (member libraries). Safe to run again; libraries that
// already have categories in MySQL are skipped.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/accounts.php';

function decode_name($encoded) {
    $pad = strlen($encoded) % 4;
    if ($pad) $encoded .= str_repeat('=', 4 - $pad);
    return base64_decode(strtr($encoded, '-_', '+/'));
}

// 1. Copy users from the old SQLite database, keeping their IDs.
$sqlite = __DIR__ . '/private/accounts.sqlite';
if (is_file($sqlite)) {
    if (!extension_loaded('pdo_sqlite')) exit("Enable the pdo_sqlite extension in php.ini to import the old users.\n");
    $old = new PDO('sqlite:' . $sqlite, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $copied = 0;
    foreach ($old->query('SELECT * FROM users ORDER BY id') as $u) {
        $done = account_query('INSERT IGNORE INTO users(id,name,password,library,recovery,temporary,expires,enabled,version,created,last_login,last_seen,logins)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)', [$u['id'], $u['name'], $u['password'], $u['library'], $u['recovery'],
            $u['temporary'], $u['expires'], $u['enabled'], $u['version'], $u['created'], $u['last_login'], $u['last_seen'], $u['logins']]);
        $copied += $done->rowCount();
    }
    echo "Users copied: $copied\n";
} else {
    echo "No private/accounts.sqlite found; skipping user copy.\n";
}

require __DIR__ . '/storage.php';
$active_library = 1;

// 2. Copy each library's JSON files into the categories/bookmarks tables.
foreach (account_query('SELECT id, name, library FROM users ORDER BY id')->fetchAll() as $user) {
    $dir = (int)$user['id'] === 1 ? __DIR__ . '/bookmarks' : __DIR__ . '/private/' . $user['library'];
    if (!is_file($dir . '/_index.json')) continue;
    if (account_query('SELECT COUNT(*) FROM categories WHERE user_id=?', [$user['id']])->fetchColumn() > 0) {
        echo "{$user['name']}: already has data in MySQL, skipped.\n";
        continue;
    }
    $active_library = (int)$user['id'];
    $index = json_decode(file_get_contents($dir . '/_index.json'), true);
    $order = array_values(array_filter($index['order'] ?? [], 'is_string'));
    $count = 0;
    foreach ($order as $name) {
        $file = $dir . '/' . rtrim(strtr(base64_encode($name), '+/', '-_'), '=') . '.json';
        $items = is_file($file) ? json_decode(file_get_contents($file), true) : [];
        $items = is_array($items) ? $items : [];
        save_category($name, $items);
        $count += count($items);
    }
    save_index(['order' => $order]);
    echo "{$user['name']}: " . count($order) . " categories, $count items imported.\n";
}
echo "Done.\n";
