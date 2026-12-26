<link rel="stylesheet" href="app.css">
<script>
function setTheme(mode) {
    document.documentElement.dataset.bsTheme = mode;
}
let mode = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
try { mode = localStorage.getItem('theme') || mode; } catch {}
setTheme(mode);
document.addEventListener('DOMContentLoaded', () => {
    const button = document.getElementById('theme');
    function updateLabel() {
        button.title = mode === 'dark' ? 'Light mode' : 'Dark mode';
        button.setAttribute('aria-label', button.title);
    }
    updateLabel();
    button.onclick = () => {
        mode = mode === 'dark' ? 'light' : 'dark';
        setTheme(mode);
        updateLabel();
        try { localStorage.setItem('theme', mode); } catch {}
    };
});
</script>
<?php
function icon($name) {
    static $paths = [
        'mark' => 'M6 20V5Q6 3 8 3H16Q18 3 18 5V20L12 16Z M10 8H14',
        'moon' => 'M21 14A9 9 0 0 1 10 3A9 9 0 1 0 21 14Z',
        'sun' => 'M17 12A5 5 0 1 1 7 12A5 5 0 1 1 17 12M12 2V4M12 20V22M2 12H4M20 12H22M5 5L6 6M18 18L19 19M5 19L6 18M18 6L19 5',
        'search' => 'M17 10A7 7 0 1 1 3 10A7 7 0 1 1 17 10M15 15L21 21',
        'folder' => 'M3 6Q3 4 5 4H10L13 7H19Q21 7 21 9V18Q21 20 19 20H5Q3 20 3 18Z M3 10H21',
        'down' => 'M6 9L12 15L18 9',
        'plus' => 'M5 12H19M12 5V19',
        'trash' => 'M3 6H21M9 6V3H15V6M6 6L7 21H17L18 6M10 10V17M14 10V17',
        'exit' => 'M10 4H4V20H10M9 12H21M16 7L21 12L16 17',
        'download' => 'M12 3V15M7 10L12 15L17 10M4 15V20H20V15',
        'upload' => 'M12 15V3M7 8L12 3L17 8M4 15V20H20V15',
        'arrow' => 'M4 12H20M14 6L20 12L14 18',
    ];
    return '<svg aria-hidden="true" class="icon ' . $name . '" viewBox="0 0 24 24"><path d="' . $paths[$name] . '"/></svg>';
}

function brand() {
    return '<a class="brand" href="index.php"><span class="logo">' . icon('mark') . '</span>Pro Bookmark Manager</a>';
}

// Shared header. $active is the current page's file name.
function site_header($active) {
    global $user, $admin;
    $links = ['index.php' => 'Home'];
    if (!empty($user)) {
        $links += ['bookmarks.php' => 'Library', 'search.php' => 'Search', 'stats.php' => 'Statistics',
            'backup.php' => 'XML backup', 'profile.php' => 'Profile'];
        if (!empty($admin)) $links['admin.php'] = 'Admin';
    }
    $links['help.php'] = 'Help';
    if (empty($user)) $links['bookmarks.php'] = 'Sign in';

    echo '<header><div class="wrap bar">' . brand() . '<div class="bar-tools">' . theme_button();
    if (!empty($user)) {
        echo '<form method="post">';
        csrf_field();
        echo '<button name="logout">' . icon('exit') . ' Sign out</button></form>';
    }
    echo '</div><nav class="site-nav" aria-label="Main">';
    foreach ($links as $file => $label) {
        echo '<a class="button" href="' . $file . '"' . ($file === $active ? ' aria-current="page"' : '') . '>' . $label . '</a>';
    }
    echo '</nav></div></header>';
}

function theme_button() {
    return '<button type="button" id="theme" aria-label="Switch theme">' . icon('moon') . icon('sun') . '</button>';
}
?>
