# Plakette – Aufbau für Entwickler

Plugin-Quelle: `src/plakette/` (Präfix `Plakette_`, Optionen `plakette_*`, CSS `plk-`, Textdomain `plakette`).
Mindestens **PHP 8.3** (bis 8.5) – nur Versionen mit Sicherheitsupdates: `str_contains`, `match`, Enums, `readonly`-Klassen usw. sind erlaubt. Oberfläche und alle Texte auf **Deutsch, Du-Form, einfach**
(für Einsteiger: was ist das, warum wichtig). Rechtstexte für Besucher (Impressum, Datenschutzerklärung) in **Sie-Form**.

## Ablauf
1. `Plakette_Auditor::run()` instanziert alle Prüfungen (`Plakette_Check`-Unterklassen) und ruft `run( $ctx )`.
2. Die Admin-Oberfläche (`admin/js/admin.js`, kein Build) zeigt den Bericht, je Mangel ein Knopf → REST `/fix`.
3. `fix( $req, &$undo )` ändert etwas und füllt `$undo` mit Rückgängig-Operationen (siehe `class-log.php`).
   Das Protokoll speichert sie; „Rückgängig“ spielt sie rückwärts ab. **Jede Änderung muss rückgängig machbar
   sein** – sonst `$undoable = false` setzen (die Oberfläche warnt dann).
4. Dauerhafte Laufzeit-Funktionen („Module“) schaltet ein Fix nur per Flag ein:
   `Plakette_Log::set_module( 'mein_key', true|array, $undo )`. Die Modul-Datei prüft beim Start
   `Plakette_Modules::on( 'mein_key' )` bzw. `::get()` und hängt ihre Filter ein.

## Eine Prüfung schreiben (`includes/checks-<thema>.php`)
```php
class Plakette_Check_Xyz extends Plakette_Check {
	public $id        = 'security_xyz';      // eindeutig, Präfix = Bereich
	public $area      = 'security';          // legal | security | speed | seo (Plakette_Auditor::areas())
	public $group     = 'Schutz vor Angriffen';
	public $weight    = 6;                   // 1–10; fail mit weight ≥ 6 = „erheblicher Mangel“
	public $title     = 'Zielzustand (wenn alles gut ist)';
	public $problem   = 'Kurz: was falsch ist';
	public $explain   = 'Für Einsteiger: was ist das, warum wichtig (2–3 Sätze).';
	public $fix_label = 'Knopftext';
	public $fix_does  = 'Was der Knopf genau ändert.';
	public $risk      = 'safe';              // safe = darf in „Sichere Korrekturen anwenden“; review = erst ansehen
	public $kind      = 'auto';              // auto | input | items | form | letter | none
	public function run( Plakette_Context $ctx ) { return $this->pass( 'Detail' ); /* fail(), warn(), skip() */ }
	public function fix( array $req, array &$undo ) { /* … */ return 'Erfolgsmeldung'; /* oder WP_Error */ }
}
add_filter( 'plakette_checks', function ( $c ) { return array_merge( $c, array( 'Plakette_Check_Xyz' ) ); }, 20 );
```
Ergebnis-Extras (zweites Argument von `pass/fail/warn`): `items` (Liste zum Auswählen: `id,label,sub,value,link,thumb`),
`item_field` (`label,max,multiline`), `input` (`label,value,max,multiline,placeholder`), `form`
(`Plakette_Settings::form( 'company', array( 'name', … ) )` + optional `intro`), `letter` (Text an den Hoster),
`blocked` (Grund, warum der Fix hier nicht geht), `notes` (Liste kurzer Zusatzzeilen), `links` (`[ ['label'=>,'url'=>] ]`),
und Überschreibungen wie `kind`, `fix_label`, `fix_does`, `weight`.
`kind => 'none'`: nur Hinweis ohne Knopf. Ein Fix bekommt `$req['value']` (input: String, form: Array key→Wert)
bzw. `$req['items']` (`[ ['id'=>…,'value'=>…], … ]`).

