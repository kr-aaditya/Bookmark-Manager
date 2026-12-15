<?php
// Account state lives in MySQL. The administrator always has ID 1.
require_once __DIR__ . '/config.php';

function connect_database() {
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_FOUND_ROWS => true, // rowCount() counts matched rows, like SQLite did
    ];
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';
    try {
        return new PDO($dsn . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) !== 1049) { // 1049 = unknown database
            throw new RuntimeException('Cannot connect to MySQL. Start MySQL in XAMPP and check config.php. (' . $e->getMessage() . ')');
        }
    }
    // First run: create the database for the user.
    $server = new PDO($dsn, DB_USER, DB_PASS, $options);
    $server->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) .
        '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    return new PDO($dsn . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $options);
}

$db = connect_database();

// Create the tables from database.sql the first time.
try {
    $db->query('SELECT 1 FROM bookmarks LIMIT 1');
} catch (PDOException $e) {
    foreach (preg_split('/;\s*\n/', file_get_contents(__DIR__ . '/database.sql')) as $statement) {
        $statement = trim(preg_replace('/^--.*$/m', '', $statement));
        if ($statement !== '') $db->exec($statement);
    }
}

function account_query($sql, $params = []) {
    global $db;
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function account_by_id($id) {
    return account_query('SELECT * FROM users WHERE id=?', [$id])->fetch();
}

function recovery_code() {
    return implode('-', str_split(bin2hex(random_bytes(16)), 8));
}

function issue_temporary_code($id) {
    $code = recovery_code();
    account_query('UPDATE users SET temporary=?, expires=? WHERE id=?',
        [hash('sha256', $code), time() + 1800, $id]);
    return $code;
}

function h($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Import the original owner's hash once. Never let registration claim the owner row.
$legacy = __DIR__ . '/owner.json';
if (!account_by_id(1) && is_file($legacy)) {
    [$name, $hash] = json_decode(file_get_contents($legacy), true, 512, JSON_THROW_ON_ERROR);
    if (!is_string($name) || $name === '' || !is_string($hash) || !password_get_info($hash)['algo']) {
        throw new RuntimeException('Invalid owner account file.');
    }
    account_query('INSERT IGNORE INTO users(id,name,password,library,created) VALUES(1,?,?,?,?)',
        [$name, $hash, 'owner', filemtime($legacy)]);
}
