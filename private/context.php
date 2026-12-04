<?php
declare(strict_types=1);
if (!defined('CHATBOX_IA')) { http_response_code(404); exit; }

function chat_context_clean(?array $context): array
{
    $version = chat_knowledge_source()['hash'];
    $empty = ['version' => 1, 'base_hash' => $version, 'active' => null, 'recent' => [], 'pending' => null, 'pending_options' => []];
    if (($context['version'] ?? null) !== 1 || ($context['base_hash'] ?? '') !== $version) return $empty;
    $scopes = array_keys(chat_rag_scope_titles());
    $cleanEntry = static function ($entry) use ($scopes): ?array {
        if (!is_array($entry) || !in_array($entry['topic'] ?? null, $scopes, true)) return null;
        return ['topic' => $entry['topic']];
    };
    $empty['active'] = $cleanEntry($context['active'] ?? null);
    foreach (array_slice(is_array($context['recent'] ?? null) ? $context['recent'] : [], -6) as $entry) {
        if (($clean = $cleanEntry($entry)) !== null) $empty['recent'][] = $clean;
    }
    $empty['pending'] = !empty($context['pending']) ? 'subject' : null;
    $options = $context['pending_options'] ?? [];
    if ($empty['pending'] !== null && is_array($options) && chat_clarification_options($options) !== null) {
        $empty['pending_options'] = $options;
    }
    return $empty;
}

function chat_context_public(array $context): array
{
    $titles = chat_rag_scope_titles();
    $label = static fn(?array $entry): ?array => $entry === null ? null : ['topic' => $titles[$entry['topic']] ?? ''];
    return [
        'active_topic' => $label($context['active']),
        'previous_confirmed_topics' => array_map($label, $context['recent']),
        'pending_clarification' => $context['pending'],
        'clarification_options' => chat_clarification_options($context['pending_options']) ?? [],
    ];
}

function chat_context_pending(array $context, array $ids): array
{
    $options = chat_clarification_options($ids) ?? [];
    $scopes = array_unique(array_filter(array_column($options, 'scope')));
    $context['active'] = count($scopes) === 1 ? ['topic' => reset($scopes)] : null;
    $context['pending'] = 'subject';
    $context['pending_options'] = array_column($options, 'id');
    return $context;
}
