<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !isset($argv[1])) exit(1);
$fixture=realpath($argv[1]);$work=realpath(dirname(__DIR__).'/work');
if($fixture===false||$work===false||!str_starts_with($fixture,$work.DIRECTORY_SEPARATOR))exit(1);
define('CHATBOX_IA',true);require $fixture.'/private/bootstrap.php';
$checks=0;
function continuity_check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);$checks++;echo 'PASS: '.$label.PHP_EOL;}
$stats=[];$index=chat_rag_build_index(static fn(array $texts):array=>array_fill(0,count($texts),[0.0,1.0]),$stats);
$index['embedding_model']=chat_openai_config()['model'];$index['evidences'][0]['vector']=[1.0,0.0];
file_put_contents($fixture.'/private/rag-index.json',json_encode($index,JSON_THROW_ON_ERROR));
$chat=bin2hex(random_bytes(16));chat_memory_touch($chat,'continuity-fixture',time(),time()+600);
$prefix=chat_brand()['evidence_prefix'];$olderId=$prefix.'-M000001';$previousId=$prefix.'-M000002';
chat_memory_store($chat,'first','My project color is emerald.',['kind'=>'answer','parts'=>[['type'=>'paragraph','text'=>'Emerald is your project color.']]]);
$previousQuestion='Now discuss deployment requirements.';$previousReply=str_repeat('The complete previous reply remains available. ',120);
chat_memory_store($chat,'second',$previousQuestion,['kind'=>'answer','parts'=>[['type'=>'paragraph','text'=>$previousReply]]]);
chat_memory_index_pending($chat,static function(array $texts):array{return array_map(static fn(string $text):array=>json_decode($text,true)['sequence_number']===1?[1.0,0.0]:[-1.0,0.0],$texts);});
$rawMemory=chat_memory_retrieve($chat,'What was my project color?',static fn(array $texts):array=>[[1.0,0.0]]);
continuity_check(isset($rawMemory[$previousId],$rawMemory[$olderId]),'Immediate predecessor survives even when its semantic similarity is negative');
continuity_check($rawMemory[$previousId]['recency_level']===1&&$rawMemory[$olderId]['recency_level']===2,'Recency levels reflect actual round distance');
$previous=chat_memory_previous($chat);$contextual=chat_context_retrieval_question('What is required now?',$previous);
$decoded=json_decode($contextual,true,32,JSON_THROW_ON_ERROR);
continuity_check($decoded['current_question']==='What is required now?'&&$decoded['previous_interaction']['visitor']===$previousQuestion&&$decoded['previous_interaction']['assistant']===$previousReply,'Contextual retrieval contains the unmodified question and complete previous round');
$seen=[];$embedder=static function(array $texts)use(&$seen):array{$seen[]=$texts[0];return [str_starts_with($texts[0],'{')?[0.0,1.0]:[1.0,0.0]];};
$retrieved=chat_eva_retrieve('What is required now?',null,$embedder,$contextual);
continuity_check(isset($retrieved['context_selection_analysis'])&&count($retrieved['evidences'])===count($index['evidences']),'Current and contextual searches are selected independently then deduplicated without mixing scores');
continuity_check(isset($retrieved['evidences'][$index['evidences'][0]['public_id']]),'A contextual search cannot remove the standalone current-question result');
$calls=0;$transport=static function(array $payload)use(&$calls,$previousId,$previousQuestion,$previousReply):array{
    $calls++;$review=str_contains($payload['messages'][0]['content'],'INDEPENDENT_SEMANTIC_REVIEWER')||str_contains($payload['messages'][0]['content'],'VALIDADOR_SEMANTICO_INDEPENDENTE');
    $raw=$payload['messages'][1]['content'];$input=json_decode(substr($raw,strpos($raw,'{')),true,32,JSON_THROW_ON_ERROR);
    if($review){$records=$input['conversation_evidences']??$input['evidencias_conversacionais'];$previous=array_values(array_filter($records,static fn(array $e):bool=>$e['public_id']===$previousId))[0]??null;}
    else{$previous=$input['previous_interaction'];continuity_check(!in_array($previousId,array_column($input['conversation_evidences'],'public_id'),true),'Mandatory previous round is not duplicated in older retrieved memory');}
    $content=json_decode($previous['content']??'{}',true);
    continuity_check(($content['user']??null)===$previousQuestion&&($content['assistant']??null)===$previousReply&&$previous['recency_level']===1,'Complete level-1 round reaches '.($review?'review':'generation'));
    $value=$review?['verdict'=>'accept','reason'=>'supported']:['status'=>'answer','answer'=>'The previous discussion concerned deployment. ['.$previousId.']','used_evidence_ids'=>[$previousId],'clarification_ids'=>[]];
    return ['choices'=>[['finish_reason'=>'stop','message'=>['content'=>json_encode($value,JSON_THROW_ON_ERROR)]]]];
};
$context=null;$answer=chat_eva_answer('What is required now?',[],$transport,null,$context,$embedder,$chat);
continuity_check($answer['kind']==='answer'&&$calls===2,'Contextual memory answer passes generation and independent review');
chat_memory_delete($chat,'continuity-fixture');
echo "All $checks continuity checks passed.\n";
