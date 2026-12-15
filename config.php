<?php
// Database settings. The defaults below match a fresh XAMPP install.
// To change them on your machine, copy config.local.example.php to config.local.php
// and edit that file. config.local.php is ignored by Git, so it is never committed.
if (is_file(__DIR__ . '/config.local.php')) require __DIR__ . '/config.local.php';

defined('DB_HOST') || define('DB_HOST', '127.0.0.1');
defined('DB_PORT') || define('DB_PORT', 3306);
defined('DB_NAME') || define('DB_NAME', 'bookmark_manager');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');
