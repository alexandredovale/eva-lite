<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('CHATBOX_IA', true);
require __DIR__ . '/bootstrap.php';
try {
    // No API keys are needed and chat_config() is not called.
    $removed = chat_memory_sweep();
    echo "Expired conversations removed: $removed.\n";
} catch (Throwable) {
    fwrite(STDERR, "Could not clean expired conversations. Check SQLite and runtime write permissions.\n");
    exit(1);
}
