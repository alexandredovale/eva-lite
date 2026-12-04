<?php
declare(strict_types=1);
define('CHATBOX_IA', true);
require_once __DIR__ . '/private/bootstrap.php';
$brand = chat_brand();
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; connect-src 'self'; base-uri 'none'; object-src 'none'; frame-ancestors 'self'; form-action 'self'");
$version = max(filemtime(__DIR__ . '/assets/chatbox.js'), filemtime(__DIR__ . '/assets/chatbox.css'));
$title = htmlspecialchars($brand['assistant_name'] . ' | ' . $brand['organization_name'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= $title ?></title>
  <script src="assets/chatbox.js?v=<?= $version ?>" defer></script>
</head>
<body></body>
</html>
