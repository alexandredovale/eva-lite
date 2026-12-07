<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || count($argv) !== 4) exit(1);
$fixture = realpath($argv[1]);
$work = realpath(dirname(__DIR__) . '/work');
if ($fixture === false || $work === false || !str_starts_with($fixture, $work . DIRECTORY_SEPARATOR)) exit(1);
define('CHATBOX_IA', true);
require $fixture . '/private/bootstrap.php';
chat_memory_scope($argv[2]);
$id = chat_memory_store($argv[2], $argv[3], 'Concurrent fixture request', ['kind' => 'answer', 'parts' => [['type' => 'paragraph', 'text' => 'A single stored result.']]]);
echo $id;
