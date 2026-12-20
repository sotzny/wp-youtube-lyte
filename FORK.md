# Fork: WP YouTube Lyte (sotzny)

Fork von [WP YouTube Lyte](https://wordpress.org/plugins/wp-youtube-lyte/) von Frank Goossens (futtta), Lizenz GPLv3.

## Upstream

- SVN (WordPress.org): https://plugins.trac.wordpress.org/browser/wp-youtube-lyte/
- GitHub: https://github.com/futtta/wp-youtube-lyte

| | Stand |
|---|---|
| Basis-Commit (futtta/wp-youtube-lyte, `main`) | `d9bbfc0` (2026-12-14, 1.7.33-github) |
| WordPress.org-Release zum Zeitpunkt des Forks | 1.7.32 |
| Fork-Version | 1.7.33-sotzny.1 |

Beim Übernehmen neuer Upstream-Stände diese Tabelle mitpflegen.

## Änderungen gegenüber Upstream

**Keine Updates von WordPress.org.** Der Header `Update URI` zeigt auf dieses Repo, zusätzlich entfernen zwei Filter
(`site_transient_update_plugins`, `auto_update_plugin`) das Plugin aus der Update-Liste. Sonst würde ein (Auto-)Update den Fork überschreiben.

**YouTube-API (`lyte_get_YT_resp`)**

- API-Fehler werden gemerkt statt bei jedem Seitenaufruf wiederholt: 400/404 pro Video 30 min, 403 (Key/Quota) global 30 min,
  Timeouts/429/5xx global 5 min. Filter: `lyte_ytapi_error_gracetime` (Sekunden, `0` schaltet ab).
- Timeout im Seitenaufruf 3 s statt 5 s (Cron/Admin 10 s). Filter: `lyte_ytapi_timeout`.
- Abgelaufene Einträge (Standard 2 Monate) werden sofort weiter ausgeliefert und per WP-Cron (`lyte_refresh_yt_cache`) erneuert.
  Schlägt das fehl, bleibt der alte Stand und es wird am Folgetag erneut versucht. Filter: `lyte_ytapi_async_refresh` (`false` = altes Verhalten).
- Jede Antwort ungleich HTTP 200 gilt als Fehler und wird nicht mehr als „leeres Video“ für 2 Monate gespeichert.

**Option `lyte_cache_index`**

- Wird nur noch geschrieben, wenn ein Post tatsächlich einen neuen Cache-Key bekommt, und ist nicht mehr autoloaded
  (einmalige Umstellung beim Versionswechsel, benötigt WordPress 6.4+).

**Dateisystem**

- Die Marker-Dateien in `wp-content/cache/lyteCache` werden im Frontend nur noch geprüft, wenn das Verzeichnis fehlt.
  Die vollständige Prüfung läuft bei jedem Admin-Request. Wer `lyte_filter_local_thumb_doublecheck` oder
  `lyte_filter_disable_thumb_fallback` per Code umstellt, muss danach einmal das Backend aufrufen.

**Thumbnail-Proxy (`lyteCache.php`)**

- `Last-Modified` stimmt jetzt (vorher immer 1970), bedingte Requests bekommen `304` ohne Dateizugriff.
- Lebensdauer eines Thumbnails 7 statt 3 Tage, einstellbar über `LYTE_CACHE_THUMB_LIFETIME` in `lyteCache-config.php`.
- Schlägt das Neuladen fehl, wird die alte Datei weiter ausgeliefert und erst nach einer Stunde erneut versucht.
- Optional: `define( 'LYTE_STATIC_THUMBS', true );` in `wp-config.php` (oder Filter `lyte_filter_static_thumb`) verlinkt bereits
  gecachte Thumbnails direkt als statische Datei unter `wp-content/cache/lyteCache/`, ohne PHP. Standard ist aus, weil ein
  Seiten-Cache dann auf Dateien zeigen kann, die inzwischen gelöscht wurden (z. B. nach „Cache leeren“).
