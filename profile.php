<?php
require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';

$error = '';
if ($post && isset($_POST['current'], $_POST['password'], $_POST['confirm'])) {
    $password = (string)$_POST['password'];
    if (!password_verify((string)$_POST['current'], $user['password'])) {
        usleep(400000);
        $error = 'The current password is incorrect.';
    } elseif (strlen($password) > 72 || preg_match_all('/./us', $password) < 12 || strpos($password, chr(0)) !== false) {
        $error = 'Use at least 12 characters (72 bytes maximum).';
    } elseif ($password !== (string)$_POST['confirm']) {
        $error = 'The new passwords do not match.';
    } else {
        // A new version number signs out every other session.
        account_query('UPDATE users SET password=?, version=version+1, temporary=NULL, expires=NULL WHERE id=?',
            [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        session_regenerate_id(true);
        $_SESSION['version'] = (int)$user['version'] + 1;
        $_SESSION['profile_notice'] = 'Password changed.';
        redirect_to('profile.php');
    }
}
$notice = $_SESSION['profile_notice'] ?? '';
unset($_SESSION['profile_notice']);
page_start('Profile', 'profile.php');
?>
<h1>Profile</h1>
<?php if ($notice): ?><p class="notice" role="status"><?= h($notice) ?></p><?php endif; ?>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<section class="panel">
    <h2><?= h($user['name']) ?></h2>
    <p><?= $admin ? 'Administrator' : 'Member' ?> · Joined <?= date('j M Y', $user['created']) ?> · <?= (int)$user['logins'] ?> sign-ins</p>
</section>
<form method="post" class="panel" id="passwordForm">
    <h2>Change password</h2>
    <?php csrf_field(); ?>
    <label>Current password<input type="password" name="current" autocomplete="current-password" required></label>
    <label>New password<input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
    <label>Repeat new password<input type="password" name="confirm" autocomplete="new-password" required></label>
    <p><button class="primary">Change password</button></p>
</form>
<script>
const form = document.getElementById('passwordForm');
form.addEventListener('input', () => {
    form.elements.confirm.setCustomValidity(
        form.elements.confirm.value === form.elements.password.value ? '' : 'The passwords do not match.');
});
</script>
<?php page_end();
