<?php
declare(strict_types=1);
if (!defined('CHATBOX_IA')) { http_response_code(404); exit; }

function chat_context_retrieval_question(string $question, ?array $previous): ?string
{
    if ($previous === null) return null;
    // Data only: no inferred facts, per-topic rules, weights or rewritten visitor input.
    return json_encode([
        'current_question' => $question,
        'previous_interaction' => [
            'recency_level' => 1,
            'visitor' => $previous['question'],
            'assistant' => $previous['assistant_content'],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function chat_memory_previous(string $chatId): ?array
{
    chat_memory_assert_owner($chatId);
    $read = chat_db()->prepare('SELECT sequence_number, question, assistant_content FROM conversation_interactions
        WHERE chat_id=? ORDER BY sequence_number DESC LIMIT 1');
    $read->execute([$chatId]);
    $row = $read->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}

