<?php
declare(strict_types=1);
if (!defined('CHATBOX_IA')) { http_response_code(404); exit; }
require_once __DIR__ . '/selection.php';

// Only the server selects the active conversation. This value is never read from JSON input.
function chat_memory_scope(?string $chatId = null): ?string
{
    static $active;
    if ($chatId !== null) $active = $chatId === '' ? null : $chatId;
    return $active;
}

function chat_memory_schema(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS conversation_chats (
        chat_id TEXT PRIMARY KEY, session_key TEXT NOT NULL UNIQUE,
        created_at INTEGER NOT NULL, expires_at INTEGER NOT NULL,
        next_sequence INTEGER NOT NULL DEFAULT 1)');
    $db->exec('CREATE INDEX IF NOT EXISTS conversation_expiration ON conversation_chats(expires_at)');
    $db->exec("CREATE TABLE IF NOT EXISTS conversation_interactions (
        interaction_id TEXT PRIMARY KEY, chat_id TEXT NOT NULL REFERENCES conversation_chats(chat_id) ON DELETE CASCADE,
        sequence_number INTEGER NOT NULL, request_id TEXT NOT NULL, question TEXT NOT NULL,
        reply TEXT NOT NULL, assistant_content TEXT NOT NULL, source_hash TEXT NOT NULL,
        content_hash TEXT NOT NULL, vector TEXT, embedding_model TEXT NOT NULL DEFAULT '',
        embedding_status TEXT NOT NULL DEFAULT 'pending', created_at INTEGER NOT NULL,
        UNIQUE(chat_id, sequence_number), UNIQUE(chat_id, request_id))");
    $db->exec('CREATE TABLE IF NOT EXISTS conversation_queries (
        chat_id TEXT NOT NULL REFERENCES conversation_chats(chat_id) ON DELETE CASCADE,
        cache_key TEXT NOT NULL, model TEXT NOT NULL, vector TEXT NOT NULL,
        PRIMARY KEY(chat_id, cache_key))');
    // Earlier versions persisted question vectors globally for seven days.
    // They are disposable query caches, never the source-document embeddings.
    $db->exec('DROP TABLE IF EXISTS embedding_cache');
}

function chat_memory_sweep(?int $now = null): int
{
    $stmt = chat_db()->prepare('DELETE FROM conversation_chats WHERE expires_at <= ?');
    $stmt->execute([$now ?? time()]);
    return $stmt->rowCount();
}