## Zusammenhängende Prüfungen
Mehrere Mängel hängen oft an denselben Schaltern (z. B. „Dateien lokal ausliefern“ beim Cookie-Banner-Mangel und beim
CDN-Mangel). `Plakette_Auditor::evaluate()` zeichnet auf, welche Module (`Plakette_Modules::on/get`) und Einstellungs-
Bereiche (`Plakette_Settings::get` → `set:<bereich>`) `run()` liest, und speichert sie im Ergebnis als `reads`.
Nach jedem Fix, Rückgängig und Speichern der Einstellungen ermittelt `Plakette_Auditor::touched( $undo_ops )`, welche
Schalter sich geändert haben; `refresh_related()` prüft alle betroffenen Punkte neu (die Antwort meldet sie in `also`,
die Oberfläche zeigt „Damit auch aktualisiert: …“). Hängt ein Ergebnis indirekt an einem Modul (über das ausgelieferte
HTML), trägt die Prüfung es in `public $watch = array( 'modul', … )` ein.

## Falschbefunde ausnehmen
Item-Prüfungen können einzelne Einträge ausnehmen lassen: im Ergebnis `ignorable => true` und `ignored => $this->ignored_list()`,
in `run()` die Einträge aus `$this->ignored()` überspringen (Option `plakette_ignored`, REST `/ignore`). Vorbild: `speed_images`.
REST `/ignore` nimmt mehrere Einträge auf einmal (`items: [{id,label},…]`); die Oberfläche bietet „Alle N ignorieren“, „Ausgewählte
ignorieren“ und „Alle N wieder prüfen“. **Ignorieren misst nicht neu:** `Plakette_Auditor::apply_ignored()` leitet das Ergebnis über
`after_ignore( $stored )` der Prüfung aus dem gespeicherten Bericht ab (kein Seitenabruf, wichtig auf Shared Hosting). Liefert
`after_ignore()` `null` (Standard), läuft die Prüfung neu; ebenso beim Zurücknehmen. Test: `wp eval-file tests/image-ignore.php`.
`item_field.decorative = true` zeigt je Eintrag „Zeigt etwas Wichtiges“ / „Nur Schmuck (dekorativ)“; der Fix bekommt dann
`$req['items'][…]['decorative']` (bool). Gespeicherte alt-Texte für ausgelieferte Bilder: `Plakette_Img_Alt` (Modul `img_alts`,
Schlüssel = Dateipfad ohne Größe, `''` = Schmuck; Test `wp eval-file tests/img-alt.php`).
Items können `where` tragen (`[ label, url, edit ]` – Fundstellen, z. B. `Plakette_Image_Usage::places()`).

## Sprache der Seiten (a11y_lang)
`expected()` beurteilt die Texte der Website (bis zu 100 Beiträge/Seiten), **nicht die Stichprobe**: Das sind die zuletzt geänderten
Seiten, das Urteil könnte zwischen Fix und Nachprüfung kippen. Nur bei weniger als 60 Wörtern zählt auch das HTML.
Test: `wp eval-file tests/site-lang.php`.

## Rückgängig bei gesperrten Dateien
Scheitert ein Undo-Schritt an einer Datei (Fehlercode `plakette_file` / `plakette_wpconfig`), bleibt der Protokolleintrag offen und
enthält nur noch die gescheiterten Schritte – „Rückgängig“ ist wiederholbar, ohne spätere Änderungen zu überschreiben. Dateien
im Undo immer mit `Plakette_Log::delete_path()` löschen (prüft das Ergebnis). Test: `wp eval-file tests/undo-files.php`.

## Bilder durch WebP ersetzen
`Plakette_Image_Replace::to_webp( $id, $max, $undo )` (`modules/image-replace.php`): WebP-Fassung als neue Hauptdatei des Anhangs,
Größen neu erzeugt, alle Adressen in `post_content` und Post-Meta umgeschrieben – serialisierte Daten über einen eigenen
Leser (`serialized_replace()`, ohne `unserialize` fremder Klassen, Längen korrigiert), JSON mit `\/`. Undo-Ops `post_raw`,
`postmeta_raw`. Die alten Dateien bleiben liegen. Test: `wp eval-file tests/image-webp.php`.

