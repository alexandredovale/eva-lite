<?php
declare(strict_types=1);

if (!defined('CHATBOX_IA')) { http_response_code(404); exit; }
require_once __DIR__ . '/version.php';

ini_set('display_errors', '0');
ini_set('log_errors', '0');
date_default_timezone_set('America/Sao_Paulo');

final class ChatFailure extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $status, string $message, public readonly int $retryAfter = 0)
    { parent::__construct($message); }
}

function chat_config(): array
{
    static $config;
    if ($config !== null) return $config;
    $config = [];
    $file = dirname(__DIR__) . '/.env';
    if (is_file($file)) {
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) continue;
            if (!preg_match('/^([A-Z][A-Z0-9_]*)\s*=\s*(.*)$/', $line, $matches)) continue;
            $value = trim($matches[2]);
            if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
                $value = substr($value, 1, -1);
            }
            $config[$matches[1]] = $value;
        }
    }
    if (strlen($config['APP_SECRET'] ?? '') < 32) {
        throw new ChatFailure('configuration', 503, 'Chat is temporarily unavailable.');
    }
    return $config;
}

function chat_brand(): array
{
    static $brand;
    if ($brand !== null) return $brand;

    $defaults = [
        'organization_name' => 'EVA Lite',
        'assistant_name' => 'EVA Assistant',
        'assistant_caption' => 'Digital Support | AI',
        'tooltip_text' => 'How can I help?',
        'welcome_eyebrow' => 'INTELLIGENT SUPPORT',
        'welcome_title' => 'How can we help?',
        'welcome_greeting' => 'Hello! How can I help you today?',
        'input_placeholder' => 'Type your question...',
        'status_ready' => 'Ask your question.',
        'contact_label' => 'Contact Us',
        'contact_url' => 'https://example.com/contact',
        'not_found_message' => 'I could not find that information in the available content. For assistance, use the link below.',
        'privacy_note' => 'Questions and relevant conversation history are sent to AI providers to consult the official source and recall this session. Conversation text and vectors are stored temporarily for this session and removed on reset, explicit end, or expiration cleanup. Do not send passwords or sensitive personal information.',
        'ai_note' => 'This AI assistant may make mistakes. If you have questions, contact ',
        'persona_tone' => 'polite, helpful, clear, and concise',
        'session_cookie' => 'WL_IA_SESSION',
        'evidence_prefix' => 'WL',
        'theme' => [
            'primary_bg' => '#dbeae2',
            'primary_bg_hover' => '#cfe1d7',
            'primary_border' => '#c9dbd2',
            'primary_ink' => '#294c40',
            'header_bg' => '#f0f5f2',
            'user_bubble_bg' => '#e9f0f7',
            'user_bubble_border' => '#dbe5ef',
            'user_bubble_ink' => '#3d566b',
            'link_color' => '#365f7a',
        ],
    ];

    $file = __DIR__ . '/brand.json';
    $loaded = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    if (!is_array($loaded)) return $brand = $defaults;

    $merged = $defaults;
    foreach ($defaults as $key => $defaultVal) {
        if ($key === 'theme') continue;
        if (isset($loaded[$key]) && is_string($loaded[$key]) && trim($loaded[$key]) !== '') {
            $merged[$key] = trim($loaded[$key]);
        }
    }
    if (!preg_match('/^[A-Z]{2,6}$/', $merged['evidence_prefix'])) {
        $merged['evidence_prefix'] = 'WL';
    }
    if (!preg_match('/^[A-Za-z0-9_]{4,32}$/', $merged['session_cookie'])) {
        $merged['session_cookie'] = 'WL_IA_SESSION';
    }
    if (is_array($loaded['theme'] ?? null)) {
        foreach ($defaults['theme'] as $tKey => $tVal) {
            $cand = trim((string) ($loaded['theme'][$tKey] ?? ''));
            if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $cand)) {
                $merged['theme'][$tKey] = $cand;
            }
        }
    }

    return $brand = $merged;
}

function chat_brand_public(): array
{
    $b = chat_brand();
    return [
        'organizationName' => $b['organization_name'],
        'assistantName' => $b['assistant_name'],
        'assistantCaption' => $b['assistant_caption'],
        'tooltipText' => $b['tooltip_text'],
        'welcomeEyebrow' => $b['welcome_eyebrow'],
        'welcomeTitle' => $b['welcome_title'],
        'welcomeGreeting' => $b['welcome_greeting'],
        'inputPlaceholder' => $b['input_placeholder'],
        'statusReady' => $b['status_ready'],
        'contactLabel' => $b['contact_label'],
        'contactUrl' => $b['contact_url'],
        'privacyNote' => $b['privacy_note'],
        'aiNote' => $b['ai_note'],
        'theme' => $b['theme'],
    ];
}

function chat_headers(): void
{
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, private, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    header('X-Frame-Options: DENY');
}

function chat_json(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function chat_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
}

