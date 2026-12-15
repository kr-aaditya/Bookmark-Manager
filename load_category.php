<?php
define('CATEGORY_API', true); require __DIR__ . '/auth.php'; require __DIR__ . '/storage.php';

if (!isset($_GET['category'])) {
    http_response_code(400);
    exit('[]');
}

echo json_encode(load_category((string)$_GET['category']));
