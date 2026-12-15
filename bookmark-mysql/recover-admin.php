<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/accounts.php';
if (!account_by_id(1)) exit("Create the administrator account first.\n");
echo "Administrator recovery code (valid for 30 minutes): ", issue_temporary_code(1), "\n";