## Große Bilder und WebP-/AVIF-Kopien fremder Optimierer
`Plakette_Image_Delivery::modern_copies( $path )` findet alle Kopien einer Datei (Plakette/EWWW/LiteSpeed `bild.jpg.webp`,
ShortPixel/Imagify `bild.webp` – nur wenn das kein eigener Upload ist –, Converter for Media `uploads-webpc/…`, CompressX
`compressx-nextgen/uploads/bild.jpg.avif` bzw. bei WebP-Uploads `…/bild.webp` gleichen Namens). Diese Optimierer liefern die
Kopie nach dem Accept-Header aus, **nicht nach der Größe** – AVIF vor WebP, auch wenn sie größer ist als das Bild
(`modern_copy_bytes()` = die ausgelieferte Kopie, nicht die kleinste). `speed_images` zählt deshalb auch Bilder mit großer Kopie,
und der Fix ruft nach `shrink()` immer `Plakette_Check_Large_Images::refresh_copies()` auf: Kopien, die älter als ihre Datei
oder nicht kleiner sind, werden neu erzeugt (bleiben nur, wenn kleiner) – sonst bekämen Besucher nach dem Verkleinern weiter
die alte Kopie. `shrink()` verkleinert auf die gewählte Auflösung (`Plakette_Image_Limit::side()`, nie darunter) und nimmt dabei größere
Bildgrößen aus dem srcset. Gemessene Auslieferungen (Transient je URL) gelten nur, solange die Datei nicht neuer ist;
`Plakette_Image_Delivery::forget()` löscht sie nach einem Fix. Bilder, die nur in Entwürfen/privaten Seiten stehen, gelten als
unbenutzt. Test: `wp eval-file tests/image-copies.php`.
Kein Mangel ist ein Bild, dessen WebP-/AVIF-Kopie Besucher bekommen, wenn seine lange Seite in der gewählten Grenze liegt (oder das Bild
selbst WebP ist) und mit höchstens 500 KB × `factor()` ankommt (`screen_sized()` – kleiner nur mit sichtbarem Verlust, der Fix könnte nichts tun).
Kommt kein beanstandetes Bild schwerer als 500 KB an, ist `speed_images` ein Hinweis (`warn`), kein erheblicher Mangel.
Bleibt ein JPEG nach dem Verkleinern über 350 KB und liefert niemand eine WebP-Kopie aus (`served_modern()`), ersetzt der Fix es
gleich durch WebP. Test: `wp eval-file tests/image-screen.php`.

**Was Besucher laden (`Plakette_Image_Delivery::images()`):** `<img>`/`<picture>` und Inline-Hintergründe (`via` = `css`, eine Größe für alle
Bildschirme, eigener Download; schließende Klammer darf fehlen). Hintergründe aus Stylesheets: nächster Absatz. `speed_webp` lässt `css` aus,
weil `<picture>` dort nicht hilft. `pick()` entspricht Chromium (kleinste Fassung ≥ Bedarf, an 459 Fällen gemessen, kein geometrisches
Mittel); `sizes="auto"` ist geschätzt (Bildschirm minus `AUTO_MARGIN`). `converted_id()` findet das Mediathek-Bild zu einer veralteten
Adresse (andere Endung) – nie wie den Anhang selbst behandeln. Test: `wp eval-file tests/image-delivery.php`.

**Hintergründe aus Stylesheets (`Plakette_Css_Images`, `modules/css-images.php`):** Ob ein Bild aus dem CSS geladen wird, weiß nur der Browser.
`admin.js › cssImages()` (Teil von „Ladezeit messen“, nach der LCP-Messung) öffnet Startseite + Stichprobe in Handybreite, scrollt durch und
meldet Einträge mit `initiatorType` = `css`. Gespeichert werden Adressen, keine Größen – gemessen wird bei jeder Prüfung mit `probe()`.
Das CSS (nur eigene Dateien, `<style>`, `@import`) liest der Server nur, um veraltete Messungen zu erkennen (Bild nicht mehr im CSS → Befund
weg; andere Bilder im CSS → Hinweis „neu messen“). Aus dem CSS allein **nie** einen Mangel machen. Tests: `wp eval-file tests/css-images.php`
und mit Browser `tests/css-images.mjs` (Vergleich mit dem, was Chromium lädt).

**Bildauflösung (`Plakette_Image_Limit`, `modules/images.php`):** Der Nutzer legt fest, wie groß Bilder sein dürfen (Einstellung
`performance.image_max`: `1920` Standard, `2560`, `3840`, `none`). Die Auswahl mit Empfehlungen je Art der Website steht im Prüfpunkt
`speed_images` (Ergebnis-Extra `choice`, admin.js › `choiceForm()`, für andere Prüfungen wiederverwendbar) und in den Einstellungen.
Sie bestimmt Befund, Ziel des Fixes, Byte-Grenzen (`factor()`), 7 % Toleranz (`fits()`) und hebt `big_image_size_threshold` für neue
Uploads an. `speed_images` ist **nie** `safe`; bei höherer Grenze als 1920 ist es auch `speed_webp` nicht (Kopien sind verlustbehaftet).
Test: `wp eval-file tests/image-limit.php`.
Zwischenspeicher je Kontext immer mit `WeakMap`, nie mit `spl_object_id()`: PHP vergibt die Nummer freigegebener Objekte neu – die
Neuprüfung nach einem Fix bekam dadurch die Analyse von vorher.