function chat_memory_touch(string $chatId, string $sessionKey, int $created, int $expires): void
{
    $db = chat_db();
    $db->exec('BEGIN IMMEDIATE');
    try {
        $read = $db->prepare('SELECT session_key, expires_at FROM conversation_chats WHERE chat_id = ?');
        $read->execute([$chatId]);
        $row = $read->fetch(PDO::FETCH_ASSOC);
        if ($row && (!hash_equals($row['session_key'], $sessionKey) || (int) $row['expires_at'] <= time())) {
            throw new ChatFailure('session', 409, 'Your session has ended. Reopen the chat to start a new conversation.');
        }
        $db->prepare('INSERT INTO conversation_chats(chat_id, session_key, created_at, expires_at) VALUES(?,?,?,?)
            ON CONFLICT(chat_id) DO UPDATE SET expires_at=excluded.expires_at')
            ->execute([$chatId, $sessionKey, $created, $expires]);
        $db->exec('COMMIT');
    } catch (Throwable $error) { $db->exec('ROLLBACK'); throw $error; }
    chat_memory_scope($chatId);
}

function chat_memory_delete(string $chatId, string $sessionKey): void
{
    chat_db()->prepare('DELETE FROM conversation_chats WHERE chat_id = ? AND session_key = ?')->execute([$chatId, $sessionKey]);
    if (chat_memory_scope() === $chatId) chat_memory_scope('');
}

function chat_memory_assert_owner(string $chatId): void
{
    if (chat_memory_scope() !== $chatId) throw new ChatFailure('session', 403, 'Conversation access is not allowed.');
    $read = chat_db()->prepare('SELECT expires_at FROM conversation_chats WHERE chat_id = ?');
    $read->execute([$chatId]);
    $expires = $read->fetchColumn();
    if ($expires === false || (int) $expires <= time()) {
        throw new ChatFailure('session', 409, 'Your session has ended. Reopen the chat to start a new conversation.');
    }
}

function chat_memory_rows(string $chatId): array
{
    chat_memory_assert_owner($chatId);
    $read = chat_db()->prepare('SELECT * FROM conversation_interactions WHERE chat_id = ? ORDER BY sequence_number');
    $read->execute([$chatId]);
    return $read->fetchAll(PDO::FETCH_ASSOC);
}

function chat_memory_turns(string $chatId, ?int $recent = null): array
{
    chat_memory_assert_owner($chatId);
    $sql = 'SELECT question, reply FROM conversation_interactions WHERE chat_id = ? ORDER BY sequence_number';
    if ($recent !== null) $sql .= ' DESC LIMIT ' . max(1, $recent);
    $read = chat_db()->prepare($sql);
    $read->execute([$chatId]);
    $rows = $read->fetchAll(PDO::FETCH_ASSOC);
    if ($recent !== null) $rows = array_reverse($rows);
    return array_map(static fn(array $row): array => [
        'question' => $row['question'],
        'reply' => json_decode($row['reply'], true, 32, JSON_THROW_ON_ERROR),
    ], $rows);
}

function chat_memory_replay(string $chatId, string $requestId, string $question): ?array
{
    chat_memory_assert_owner($chatId);
    $read = chat_db()->prepare('SELECT question, reply FROM conversation_interactions WHERE chat_id = ? AND request_id = ?');
    $read->execute([$chatId, $requestId]);
    $row = $read->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    if (!hash_equals($row['question'], $question)) {
        throw new ChatFailure('input', 409, 'This request ID was already used for a different message.');
    }
    return ['ok' => true, 'reply' => json_decode($row['reply'], true, 32, JSON_THROW_ON_ERROR)];
}

function chat_memory_reply_text(array $reply): string
{
    $lines = [];
    foreach ($reply['parts'] ?? [] as $part) {
        if (($part['type'] ?? '') === 'list') {
            foreach ($part['items'] ?? [] as $item) $lines[] = '- ' . $item;
        } elseif (isset($part['text'])) $lines[] = $part['text'];
    }
    return implode("\n\n", $lines);
}

function chat_memory_embedding_text(array $row): string
{
    return json_encode([
        'type' => 'conversation_interaction',
        'sequence_number' => (int) $row['sequence_number'],
        'user' => $row['question'], 'assistant' => $row['assistant_content'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function chat_memory_store(string $chatId, string $requestId, string $question, array $reply): string
{
    chat_memory_assert_owner($chatId);
    $db = chat_db();
    $db->exec('BEGIN IMMEDIATE');
    try {
        // Recheck under the write lock: parallel retries must not allocate another sequence.
        $read = $db->prepare('SELECT interaction_id, question FROM conversation_interactions WHERE chat_id = ? AND request_id = ?');
        $read->execute([$chatId, $requestId]);
        $previous = $read->fetch(PDO::FETCH_ASSOC);
        if ($previous) {
            if (!hash_equals($previous['question'], $question)) throw new ChatFailure('input', 409, 'This request ID was already used for a different message.');
            $db->exec('COMMIT');
            return $previous['interaction_id'];
        }
        $read = $db->prepare('SELECT next_sequence FROM conversation_chats WHERE chat_id = ? AND expires_at > ?');
        $read->execute([$chatId, time()]);
        $sequence = $read->fetchColumn();
        if ($sequence === false) throw new ChatFailure('session', 409, 'Your conversation has ended.');
        $row = ['sequence_number' => (int) $sequence, 'question' => $question, 'assistant_content' => chat_memory_reply_text($reply)];
        $id = bin2hex(random_bytes(16));
        $db->prepare('INSERT INTO conversation_interactions(interaction_id, chat_id, sequence_number, request_id,
            question, reply, assistant_content, source_hash, content_hash, created_at) VALUES(?,?,?,?,?,?,?,?,?,?)')
            ->execute([$id, $chatId, (int) $sequence, $requestId, $question,
                json_encode($reply, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                $row['assistant_content'], chat_knowledge_source()['hash'], hash('sha256', chat_memory_embedding_text($row)), time()]);
        $db->prepare('UPDATE conversation_chats SET next_sequence=next_sequence+1 WHERE chat_id = ?')->execute([$chatId]);
        $db->exec('COMMIT');
        return $id;
    } catch (Throwable $error) { $db->exec('ROLLBACK'); throw $error; }
}

function chat_memory_index_pending(string $chatId, ?callable $embedder = null): void
{
    chat_memory_assert_owner($chatId);
    $config = chat_openai_config();
    if ($embedder === null && $config['key'] === '') return;
    $read = chat_db()->prepare('SELECT * FROM conversation_interactions WHERE chat_id = ?
        AND (embedding_status != ? OR embedding_model != ?) ORDER BY sequence_number DESC LIMIT 4');
    $read->execute([$chatId, 'ready', $config['model']]);
    $rows = $read->fetchAll(PDO::FETCH_ASSOC);
    if ($rows === []) return;
    try {
        $texts = array_map('chat_memory_embedding_text', $rows);
        foreach ($texts as $i => $text) chat_rag_guard_embedding_unit('memory:' . $rows[$i]['interaction_id'], $text);
        $vectors = ($embedder ?? 'chat_openai_embeddings')($texts, 8);
        if (count($vectors) !== count($rows)) return;
        $dimensions = count($vectors[0] ?? []);
        foreach ($vectors as $vector) if (!chat_memory_valid_vector($vector, $dimensions)) return;
        $write = chat_db()->prepare('UPDATE conversation_interactions SET vector=?, embedding_model=?, embedding_status=?
            WHERE interaction_id=? AND chat_id=? AND EXISTS(SELECT 1 FROM conversation_chats WHERE chat_id=? AND expires_at>?)');
        foreach ($rows as $i => $row) {
            $write->execute([json_encode($vectors[$i], JSON_THROW_ON_ERROR), $config['model'], 'ready',
                $row['interaction_id'], $chatId, $chatId, time()]);
        }
    } catch (Throwable) {
        // The original interaction is already committed. A later request can retry indexing.
    }
}

function chat_memory_valid_vector(mixed $vector, int $dimensions): bool
{
    if ($dimensions <= 0 || !is_array($vector) || !array_is_list($vector) || count($vector) !== $dimensions) return false;
    foreach ($vector as $value) if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value)) return false;
    return true;
}

function chat_memory_query_get(string $chatId, string $cacheKey, string $model): ?array
{
    chat_memory_assert_owner($chatId);
    $read = chat_db()->prepare('SELECT vector FROM conversation_queries WHERE chat_id=? AND cache_key=? AND model=?');
    $read->execute([$chatId, $cacheKey, $model]);
    $raw = $read->fetchColumn();
    $vector = $raw === false ? null : json_decode($raw, true);
    return is_array($vector) && chat_memory_valid_vector($vector, count($vector)) ? $vector : null;
}

function chat_memory_query_put(string $chatId, string $cacheKey, string $model, array $vector): void
{
    chat_memory_assert_owner($chatId);
    chat_db()->prepare('INSERT OR REPLACE INTO conversation_queries(chat_id,cache_key,model,vector) VALUES(?,?,?,?)')
        ->execute([$chatId, $cacheKey, $model, json_encode($vector, JSON_THROW_ON_ERROR)]);
}

function chat_memory_select(array $scores): array
{
    arsort($scores, SORT_NUMERIC);
    $population = [];
    foreach ($scores as $i => $score) $population[] = ['index' => $i, 'similarity' => $score];
    $selection = chat_eva_select($population);
    return array_column(array_merge($selection['core'], $selection['convergence'], ($selection['context'] ?? [])), 'index');
}

function chat_memory_retrieve(string $chatId, string $question, ?callable $embedder = null, ?string $contextualQuestion = null): array
{
    $rows = chat_memory_rows($chatId);
    if ($rows === []) return [];
    $config = chat_openai_config();
    $hasVectors = (bool) array_filter($rows, static fn(array $row): bool => $row['embedding_status'] === 'ready' && $row['embedding_model'] === $config['model']);
    $statistical = [];
    foreach (array_unique(array_filter([$question, $contextualQuestion], static fn($q): bool => $q !== null)) as $retrievalQuestion) {
        $query = $hasVectors ? chat_rag_query_embedding($retrievalQuestion, $embedder) : null;
        $semantic = $lexical = [];
        $terms = array_keys(chat_rag_scope_terms($retrievalQuestion));
        foreach ($rows as $i => $row) {
            $vector = $row['vector'] === null ? null : json_decode($row['vector'], true);
            if ($query !== null && $row['embedding_model'] === $config['model'] && chat_memory_valid_vector($vector, count($query))) {
                $semantic[$i] = chat_rag_cosine($query, $vector);
            } else {
                $documentTerms = array_keys(chat_rag_scope_terms($row['question'] . ' ' . $row['assistant_content']));
                $lexical[$i] = count(array_intersect($terms, $documentTerms)) / max(1.0, sqrt(count($terms) * count($documentTerms)));
            }
        }
        $statistical = array_merge($statistical, chat_memory_select($semantic), chat_memory_select($lexical));
    }
    // The immediate predecessor anchors references such as "my previous question".
    // It does not cap or pad the statistically selected population.
    $previous = array_key_last($rows);
    $references = chat_eva_detect_input($question)['references'];
    $direct = [];
    foreach ($rows as $i => $row) {
        $id = chat_brand()['evidence_prefix'] . '-M' . sprintf('%06d', (int) $row['sequence_number']);
        if (in_array($id, $references, true)) $direct[] = $i;
    }
    $selected = array_values(array_unique(array_merge($direct, [$previous], $statistical)));
    $evidences = [];
    foreach ($selected as $i) {
        $row = $rows[$i];
        $text = chat_memory_embedding_text($row);
        $id = chat_brand()['evidence_prefix'] . '-M' . sprintf('%06d', (int) $row['sequence_number']);
        $evidences[$id] = [
            'public_id' => $id, 'source_type' => 'conversation', 'sequence_number' => (int) $row['sequence_number'],
            'recency_level' => (int) $rows[$previous]['sequence_number'] - (int) $row['sequence_number'] + 1,
            'structural_path' => '/session/interaction/' . $row['sequence_number'],
            'breadcrumb' => 'Conversation interaction ' . $row['sequence_number'],
            'source_reference' => 'interaction:' . $row['interaction_id'], 'scope' => '',
            'source_hash_at_creation' => $row['source_hash'],
            'selection_region' => $i === $previous ? 'chronological' : 'convergence',
            'content' => $text,
        ];
    }
    uasort($evidences, static fn(array $a, array $b): int => $a['sequence_number'] <=> $b['sequence_number']);
    return $evidences;
}
