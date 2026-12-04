<?php
declare(strict_types=1);
if (!defined('CHATBOX_IA')) { http_response_code(404); exit; }

function chat_rag_sections(): array
{
    static $sections;
    if ($sections !== null) return $sections;
    $raw = (string) file_get_contents(__DIR__ . '/conteudo-completo.md');
    $sections = [];
    foreach (preg_split('/(?=^# [^#])/m', $raw) ?: [] as $section) {
        if (!preg_match('/^# ([^\r\n]+)/', $section, $match)) continue;
        $title = trim($match[1]);
        $body = trim(substr($section, strlen($match[0])));
        $sections[] = ['title' => $title, 'body' => $body];
    }
    return $sections;
}

function chat_rag_slug(string $title): string
{
    $text = mb_strtolower($title, 'UTF-8');
    $text = preg_replace('/\[([^\]\n]+)\]\([^\s)]+\)/u', '$1', $text) ?? $text;
    $text = strtr($text, [
        'á'=>'a', 'à'=>'a', 'â'=>'a', 'ã'=>'a', 'ä'=>'a',
        'é'=>'e', 'è'=>'e', 'ê'=>'e', 'ë'=>'e',
        'í'=>'i', 'ì'=>'i', 'î'=>'i', 'ï'=>'i',
        'ó'=>'o', 'ò'=>'o', 'ô'=>'o', 'õ'=>'o', 'ö'=>'o',
        'ú'=>'u', 'ù'=>'u', 'û'=>'u', 'ü'=>'u',
        'ç'=>'c', 'ñ'=>'n', 'º'=>'o', 'ª'=>'a', '°'=>'o',
    ]);
    $text = preg_replace('/\p{Mn}+/u', '', $text) ?? $text;
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $text) ?? '', '-');
    return substr($slug !== '' ? $slug : 'section', 0, 72);
}

