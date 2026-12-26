<?php
// Only serve the app through files in public/ (either as the document root, or as a
// subfolder such as http://localhost/bookmark/public/ under XAMPP).
$publicDir = realpath(__DIR__ . '/public');
$entryFile = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
if (PHP_SAPI !== 'cli' && realpath($_SERVER['DOCUMENT_ROOT'] ?? '') !== $publicDir &&
    !($entryFile && strpos($entryFile, $publicDir . DIRECTORY_SEPARATOR) === 0)) {
    http_response_code(503);
    exit('Open the app through the public folder, e.g. http://localhost/bookmark/public/');
}
session_name('BookmarkManagerSession');
ini_set('session.use_strict_mode', '1');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
function csrf_field() {
    echo '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
    http_response_code(403);
    exit('Session expired. Reload and try again.');
}
if ($post && isset($_POST['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: bookmarks.php', true, 303);
    exit;
}
require __DIR__ . '/accounts.php';

function redirect_to($page = 'bookmarks.php') {
    header('Location: ' . $page, true, 303);
    exit;
}

function begin_login($user) {
    $firstCode = $user['recovery'] === null ? recovery_code() : null;
    $changed = account_query('UPDATE users SET last_login=?, last_seen=?, logins=logins+1,
        recovery=COALESCE(recovery, ?) WHERE id=? AND enabled=1 AND version=?',
        [time(), time(), $firstCode ? hash('sha256', $firstCode) : null, $user['id'], $user['version']]);
    if (!$changed->rowCount()) exit('Account changed. Please sign in again.');
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int)$user['id'], 'version' => (int)$user['version']];
    if ($firstCode) $_SESSION['code'] = $firstCode;
    redirect_to();
}

$user = isset($_SESSION['uid']) ? account_by_id($_SESSION['uid']) : false;
if ($user && $user['enabled'] && (int)$user['version'] === $_SESSION['version']) {
    $admin = (int)$user['id'] === 1;
    if (time() - $user['last_seen'] >= 60) {
        account_query('UPDATE users SET last_seen=? WHERE id=?', [time(), $user['id']]);
    }
    $libraryUser = $admin && isset($_SESSION['manage']) ? account_by_id($_SESSION['manage']) : $user;
    if (!$libraryUser) exit('Library unavailable.');
    define('LIBRARY_ID', (int)$libraryUser['id']);
    return;
}
unset($_SESSION['uid'], $_SESSION['version'], $_SESSION['manage'], $_SESSION['code']);
if (defined('PUBLIC_PAGE')) { // Home and Help are readable without signing in
    $user = false;
    $admin = false;
    return;
}
if (defined('CATEGORY_API')) {
    http_response_code(401);
    exit('[]');
}

$setup = !account_by_id(1);
$mode = $setup ? 'setup' : ($_GET['account'] ?? 'login');
$labels = ['setup' => 'Create owner account', 'login' => 'Sign in',
    'register' => 'Create account', 'reset' => 'Reset password'];