## Sicherheitslücken (`Plakette_Vulns`)
- **Stand und Bericht:** Der Prüfpunkt speichert `signature` (Befunde + Widersprüche). `sync()` prüft ihn neu, sobald sie nicht mehr zum
  Stand passt: nach jedem Cron-Lauf, beim Öffnen von Plakette und im Dashboard-Widget (dort `sync( true )`, ohne Netzabfrage).
- **Neue Meldungen sind manchmal falsch:** WPVulnerability führte CVE-2026-154834 (Ninja Forms) zuerst ohne Update, obwohl der CVE-Eintrag
  „behoben ab 3.15.7“ nannte. Einträge ohne Update gleicht `cross_check()` deshalb mit cve.org ab (`cve_fixed()`: nur eindeutiges `lessThan`
  zählt, im Zweifel bleibt der Alarm). Widersprüche stehen in `doubt`, nicht in `found`.
- **Verlauf** (`plakette_vulns_history`): Ein Befund verschwindet nie ohne Grund (`updated`, `removed`, `corrected`, `doubt`). Bei den letzten
  beiden geht eine Entwarnung raus, wenn die Lücke vorher gemailt wurde. Eine plötzlich leere Antwort gilt erst beim zweiten Mal.
- **Abgleich auf Knopfdruck:** REST `/vulns-scan` arbeitet in Schritten; `admin.js › vulnsScan()` wiederholt mit `since`, bis `left` 0 ist.
- Tests: `php tests/vulns-matcher.php`, `php tests/vulns-live.php`, `wp eval-file tests/vulns-history.php` (HTTP und E-Mails nachgestellt).

## Aktive Funktionen (`Plakette_Overview`)
Reiter mit allem, was Plakette dauerhaft tut. **Jeder neue Modul-Schlüssel braucht einen Eintrag in `catalogue()`** (Bereich, Titel, Wirkung,
Prüfpunkt, Einstellungs-Bereich); `tests/overview.php` vergleicht mit dem Quelltext. `status()` nennt den echten Zustand: `on`, `paused` (ein
anderes Plugin erledigt es) oder `broken`. „Rückgängig“ gibt es nur, wenn der jüngste Protokolleintrag das Modul wirklich ausschaltet.
„Cache leeren“ = REST `/purge` → `Plakette_Page_Cache::purge_all()`. Test: `wp eval-file tests/overview.php`.

## Durchsichtige Bilder (`Plakette_Image_Alpha`)
Manche Server verlieren beim Schreiben von AVIF die Transparenz und melden trotzdem Erfolg (Imagick mit ImageMagick 6.9.11, WordPress nennt das
Format „unterstützt“). Deshalb nach **jedem** Schreiben eines Bildes `kept( $quelle, $ergebnis )` fragen; ersetzt die Datei das Original, mit
Pixelvergleich (`true`). `has_channel()` liest nur den Dateikopf und sperrt beim Ausliefern alte Kopien ohne Transparenz. GD schreibt aus
Paletten-PNGs leere WebP-Dateien ohne Fehler, deshalb zusätzlich `wp_getimagesize()`. Test: `wp eval-file tests/image-alpha.php`.

## CDN-Dateien
`Plakette_Performance::fetch_asset()` lädt bei CSS die Dateien hinter `url()` mit (gleiches CDN oder relativ; Schriften und Bilder,
`localise_css()`), in `uploads/plakette-vendor/<key>-assets/`. Fehler mit `permanent => true` (4xx, falscher Typ, @import …)
werden nicht automatisch wiederholt (erst nach 30 Tagen oder auf Knopfdruck); Netzwerkfehler stündlich.

## Oberfläche
Ansichten statt einer langen Seite: Mängel · Aktive Funktionen · Sicherheitslücken · Messungen · Statistik · Protokoll · Einstellungen (`ui.view`, Adresse `#messungen`, `#aktiv`, `#luecken`,
`#einstellungen-<bereich>`, `#plk-row-<id>`). Einstellungs-Bereiche können `badge => [ Text, on|off|warn ]` mitbringen.
Vor jeder Änderung an der Oberfläche auf 390 px Breite prüfen (kein waagrechtes Scrollen, Knöpfe ≥ 40 px hoch).

