<?php
declare(strict_types=1);
// Included only by the isolated worker in run.php.
if (!defined('CHATBOX_IA') || PHP_SAPI !== 'cli') exit;

$chatA = bin2hex(random_bytes(16));
$ownerA = 'fixture-owner-a';
chat_memory_touch($chatA, $ownerA, time(), time() + 600);
$replyFixture = ['kind' => 'answer', 'parts' => [['type' => 'paragraph', 'text' => 'Your chosen project color is emerald.']]];
for ($i = 1; $i <= 14; $i++) {
    $questionFixture = $i === 1 ? 'Please remember that my project color is emerald.' : "Conversation example number $i";
    chat_memory_store($chatA, sprintf('%032x', $i), $questionFixture, $i === 1 ? $replyFixture : ['kind' => 'greeting', 'parts' => [['type' => 'paragraph', 'text' => "Example response $i"]]]);
}
$rows = chat_memory_rows($chatA);
check(count($rows) === 14 && $rows[0]['sequence_number'] === 1 && $rows[13]['sequence_number'] === 14, 'Session keeps more than eight complete interactions in order');
check(count(chat_memory_turns($chatA)) === 14, 'All session turns are available for history restoration');
check(count(chat_memory_turns($chatA, 3)) === 3 && chat_memory_turns($chatA, 3)[0]['question'] === 'Conversation example number 12', 'Prompt recency budget does not delete older turns');
check(count(array_filter($rows, static fn(array $row): bool => $row['embedding_status'] === 'pending')) === 14, 'Missing embedding key retains all original interactions as pending');
$firstReply = chat_memory_replay($chatA, sprintf('%032x', 1), 'Please remember that my project color is emerald.');
check($firstReply['reply'] === $replyFixture, 'Persistent request replay returns the exact saved reply');
check(failure(static fn() => chat_memory_replay($chatA, sprintf('%032x', 1), 'A different question'), 'input'), 'Reused request ID with different content is rejected');
chat_memory_store($chatA, sprintf('%032x', 1), 'Please remember that my project color is emerald.', $replyFixture);
check(count(chat_memory_rows($chatA)) === 14, 'Duplicate persistence does not allocate another interaction');
$memory = chat_memory_retrieve($chatA, 'What project color did I choose?');
check(isset($memory['WL-M000001']), 'Lexical memory recovers a choice older than eight turns');
check(isset($memory['WL-M000014']), 'Immediate predecessor anchors chronological references');
check(count(chat_memory_rows($chatA)) === 14, 'Statistical memory selection leaves full session history intact');
check(isset(chat_memory_retrieve($chatA, 'Please revisit WL-M000001')['WL-M000001']), 'Direct memory evidence reference is supported');
chat_memory_index_pending($chatA, static function (): array { throw new RuntimeException('Simulated provider failure'); });
check(count(chat_memory_rows($chatA)) === 14 && chat_memory_rows($chatA)[0]['embedding_status'] === 'pending', 'Embedding failure never discards a committed interaction');
$memoryEmbedder = static fn(array $texts): array => array_fill(0, count($texts), [1.0, 0.0]);
for ($i = 0; $i < 4; $i++) chat_memory_index_pending($chatA, $memoryEmbedder);
check(count(array_filter(chat_memory_rows($chatA), static fn(array $row): bool => $row['embedding_status'] === 'ready')) === 14, 'Pending embeddings can be indexed in bounded batches');
$semanticMemory = chat_memory_retrieve($chatA, 'Recall my color preference', static fn(array $texts): array => [[1.0, 0.0]]);
check(count($semanticMemory) === 14, 'Homogeneous memory population retains all fourteen statistically selected records');
check(count(chat_memory_select(array_fill(0, 17, 0.5))) === 17, 'Memory selection has no eight-record cap');
check(chat_memory_select([0.99, 0.25, 0.24, 0.23, 0.22, 0.21]) === [0], 'Memory selection does not pad a single valid result to four');
check(chat_memory_retrieve($chatA, 'project color', static fn(array $texts): array => [[1.0, 0.0, 0.0]]) !== [], 'Incompatible memory vector safely uses lexical and chronological retrieval');

$memoryCalls = 0;
$memoryTransport = static function (array $payload) use (&$memoryCalls): array {
    $memoryCalls++;
    if (str_contains($payload['messages'][0]['content'], 'INDEPENDENT_SEMANTIC_REVIEWER')) {
        check(str_contains($payload['messages'][0]['content'], 'only supports accurate recall'), 'Independent review distinguishes conversation records from official facts');
        return provider_result(['verdict' => 'accept', 'reason' => 'supported']);
    }
    $payloadStart = strpos($payload['messages'][1]['content'], '{');
    $input = json_decode(substr($payload['messages'][1]['content'], $payloadStart), true, 32, JSON_THROW_ON_ERROR);
    check($input['primary_evidences'] !== [] && $input['conversation_evidences'] !== [], 'Every generated memory answer also retrieves the official source');
    check(count(array_filter($input['primary_evidences'], static fn(array $ev): bool => $ev['source_type'] !== 'document')) === 0, 'Conversation evidence is not promoted into the official source corpus');
    return provider_result(['status' => 'answer', 'answer' => 'You chose emerald for your project. [WL-M000001]', 'used_evidence_ids' => ['WL-M000001'], 'clarification_ids' => []]);
};
$memoryContext = null;
$memoryAnswer = chat_answer('What project color did I choose?', chat_memory_turns($chatA, 3), $memoryTransport, null, $memoryContext, $chatA);
check($memoryAnswer['kind'] === 'answer' && $memoryCalls === 2, 'Session memory answers pass the same deterministic and semantic review pipeline');
check(!str_contains(json_encode($memoryAnswer), 'WL-M'), 'Memory citations are removed from the public reply');
check($memoryContext['active'] === null, 'Memory scopes do not become official document topic state');