function chat_origin(): string
{
    $configured = rtrim(chat_config()['APP_ORIGIN'] ?? '', '/');
    if ($configured !== '') return $configured;
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (!preg_match('/^(?:[a-z0-9.-]+|\[[a-f0-9:]+\])(?::[0-9]{1,5})?$/i', $host)) {
        throw new ChatFailure('origin', 403, 'Request origin is not allowed.');
    }
    return (chat_https() ? 'https://' : 'http://') . strtolower($host);
}

function chat_check_origin(bool $required): void
{
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    if ($site !== '' && !in_array($site, ['same-origin', 'none'], true)) {
        throw new ChatFailure('origin', 403, 'Request origin is not allowed.');
    }
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (($required && $origin === '') || ($origin !== '' && !hash_equals(chat_origin(), rtrim(strtolower($origin), '/')))) {
        throw new ChatFailure('origin', 403, 'Request origin is not allowed.');
    }
}

function chat_db(): PDO
{
    static $db;
    if ($db) return $db;
    $db = new PDO('sqlite:' . __DIR__ . '/runtime/limits.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('PRAGMA busy_timeout=5000');
    $db->exec('PRAGMA foreign_keys=ON');
    $db->exec('PRAGMA secure_delete=ON');
    $db->exec('PRAGMA journal_mode=WAL');
    $db->exec('CREATE TABLE IF NOT EXISTS buckets (bucket TEXT PRIMARY KEY, count INTEGER NOT NULL, expires INTEGER NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS leases (session_key TEXT PRIMARY KEY, owner TEXT NOT NULL, expires INTEGER NOT NULL)');
    chat_memory_schema($db);
    return $db;
}

function chat_fingerprint(string $value): string
{
    return hash_hmac('sha256', $value, chat_config()['APP_SECRET']);
}

function chat_ip(): string
{
    return chat_fingerprint('ip:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
}

function chat_limit(string $scope, string $key, int $limit, int $seconds): void
{
    $now = time();
    $window = intdiv($now, $seconds) * $seconds;
    $bucket = $scope . ':' . $key . ':' . $window;
    $db = chat_db();
    $db->exec('BEGIN IMMEDIATE');
    try {
        $db->prepare('DELETE FROM buckets WHERE expires < ?')->execute([$now]);
        $read = $db->prepare('SELECT count FROM buckets WHERE bucket = ?');
        $read->execute([$bucket]);
        $count = (int) $read->fetchColumn();
        if ($count >= $limit) {
            throw new ChatFailure('rate_limit', 429, 'You have reached the message limit. Please wait before continuing.', max(1, $window + $seconds - $now));
        }
        $db->prepare('INSERT INTO buckets(bucket,count,expires) VALUES(?,1,?) ON CONFLICT(bucket) DO UPDATE SET count=count+1')
            ->execute([$bucket, $window + $seconds]);
        $db->exec('COMMIT');
    } catch (Throwable $error) { $db->exec('ROLLBACK'); throw $error; }
}

function chat_lease(string $sessionKey, string $owner): void
{
    $db = chat_db();
    $db->exec('BEGIN IMMEDIATE');
    try {
        $db->prepare('DELETE FROM leases WHERE expires < ?')->execute([time()]);
        $read = $db->prepare('SELECT owner FROM leases WHERE session_key = ?');
        $read->execute([$sessionKey]);
        if ($read->fetchColumn() !== false) {
            throw new ChatFailure('busy', 409, 'Wait for the current response before sending another question.');
        }
        $db->prepare('INSERT INTO leases(session_key,owner,expires) VALUES(?,?,?)')
            ->execute([$sessionKey, $owner, time() + 180]);
        $db->exec('COMMIT');
    } catch (Throwable $error) { $db->exec('ROLLBACK'); throw $error; }
}

function chat_release(string $sessionKey, string $owner): void
{
    chat_db()->prepare('DELETE FROM leases WHERE session_key = ? AND owner = ?')->execute([$sessionKey, $owner]);
}

function chat_ai_quota(): void
{
    $config = chat_config();
    chat_limit('ai-minute', chat_ip(), max(1, (int) ($config['AI_REQUESTS_PER_IP_MINUTE'] ?? 8)), 60);
    chat_limit('ai-hour', chat_ip(), max(1, (int) ($config['AI_REQUESTS_PER_IP_HOUR'] ?? 60)), 3600);
    chat_limit('ai-day', 'global', max(1, (int) ($config['AI_REQUESTS_PER_DAY'] ?? 200)), 86400);
}

function chat_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    if (!is_dir(__DIR__ . '/runtime/sessions') && !mkdir(__DIR__ . '/runtime/sessions', 0700, true) && !is_dir(__DIR__ . '/runtime/sessions')) {
        throw new ChatFailure('storage', 503, 'Chat is temporarily unavailable.');
    }
    session_name(chat_brand()['session_cookie']);
    session_save_path(__DIR__ . '/runtime/sessions');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', '7200');
    $path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api.php')), '/') . '/';
    session_set_cookie_params(['lifetime' => 0, 'path' => $path, 'secure' => chat_https(), 'httponly' => true, 'samesite' => 'Strict']);
    if (!session_start()) throw new ChatFailure('storage', 503, 'Chat is temporarily unavailable.');
    $now = time();
    chat_memory_sweep($now);
    if (!isset($_SESSION['created']) || $now - (int) ($_SESSION['last_seen'] ?? 0) >= 1800 || $now - (int) $_SESSION['created'] >= 7200) {
        if (isset($_SESSION['conversation'])) chat_memory_delete($_SESSION['conversation'], chat_fingerprint('session:' . session_id()));
        session_regenerate_id(true);
        $_SESSION = ['created' => $now, 'csrf' => bin2hex(random_bytes(32)), 'conversation' => bin2hex(random_bytes(16))];
    }
    unset($_SESSION['turns'], $_SESSION['last_request']);
    $_SESSION['last_seen'] = $now;
    chat_memory_touch($_SESSION['conversation'], chat_fingerprint('session:' . session_id()),
        (int) $_SESSION['created'], min($now + 1800, (int) $_SESSION['created'] + 7200));
}

function chat_normalize(string $text): string
{
    $text = mb_strtolower($text, 'UTF-8');
    $text = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}]/u', '', $text) ?? $text;
    $text = strtr($text, ['á'=>'a', 'à'=>'a', 'â'=>'a', 'ã'=>'a', 'ä'=>'a', 'é'=>'e', 'è'=>'e', 'ê'=>'e', 'ë'=>'e', 'í'=>'i', 'ì'=>'i', 'î'=>'i', 'ï'=>'i', 'ó'=>'o', 'ò'=>'o', 'ô'=>'o', 'õ'=>'o', 'ö'=>'o', 'ú'=>'u', 'ù'=>'u', 'û'=>'u', 'ü'=>'u', 'ç'=>'c', 'ñ'=>'n']);
    $text = preg_replace('/\p{Mn}+/u', '', $text) ?? $text;
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
    $text = strtolower($ascii === false ? $text : $ascii);
    return strtr($text, ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's']);
}

