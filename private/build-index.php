<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('CHATBOX_IA', true);
require __DIR__ . '/bootstrap.php';

try {
    $stats = [];
    $index = chat_rag_refresh_index(true, $stats);
    $modelLabel = $index['embedding_model'] !== ''
        ? "{$index['embedding_model']} ({$stats['dimensions']}d)"
        : 'lexical retrieval only (OPENAI_API_KEY is empty)';
    echo sprintf(
        "EVA Lite v4 index written: %d primary evidences (%d created, %d reused by content_hash); model: %s.\n",
        $stats['total'], $stats['created'], $stats['reused'], $modelLabel
    );
} catch (Throwable) {
    fwrite(STDERR, "Index build failed. Check the local configuration, provider availability, and write permissions.\n");
    exit(1);
}
