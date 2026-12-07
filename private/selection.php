<?php
declare(strict_types=1);
if (!defined('CHATBOX_IA')) { http_response_code(404); exit; }

// Single-corpus equivalent of the core's initial, primary and global stages.
// No fixed cardinality is allowed to replace a statistical boundary.
function chat_eva_select(array $population): array
{
    $boundary = chat_eva_kappa($population);
    $initial = chat_eva_cie($boundary['selected']);
    $firstStage = $initial['core'] !== [] ? $initial['core'] : $initial['convergence'];
    $primaryBoundary = chat_eva_kappa($firstStage);
    $primary = chat_eva_cie($primaryBoundary['selected']);
    $localNucleus = $primary['core'] !== [] ? $primary['core'] : $primary['convergence'];
    $global = chat_eva_cie($localNucleus);
    // Later stages determine priority, not renewed eligibility for the same source.
    $priorityIndexes = array_column(array_merge($global['core'], $global['convergence']), 'index');
    $support = array_values(array_filter(array_merge($initial['core'], $initial['convergence']),
        static fn(array $candidate): bool => !in_array($candidate['index'], $priorityIndexes, true)));
    return [
        'boundary' => $boundary,
        'initial' => $initial,
        'primary_boundary' => $primaryBoundary,
        'primary' => $primary,
        'global' => $global,
        'core' => $global['core'],
        'convergence' => $global['convergence'],
        'context' => $support,
    ];
}