## Kontext (`Plakette_Context`)
`home()` (status, headers, cookies, time_ms, facts), `home_ok()`, `facts()`, `html()` (rohes HTML der Startseite),
`all_html()` (Startseite + bis zu 4 Unterseiten: id ⇒ html), `cookies()` (Namen der Cookies, die ein Erstbesucher
bekommt), `samples()` (Fakten der Unterseiten), `posts()` (bis 500 veröffentlichte Beiträge/Seiten).
Fakten (`class-crawler.php › analyse`): title, description, robots, canonical, lang, og, jsonld, h1, imgs, scripts_head,
scripts, styles, iframes, links (href,text,label), viewport, generator, hosts (fremder Host ⇒ Typen), google_fonts, …

## Gemeinsame Bausteine
- `Plakette_Html::add( 'name', $callback, $prio )` – Umbau des fertigen HTML (eine Pufferstufe für alle).
  Helfer: `insert_in_head`, `append_to_head`, `append_to_body`, `outside_code`, `attr`, `has_attr`, `set_attr`, `remove_attr`.
  Vergleichsansicht ohne Umbau: `?plakette_aus=1`.
- `Plakette_Services` – Katalog fremder Dienste (Tracking, Einbettungen, CDNs) mit Kategorie, Anbieter und
  Absatz für die Datenschutzerklärung. `detect( $html )`, `for_url()`, `consent_tool()`, `is_held_back( $tag )`.
- `Plakette_Settings` – Einstellungen (Panel „Einstellungen“) + **Firmendaten** (`Plakette_Settings::company()`),
  eigene Abschnitte über den Filter `plakette_settings_sections`. `save( $section, $values, $undo )`.
- `Plakette_Log` – Helfer `set_option`, `set_site_option`, `set_postmeta`, `set_module`, `insert_post`, `set_post_field`.
- `Plakette_Env` – `.htaccess`-Blöcke (`write_htaccess_block( 'Plakette …', $zeilen )`), `wp-config.php`-Defines,
  erkannte SEO-/Cache-/Optimierungs-Plugins, Sicherungsordner.
- `Plakette_Page_Cache::purge_all()` leert den eigenen Cache und die gängiger Cache-Plugins (nach jedem Fix automatisch).
- Hooks: `plakette_boot` (Module einhängen), `plakette_daily` (täglicher Cron), `plakette_activate`, `plakette_deactivate`.

## Bereiche
`legal` „Rechtliches“ (Gruppen: Impressum & Pflichtangaben, DSGVO & Cookies, Fremde Server, Kommentare, Barrierefreiheit (BFSG)),
`security` „Sicherheit“, `speed` „Geschwindigkeit“, `seo` „SEO“. Die IDs der Prüfungen behalten ihr altes Präfix
(`privacy_…`, `legal_…`, `a11y_…`) – sie stehen im Protokoll und in gespeicherten Berichten. Berichte von vor 1.2.0
sortiert `Plakette_Auditor::migrate()` einmalig um.

## Feste Funktionen (dürfen bei Umbauten nicht verloren gehen)
Vom Auftraggeber ausdrücklich verlangt. `tests/run.php?step=features` (läuft in `tests/e2e.sh`, Zeile „Feste Funktionen
fehlen“) prüft, dass es sie gibt und dass sie wirken – der Test muss „keine“ melden.
- **Vorladen (Preload)** – `includes/modules/preload.php`, Einstellungen › „Bilder und lokale Kopien“:
  `preload_fonts` (+ `preload_fonts_max`), `preload_cdn`, `preload_extra`. Nur Dateien der eigenen Domain.
- **Bilder nie automatisch verkleinern, Auflösung wählbar** – `speed_images` ist keine sichere Korrektur; `performance.image_max`.
- **Besucherstatistik einschalten** – Einstellungen › „Besucherstatistik“ (`stats.enabled`), zusätzlich zum Modul `stats`.

## Regeln für Prüfungen
- **Beleg statt Behauptung:** Ein Befund nennt, was genau gefunden wurde (abgerufene Adresse, Antwort, Datei) – in
  `notes`. Vorbild: `Plakette_Check_Https::probe_http()`.