function chat_rag_scope_terms(string $text): array
{
    static $stop;
    $stop ??= array_fill_keys(['the', 'and', 'for', 'with', 'from', 'this', 'that', 'what', 'which', 'how', 'does', 'are', 'was', 'were', 'have', 'has', 'can', 'you', 'your', 'our', 'its', 'into', 'about', 'not', 'but', 'all', 'any', 'will', 'would', 'could', 'should'], 1);
    $words = preg_split('/[^a-z0-9]+/', chat_normalize($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $out = [];
    foreach ($words as $w) {
        if (strlen($w) < 3 || isset($stop[$w])) continue;
        $stem = strlen($w) > 4 && str_ends_with($w, 's') ? substr($w, 0, -1) : $w;
        $out[$stem] = true;
    }
    return $out;
}

function chat_rag_scope_titles(): array
{
    $titles = [];
    foreach (chat_rag_sections() as $section) {
        $titles['s_' . substr(hash('sha256', $section['title']), 0, 14)] = $section['title'];
    }
    return $titles;
}

function chat_rag_structured_embedding_text(array $record): string
{
    $payload = [
        'document' => chat_brand()['organization_name'],
        'structural_path' => $record['structural_path'],
        'breadcrumb' => $record['breadcrumb'],
        'node' => [
            'type' => 'section',
            'title' => $record['node_title'],
            'depth' => $record['depth'],
            'source_reference' => $record['source_reference'],
        ],
        'evidence' => [
            'class' => 'primary',
            'type' => 'node_content',
            'organized_content' => $record['organized_content'],
        ],
    ];
    return json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
}

function chat_rag_guard_embedding_unit(string $publicId, string $embeddingText, int $maxTokens = 8192): void
{
    $safeLimit = (int) floor($maxTokens * 0.85);
    $estimatedTokens = (int) ceil(strlen($embeddingText) / 3.2);
    if ($estimatedTokens > $safeLimit) {
        throw new RuntimeException(sprintf(
            'Primary evidence %s exceeds the safe embedding budget (%d estimated tokens; limit %d).',
            $publicId,
            $estimatedTokens,
            $safeLimit
        ));
    }
}

function chat_rag_contexts(): array
{
    static $contexts;
    if ($contexts !== null) return $contexts;

    $prefix = chat_brand()['evidence_prefix'];
    $raw = str_replace(["\r\n", "\r"], "\n", (string) file_get_contents(__DIR__ . '/conteudo-completo.md'));
    $lines = explode("\n", $raw);
    $lineCount = count($lines);

    $rawNodes = [];
    $stack = [];
    $siblingCounts = [];
    $currentBlocks = [];
    $paraBuffer = [];
    $nodeStartLine = 1;
    $nodeEndLine = 1;

    $flushPara = static function () use (&$paraBuffer, &$currentBlocks): void {
        if ($paraBuffer === []) return;
        $text = trim(preg_replace('/\s+/u', ' ', implode(' ', $paraBuffer)) ?? '');
        if ($text !== '') {
            $currentBlocks[] = ['type' => 'paragraph', 'text' => $text];
        }
        $paraBuffer = [];
    };

    $flushNode = static function () use (&$rawNodes, &$stack, &$currentBlocks, &$nodeStartLine, &$nodeEndLine, $flushPara): void {
        $flushPara();
        if ($stack === [] || $currentBlocks === []) {
            $currentBlocks = [];
            return;
        }
        $hasBody = false;
        foreach ($currentBlocks as $b) {
            if ($b['type'] !== 'heading') { $hasBody = true; break; }
        }
        if (!$hasBody && count($currentBlocks) === 1 && $currentBlocks[0]['text'] === $stack[array_key_last($stack)]['title']) {
            $currentBlocks = [];
            return;
        }
        $rawNodes[] = [
            'stack' => $stack,
            'start_line' => $nodeStartLine,
            'end_line' => max($nodeStartLine, $nodeEndLine),
            'blocks' => $currentBlocks,
        ];
        $currentBlocks = [];
    };

    for ($i = 0; $i < $lineCount; $i++) {
        $lineNum = $i + 1;
        $trimmed = trim($lines[$i]);

        if ($trimmed === '') {
            $flushPara();
            continue;
        }
        if (preg_match('/^-{3,}$/', $trimmed)) {
            $flushNode();
            continue;
        }
        if (preg_match('/^(#{1,6})\s+(.+)$/u', $trimmed, $hm)) {
            $level = strlen($hm[1]);
            $headingText = trim(preg_replace('/[ \t]+#+[ \t]*$/u', '', $hm[2]) ?? $hm[2]);

            if ($level === 1) {
                $flushNode();
                $slug = chat_rag_slug($headingText);
                $stack = [[
                    'level' => 1,
                    'title' => $headingText,
                    'path' => '/' . $slug,
                ]];
                $nodeStartLine = $lineNum;
                $nodeEndLine = $lineNum;
                continue;
            }

            if ($stack === []) continue;

            $isDetailHeading = $level === 6
                || str_starts_with($headingText, '•')
                || (bool) preg_match('/^\(\d+\)/', $headingText)
                || ($level >= 5 && mb_strlen($headingText, 'UTF-8') > 95);

            if ($isDetailHeading) {
                $flushPara();
                if ($currentBlocks === []) $nodeStartLine = $lineNum;
                $currentBlocks[] = ['type' => 'heading', 'text' => $headingText];
                $nodeEndLine = $lineNum;
                continue;
            }

            $flushNode();
            while (count($stack) > 1 && $stack[array_key_last($stack)]['level'] >= $level) {
                array_pop($stack);
            }
            $parentPath = $stack[array_key_last($stack)]['path'];
            $seg = chat_rag_slug($headingText);
            $countKey = $parentPath . '/' . $seg;
            $siblingCounts[$countKey] = ($siblingCounts[$countKey] ?? 0) + 1;
            if ($siblingCounts[$countKey] > 1) {
                $seg .= '-' . $siblingCounts[$countKey];
            }
            $stack[] = [
                'level' => $level,
                'title' => $headingText,
                'path' => $parentPath . '/' . $seg,
            ];
            $nodeStartLine = $lineNum;
            $nodeEndLine = $lineNum;
            $currentBlocks[] = ['type' => 'heading', 'text' => $headingText];
            continue;
        }

        if ($stack === []) continue;

        if (preg_match('/^(?:[-•–]|\d+[.º)]\s*)/u', $trimmed)) {
            $flushPara();
            if ($currentBlocks === []) $nodeStartLine = $lineNum;
            $currentBlocks[] = ['type' => 'paragraph', 'text' => $trimmed];
            $nodeEndLine = $lineNum;
            continue;
        }

        if ($currentBlocks === [] && $paraBuffer === []) {
            $nodeStartLine = $lineNum;
        }
        $paraBuffer[] = $trimmed;
        $nodeEndLine = $lineNum;
    }
    $flushNode();

    $contexts = [];
    foreach ($rawNodes as $idx => $node) {
        $seq = $idx + 1;
        $publicId = sprintf('%s-E%06d', $prefix, $seq);
        $nodeStack = $node['stack'];
        $topic = $nodeStack[0]['title'];
        $leaf = $nodeStack[array_key_last($nodeStack)];
        $subTitles = array_slice(array_column($nodeStack, 'title'), 1);
        $subtopic = implode(' > ', $subTitles);
        $breadcrumb = implode(' > ', array_column($nodeStack, 'title'));
        $structuralPath = $leaf['path'];
        $depth = count($nodeStack);
        $sourceRef = sprintf('lines:%d-%d', $node['start_line'], $node['end_line']);
        $scope = 's_' . substr(hash('sha256', $topic), 0, 14);

        $textParts = [];
        foreach ($node['blocks'] as $b) {
            $textParts[] = $b['text'];
        }
        $organizedContent = implode("\n", $textParts);

        $embeddingText = chat_rag_structured_embedding_text([
            'structural_path' => $structuralPath,
            'breadcrumb' => $breadcrumb,
            'node_title' => $leaf['title'],
            'depth' => $depth,
            'source_reference' => $sourceRef,
            'organized_content' => $organizedContent,
        ]);
        chat_rag_guard_embedding_unit($publicId, $embeddingText);
        $contentHash = hash('sha256', $embeddingText);

        $contexts[] = [
            'seq' => $seq,
            'public_id' => $publicId,
            'structural_path' => $structuralPath,
            'breadcrumb' => $breadcrumb,
            'topic' => $topic,
            'subtopic' => $subtopic,
            'node_title' => $leaf['title'],
            'depth' => $depth,
            'source_reference' => $sourceRef,
            'scope' => $scope,
            'content_hash' => $contentHash,
            'organized_content' => $organizedContent,
            'embedding_text' => $embeddingText,
        ];
    }

    return $contexts;
}

function chat_openai_config(): array
{
    $config = chat_config();
    $key = trim((string) ($config['OPENAI_API_KEY'] ?? ''));
    $model = trim((string) ($config['OPENAI_EMBEDDING_MODEL'] ?? 'text-embedding-3-small'));
    $url = trim((string) ($config['OPENAI_EMBEDDING_URL'] ?? 'https://api.openai.com/v1/embeddings'));
    return [
        'key' => $key,
        'model' => $model !== '' ? $model : 'text-embedding-3-small',
        'url' => $url !== '' ? $url : 'https://api.openai.com/v1/embeddings',
    ];
}

function chat_openai_embeddings(array $inputs, int $timeout = 15): array
{
    if ($inputs === []) return [];
    $cfg = chat_openai_config();
    if ($cfg['key'] === '' || preg_match('/[\r\n]/', $cfg['key'])) {
        throw new ChatFailure('configuration', 503, 'OpenAI embeddings key is not configured.');
    }
    if (!in_array($cfg['url'], ['https://api.openai.com/v1/embeddings'], true)) {
        throw new ChatFailure('configuration', 503, 'Invalid embeddings URL.');
    }
    $curl = curl_init($cfg['url']);
    $body = '';
    $payload = json_encode(['model' => $cfg['model'], 'input' => array_values($inputs)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $cfg['key']],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_CONNECTTIMEOUT => min(8, $timeout),
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 10485760) return 0;
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    $result = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    if ($result === false || $status !== 200) {
        throw new ChatFailure('provider', 503, 'The embeddings service request failed.');
    }
    try {
        $decoded = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new ChatFailure('provider', 503, 'Invalid embeddings service response.');
    }
    $data = $decoded['data'] ?? null;
    if (!is_array($data) || count($data) !== count($inputs)) {
        throw new ChatFailure('provider', 503, 'Unexpected number of embeddings.');
    }
    usort($data, static fn(array $a, array $b): int => ($a['index'] ?? 0) <=> ($b['index'] ?? 0));
    $vectors = [];
    foreach ($data as $item) {
        $emb = $item['embedding'] ?? null;
        if (!is_array($emb) || $emb === []) {
            throw new ChatFailure('provider', 503, 'The provider returned an empty embedding.');
        }
        $vectors[] = array_map('floatval', $emb);
    }
    return $vectors;
}

function chat_rag_query_embedding(string $question, ?callable $embedder = null): ?array
{
    static $memCache = [];
    $cfg = chat_openai_config();
    $model = $cfg['model'];
    $cacheKey = hash('sha256', $model . "\0" . trim($question));
    if (isset($memCache[$cacheKey])) return $memCache[$cacheKey];

    if ($embedder === null && $cfg['key'] === '') return null;

    if ($embedder === null) {
        try {
            $db = chat_db();
            $db->exec('CREATE TABLE IF NOT EXISTS embedding_cache (cache_key TEXT PRIMARY KEY, vector TEXT NOT NULL, expires INTEGER NOT NULL)');
            $stmt = $db->prepare('SELECT vector, expires FROM embedding_cache WHERE cache_key = ?');
            $stmt->execute([$cacheKey]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && (int) $row['expires'] >= time()) {
                $vec = json_decode((string) $row['vector'], true);
                if (is_array($vec) && $vec !== []) {
                    return $memCache[$cacheKey] = array_map('floatval', $vec);
                }
            }
        } catch (Throwable) { /* Continue to the provider */ }
    }

    try {
        $fn = $embedder ?? 'chat_openai_embeddings';
        $result = $fn([$question], 10);
        $vec = $result[0] ?? null;
        if (!is_array($vec) || $vec === []) return null;
        $vec = array_map('floatval', $vec);
        $memCache[$cacheKey] = $vec;
        if ($embedder === null) {
            try {
                $db = chat_db();
                $db->exec('CREATE TABLE IF NOT EXISTS embedding_cache (cache_key TEXT PRIMARY KEY, vector TEXT NOT NULL, expires INTEGER NOT NULL)');
                $db->prepare('DELETE FROM embedding_cache WHERE expires < ?')->execute([time()]);
                $db->prepare('INSERT OR REPLACE INTO embedding_cache(cache_key, vector, expires) VALUES(?, ?, ?)')
                    ->execute([$cacheKey, json_encode($vec), time() + 604800]);
            } catch (Throwable) { /* Optional cache */ }
        }
        return $vec;
    } catch (Throwable) {
        return null;
    }
}

function chat_rag_cosine(array $a, array $b): float
{
    if (count($a) !== count($b)) return 0.0;
    $n = count($a);
    if ($n === 0) return 0.0;
    $dot = $na = $nb = 0.0;
    for ($i = 0; $i < $n; $i++) {
        $va = (float) $a[$i];
        $vb = (float) $b[$i];
        $dot += $va * $vb;
        $na += $va * $va;
        $nb += $vb * $vb;
    }
    if ($na <= 0.0 || $nb <= 0.0) return 0.0;
    return $dot / (sqrt($na) * sqrt($nb));
}

function chat_rag_build_index(?callable $embedder = null, ?array &$stats = null): array
{
    $contexts = chat_rag_contexts();
    $sourceHash = chat_knowledge_source()['hash'];
    $cfg = chat_openai_config();
    $targetModel = $embedder !== null ? 'custom' : $cfg['model'];

    $reusableVectors = [];
    foreach ([__DIR__ . '/rag-index.json', __DIR__ . '/runtime/rag-index.json'] as $existingPath) {
        if (!is_file($existingPath)) continue;
        $prev = json_decode((string) file_get_contents($existingPath), true);
        if (!is_array($prev) || ($prev['embedding_model'] ?? '') !== $targetModel) continue;
        foreach ($prev['evidences'] ?? [] as $ev) {
            if (isset($ev['content_hash'], $ev['vector']) && is_array($ev['vector']) && $ev['vector'] !== []) {
                $reusableVectors[$ev['content_hash']] = $ev['vector'];
            }
        }
    }

    $pendingIndexes = [];
    $pendingTexts = [];
    $vectorsByIdx = [];
    $reused = 0;

    foreach ($contexts as $idx => $ctx) {
        $ch = $ctx['content_hash'];
        if (isset($reusableVectors[$ch])) {
            $vectorsByIdx[$idx] = $reusableVectors[$ch];
            $reused++;
        } else {
            $pendingIndexes[] = $idx;
            $pendingTexts[] = $ctx['embedding_text'];
        }
    }

    $created = 0;
    if ($pendingTexts !== [] && ($embedder !== null || $cfg['key'] !== '')) {
        $fn = $embedder ?? 'chat_openai_embeddings';
        $newVectors = $fn($pendingTexts, 30);
        foreach ($pendingIndexes as $pos => $ctxIdx) {
            if (isset($newVectors[$pos])) {
                $vectorsByIdx[$ctxIdx] = $newVectors[$pos];
                $created++;
            }
        }
    }

    $evidences = [];
    $dimensions = 0;
    foreach ($contexts as $idx => $ctx) {
        $vec = $vectorsByIdx[$idx] ?? [];
        if ($dimensions === 0 && $vec !== []) {
            $dimensions = count($vec);
        }
        $evidences[] = [
            'public_id' => $ctx['public_id'],
            'structural_path' => $ctx['structural_path'],
            'breadcrumb' => $ctx['breadcrumb'],
            'depth' => $ctx['depth'],
            'node_title' => $ctx['node_title'],
            'source_reference' => $ctx['source_reference'],
            'scope' => $ctx['scope'],
            'content_hash' => $ctx['content_hash'],
            'organized_content' => $ctx['organized_content'],
            'vector' => $vec,
        ];
    }

    $stats = [
        'total' => count($contexts),
        'created' => $created,
        'reused' => $reused,
        'dimensions' => $dimensions,
        'model' => $targetModel,
    ];

    return [
        'version' => 4,
        'document' => chat_brand()['organization_name'],
        'source_hash' => $sourceHash,
        'embedding_model' => $dimensions > 0 ? $targetModel : '',
        'dimensions' => $dimensions,
        'evidences_count' => count($evidences),
        'evidences' => $evidences,
    ];
}

function chat_rag_index_matches(array $index): bool
{
    if (($index['version'] ?? null) !== 4 || ($index['source_hash'] ?? '') !== chat_knowledge_source()['hash']
        || !is_array($index['evidences'] ?? null) || count($index['evidences']) !== count(chat_rag_contexts())) return false;
    $config = chat_openai_config();
    $dimensions = $index['dimensions'] ?? 0;
    if (!is_int($dimensions) || $dimensions < 0) return false;
    if ($dimensions === 0 && $config['key'] !== '') return false;
    if ($dimensions > 0 && ($index['embedding_model'] ?? '') !== $config['model']) return false;
    foreach ($index['evidences'] as $evidence) {
        if (!is_array($evidence) || !is_array($evidence['vector'] ?? null) || count($evidence['vector']) !== $dimensions) return false;
    }
    return true;
}

function chat_rag_load_index(): ?array
{
    foreach ([__DIR__ . '/rag-index.json', __DIR__ . '/runtime/rag-index.json'] as $path) {
        if (!is_file($path)) continue;
        $loaded = json_decode((string) file_get_contents($path), true);
        if (is_array($loaded) && chat_rag_index_matches($loaded)) return $loaded;
    }
    return null;
}

function chat_rag_refresh_index(bool $force = false, ?array &$stats = null): array
{
    $lock = fopen(__DIR__ . '/runtime/rag-index.lock', 'c');
    if ($lock === false) throw new RuntimeException('Could not open the index lock.');
    $temporary = null;
    try {
        $deadline = microtime(true) + 8;
        while (!flock($lock, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $deadline) throw new RuntimeException('The evidence index is being updated. Try again shortly.');
            usleep(50000);
        }
        // Another request may have refreshed the index while this request waited.
        if (!$force && ($loaded = chat_rag_load_index()) !== null) return $loaded;
        $rebuilt = chat_rag_build_index(null, $stats);
        $json = json_encode($rebuilt, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        foreach ([__DIR__ . '/rag-index.json', __DIR__ . '/runtime/rag-index.json'] as $target) {
            if (!is_writable(dirname($target))) continue;
            $temporary = $target . '.' . bin2hex(random_bytes(8)) . '.tmp';
            if (@file_put_contents($temporary, $json, LOCK_EX) === strlen($json) && @rename($temporary, $target)) {
                $temporary = null;
                if ($target === __DIR__ . '/rag-index.json' && is_file(__DIR__ . '/runtime/rag-index.json')) {
                    @unlink(__DIR__ . '/runtime/rag-index.json');
                }
                return $rebuilt;
            }
            if (is_file($temporary)) @unlink($temporary);
            $temporary = null;
        }
        throw new RuntimeException('Could not write the evidence index. Check directory permissions.');
    } finally {
        if ($temporary !== null && is_file($temporary)) @unlink($temporary);
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function chat_rag_index(): array
{
    static $index;
    if ($index !== null) return $index;
    if (($loaded = chat_rag_load_index()) !== null) return $index = $loaded;
    try {
        return $index = chat_rag_refresh_index();
    } catch (Throwable) {
        return $index = chat_rag_build_index(static fn(array $t): array => []);
    }
}

function chat_rag_rank_contexts(string $question, ?array $context = null, ?callable $embedder = null): array
{
    $contexts = chat_rag_contexts();
    $index = chat_rag_index();
    $evidences = $index['evidences'] ?? [];
    $hasVectors = count($evidences) === count($contexts) && !empty($evidences[0]['vector']);
    $queryEmbedding = $hasVectors ? chat_rag_query_embedding($question, $embedder) : null;

    $scores = [];
    if ($queryEmbedding !== null) {
        foreach ($evidences as $i => $ev) {
            $scores[$i] = chat_rag_cosine($queryEmbedding, $ev['vector']);
        }
    } else {
        $qTerms = array_keys(chat_rag_scope_terms($question));
        foreach ($contexts as $i => $ctx) {
            $docTerms = array_keys(chat_rag_scope_terms($ctx['breadcrumb'] . ' ' . $ctx['organized_content']));
            $titleTerms = array_keys(chat_rag_scope_terms($ctx['breadcrumb']));
            $overlap = count(array_intersect($qTerms, $docTerms));
            $titleOverlap = count(array_intersect($qTerms, $titleTerms));
            $scores[$i] = ($overlap / max(1.0, sqrt(count($docTerms)))) + 0.35 * $titleOverlap;
        }
    }

    $activeTopic = $context['active']['topic'] ?? null;
    if (is_string($activeTopic) && $activeTopic !== '') {
        foreach ($contexts as $i => $ctx) {
            if ($ctx['scope'] === $activeTopic) {
                $scores[$i] += 0.03;
            }
        }
    }

    arsort($scores, SORT_NUMERIC);
    return $scores;
}
