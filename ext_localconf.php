<?php

declare(strict_types=1);

use Ps14\Crawler\Hook\ClearCacheHook;
use Psr\Log\LogLevel;
use TYPO3\CMS\Core\Log\Writer\FileWriter;

defined('TYPO3') or die();

// No PSR-14 event for backend cache clearing in TYPO3 v14
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['clearCachePostProc']['ps14_crawler']
    = ClearCacheHook::class . '->clearCachePostProc';

// Own log file var/log/typo3_ps14_crawler_<hash>.log (triggers, run reports)
// The channel ps14_crawler is resolved as component ps14.crawler
$GLOBALS['TYPO3_CONF_VARS']['LOG']['ps14']['crawler']['writerConfiguration'] ??= [
    LogLevel::INFO => [
        FileWriter::class => ['logFileInfix' => 'ps14_crawler'],
    ],
];
