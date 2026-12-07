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
    return [
        'boundary' => $boundary,
        'initial' => $initial,
        'primary_boundary' => $primaryBoundary,
        'primary' => $primary,
        'global' => $global,
        'core' => $global['core'],
        'convergence' => $global['convergence'],
    ];
}

