<?php
declare(strict_types=1);
// Fresh isolated processes prevent the runtime index cache from masking a fixture change.
if (PHP_SAPI !== 'cli' || !isset($argv[1], $argv[2])) exit(1);
$fixture = realpath($argv[1]);
$work = realpath(dirname(__DIR__) . '/work');
if ($fixture === false || $work === false || !str_starts_with($fixture, $work . DIRECTORY_SEPARATOR)) exit(1);
define('CHATBOX_IA', true);
require $fixture . '/private/bootstrap.php';
$mode = $argv[2];
$stats = [];
$index = chat_rag_build_index(static fn(array $texts): array => array_fill(0, count($texts), [1.0, 0.0]), $stats);
$index['embedding_model'] = chat_openai_config()['model'];
foreach ($index['evidences'] as $i => &$evidence) $evidence['vector'] = $mode === 'single' && $i > 0 ? [0.0, 1.0] : [1.0, 0.0];
unset($evidence);
file_put_contents($fixture . '/private/rag-index.json', json_encode($index, JSON_THROW_ON_ERROR));
$embedding = static fn(array $texts): array => [[1.0, 0.0]];
$result = chat_eva_retrieve('Quasar spectral matrix', null, $embedding);
$expected = $mode === 'single' ? 1 : count($index['evidences']);
if (count($result['evidences']) !== $expected || ($mode === 'flat' && $expected <= 8)) throw new RuntimeException('Cardinality was replaced by a fixed evidence count.');
foreach (['initial', 'primary', 'global'] as $stage) if (!isset($result['selection_analysis'][$stage])) throw new RuntimeException('A core statistical stage is absent.');
$context = ['active' => ['topic' => chat_rag_contexts()[array_key_last(chat_rag_contexts())]['scope']]];
if (chat_eva_retrieve('Quasar spectral matrix', $context, $embedding)['available_evidence_ids'] !== $result['available_evidence_ids']) throw new RuntimeException('Topic memory changed the statistical population.');
if ($mode === 'single') {
    $lastId = $index['evidences'][array_key_last($index['evidences'])]['public_id'];
    $direct = chat_eva_retrieve('Explain ' . $lastId, null, $embedding);
    if (!isset($direct['evidences'][$lastId]) || count($direct['evidences']) !== 2) throw new RuntimeException('Explicit references must survive alongside statistical results.');
}
$calls = 0;
$transport = static function (array $payload) use (&$calls, $expected, $result): array {
    $calls++;
    if (str_contains($payload['messages'][0]['content'], 'INDEPENDENT_SEMANTIC_REVIEWER') || str_contains($payload['messages'][0]['content'], 'VALIDADOR_SEMANTICO_INDEPENDENTE')) {
        $value = ['verdict' => 'accept', 'reason' => 'supported'];
    } else {
        $raw = $payload['messages'][1]['content'];
        $input = json_decode(substr($raw, strpos($raw, '{')), true, 32, JSON_THROW_ON_ERROR);
        if (count($input['primary_evidences']) !== $expected || isset($input['recent_turns'])) throw new RuntimeException('Prompt assembly changed the elected population.');
        $id = $result['available_evidence_ids'][0];
        $value = ['status' => 'answer', 'answer' => "The selected source is available. [$id]", 'used_evidence_ids' => [$id], 'clarification_ids' => []];
    }
    return ['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode($value, JSON_THROW_ON_ERROR)]]]];
};
$context = null;
$answer = chat_eva_answer('Quasar spectral matrix', [], $transport, null, $context, $embedding);
if ($answer['kind'] !== 'answer' || $calls !== 2) throw new RuntimeException('Full generation/review path failed.');
echo "PASS: $mode document retrieval keeps exactly $expected selected records, with no padding or Top-k cap.\n";