$parallel = [];
for ($i = 0; $i < 2; $i++) {
    $parallelPipes = [];
    $process = proc_open([PHP_BINARY, __DIR__ . '/concurrent.php', $argv[2], $chatA, 'parallel-fixture-request'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $parallelPipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start concurrent fixture worker.');
    fclose($parallelPipes[0]);
    $parallel[] = [$process, $parallelPipes];
}
$parallelIds = [];
foreach ($parallel as [$process, $workerPipes]) {
    $parallelIds[] = stream_get_contents($workerPipes[1]); fclose($workerPipes[1]);
    $workerError = stream_get_contents($workerPipes[2]); fclose($workerPipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException('Concurrent fixture failed: ' . $workerError);
}
check($parallelIds[0] === $parallelIds[1] && count(chat_memory_rows($chatA)) === 15, 'Simultaneous SQLite writers persist a retried interaction exactly once');

chat_memory_query_put($chatA, 'fixture-query', 'fixture-model', [1, 0]);
check(chat_memory_query_get($chatA, 'fixture-query', 'fixture-model') === [1, 0], 'Query embeddings are cached inside the active conversation');
$chatB = bin2hex(random_bytes(16));
chat_memory_touch($chatB, 'fixture-owner-b', time(), time() + 600);
chat_memory_store($chatB, 'visitor-b-request', 'Private choice B', $replyFixture);
check(failure(static fn() => chat_memory_rows($chatA), 'session'), 'Another active conversation cannot read the first conversation');
check(chat_memory_query_get($chatB, 'fixture-query', 'fixture-model') === null, 'Visitors do not share persisted query vectors');
chat_memory_delete($chatA, 'wrong-owner');
check((int) chat_db()->query("SELECT COUNT(*) FROM conversation_chats WHERE chat_id='$chatA'")->fetchColumn() === 1, 'Wrong owner cannot delete a conversation');
chat_memory_delete($chatA, $ownerA);
check((int) chat_db()->query("SELECT COUNT(*) FROM conversation_interactions WHERE chat_id='$chatA'")->fetchColumn() === 0, 'Ending a session cascades deletion to its interaction text and vectors');
check((int) chat_db()->query("SELECT COUNT(*) FROM conversation_queries WHERE chat_id='$chatA'")->fetchColumn() === 0, 'Ending a session deletes its query vector cache');
check(count(chat_memory_rows($chatB)) === 1, 'Ending one conversation leaves another visitor intact');
check(is_file($argv[2] . '/private/rag-index.json') && chat_rag_index_matches(json_decode((string) file_get_contents($argv[2] . '/private/rag-index.json'), true)), 'Conversation deletion preserves the official document index');
chat_db()->prepare('UPDATE conversation_chats SET expires_at=? WHERE chat_id=?')->execute([time() - 1, $chatB]);
check(failure(static fn() => chat_memory_rows($chatB), 'session'), 'Expired conversation is inaccessible before scheduled cleanup');
check(chat_memory_sweep() >= 1 && (int) chat_db()->query("SELECT COUNT(*) FROM conversation_interactions WHERE chat_id='$chatB'")->fetchColumn() === 0, 'Expiration cleanup removes only expired conversational data');
check((int) chat_db()->query('SELECT COUNT(*) FROM buckets')->fetchColumn() > 0, 'Conversation cleanup preserves usage quotas');
check((int) chat_db()->query("SELECT COUNT(*) FROM sqlite_master WHERE name='embedding_cache'")->fetchColumn() === 0, 'Seven-day global question cache is no longer retained');
chat_memory_scope('');

$swapped = $index;
[$swapped['evidences'][0], $swapped['evidences'][1]] = [$swapped['evidences'][1], $swapped['evidences'][0]];
check(!chat_rag_index_matches($swapped), 'Swapped official evidence records cannot pass index validation');

$largeChat = bin2hex(random_bytes(16));
chat_memory_touch($largeChat, 'large-memory-owner', time(), time() + 600);
$largeReply = ['kind' => 'answer', 'parts' => [['type' => 'paragraph', 'text' => str_repeat('Complete conversational detail. ', 100)]]];
for ($i = 1; $i <= 12; $i++) chat_memory_store($largeChat, sprintf('%032x', $i), "Complete fixture interaction $i", $largeReply);
for ($i = 0; $i < 3; $i++) chat_memory_index_pending($largeChat, $memoryEmbedder);
$largeMemory = chat_memory_retrieve($largeChat, 'Full memory fixture', static fn(array $texts): array => [[1.0, 0.0]]);
check(count($largeMemory) === 12 && array_sum(array_map(static fn(array $ev): int => strlen($ev['content']), $largeMemory)) > 24000, 'Statistically selected complete memory is not cut at eight records or 24000 bytes');
chat_memory_delete($largeChat, 'large-memory-owner');