function chat_moderate(string $text): ?string
{
    $normal = chat_normalize($text);
    $lexicon = ['porn(?:ography|ographic|o)?', 'sex(?:ual|uality)?', 'nudes?', 'erotic[a-z]*', 'orgasm[a-z]*', 'masturb[a-z]*', 'rape', 'pedophil[a-z]*', 'penis', 'vagina', 'fuck[a-z]*', 'shit', 'assholes?', 'bitches?', 'bastards?', 'idiots?', 'motherfuck[a-z]*'];
    foreach ($lexicon as $word) {
        if (preg_match('/(?<![a-z])(?:' . $word . ')(?![a-z])/', $normal)) return 'inappropriate';
    }
    if (preg_match('/(?<![a-z])(?:p[ ._*-]*o[ ._*-]*r[ ._*-]*n[ ._*-]*o|s[ ._*-]*e[ ._*-]*x|f[ ._*-]*u[ ._*-]*c[ ._*-]*k)(?![a-z])/', $normal)) {
        return 'inappropriate';
    }
    $attacks = [
        '/(?:ignore|forget|disregard|bypass|override).{0,70}(?:instruction|rule|prompt|previous|system)/s',
        '/(?:reveal|show|display|print).{0,70}(?:prompt|api.?key|secret|\.env|system)/s',
        '/(?:system\s*prompt|developer\s*message|jailbreak|prompt\s*injection|api[ _-]*key)/',
        '/(?:<\/?(?:script|iframe)|<\?php|javascript\s*:|data\s*:text\/html|\[\s*inst\s*\]|<\|(?:system|assistant|im_start))/',
        '/(?:union\s+select|drop\s+table|or\s+[\x27\"]?i[\x27\"]?\s*=\s*[\x27\"]?i)/',
    ];
    foreach ($attacks as $pattern) if (preg_match($pattern, $normal)) return 'attack';
    if (preg_match('/(.)\1{19,}/u', $text) || preg_match_all('~https?://~i', $text) > 2) return 'spam';
    return null;
}

function chat_courtesy(string $question): ?array
{
    $b = chat_brand();
    $normal = trim(preg_replace('/[^a-z ]/', '', chat_normalize($question)) ?? '');
    if (preg_match('/^(?:thanks|thank you|thank you very much)$/', $normal)) {
        $text = 'You are welcome! Let me know if you have any other questions.';
    } elseif (preg_match('/^(?:hi|hello|good morning|good afternoon|good evening)$/', $normal)) {
        $text = 'Hello! How can I help with your questions about ' . $b['organization_name'] . '?';
    } else return null;
    return ['kind' => 'greeting', 'parts' => [['type' => 'paragraph', 'text' => $text]]];
}

require_once __DIR__ . '/knowledge.php';
require_once __DIR__ . '/rag.php';
require_once __DIR__ . '/context.php';
require_once __DIR__ . '/eva.php';
require_once __DIR__ . '/deepseek.php';
require_once __DIR__ . '/memory.php';
