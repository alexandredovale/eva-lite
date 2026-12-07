<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
define('CHATBOX_IA',true);require dirname(__DIR__).'/private/eva.php';
$cases=json_decode((string)file_get_contents(__DIR__.'/fixtures/selection-regression.json'),true,512,JSON_THROW_ON_ERROR);
foreach($cases as $case){
    $selection=chat_eva_select($case['population']);
    $available=array_column([...$selection['core'],...$selection['convergence'],...$selection['context']],'index');
    if(array_diff($case['expected'],$available)!==[])throw new RuntimeException('Requested source evidence was lost: '.$case['case']);
    $strict=array_column([...$selection['global']['core'],...$selection['global']['convergence']],'index');
    if(array_intersect($strict,array_column($selection['context'],'index'))!==[])throw new RuntimeException('Supporting context was promoted into global statistical regions.');
}
echo 'PASS: '.count($cases)." captured retrieval distributions preserve the requested source evidence without changing statistical boundaries.\n";
