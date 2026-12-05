<?php

declare(strict_types=1);

// EGOR-80: Hub texts follow the PBX web interface language, never the console one.
//
// Core's CLI processes translate into SSHLanguage unless PREFERRED_LANG_WEB is set before 'language',
// 'messages' or 'translation' is first resolved (Core LanguageProvider::getLanguageForCli()). The
// 'messages' service is shared and reads the language once per process, so the delivery worker must set
// the flag as the very first statement of start(), and no other worker may resolve translations on its
// own without the same flag. The README tells the administrator to restart the workers after a change.

require __DIR__ . '/support/bootstrap.php';

$root = dirname(__DIR__);
$delivery = (string)file_get_contents($root . '/bin/WorkerMessengerHubDelivery.php');

$startAt = strpos($delivery, 'public function start(array $argv): void');
check($startAt !== false, 'delivery: start() found');

// Comments and whitespace removed, so only the first real statement is compared.
$body = substr($delivery, (int)$startAt);
$body = (string)preg_replace('#^\s*//[^\n]*$#m', '', $body);
$body = (string)preg_replace('/\s+/', '', $body);
check(
    str_starts_with($body, 'publicfunctionstart(array$argv):void{self::preferInterfaceLanguage();'),
    'delivery: preferInterfaceLanguage() is the very first statement of start()'
);

check(
    preg_match('/private static function preferInterfaceLanguage\(\): void/', $delivery) === 1
    && str_contains($delivery, 'LanguageProvider::PREFERRED_LANG_WEB'),
    'delivery: preferInterfaceLanguage() sets Core\'s PREFERRED_LANG_WEB flag'
);

// Only the delivery worker renders texts; a new worker that does needs the same flag.
$needles = ["getShared('translation')", 'CoreTexts', 'TranslationProvider::translate', 'Util::translate'];
$resolving = [];
foreach (glob($root . '/bin/WorkerMessengerHub*.php') ?: [] as $file) {
    if (basename($file) === 'WorkerMessengerHubDelivery.php') {
        continue;
    }
    $code = (string)file_get_contents($file);
    foreach ($needles as $needle) {
        if (str_contains($code, $needle)) {
            $resolving[] = basename($file) . ': ' . $needle;
        }
    }
}
check($resolving === [], 'no other worker resolves translations: ' . implode(', ', $resolving));

check(
    str_contains((string)file_get_contents($root . '/README.ru.md'), 'перезапустите воркеры')
    && str_contains((string)file_get_contents($root . '/README.md'), 'restart the Hub workers'),
    'README (en/ru) tells to restart the workers after an interface language change'
);

finish('worker language contract checks passed');
