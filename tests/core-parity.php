<?php
declare(strict_types=1);
// Optional maintainer check against an actual local EVA checkout; no configuration is loaded.
// php tests/core-parity.php C:/path/to/eva
if (PHP_SAPI !== 'cli' || !isset($argv[1])) exit(1);
$core = realpath($argv[1]);
if ($core === false || !is_dir($core . '/app/Application/Query')) exit(1);
spl_autoload_register(static function (string $class) use ($core): void {
    if (!str_starts_with($class, 'Eva\\')) return;
    $path = $core . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($path)) require $path;
});
define('CHATBOX_IA', true);
require dirname(__DIR__) . '/private/eva.php';
$detector = new Eva\Application\Query\QueryLocalKappaDetector();
$engine = new Eva\Application\Query\ContextIntelligenceEngine();
$cases = [[], [0.9], [0.9, 0.4], array_fill(0, 25, 0.5), array_fill(0, 15, 0.0), [0.99, 0.75, 0.74, 0.73, 0.72, 0.71], [1.0, 1.0, -1.0], [-0.1, -0.2, -0.3], [0.95, 0.93, 0.91, 0.89, 0.87, 0.65, 0.64, 0.63, 0.62]];
mt_srand(20261207);
for ($round = 0; $round < 300; $round++) {
    $scores = [];
    for ($i = 0; $i < $round % 101; $i++) $scores[] = mt_rand(-1000000, 1000000) / 1000000;
    rsort($scores, SORT_NUMERIC);
    $cases[] = $scores;
}
$ids = static fn(array $items): array => array_column($items, 'evidenceId');
$liteIds = static fn(array $items): array => array_column($items, 'index');
foreach ($cases as $case => $scores) {
    $population = $candidates = [];
    foreach ($scores as $i => $score) {
        $population[] = ['index' => $i + 1, 'similarity' => $score];
        $candidates[] = new Eva\Application\Query\ContextCandidate($i + 1, sprintf('EVA-E%06d', $i + 1), 'primary', 'node_content', $score);
    }
    $lite = chat_eva_select($population);
    foreach ([['boundary', 'initial'], ['primary_boundary', 'primary']] as [$boundaryKey, $cieKey]) {
        $boundary = $detector->analyze($candidates);
        $analysis = $engine->analyze($boundary->selectedCandidates);
        if ($lite[$boundaryKey]['status'] !== $boundary->status || $lite[$boundaryKey]['kappa'] !== $boundary->kappa || $liteIds($lite[$boundaryKey]['selected']) !== $ids($boundary->selectedCandidates)) throw new RuntimeException("Kappa parity failed at case $case, $boundaryKey.");
        foreach (['core' => 'coreCandidates', 'convergence' => 'convergenceCandidates', 'discarded' => 'discardedCandidates'] as $key => $property) if ($liteIds($lite[$cieKey][$key]) !== $ids($analysis->$property)) throw new RuntimeException("CIE parity failed at case $case, $cieKey.");
        if (abs($lite[$cieKey]['mean'] - $analysis->mean) > 1e-12 || abs($lite[$cieKey]['standard_deviation'] - $analysis->standardDeviation) > 1e-12 || $lite[$cieKey]['coefficient_of_variation'] !== $analysis->coefficientOfVariation) throw new RuntimeException("CIE metrics differ at case $case.");
        $candidates = $analysis->selectedCandidates;
    }
    $global = $engine->analyze($candidates);
    if ($liteIds($lite['core']) !== $ids($global->coreCandidates) || $liteIds($lite['convergence']) !== $ids($global->convergenceCandidates)) throw new RuntimeException("Global selection differs at case $case.");
    $initial=$engine->analyze($detector->analyze(array_map(static fn(array $c):Eva\Application\Query\ContextCandidate=>new Eva\Application\Query\ContextCandidate($c['index'],sprintf('EVA-E%06d',$c['index']),'primary','node_content',$c['similarity']),$population))->selectedCandidates);
    $admitted=$ids([...$initial->coreCandidates,...$initial->convergenceCandidates]);
    $available=$liteIds([...$lite['core'],...$lite['convergence'],...$lite['context']]);
    sort($admitted);sort($available);
    if($admitted!==$available)throw new RuntimeException("Admitted context was lost at case $case.");
}
echo 'PASS: ' . count($cases) . " distributions match the actual EVA core in initial/primary Kappa, CIE boundaries and final global selection.\n";
