<?php
declare(strict_types=1);
if (!defined('CHATBOX_IA')) { http_response_code(404); exit; }

function chat_provider(array $payload, int $timeout): array
{
    $config = chat_config();
    $key = $config['DEEPSEEK_API_KEY'] ?? '';
    if ($key === '' || preg_match('/[\r\n]/', $key)) {
        throw new ChatFailure('configuration', 503, 'AI support is not configured yet. Please try again later.');
    }
    $url = $config['DEEPSEEK_API_URL'] ?? '';
    if (!in_array($url, ['https://api.deepseek.com/chat/completions', 'https://api.deepseek.com/v1/chat/completions'], true)) {
        throw new ChatFailure('configuration', 503, 'Chat is temporarily unavailable.');
    }
    $curl = curl_init($url);
    $body = '';
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $key],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        CURLOPT_CONNECTTIMEOUT => min(8, $timeout),
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 65536) return 0;
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    $result = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    if ($result === false || $status !== 200) {
        throw new ChatFailure('provider', 503, 'AI support is temporarily unavailable. Please try again later.');
    }
    try {
        return json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new ChatFailure('provider', 503, 'I could not complete the request. Please try again later.');
    }
}

function chat_model_json(array $messages, callable $transport, ?callable $beforeCall, float $deadline, int $maxTokens = 1400): ?array
{
    $remaining = (int) floor($deadline - microtime(true));
    if ($remaining < 2) return null;
    if ($beforeCall !== null) $beforeCall();
    $payload = [
        'model' => chat_config()['DEEPSEEK_MODEL'] ?? 'deepseek-flash',
        'messages' => $messages,
        'thinking' => ['type' => 'disabled'],
        'temperature' => 0,
        'max_tokens' => $maxTokens,
        'stream' => false,
        'response_format' => ['type' => 'json_object'],
    ];
    $response = $transport($payload, min(22, $remaining));
    $choice = $response['choices'][0] ?? [];
    $raw = $choice['message']['content'] ?? null;
    if (($choice['finish_reason'] ?? '') !== 'stop' || !is_string($raw) || strlen($raw) > 12288) return null;
    try {
        $value = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return null;
    }
    return is_array($value) ? $value : null;
}

function chat_answer(string $question, array $turns, ?callable $transport = null, ?callable $beforeCall = null, ?array &$context = null, ?string $conversation = null): array
{
    return chat_eva_answer($question, $turns, $transport, $beforeCall, $context, null, $conversation);
}
