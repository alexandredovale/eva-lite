<?php
declare(strict_types=1);
if (!defined('CHATBOX_IA')) { http_response_code(404); exit; }

function chat_knowledge_source(): array
{
    static $source;
    if ($source === null) {
        $md = (string) file_get_contents(__DIR__ . '/conteudo-completo.md');
        $brandRaw = is_file(__DIR__ . '/brand.json') ? (string) file_get_contents(__DIR__ . '/brand.json') : '';
        $source = ['hash' => hash('sha256', $md . "\0" . $brandRaw)];
    }
    return $source;
}

function chat_fallback(): array
{
    $b = chat_brand();
    return ['kind' => 'not_found', 'parts' => [
        ['type' => 'paragraph', 'text' => $b['not_found_message']],
        ['type' => 'paragraph', 'text' => '[' . $b['contact_label'] . '](' . $b['contact_url'] . ')'],
    ]];
}

/**
 * Dynamic clarification topics derived directly from the knowledge Markdown tree.
 */
function chat_clarification_index(): array
{
    static $index;
    if ($index !== null) return $index;
    $index = [];
    foreach (chat_rag_contexts() as $ctx) {
        $scopeId = $ctx['scope'];
        if (!isset($index[$scopeId])) {
            $index[$scopeId] = [
                'id' => $scopeId,
                'title' => $ctx['topic'],
                'parents' => ['root'],
                'scope' => $scopeId,
            ];
        }
        if ($ctx['depth'] >= 2 && $ctx['subtopic'] !== '') {
            $subId = 't_' . substr(hash('sha256', $ctx['structural_path']), 0, 12);
            $index[$subId] = [
                'id' => $subId,
                'title' => $ctx['breadcrumb'],
                'parents' => ['root', $scopeId],
                'scope' => $scopeId,
            ];
        }
    }
    return $index;
}

function chat_clarification_options(array $ids): ?array
{
    if (!array_is_list($ids) || count($ids) > 6 || count($ids) === 1) return null;
    $index = chat_clarification_index();
    $options = $titles = [];
    foreach ($ids as $id) {
        if (!is_string($id) || !isset($index[$id]) || isset($options[$id])) return null;
        $title = mb_strtolower($index[$id]['title'], 'UTF-8');
        if (isset($titles[$title])) return null;
        foreach ($ids as $other) {
            if (is_string($other) && in_array($other, $index[$id]['parents'], true)) return null;
        }
        $titles[$title] = true;
        $options[$id] = $index[$id];
    }
    return array_values($options);
}

function chat_clarify(array $ids = []): ?array
{
    $options = chat_clarification_options($ids);
    if ($options === null) return null;
    $parts = [['type' => 'paragraph', 'text' => $options === []
        ? 'Could you share a little more about your question so I can help accurately?'
        : 'Which of these options do you mean?']];
    if ($options !== []) $parts[] = ['type' => 'list', 'items' => array_column($options, 'title')];
    return ['kind' => 'clarify', 'parts' => $parts];
}