- **Nur was Besucher betrifft:** Dateien, die nur in der Mediathek liegen, sind kein Mangel
  (`Plakette_Image_Usage::is_used()`); rechtliche Seiten und noindex-Seiten brauchen keine SEO-Texte
  (`Plakette_Legal::needs_seo_texts()`).
- Server-Regeln, die vor WordPress und vor jedem Seiten-Cache greifen müssen (Weiterleitungen), gehören an den Anfang
  der `.htaccess`: `Plakette_Env::write_htaccess_block( $marker, $zeilen, true )` – danach immer selbst testen und
  bei Fehler sofort zurücknehmen.

- **Antwort-Header** gehören zusätzlich in die `.htaccess` (`Plakette_Security::write_header_rules()`): Ein Seiten-Cache antwortet vor
  WordPress, seine Antwort läuft aber noch durch Apache. Die Position in der Datei ist dafür egal. `expr=-z %{resp:…}` verhindert
  doppelte Header, `/embed/` bekommt kein X-Frame-Options, LiteSpeed die einfache Regelart (`plain`). Der Selbsttest hält die PHP-Header
  zurück (Einmal-Kennwort im Transient). Test auf echtem Apache mit fremdem Seiten-Cache: `tests/header-rules.php`.
- **Freiwilliger Schalter in einem Prüfpunkt:** Ergebnis-Extra `switch` (`title,text,on,value,fix_label,blocked`) erscheint in jedem Zustand
  und zählt nicht; `fix()` bekommt `$req['value']` und füllt `$undo`. Ob eine Konstante gilt, immer mit `Plakette_Env::constant_on()`
  fragen: Nach einer Änderung an der wp-config.php kennt der laufende Aufruf noch den alten Wert.
- **Zweite Aktion in einem Prüfpunkt:** Ergebnis-Extra `cleanup` (`title,intro,warning,fix_label,items`) zeigt unter dem Hauptknopf eine
  Auswahlliste mit eigenem Knopf; `fix()` bekommt dann `$req['items']`. Nur für Aktionen ohne Rückgängig. Vorbild: `security_auto_updates`.
  `public $related = array( 'id' )` prüft nach einem Fix weitere Punkte neu, die kein Modul verbindet.

## Testen
- `tools/lint.sh` – PHP-Syntax aller Dateien (PHP-WASM).
- `tests/e2e.sh 8.3` bzw. `8.5` – echtes WordPress (Playground): Testseite mit Mängeln anlegen, prüfen, alles beheben,
  prüfen, alles rückgängig machen, vergleichen. Ergebnisse in `tests/out/`.
  Bekannt und unregelmäßig (seit 30.11.2026, beide PHP-Versionen): Nach dem Rückgängigmachen sind `advanced-cache.php` und die
  Ordner-Schutzdateien manchmal noch zu sehen (Abweichung bei `security_directory_listing` und `speed_page_cache`). Auf einem echten
  Dateisystem nicht nachstellbar, vermutlich die getrennten Playground-Worker. Bei genau diesem Paar: Lauf wiederholen.

## Dateien und Modul-Schlüssel
| Datei | Prüfungen | Module (`Plakette_Modules`) |
|---|---|---|
| `checks-privacy.php`, `modules/consent.php`, `modules/privacy.php`, `modules/statistics.php`, `assets/consent.*`, `assets/stats.js` | privacy_consent (bannerfrei?), privacy_third_party, privacy_embeds, privacy_gravatar, privacy_comment_ip, privacy_comment_consent | consent, embeds, local_avatars, comment_ip, comment_note, remove_services (Liste von Dienst-IDs), stats (Plakette-Statistik, Tabelle `plakette_stats`) |
| `checks-security.php`, `modules/security.php` | security_* | sec_headers, no_xmlrpc, no_user_enum, login_limit, hide_errors, no_generator, mixed_content |
| `checks-legal.php`, `modules/legal.php` | legal_*, a11y_lang, a11y_zoom, a11y_form_labels | legal_links, shop_button, a11y_lang, a11y_zoom, a11y_form_labels |
| `checks-toolkit.php`, `modules/performance.php`, `modules/fonts.php`, `modules/preload.php` | speed_image_dims, privacy_cdn, a11y_animations, a11y_link_names, a11y_img_alt (+ speed_lcp, privacy_google_fonts) | local_fonts, lcp, lcp_auto, lcp_webp, cdn_local, img_dims, a11y_anim, link_names, img_alts (`modules/img-alt.php`) |
| `class-vulns.php`, `checks-vulns.php`, `modules/vulns-boot.php`, `class-dashboard.php` | security_vulnerabilities (Abgleich mit WPVulnerability/CVE), Dashboard-Widget, Admin-Hinweis | – (Einstellungen „vulns“, „dashboard“) |
| `checks-seo-helper.php`, `modules/seo-helper.php`, `modules/breakdance.php` | seo_company_schema, seo_image_sitemap, seo_featured_images, legacy_imm_plugins | company_schema, image_sitemap (+ Einstellungen „breakdance“) |

