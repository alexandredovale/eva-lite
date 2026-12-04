<?php
declare(strict_types=1);
define('CHATBOX_IA', true);
require_once __DIR__ . '/private/bootstrap.php';
chat_headers();
ignore_user_abort(true);
if (function_exists('set_time_limit')) @set_time_limit(140);

$leaseKey = null;
$leaseOwner = null;
register_shutdown_function(static function () use (&$leaseKey, &$leaseOwner): void {
    if ($leaseKey !== null && $leaseOwner !== null) {
        try { chat_release($leaseKey, $leaseOwner); } catch (Throwable) { }
    }
});

try {
    foreach (['curl', 'mbstring', 'iconv', 'pdo_sqlite'] as $extension) {
        if (!extension_loaded($extension)) throw new ChatFailure('configuration', 503, 'Chat is temporarily unavailable.');
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new ChatFailure('method', 405, 'Method not allowed.');
    }
    chat_check_origin($method === 'POST');
    chat_limit('requests', chat_ip(), 40, 60);
    chat_session();

    if ($method === 'GET') {
        $messages = [];
        foreach ($_SESSION['turns'] as $turn) {
            $messages[] = ['role' => 'user', 'text' => $turn['question']];
            $messages[] = ['role' => 'assistant', 'reply' => $turn['reply']];
        }
        $result = [
            'ok' => true,
            'csrf' => $_SESSION['csrf'],
            'brand' => chat_brand_public(),
            'messages' => $messages,
            'maxLength' => 800,
        ];
        session_write_close();
        chat_json($result);
    }

    if (!hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        throw new ChatFailure('csrf', 403, 'Your session needs to be refreshed. Close and reopen the chat to continue.');
    }
    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
        throw new ChatFailure('content_type', 415, 'Send the message in the expected format.');
    }
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 6000) {
        throw new ChatFailure('size', 413, 'The message is too long. Use up to 800 characters.');
    }
    $raw = file_get_contents('php://input', false, null, 0, 6001);
    if ($raw === false || strlen($raw) > 6000) {
        throw new ChatFailure('size', 413, 'The message is too long. Use up to 800 characters.');
    }
    try {
        $input = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new ChatFailure('json', 400, 'The message could not be read.');
    }
    if (!is_array($input) || array_diff(array_keys($input), ['action', 'message', 'requestId'])) {
        throw new ChatFailure('input', 400, 'Invalid request.');
    }
    $action = $input['action'] ?? '';
    $requestId = $input['requestId'] ?? '';
    if (!is_string($requestId) || !preg_match('/^[a-f0-9-]{32,36}$/', $requestId)) {
        throw new ChatFailure('input', 400, 'Invalid request.');
    }
    if (isset($_SESSION['last_request']) && hash_equals($_SESSION['last_request']['id'], $requestId)
        && ($_SESSION['last_request']['base_hash'] ?? '') === chat_knowledge_source()['hash']) {
        $result = $_SESSION['last_request']['result'];
        session_write_close();
        chat_json($result);
    }
    if (!in_array($action, ['message', 'reset'], true)) {
        throw new ChatFailure('input', 400, 'Invalid request.');
    }

    $leaseOwner = bin2hex(random_bytes(16));
    $leaseKey = chat_fingerprint('session:' . session_id());
    chat_lease($leaseKey, $leaseOwner);

    if ($action === 'reset') {
        $_SESSION['turns'] = [];
        unset($_SESSION['context'], $_SESSION['last_request']);
        $_SESSION['conversation'] = bin2hex(random_bytes(16));
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $result = ['ok' => true, 'csrf' => $_SESSION['csrf']];
        session_write_close();
        chat_json($result);
    }

    $question = $input['message'] ?? null;
    if (!is_string($question) || !mb_check_encoding($question, 'UTF-8')) {
        throw new ChatFailure('input', 400, 'Enter a valid question.');
    }
    $question = trim($question);
    if (mb_strlen($question, 'UTF-8') < 2 || mb_strlen($question, 'UTF-8') > 800 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $question)) {
        throw new ChatFailure('input', 400, 'Use a question between 2 and 800 characters.');
    }
    chat_limit('session', chat_fingerprint(session_id()), 6, 60);
    if (chat_moderate($question) !== null) {
        throw new ChatFailure('moderation', 422, 'Please keep the conversation respectful. I can help with questions about ' . chat_brand()['organization_name'] . '.');
    }

    $turns = $_SESSION['turns'];
    $context = chat_context_clean($_SESSION['context'] ?? null);
    $conversation = $_SESSION['conversation'];
    session_write_close();

    $reply = chat_courtesy($question) ?? chat_answer($question, $turns, null, 'chat_ai_quota', $context);

    chat_session();
    if (!hash_equals($_SESSION['conversation'], $conversation)) {
        throw new ChatFailure('session', 409, 'Your conversation has been updated. Close and reopen the chat to continue.');
    }
    $_SESSION['turns'][] = ['question' => $question, 'reply' => $reply];
    $_SESSION['context'] = $context;
    $_SESSION['turns'] = array_slice($_SESSION['turns'], -8);
    $result = ['ok' => true, 'reply' => $reply];
    $_SESSION['last_request'] = ['id' => $requestId, 'result' => $result, 'base_hash' => chat_knowledge_source()['hash']];
    session_write_close();
    chat_json($result);
} catch (ChatFailure $error) {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if ($error->retryAfter > 0) header('Retry-After: ' . $error->retryAfter);
    chat_json(['ok' => false, 'code' => $error->reason, 'message' => $error->getMessage(), 'retryAfter' => $error->retryAfter], $error->status);
} catch (Throwable) {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    chat_json(['ok' => false, 'code' => 'unavailable', 'message' => 'I could not complete your request. Please try again later.'], 503);
}
