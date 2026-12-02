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

Die Sitemap jeder Site-Sprache liegt unter `<Sprach-Basis>/sitemap.xml`;
ein Sitemap-Index wird aufgelöst. Schlägt eine Sitemap fehl, bleiben die
gespeicherten URLs dieser Sprache unverändert. URLs fremder Hosts werden
nie übernommen.

| Befehl | Aufgabe |
|---|---|
| `crawler:sync` | URLs mit den Sitemaps abgleichen (nächtlich) |
| `crawler:invalidate` | URLs wieder fällig machen (`--page`, `--priority`) |
| `crawler:run` | fällige URLs abrufen (`--limit`, `--concurrency`, `--max-time`) |
| `crawler:report` | Zustand und Bericht eines Laufs (`--run`, `--failing`) |

Beide Befehle kennen `--site` und `--language`; `crawler:invalidate`
zusätzlich `--source` (`manual`, `deploy`, `flush`, `change`, `sync`) und
`--sync` (vorher abgleichen).

| Event | Zeitpunkt |
|---|---|
| `ModifyUrlsEvent` | vor dem Speichern der Sitemap-URLs einer Sprache |
| `BeforeUrlCrawledEvent` | vor jedem Abruf: Optionen ändern, URL überspringen |
| `AfterUrlCrawledEvent` | nach jedem Abruf: Ergebnis und Response |
| `AfterCrawlCompletedEvent` | Lauf abgeschlossen: Bericht (z. B. für Mails) |

`crawler:run` läuft jede Minute über den Scheduler (Task „Execute console
commands“, z. B. `crawler:run --limit=100 --max-time=50`). Ein zweiter Lauf
beendet sich sofort (Lock). Netzwerkfehler, 5xx und 429 werden nach 1, 5
und 15 Minuten wiederholt (`maxAttempts`); alle anderen Antworten gelten
bis zum nächsten `maxAge` als erledigt. Weiterleitungen werden nicht
verfolgt.

## Auslöser

Auslöser machen URLs nur fällig; abgerufen wird immer von `crawler:run`.

| Auslöser | Wirkung | Option |
|---|---|---|
| `cache:warmup` (Deploy, `bin/update-system.sh`) | Sitemaps abgleichen, alles fällig | `triggerCacheWarmup` |
| `cache:flush` (CLI) | Sitemaps abgleichen, alles fällig | `triggerCacheFlush` |
| Backend „Alle Caches“ / „Seitencache leeren“ | alles fällig | `triggerBackend` |
| Speichern eines Datensatzes, Cache einer Seite leeren | URLs der Seite fällig, vorrangig | `triggerBackend` |

Für das Backend gibt es in TYPO3 v14 kein PSR-14-Event; die Extension nutzt
den DataHandler-Hook `clearCachePostProc` (`ext_localconf.php`). Fehler der
Auslöser werden geloggt (Kanal `ps14_crawler`) und brechen weder Deploy noch
Speichern ab.

## Scheduler

Zwei Tasks vom Typ „Execute console commands“:

| Befehl | Häufigkeit (Cron) |
|---|---|
| `crawler:run --limit=100 --max-time=50` | jede Minute (`* * * * *`) |
| `crawler:sync` | nächtlich (`0 3 * * *`) |

Der Scheduler selbst muss per Cron jede Minute laufen
(`vendor/bin/typo3 scheduler:run`).

## Bericht

Jeder Auslöser startet einen Lauf. Sind alle seine URLs abgerufen, schreibt
`crawler:run` den Bericht:

- **Backend, Modul „Log“**: ein Eintrag je Lauf (Kanal `ps14_crawler`,
  Warnung, wenn URLs nicht mit 2xx antworten oder neue Fehler in `sys_log`
  stehen).
- **Logdatei** `var/log/typo3_ps14_crawler_<hash>.log`: Zusammenfassung,
  jede fehlerhafte URL, die gruppierten `sys_log`-Fehler und die Fehler
  der übrigen Logdateien.
- **CLI** `crawler:report`: Gesamtzustand und der letzte Lauf mit allen
  fehlerhaften URLs, den langsamsten URLs, den `sys_log`-Fehlern und den
  Warnungen/Fehlern der Logdateien seit Laufbeginn (aus allen Quellen,
  nicht nur vom Crawler).

Logdateien: ausgewertet werden `var/log/typo3_*.log` (Level `WARNING` und
höher, gruppiert nach Level, Komponente und Meldung). Viele Fehler landen
nur dort, nicht in `sys_log` (z. B. defekte Speicher, fehlende Locales).
Ausgelassen werden die eigene Logdatei und die PHP-Warnungen des
Error-Handlers, die bereits in `sys_log` gezählt sind.

Abgeschlossene Läufe werden nach 30 Tagen gelöscht.

## Basic Auth

Geschützte Instanzen (z. B. Staging): Zugangsdaten nur in `.env`.

```dotenv
PS14_CRAWLER_AUTH=user:password
```

Getrennt wird am ersten Doppelpunkt (das Passwort darf Doppelpunkte
enthalten). Die Zugangsdaten werden bei Sitemap- und Seitenabrufen nur
gesendet, wenn Benutzer und Passwort gesetzt sind.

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
