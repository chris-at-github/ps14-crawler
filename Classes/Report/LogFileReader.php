<?php

declare(strict_types=1);

namespace Ps14\Crawler\Report;

use TYPO3\CMS\Core\Core\Environment;

/**
 * Reads warnings and errors of the TYPO3 log files (var/log/typo3_*.log)
 * written during a run. Many errors only end up there, not in sys_log
 * (e.g. failing file storages, missing locales).
 *
 * Left out: the crawler's own log file and PHP warnings of the error
 * handler — those are also written to sys_log and already counted there.
 */
final readonly class LogFileReader
{
    private const array LEVELS = ['WARNING', 'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'];
    private const array IGNORED_COMPONENTS = ['ps14.crawler', 'TYPO3.CMS.Core.Error.ErrorHandler'];
    private const string LINE_PATTERN = '/^(\w{3}, \d{2} \w{3} \d{4} \d{2}:\d{2}:\d{2} [+-]\d{4}) \[(\w+)\] request="[^"]*" component="([^"]*)": (.*)$/';

    /**
     * @return array{count: int, errors: list<array{message: string, count: int}>} grouped by level, component and message
     */
    public function findErrors(int $since, ?int $until = null, int $limit = 10): array
    {
        $grouped = [];
        $count = 0;

        foreach ($this->getFiles($since) as $file) {
            $handle = fopen($file, 'rb');

            if ($handle === false) {
                continue;
            }

            while (($line = fgets($handle)) !== false) {
                $entry = $this->parse($line, $since, $until);

                if ($entry !== null) {
                    $grouped[$entry] = ($grouped[$entry] ?? 0) + 1;
                    $count++;
                }
            }

            fclose($handle);
        }

        arsort($grouped);
        $errors = [];

        foreach (array_slice($grouped, 0, $limit, true) as $message => $entryCount) {
            $errors[] = ['message' => (string)$message, 'count' => $entryCount];
        }

        return ['count' => $count, 'errors' => $errors];
    }

    /**
     * @return list<string> log files changed since the timestamp
     */
    private function getFiles(int $since): array
    {
        $files = glob(Environment::getVarPath() . '/log/typo3_*.log') ?: [];

        return array_values(array_filter(
            $files,
            static fn(string $file): bool => !str_contains(basename($file), 'ps14_crawler') && (int)filemtime($file) >= $since,
        ));
    }

    /**
     * @return string|null normalized "[LEVEL] component: message" of a relevant line
     */
    private function parse(string $line, int $since, ?int $until): ?string
    {
        // Cheap pre-check before the regular expression: only regular log lines
        if (!str_contains($line, '] request=') || preg_match(self::LINE_PATTERN, rtrim($line), $matches) !== 1) {
            return null;
        }

        [, $date, $level, $component, $message] = $matches;

        if (!in_array($level, self::LEVELS, true) || in_array($component, self::IGNORED_COMPONENTS, true)) {
            return null;
        }

        $time = \DateTimeImmutable::createFromFormat('D, d M Y H:i:s O', $date);

        if ($time === false || $time->getTimestamp() < $since || ($until !== null && $time->getTimestamp() > $until)) {
            return null;
        }

        // Without the context data and with release numbers unified, so equal errors are grouped
        $message = preg_replace('/ - \{.*\}$/', '', $message) ?? $message;
        $message = preg_replace('#/releases/\d+/#', '/releases/*/', $message) ?? $message;

        return mb_substr(sprintf('[%s] %s: %s', $level, $component, $message), 0, 300);
    }
}
