<?php
// Registers the bot commands by language codes. Run once from the command line: php scripts/set-commands.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../env.php';

function set_command($commands, $language_code) {
    $data = json_encode([
        'commands' => $commands,
        'language_code' => $language_code,
    ]);

    $ch = curl_init('https://api.telegram.org/bot' . env('BOT_TOKEN') . '/setMyCommands');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS     => $data,
    ]);
    echo curl_exec($ch), PHP_EOL;
}

// English
set_command([
    ['command' => 'start', 'description' => 'Start the bot'],
    ['command' => 'search', 'description' => 'Search in SoundCloud'],
    ['command' => 'lang', 'description' => 'Change language']
], 'en');

// Persian
set_command([
  ['command' => 'start', 'description' => 'شروع جستجو در ساندکلود'],
  ['command' => 'search', 'description' => 'جستجو در ساندکلاد'],
  ['command' => 'lang', 'description' => 'تغییر زبان']
], 'fa');