# Fork: WP YouTube Lyte (sotzny)

Fork von [WP YouTube Lyte](https://wordpress.org/plugins/wp-youtube-lyte/) von Frank Goossens (futtta), Lizenz GPLv3.

## Upstream

- SVN (WordPress.org): https://plugins.trac.wordpress.org/browser/wp-youtube-lyte/
- GitHub: https://github.com/futtta/wp-youtube-lyte

| | Stand |
|---|---|
| Basis-Commit (futtta/wp-youtube-lyte, `main`) | `04e5752` (2026-12-23, 1.8.0-github) |
| WordPress.org-Release, auf dem der Fork steht | 1.8.0 |
| Fork-Version | 1.8.0-sotzny.1 |

Beim Übernehmen neuer Upstream-Stände diese Tabelle mitpflegen.

Verlauf: angelegt auf `d9bbfc0` (2026-12-14, 1.7.33-github, WordPress.org 1.7.32); am 2027-01-01 Upstream 1.8.0 (`04e5752`) per Merge übernommen.

## Releases

Für jede neue `Version:` im Plugin-Header legt der Workflow `.github/workflows/release-zip.yml` automatisch ein Release `v<Version>`
mit installierbarem ZIP an. Das jeweils neueste liegt immer unter
https://github.com/sotzny/wp-youtube-lyte/releases/latest/download/wp-youtube-lyte.zip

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

## Upstream 1.8.0 übernommen (1.8.0-sotzny.1)

Von Upstream kommen YouTube Shorts (`/shorts/`-Links und hochformatige iframes werden als Hochformat-Player ausgegeben),
der Videotitel als `title` am iframe, ein FAQ-Eintrag und „Tested up to 7.2“. Beim Zusammenführen bewusst anders als Upstream:

- `lyteCache.php`: Die strengere URL-Prüfung des Forks bleibt, Upstreams eigene Backslash-/Userinfo-Prüfung ist darin enthalten.
  Übernommen wurde, dass `origThumbUrl` nicht mehr ein zweites Mal dekodiert wird (`urldecode()` entfällt).
- `lyte_get_YT_resp`: Upstream belegt die Ergebnis-Schlüssel nur noch direkt vor dem Auswerten einer erfolgreichen API-Antwort vor.
  Im Fork kann die Funktion auch mit leerem oder altem Cache zurückkehren (Backoff, Fehler, Hintergrund-Refresh), deshalb bleibt die
  Schleife am Funktionsende, die fehlende Schlüssel ergänzt.
- `lyte/lyte.js`, `lyte/lyte-min.js`: Der Titel wird vor dem Einsetzen in den iframe-HTML-String escaped (`"` und `<`). Upstream setzt ihn roh ein;
  das geht nur gut, solange der Titel serverseitig doppelt kodiert ankommt. `lyte-min.js` wurde dafür von Hand angepasst und ist nicht
  mehr identisch mit Upstreams Minifikat.

## Security-Härtung (1.7.33-sotzny.2)

**Thumbnail-Proxy (`lyteCache.php`, ohne Login erreichbar)**

- Ist „Thumbnails lokal cachen“ aus, legt das Plugin `localThumbsDisabled.txt` im Cache-Verzeichnis an und der Proxy tut nichts mehr.
  Vorher ließ er sich mit einem selbst gesetzten Cookie `lyteCookie` trotzdem als Proxy mit Plattenablage benutzen.
- Nur noch `https://<youtube-domain>/vi/<id>/<name>.jpg`, ohne Query-String, Fragment, Userinfo, Port, Backslash oder Steuerzeichen.
  Damit lässt sich ein Bild nicht mehr unter beliebig vielen URLs anfordern und ablegen, und PHP und curl können sich nicht über den Host uneinig sein.
- curl nur per HTTPS, ohne Redirects, maximal 5 MB; der `file_get_contents`-Fallback folgt ebenfalls keinen Redirects.
- Als `image/jpeg` wird nur ausgeliefert, was mit der JPEG-Signatur beginnt; dazu `X-Content-Type-Options: nosniff`.

**Backend**

- API-Fehlermeldung in der Admin-Notice wird escaped ausgegeben.
- AJAX-Test des API-Keys prüft zusätzlich `manage_options` und lässt nur `[A-Za-z0-9_-]` als Key zu.

**Ausgabe**

- Widget: Video-ID, Start, `enablejsapi`, Thumbnail-URL und DOM-IDs werden validiert bzw. escaped (vorher ungefiltert aus der Widget-URL),
  außerdem ein PHP-8-Fehler bei `enablejsapi` behoben.
- `duration` und `uploadDate` aus der YouTube-API werden bei der Ausgabe escaped.

**Offen (bewusst nicht geändert)**

- Bei aktivem lokalen Thumbnail-Cache kann weiterhin jeder für beliebige Video-IDs Thumbnails anfordern, die dann abgelegt werden.
  Wirklich schließen lässt sich das nur mit signierten Proxy-URLs oder einem Rate-Limit am Webserver für `lyteCache.php`.
- Die Einstellungsseite lädt ein Banner von `misc.optimizingmatters.com` und einen Feed von Feedburner (durch `wp_kses_post` gefiltert).
  Abschalten über die Filter `wp-youtube-lyte_settingsscreen_remotehttp` (Banner, Partner-Tab) und `lyte_settingsscreen_remotehttp` (Feed), jeweils mit `__return_false`.