- Breakdance-Inhalte: `Plakette_Breakdance::html( $id )` baut aus dem Elementbaum (`_breakdance_data`) einfaches HTML,
  `::content_for( $post )` liefert es statt des (leeren) Beitragsinhalts – für Wortzählungen u. Ä. immer das nehmen.
  Dieselbe HTML geht im Beitragseditor an Yoast SEO (`registerModification('content')`) und Rank Math (`rank_math_content`)
  sowie als `wordCount` ins Yoast-Article-Schema (Einstellung „breakdance › seo_bridge“, Standard an).
  Worthy (VG Wort, `wp-worthy`): `worthy_content()` ersetzt in `the_content` den leeren Inhalt durch die Breakdance-HTML – nur wenn
  der Aufruf aus `wp_worthy_post::getContent()` kommt (Backtrace), also für Zeichenzahl und VG-Wort-Meldung. Nach Speichern von
  `_breakdance_data` zählt `worthy_recount()` neu (bei `shutdown`), alte Beiträge einmalig über `admin_init` (Option `plakette_worthy_recount`,
  50 je Aufruf, `-1` = fertig). Im Editor umhüllt `bridge_js()` `wp.worthy.getCharacterCount` mit dem Breakdance-Text.
  **Jede Prüfung, die Beitragsinhalte liest oder ändert, muss Breakdance mitdenken:** lesen mit `content_for()` (Text/HTML)
  bzw. `scan_source()` (roh, mit iframes, VG-Wort-Pixeln und Video-/Karten-Adressen), ändern mit `Plakette_Breakdance::visit()`
  / `::transform()` (Baum als Objekte, `{}` bleibt `{}`, speichert rückgängig machbar über `Plakette_Log::set_postmeta`).
  Bilder im Baum: `map_images()` (Bild = `{url, id|filename|mime}`, z. B. `content.controls.image` bei ImageWithZoom).
  Breakdance-Header/-Footer/-Vorlagen/-Blöcke: `Plakette_Breakdance::part_types()` (in `Plakette_Legal_Pages::content_posts()`).
  `Plakette_Log::set_postmeta()` und das Rückgängig-Op `postmeta` schreiben mit `wp_slash()` (sonst zerbricht JSON).
- Browser-Erweiterungen (Dark Reader, Passwortmanager, Grammarly …) schreiben bei der Datenschutz-Messung eigene Cookies/Speicher:
  `Plakette_Services::is_extension_storage()` (Filter `plakette_extension_storage`) blendet sie aus.
- Google-Unternehmensprofil: `modules/google-profile.php` (`Plakette_Google_Profile`: Kurzlink auflösen → Places API
  `places:searchText` → Place ID in Option `plakette_gbp_place`; Details 12 h im Transient), Prüfung `seo_google_profile`
  in `checks-seo-helper.php`. Felder: `company.gbp_url`, `google.places_key` (Feldtyp `password`). Nur lesen, nie schreiben.
- OpenStreetMap: `modules/osm-profile.php` (`Plakette_Osm_Profile`: Objekt über die OSM-API lesen – Way-Mittelpunkt aus
  `/full`, Relation über Nominatim `lookup`; Suche über Nominatim; Öffnungszeiten `parse_osm_hours()` ⇄ `text_days()` /
  `format_days()`; Kartenhinweise `send_note()` → Option `plakette_osm_notes`), Prüfung `seo_osm_profile` in `checks-osm.php`.
  Feld `company.osm_url`; Option `plakette_osm_place` merkt Objekt + Koordinaten fürs Schema (`geo`, ohne Abruf beim Seitenaufruf).
  Ohne verbundenes Konto nur Hinweise; direktes Schreiben nur über `Plakette_Osm_Edit` (siehe unten). Tests gegen den OSM-Testserver:
  Filter `plakette_osm_notes_api` → `https://master.apis.dev.openstreetmap.org/api/0.6/` (setzt `tests/run.php` immer; `plakette_osm_api` für Lesezugriffe, `plakette_osm_nominatim` für die Suche).
