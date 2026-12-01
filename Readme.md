# Ps14 Crawler

Ruft alle URLs der XML-Sitemaps gedrosselt ab, um den Seitencache warm zu
halten, und meldet Fehler (Nicht-200, neue `sys_log`-Fehler).

## Funktionen

| Bestandteil | Aufgabe |
|---|---|
| Tabelle `tx_ps14crawler_url` | eine Zeile je Sitemap-URL mit `last_crawled_at` |
| Tabelle `tx_ps14crawler_run` | ein Lauf je Auslöser (Deploy, Flush, Änderung) |

Eine URL ist fällig, wenn `last_crawled_at` leer oder älter als `maxAge`
ist. Abgearbeitet wird nach Priorität (geänderte Seiten zuerst) und dann
nach dem ältesten Abruf.

Befehle, Auslöser und Events folgen (siehe Plan `docs/plans/crawler.md`
im Hauptrepo).

## Installation

```bash
composer require ps14/ps14_crawler
vendor/bin/typo3 extension:setup -e ps14_crawler
```

## Konfiguration

Extension-Konfiguration (Einstellungen → Extension-Konfiguration):

| Option | Standard | Wirkung |
|---|---|---|
| `maxAge` | `24` | Stunden bis zum erneuten Abruf |
| `concurrency` | `2` | gleichzeitige Anfragen |
| `delay` | `250` | Pause zwischen Anfragen (ms) |
| `timeout` | `30` | Timeout je Anfrage (s) |
| `maxAttempts` | `3` | Versuche je URL |
| `userAgent` | `ps14_crawler` | User-Agent der Anfragen |
| `triggerCacheWarmup` | an | nach `cache:warmup` alles fällig |
| `triggerCacheFlush` | aus | nach `cache:flush` alles fällig |
| `triggerBackend` | an | Cache leeren im Backend macht fällig |