if (!isset($labels[$mode])) $mode = 'login';
$label = $labels[$mode];
$error = '';
$name = '';
if ($post && isset($_POST['username'], $_POST['password'])) {
    $name = trim((string)$_POST['username']);
    $password = (string)$_POST['password'];
    $record = account_query('SELECT * FROM users WHERE name=?', [$name])->fetch();
    if ($mode === 'login') {
        if ($record && $record['enabled'] && strlen($password) <= 72 && password_verify($password, $record['password'])) {
            begin_login($record);
        }
        usleep(400000);
        $error = 'Incorrect username or password, or account disabled.';
    } elseif ($name === '' || strlen($password) > 72 || preg_match_all('/./us', $password) < 12 ||
              strpos($password, chr(0)) !== false) {
        $error = 'Enter a username and a password of at least 12 characters (72 bytes maximum).';
    } elseif ($mode === 'reset') {
        $digest = hash('sha256', trim((string)($_POST['recovery'] ?? '')));
        $valid = $record && $record['enabled'] && (hash_equals((string)$record['recovery'], $digest) ||
            ($record['expires'] > time() && hash_equals((string)$record['temporary'], $digest)));
        if ($valid && account_query('UPDATE users SET password=?, version=version+1, recovery=NULL,
            temporary=NULL, expires=NULL WHERE id=? AND enabled=1 AND version=?
            AND (recovery=? OR (temporary=? AND expires>?))',
            [password_hash($password, PASSWORD_DEFAULT), $record['id'], $record['version'],
             $digest, $digest, time()])->rowCount()) {
            begin_login(account_by_id($record['id']));
        }
        usleep(400000);
        $error = 'Invalid or expired recovery code or username.';
    } elseif ($setup && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
        $error = 'Create the administrator account on localhost.';
    } elseif (strlen($name) > 64 || preg_match('/[[:cntrl:]]/', $name) || !preg_match('//u', $name)) {
        $error = 'Choose a username up to 64 bytes long without control characters.';
    } elseif ($record) {
        $error = 'That username is unavailable.';
    } else {
        $created = account_query('INSERT IGNORE INTO users(id,name,password,library,created) VALUES(?,?,?,?,?)',
            [$setup ? 1 : null, $name, password_hash($password, PASSWORD_DEFAULT),
             $setup ? 'owner' : bin2hex(random_bytes(16)), time()]);
        if ($created->rowCount()) begin_login(account_by_id($setup ? 1 : (int)$db->lastInsertId()));
        $error = 'That username is unavailable. Reload and try again.';
    }
}
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $label ?> · Pro Bookmark Manager</title>
<?php require __DIR__ . '/theme.php'; ?>
</head>
<body class="auth">
<?php $user = false; site_header('bookmarks.php'); ?>
<main class="auth-panel">
    <div class="art" aria-hidden="true">
        <div class="stack"><span></span><span></span><span><?= icon('mark') ?></span></div>
        <b>✦</b><b>✦</b><b>✦</b>
    </div>
    <section>
        <h1><?= $mode === 'login' ? 'Welcome back' : $label ?></h1>
        <p><?= [
            'setup' => 'The first account administers this installation.',
            'login' => 'Sign in to your bookmark library.',
            'register' => 'Create your own library. The administrator can view and manage its contents and usage.',
            'reset' => 'Enter your saved recovery code or ask the administrator for a temporary code.',
        ][$mode] ?></p>
        <?php if ($error): ?><p role="alert"><?= $error ?></p><?php endif; ?>
        <form method="post" action="bookmarks.php?account=<?= $mode ?>">
            <?php csrf_field(); ?>
            <label>Username
                <input name="username" autocomplete="username" placeholder="Enter your username"
                       value="<?= htmlspecialchars($name ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
            </label>
            <?php if ($mode === 'reset'): ?>
            <label>Recovery code<input name="recovery" autocomplete="one-time-code" required></label>
            <?php endif; ?>
            <label for="password"><?= $mode === 'reset' ? 'New password' : 'Password' ?></label>
            <div class="password">
                <input id="password" type="password" name="password" placeholder="Enter your password"
                       autocomplete="<?= $mode !== 'login' ? 'new' : 'current' ?>-password" <?= $mode !== 'login' ? 'minlength="12" maxlength="72"' : '' ?> required>
                <button type="button" id="reveal">Show</button>
            </div>
            <?php if ($mode !== 'login'): ?><small>Use at least 12 characters (72 bytes maximum).</small><?php endif; ?>
            <button type="submit" class="primary"><?= $label ?> <?= icon('arrow') ?></button>
        </form>
        <?php if (!$setup): ?>
        <div class="account-links">
            <?php if ($mode !== 'login'): ?><a href="bookmarks.php">Sign in</a><?php endif; ?>
            <?php if ($mode !== 'register'): ?><a href="bookmarks.php?account=register">Create account</a><?php endif; ?>
            <?php if ($mode !== 'reset'): ?><a href="bookmarks.php?account=reset">Forgot password?</a><?php endif; ?>
        </div>
        <?php endif; ?>
    </section>
</main>
<script>
document.getElementById('reveal').onclick = function () {
    const field = document.getElementById('password');
    field.type = field.type === 'password' ? 'text' : 'password';
    this.textContent = field.type === 'password' ? 'Show' : 'Hide';
};
</script>
</body></html>
<?php exit;