- OSM-Konto/Bearbeiten: `modules/osm-edit.php` (`Plakette_Osm_Edit`): OAuth 2.0 + PKCE „out of band“ (OSM zeigt einen Code,
  Nutzer fügt ihn unter Einstellungen › OpenStreetMap ein), öffentliche App ohne Secret, Client-ID `PLAKETTE_OSM_CLIENT_ID`
  bzw. Filter `plakette_osm_client_id` oder Feld `osm.client_id`; Token in `plakette_osm_token` (gilt nur für den Server,
  auf dem es ausgestellt wurde). `changes()` (Tags je Feld, behält PH/Saisonregeln, `contact:*`-Schlüssel, `check_date:opening_hours`),
  `write()` (frisches XML, Abbruch bei geänderten Tags, ein Änderungssatz je Fix), Rückgängig-Op `osm_tags` in `class-log.php`.
  **Nie** ohne Auswahl des Nutzers schreiben, nie mehrere Objekte, nie den Namen – sonst gilt der Automated-Edits-Kodex.
  `Plakette_Settings::get()` darf in einem `plakette_settings_sections`-Filter nicht aufgerufen werden (Endlosrekursion) –
  dort `get_option( Plakette_Settings::OPTION )` lesen.
  Client-ID der App „Plakette“ auf openstreetmap.org: `Plakette_Osm_Edit::CLIENT_ID_LIVE`. Testmodus:
  `define( 'PLAKETTE_OSM_DEV', true )` → alles gegen `master.apis.dev.openstreetmap.org` (eigene Client-ID ins Feld eintragen);
  Live-Test dort: `wp eval-file …/tests/osm-live.php` (legt ein Testobjekt an, bearbeitet, nimmt zurück, prüft Konflikte, löscht es).
  Externer Prüfer für erzeugte Öffnungszeiten: `opening_hours.js` (npm `opening_hours`, keine Warnungen, `prettifyValue()` = Wert).
- Sicherungen: Hoster können `define( 'PLAKETTE_BACKUPS', 'Name' )` setzen (oder Filter `plakette_host_backups`) – dann gilt
  security_backups als erfüllt. Sonst kann der Nutzer „Server sichert – als erfüllt markieren“ (Option `plakette_backups_confirmed`, rückgängig im Protokoll).

- Datenschutz-Messung im Browser (admin.js › privacyProbe) → REST `/privacy-probe` → Option `plakette_privacy_probe`; Wissensbasis Cookies/Speicher: `Plakette_Services::storage_kb()`, Plugins je Dienst: `::plugins()`. Externer Prüfer: `node tests/consent-probe.mjs judge [--php 8.4] [--ui]`.
- Ressourcen-Hinweise: `<link rel="dns-prefetch">` gilt in `Plakette_Services::detect()` nicht als Kontakt (fragt nur den
  DNS-Server des Besuchers – Site Kit setzt ihn für googletagmanager.com auch ohne Google-Skript). `preconnect` öffnet eine echte
  Verbindung und zählt. `Plakette_Services::strip_orphan_hints()` entfernt in den Modulen `consent` und `remove_services`
  dns-prefetch/preconnect zu Einwilligungs-Diensten, die auf der Seite nichts mehr lädt.
- Nach einem Fix meldet die Oberfläche sofort, ob der Prüfpunkt erledigt ist oder was die neue Prüfung noch findet (`stillOpen()`).
- Cookie-Banner erscheint nur auf Seiten, die etwas zurückhalten; sonst liegt er als `<template>` bereit (Link „Cookie-Einstellungen“ lädt ihn nach).
- Cookie-Einstellungen wieder öffnen: `[plakette_cookie_settings]`, `a[href="#plakette-consent"]` oder `[data-plakette-consent-open]`.
- Rechtliche Seiten: `Plakette_Legal::imprint_page()`, `privacy_page()`, `legal_pages()`; Option `plakette_imprint_page`.
- Alte i-make.media-Plugins: `Plakette_Legacy::handles( $modul )` – Module laufen nicht doppelt, solange das alte Plugin aktiv ist.
