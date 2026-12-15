<?php
// Bookmark storage in MySQL. Every function works on the active library (library_id()),
// which auth.php sets to the signed-in user, or the member the administrator manages.
function library_id() {
    return $GLOBALS['active_library'] ?? LIBRARY_ID; // $active_library is only set by migrate_json.php
}

function load_index() {
    $names = account_query('SELECT name FROM categories WHERE user_id=? ORDER BY sort_order, id',
        [library_id()])->fetchAll(PDO::FETCH_COLUMN);
    return ['order' => $names];
}

// Make the category list match $index['order'] (create, reorder, remove).
function save_index($index) {
    global $db;
    $order = array_values(array_unique(array_map('strval', $index['order'] ?? [])));
    try {
        $db->beginTransaction();
        foreach ($order as $position => $name) {
            if ($name === '' || mb_strlen($name) > 255) throw new RuntimeException('Invalid category name.');
            account_query('INSERT INTO categories(user_id,name,sort_order) VALUES(?,?,?)
                ON DUPLICATE KEY UPDATE sort_order=?', [library_id(), $name, $position, $position]);
        }
        $existing = account_query('SELECT name FROM categories WHERE user_id=?', [library_id()])
            ->fetchAll(PDO::FETCH_COLUMN);
        foreach (array_diff($existing, $order) as $gone) {
            account_query('DELETE FROM categories WHERE user_id=? AND name=?', [library_id(), $gone]);
        }
        $db->commit();
        return true;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('save_index failed: ' . $e->getMessage());
        return false;
    }
}

function load_category($cat) {
    return account_query('SELECT b.url, b.title, b.comment FROM bookmarks b
        JOIN categories c ON c.id=b.category_id
        WHERE c.user_id=? AND c.name=? ORDER BY b.sort_order, b.id', [library_id(), $cat])->fetchAll();
}

// Replace the contents of a category. Duplicate URLs are dropped (first one wins).
function save_category($cat, $bookmarks) {
    global $db;
    $seen = [];
    $clean = [];
    foreach ($bookmarks as $entry) {
        if (!empty($entry['url'])) {
            if (isset($seen[$entry['url']])) continue;
            $seen[$entry['url']] = true;
        }
        $clean[] = $entry;
    }
    try {
        if ($cat === '' || mb_strlen($cat) > 255) throw new RuntimeException('Invalid category name.');
        $db->beginTransaction();
        $id = account_query('SELECT id FROM categories WHERE user_id=? AND name=? FOR UPDATE',
            [library_id(), $cat])->fetchColumn();
        if (!$id) {
            $next = (int)account_query('SELECT COALESCE(MAX(sort_order)+1,0) FROM categories WHERE user_id=?',
                [library_id()])->fetchColumn();
            account_query('INSERT INTO categories(user_id,name,sort_order) VALUES(?,?,?)', [library_id(), $cat, $next]);
            $id = $db->lastInsertId();
        }
        account_query('DELETE FROM bookmarks WHERE category_id=?', [$id]);
        $insert = $db->prepare('INSERT INTO bookmarks(category_id,sort_order,url,title,comment) VALUES(?,?,?,?,?)');
        foreach ($clean as $position => $entry) {
            $insert->execute([$id, $position, (string)($entry['url'] ?? ''),
                (string)($entry['title'] ?? ''), (string)($entry['comment'] ?? '')]);
        }
        $db->commit();
        return true;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('save_category failed: ' . $e->getMessage());
        return false;
    }
}

function delete_category($cat) {
    account_query('DELETE FROM categories WHERE user_id=? AND name=?', [library_id(), $cat]); // bookmarks cascade
}
