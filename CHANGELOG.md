# Changelog

## [1.15.0] - 2026-12-31

### Neu
- **Neuer Reiter „Aktive Funktionen“.** Er zeigt alles, was Plakette dauerhaft erledigt: Cookie-Banner, Seiten-Cache, Bildformate, Schutz
  der Anmeldung und mehr. Zu jeder Funktion stehen dort der Zustand (aktiv, pausiert, gestört), das Datum und der Weg zum Ausschalten.
  Auch die Einträge in .htaccess und wp-config.php sind aufgeführt, ebenso wichtige Aufgaben, die Plakette gerade nicht übernimmt.
- **Knopf „Cache leeren“** im selben Reiter, mit Zahl und Alter der gespeicherten Seiten. Von allein leert Plakette den Cache weiterhin
  nach jeder Korrektur, jedem „Rückgängig“ und jeder Änderung an Inhalten.
- Plakette leert jetzt auch die Caches von WP Fastest Cache, SiteGround Optimizer, Cache Enabler, Breeze und Hummingbird.

### Behoben
- **Durchsichtige Bilder bleiben durchsichtig.** Auf manchen Servern verlieren AVIF-Kopien den durchsichtigen Hintergrund, ohne dass der
  Server einen Fehler meldet. Plakette prüft jetzt jedes erzeugte Bild und verwirft es in diesem Fall. Alte fehlerhafte Kopien von Plakette
  werden nicht mehr ausgeliefert.
- PNG-Bilder mit Farbpalette konnten auf manchen Servern durch eine leere WebP-Datei ersetzt werden.

## [1.14.0] - 2026-12-30

### Neu
- **Eigener Reiter „Sicherheitslücken“ mit eigenem Abgleich.** „Jetzt abgleichen“ fragt die Datenbank sofort für WordPress, alle Plugins
  und Themes neu ab, ohne die ganze Website zu prüfen. Der Reiter zeigt alle betroffenen Komponenten mit CVE-Nummer und Lösung, den Knopf
  zum Beheben und eine Liste von allem, was abgeglichen wird. E-Mail, Hinweis und Dashboard führen jetzt dorthin.
- **Verlauf:** Fällt eine gemeldete Lücke weg, steht im Reiter, warum: Update, gelöscht oder von der Datenbank korrigiert.
- **Entwarnung per E-Mail**, wenn eine gemeldete Lücke deine Version nach einer Korrektur der Datenbank doch nicht betrifft.

### Behoben
- **Weniger Fehlalarme bei ganz neuen Meldungen.** Kennt die Datenbank noch kein Update, liest Plakette zusätzlich den offiziellen Eintrag
  bei cve.org. Nennt er eine Version mit Korrektur, die du schon hast, gibt es keine Warnung, nur einen Hinweis im Reiter.
- Der Prüfbericht konnte nach einem Plugin-Update vom Stand der Sicherheitslücken abweichen. Beide werden jetzt immer abgeglichen.
- Betroffene Komponenten werden bei jedem automatischen Lauf neu abgefragt, Korrekturen kommen so schneller an.
- „Abgeglichen vor …“ nennt jetzt die Zeit der letzten Abfrage, und Beschreibungen brechen nicht mehr mitten im Wort ab.

### Geändert
- **Plakette braucht jetzt PHP 8.3.** PHP 8.2 bekommt ab 2027 keine Sicherheitsupdates mehr. Websites mit PHP 8.2 behalten 1.13.0 und
  bekommen neue Versionen erst nach der Umstellung beim Hoster.

## [1.13.0] - 2026-12-22

### Neu
- **Große Hintergrundbilder aus CSS-Dateien werden erkannt.** „Ladezeit messen“ schaut jetzt auf der Startseite und bis zu vier weiteren
  Seiten nach, welche Hintergrundbilder ein Browser in Handybreite wirklich lädt. Zu schwere stehen danach beim Prüfpunkt „Bilder sind
  nicht unnötig groß“. Bilder, die nur im CSS stehen, aber am Handy nicht geladen werden, lösen keinen Alarm aus.
- Ohne Messung, oder wenn sich die Bilder im CSS seitdem geändert haben, weist Plakette nur darauf hin. Das zählt nicht als Mangel.

## [1.12.0] - 2026-12-22

### Neu
- **Keine neuen Standard-Themes mehr durch WordPress-Updates.** Im Prüfpunkt „Automatische Updates“ gibt es dafür jetzt einen Schalter.
  Plakette trägt dann `CORE_UPGRADE_SKIP_NEW_BUNDLED` in die wp-config.php ein. Installierte Themes und alle Updates bleiben davon
  unberührt. Der Schalter ist freiwillig, zählt nicht als Mangel und lässt sich im Protokoll rückgängig machen.

## [1.11.1] - 2026-12-22

### Behoben
- **Hintergrundbilder zählen jetzt mit.** Manche Elemente (z. B. „Image With Zoom“ in Breakdance) laden das Original zusätzlich als
  Hintergrund, auch am Handy. Plakette hat das übersehen und meldete „wird nicht ausgeliefert“. Jetzt steht es beim Prüfpunkt „Bilder
  sind nicht unnötig groß“. Erfasst sind Hintergründe, die direkt am Element stehen, nicht solche aus CSS-Dateien.
- **Veraltete Bildadressen werden erkannt.** Wurde ein Bild in der Mediathek umgewandelt (PNG → JPG) und zeigt die Seite noch die alte
  Datei, nennt Plakette jetzt das richtige Bild statt „nicht aus der Mediathek“.
- **Bildgröße am Handy genauer geschätzt.** Bei Bildern mit automatischer Größe rechnet Plakette den Seitenrand ab. Das vermeidet
  falschen Alarm. Der Wert ist als Schätzung gekennzeichnet.
- Dateiname und Größe in den Hinweisen gehören jetzt zur selben Datei.

## [1.11.0] - 2026-12-22

### Neu
- **Ungenutzte Themes direkt im Prüfpunkt „Automatische Updates“ löschen.** Unter dem Knopf für die Updates stehen jetzt alle Themes,
  die du nicht benutzt, zum Auswählen und Löschen. Auch das Standard-Theme, das WordPress als Reserve dient, ist dabei. Es ist nicht
  vorausgewählt. Das aktive Theme und sein Eltern-Theme stehen nicht in der Liste.

### Behoben
- **Sicherheits-Header kommen jetzt auch bei Seiten aus dem Cache an.** Cache-Plugins wie WP-Optimize liefern die Seite aus, bevor
  WordPress startet. Die Header von Plakette fehlten dann, und der Knopf half nicht. Jetzt trägt Plakette sie zusätzlich in die
  .htaccess ein (Apache), testet die Regel sofort und nimmt sie zurück, falls der Server sie nicht verträgt. Header, die schon jemand
  anderes sendet, bleiben unverändert. Wo das nicht geht, liegt eine fertige Nachricht an den Hoster bereit.
- Nach dem Löschen von Themes zählte die neue Prüfung die gelöschten noch mit.

## [1.10.1] - 2026-12-22

### Behoben
- **Rückgängig meldete Erfolg, obwohl eine Datei liegen geblieben war.** Ließ sich eine von Plakette angelegte Datei nicht löschen
  (z. B. weil sie gerade gesperrt war), galt die Änderung trotzdem als zurückgenommen. Jetzt versucht Plakette es mehrmals, nennt
  sonst die Datei und lässt „Rückgängig“ für den offenen Rest stehen. Dasselbe gilt für Einträge in der wp-config.php.

## [1.10.0] - 2026-12-22

### Neu
- **Bemängelte Bilder alle auf einmal ignorieren.** Im Prüfpunkt „Bilder sind nicht unnötig groß“ gibt es jetzt den Knopf
  „Alle ignorieren“. Wählst du einzelne Bilder ab, ignoriert er nur die ausgewählten. Unter „Ausgenommen“ holst du mit
  „Alle wieder prüfen“ alles auf einmal zurück.

### Geändert
- **Ignorieren geht viel schneller, auch bei Shared Hosting.** Plakette ruft dafür keine Seiten mehr ab, sondern
  rechnet mit dem letzten Prüfergebnis weiter. Nur beim Zurückholen wird neu gemessen.

### Behoben
- **Sprache der Seiten:** Stand WordPress auf Englisch und der Inhalt war deutsch, trug die Korrektur manchmal „en-US“ ein und
  der Prüfpunkt blieb offen. Plakette beurteilt jetzt die Texte der ganzen Website statt nur der zuletzt geänderten Seiten.

## [1.9.0] - 2026-12-21

### Neu
- **Du legst fest, wie groß Bilder sein dürfen.** Im Prüfpunkt „Bilder sind nicht unnötig groß“ wählst du 1920, 2560 oder
  3840 Pixel oder keine Grenze. Dabei steht, welche Auflösung zu welcher Art Website passt, z. B. 3840 Pixel für Medienkunst
  und Fotografie. Plakette meldet und verkleinert Bilder dann nach dieser Grenze. Beim Speichern wird kein Bild verändert.
  Die Einstellung steht auch unter Einstellungen › „Bilder und lokale Kopien“. Standard bleibt 1920 Pixel.
- Bei 3840 Pixeln oder ohne Grenze verkleinert WordPress neue Uploads nicht mehr auf 2560 Pixel.

### Geändert
- Die sicheren Korrekturen verringern nie die Auflösung deiner Bilder, und das steht jetzt auch beim Knopf. Hast du eine höhere
  Grenze als 1920 Pixel gewählt, gehören auch die stärker komprimierten WebP-/AVIF-Kopien nicht mehr dazu.
- Bilder bis 7 % über der Grenze sind kein Mangel, z. B. die 2048-Pixel-Größe von WordPress bei 1920 Pixeln.

### Behoben
- **Nach einer Korrektur an Bildern wertete die neue Prüfung manchmal noch den alten Stand der Seite aus.** Der Prüfpunkt blieb
  dann offen, obwohl alles erledigt war.

## [1.8.3] - 2026-12-21

### Geändert
- **Große Bilder: Full HD ist jetzt der Maßstab** (Prüfpunkt „Bilder sind nicht unnötig groß“). „Verkleinern“ macht Bilder
  nicht mehr kleiner als 1920 px an der langen Seite (bisher notfalls 1280 px). So bleiben sie auch im Vollbild auf einem
  Full-HD-Monitor scharf.
- Bilder bis 1920 px (bisher 1600 px), die als WebP/AVIF mit höchstens 500 KB ankommen, sind kein Mangel. Das gilt jetzt
  auch, wenn das hochgeladene Bild selbst schon WebP ist.

### Behoben
- Bleibt ein JPEG nach dem Verkleinern über 350 KB und liefert niemand eine WebP-Kopie aus, ersetzt Plakette es im selben
  Schritt durch WebP. Bisher war dafür ein zweiter Klick nötig.

## [1.8.2] - 2026-12-21

### Behoben
- **Google Tag Manager wurde gemeldet, obwohl er gar nicht lädt** (Prüfpunkt „Kein Cookie-Banner nötig“, gefunden auf
  paradise-hair.de). Site Kit by Google schreibt `<link rel="dns-prefetch" href="//www.googletagmanager.com">` in jede Seite,
  auch wenn kein Google-Skript eingebunden ist. Plakette hielt das für „Google Tag Manager lädt ohne Einwilligung“. Der
  eingeschaltete Cookie-Banner hatte dann nichts zurückzuhalten und erschien deshalb nicht, und der Prüfpunkt blieb offen.
  Ein DNS-Prefetch fragt nur den DNS-Server des Besuchers und schickt nichts an Google. Er zählt jetzt nicht mehr.
- Verwaiste `preconnect`-/`dns-prefetch`-Hinweise zu Diensten, die eine Einwilligung brauchen, entfernt Plakette jetzt aus den
  Seiten, wenn dort nichts mehr von diesem Dienst lädt (beim Cookie-Banner und beim Entfernen von Diensten). Ein Preconnect
  baut eine echte Verbindung auf und überträgt die IP-Adresse schon vor jeder Einwilligung.
- **Bilder in Bildschirmgröße galten als erheblicher Mangel** (Prüfpunkt „Bilder sind nicht unnötig groß“). Ein Foto mit
  1280 × 1280 px, das Besucher als WebP mit 304 KB bekommen, lässt sich nur mit sichtbarem Qualitätsverlust kleiner machen.
  Der Knopf konnte daran nichts ändern, also blieb der Befund für immer stehen. Solche Bilder zählen jetzt nicht mehr als
  Mangel: WebP/AVIF wird ausgeliefert, die lange Seite ist höchstens 1600 px und das Bild höchstens 500 KB groß. Beim
  Prüfpunkt steht dazu ein Hinweis.
- Kommt keins der beanstandeten Bilder mit mehr als 500 KB bei Besuchern an, ist der Prüfpunkt ein Hinweis und kein
  erheblicher Mangel mehr.

### Geändert
- Nach „Beheben“ sagt Plakette sofort, ob der Prüfpunkt erledigt ist. Ist er es nicht, steht dabei, was die neue Prüfung
  noch findet. Bisher blieb der Punkt einfach offen, ohne Erklärung.

## [1.8.1] - 2026-12-04

### Behoben
- **Verkleinerte Bilder wurden weiter beanstandet** (Prüfpunkt „Bilder sind nicht unnötig groß“). Optimierungs-Plugins
  wie CompressX legen WebP-/AVIF-Kopien an und liefern sie nach dem Browser aus, nicht nach der Größe – auch wenn die
  Kopie größer ist als das Bild. Hatte Plakette ein Bild verkleinert, bekamen Besucher deshalb weiter die alte, große
  Kopie (z. B. 1,1 MB AVIF statt 814 KB WebP). Plakette erneuert solche Kopien jetzt beim Verkleinern gleich mit: Eine neue
  Kopie bleibt nur, wenn sie kleiner ist als das Bild – sonst bekommen Besucher das Bild selbst. Das klappt auch bei
  Bildern, die sich selbst nicht weiter verkleinern lassen.
- Die Meldung „WebP-/AVIF-Kopie liegt daneben, wird hier aber nicht ausgeliefert“ stimmte in diesem Fall nicht. Plakette
  sagt jetzt, welche Kopie Besucher bekommen (z. B. „AVIF-Kopie von CompressX (1,1 MB) – sie ist größer als das Bild
  selbst“). Wandelt der Server oder ein CDN ein Bild erst beim Ausliefern um, steht auch das dabei.
- Die CompressX-Kopie eines WebP-Uploads (gleicher Dateiname im Ordner `compressx-nextgen`) wurde nicht erkannt.
- Nach einer Verkleinerung maß Plakette bis zu einer Stunde lang noch die alte Dateigröße. Jetzt wird das Bild gleich neu
  gemessen.
- Bilder, die nur in Entwürfen oder privaten Seiten stehen, zählen nicht mehr als verwendet. Kein Besucher lädt sie.

### Geändert
- Bleibt ein JPEG- oder WebP-Foto nach dem Verkleinern auf 2048 Pixel noch über 350 KB, verkleinert Plakette es in Stufen
  weiter (1920, 1600, 1280 Pixel), aber nie unter 1280 Pixel an der langen Seite. Bildgrößen, die dann größer wären als
  das Bild, nimmt Plakette aus dem `srcset`. Die Dateien bleiben liegen, und alles lässt sich rückgängig machen.

## [1.8.0] - 2026-12-02

### Neu
- **Bilder ohne alt-Attribut auf den ausgelieferten Seiten** (Prüfpunkt „Alle Bilder auf deinen Seiten haben ein
  alt-Attribut“, Barrierefreiheit). Bisher prüfte Plakette nur Bilder im Beitragsinhalt. Bilder aus Vorlagen – z. B. das
  Logo im Breakdance-Header oder das Titelbild einer Veranstaltung in einer Loop-Vorlage – fehlten, obwohl Google
  PageSpeed sie bei der Barrierefreiheit abzieht. Plakette untersucht jetzt das HTML der Startseite und der geprüften
  Unterseiten wie PageSpeed (fehlendes `alt`; `alt=""`, `aria-hidden` und `role="presentation"` gelten als in Ordnung).
- **Pro Bild wählen: „Zeigt etwas Wichtiges“ oder „Nur Schmuck (dekorativ)“.** Bei wichtigen Bildern gibt es direkt ein
  Eingabefeld mit Vorschlag (beim Logo „Logo <Name der Website>“). Plakette ergänzt das alt beim Ausliefern der Seite;
  Schmuckbilder bekommen ein leeres `alt=""`, wie PageSpeed es empfiehlt. Texte landen außerdem in der Mediathek, wenn
  dort noch keiner steht. Ein alt aus dem Editor hat immer Vorrang; alles lässt sich im Protokoll rückgängig machen.
- Auch im Prüfpunkt „Bilder haben einen Alternativtext“ (Beitragsinhalte) lässt sich ein Bild jetzt als Schmuck markieren.

## [1.7.0] - 2026-11-30

### Neu
- **Buzzsprout-Podcast-Player laden erst nach Klick.** Der Einbettungscode von Buzzsprout ist ein Skript
  (`buzzsprout.com/….js?container_id=…`), das erst im Browser einen Player-Rahmen schreibt – Plakette kannte den Dienst
  nicht, das Skript lud also ohne Einwilligung von buzzsprout.com. Mit der Zwei-Klick-Lösung ersetzt Plakette das Skript
  jetzt schon auf dem Server durch den Player-Rahmen und zeigt davor den gewohnten Platzhalter („Inhalt laden“). Erkannt
  werden Folgen-Player und Podcast-Player (klein und groß), auch in Breakdance-Codeblöcken. Buzzsprout steht nun im
  Dienste-Katalog (Prüfpunkte „Videos und Karten laden erst nach Klick“, „Fremde Dienste“, Cookie-Banner, Absatz für die
  Datenschutzerklärung).

### Behoben
- Die Sprachprüfung („Sprachangabe im HTML“) wertete die deutschen Texte der Zwei-Klick-Platzhalter als Seiteninhalt und
  hielt eine englische Seite mit mehreren Einbettungen deshalb für deutsch. Die Platzhalter zählen jetzt nicht mehr mit.
- Testskript `tests/e2e.sh`: neuere WordPress-Playground-Versionen setzen das Login-Cookie per Weiterleitung – das Skript
  hält jetzt die Cookies, sonst blieben alle Testschritte leer.

## [1.6.2] - 2026-11-26

### Behoben
- **Erklärungen bei bestandenen Prüfpunkten klangen nach einem Problem**, z. B. „Deine Website lädt Schriften von
  Google-Servern“ beim grünen Punkt „Schriften kommen vom eigenen Server“. Alle Erklärtexte sind jetzt allgemein
  formuliert („Viele Themes laden …“, „Von Haus aus …“) und stimmen bei „in Ordnung“ genauso wie bei einem Befund.

## [1.6.1] - 2026-11-25

### Behoben
- **Prüfung brach mit „kritischer Fehler“ ab**, wenn ein Link im Inhalt auf eine große Datei führte (z. B. eine
  Weiterleitung auf einen 12,8-MB-Download): Plakette lud die Datei komplett in den Speicher. Beim Abrufen von Seiten
  und Links liest Plakette jetzt höchstens 3 MB – für Status und HTML reicht das.

## [1.6.0] - 2026-11-25

### Neu
- **Breakdance-Artikel und das VG-Wort-Plugin Worthy:** Worthy sah bei Breakdance-Seiten bisher 0 Zeichen, weil es nur den
  WordPress-Editor liest. Plakette reicht Worthy jetzt den Text aus Breakdance weiter – für die Zeichenzahl (ab 1.800 Zeichen
  meldefähig) und für den Text, den Worthy an VG Wort meldet. Nach dem Speichern im Breakdance-Editor zählt Worthy neu;
  bestehende Breakdance-Artikel werden einmalig im Hintergrund nachgezählt, ohne dass du sie neu speichern musst.
  Auch der Zeichenzähler von Worthy im WordPress-Editor zählt den Breakdance-Text mit.
  Schalter: Einstellungen › Breakdance › „Breakdance-Inhalte an Yoast SEO, Rank Math und Worthy übergeben“ (Standard an).

## [1.5.1] - 2026-11-22

### Behoben
- Auf dem Handy überlagerte die Plakette während der Prüfung die Überschrift „Prüfung läuft …“ (ebenso beim ersten
  Aufruf ohne Prüfbericht). Die Überschrift steht jetzt neben der Plakette, der Text darunter.

## [1.5.0] - 2026-11-19

### Neu
- **Übersichtlichere Oberfläche:** statt einer langen Seite gibt es jetzt Ansichten – Mängel, Messungen, Statistik,
  Protokoll und Einstellungen. Die Leiste bleibt beim Scrollen oben stehen und lässt sich auf dem Handy wischen.
  Im Prüfbericht führt ein Knopf direkt zu den Einstellungen; jede Ansicht hat eine eigene Adresse
  (`#einstellungen-consent` öffnet z. B. gleich den Cookie-Banner), der Zurück-Knopf des Browsers funktioniert.
  Auf dem Handy steht die Plakette neben dem Ergebnis, die Bereichswerte zweispaltig, die Filter in einer wischbaren Zeile.
  Das Protokoll zeigt zuerst die letzten 15 Einträge.
- **Zusammenhängende Mängel werden gemeinsam aktualisiert:** Schaltet ein Knopf etwas ein, das auch andere Prüfpunkte
  betrifft (z. B. „Dateien von öffentlichen CDNs lokal ausliefern“ beim Cookie-Banner-Mangel), prüft Plakette diese
  Punkte sofort mit und meldet „Damit auch aktualisiert: …“. Gilt auch für Rückgängig und für gespeicherte Einstellungen
  (z. B. Firmendaten → Impressum).
- **Große Bilder: Falschbefunde ausnehmen und Fundstellen sehen.** Jedes bemängelte Bild hat einen Knopf „Ignorieren“
  (zurücknehmbar unter „Ausgenommen“) und zeigt, auf welchen Seiten, Vorlagen oder Beaver-Builder-/Breakdance-Teilen es
  verwendet wird – mit Links zum Ansehen und Bearbeiten.
- **Einstellungen › Cookie-Banner zeigt den Status:** ob der Plakette-Banner aktiv ist, ein anderes Tool läuft
  (z. B. CCM19, Borlabs, Complianz …), beide gleichzeitig (Warnung) oder gar keiner. Auch „Besucherstatistik“ zeigt,
  ob sie zählt.
- CCM19 wird als Cookie-Banner erkannt (Cloud und selbst gehostet, zurückgehaltene Skripte `text/x-ccm-loader`),
  steht mit Anbieter und Absatz für die Datenschutzerklärung im Dienste-Katalog.

### Behoben
- **„Ausgewählte Bilder verkleinern“ tat bei PNG-Fotos nichts** („0 Bilder verkleinert“): Fotos mit transparenten
  Stellen werden als PNG nicht kleiner. Plakette ersetzt sie jetzt durch eine WebP-Fassung (oft ein Zehntel der Größe)
  und trägt die neue Adresse überall ein, wo das Bild verwendet wird – im Inhalt und in Page-Builder-Daten (Beaver
  Builder, Elementor, Breakdance); der Builder-CSS-Cache wird neu erzeugt. Die alten Dateien bleiben liegen, alles ist
  rückgängig machbar. Was nicht geht, nennt die Meldung jetzt mit Grund.
- **CDN-Stylesheets mit Schriften** (z. B. `foundation-icons.css` von cdnjs): Plakette lädt die Schrift- und
  Bilddateien hinter den `url()`-Verweisen mit herunter und liefert alles lokal aus. Dateien, die grundsätzlich nicht
  lokal gehen (404, falscher Inhaltstyp, `@import` …), werden mit Grund vermerkt und nicht mehr stündlich neu versucht.
- Mehrteilige Korrekturen (Bilder in Paketen) brechen nicht mehr beim ersten fehlgeschlagenen Paket ab.

## [1.4.0] - 2026-11-13

### Neu
- **OpenStreetMap genauso gut versorgt wie Google:** neue Prüfung „Firmendaten stimmen mit OpenStreetMap überein“ –
  ohne API-Schlüssel und ohne Kosten. Plakette findet das Unternehmen selbst (Nominatim), verknüpft den Eintrag
  (`sameAs`/`hasMap` und neu `geo`-Koordinaten im Firmenprofil) und vergleicht Name, Adresse, Telefon, Öffnungszeiten
  und Website mit den Rohdaten der OSM-API. Öffnungszeiten werden zwischen OSM-Syntax (`Mo-Fr 09:00-18:00; Sa,PH off`)
  und den Firmendaten übersetzt. Abweichungen lassen sich übernehmen (rückgängig machbar) oder als Kartenhinweis an die
  OpenStreetMap-Community melden – fehlt das Unternehmen ganz, meldet Plakette es mit allen Angaben als fertige OSM-Tags.
  Ohne verbundenes OSM-Konto ändert Plakette die Karte nie selbst und zeigt an, ob ein Hinweis noch offen ist.
  Neues Feld „OpenStreetMap-Eintrag (Link)“ in den Firmendaten (freiwillig).
- **Korrekturen direkt in OpenStreetMap eintragen:** Unter Einstellungen › OpenStreetMap verbindest du Plakette mit
  deinem eigenen OSM-Konto (OAuth 2.0 mit PKCE, ohne Passwort in WordPress). Danach trägt Plakette die Korrekturen,
  die du auswählst, selbst in die Karte ein, statt Freiwillige per Hinweis darum zu bitten. Pro Korrektur entsteht
  ein Änderungssatz mit Beschreibung und Quelle; geändert werden nur die gezeigten Angaben deines eigenen Eintrags.
  Regeln aus OSM, die die Firmendaten nicht kennen (Feiertage `PH`, Saisonzeiten), bleiben erhalten,
  `check_date:opening_hours` wird gesetzt, Abkürzungen wie „Str.“ werden ausgeschrieben. Hat jemand den Eintrag
  inzwischen geändert, bricht Plakette ab. „Rückgängig“ im Protokoll stellt die alten Werte wieder her – solange
  niemand den Eintrag weiter bearbeitet hat. Den Namen ändert Plakette nie (in OSM steht der Name vom Schild).
  Getestet gegen den OSM-Testserver (`tests/osm-live.php`, Testmodus `define( 'PLAKETTE_OSM_DEV', true )`).

## [1.3.0] - 2026-11-13

### Neu
- **Google-Unternehmensprofil verknüpfen und abgleichen:** neues Feld „Google-Unternehmensprofil (Link)“ in den
  Firmendaten – der Link landet als `sameAs`/`hasMap` im Firmenprofil für Google. Mit einem eigenen API-Schlüssel
  (Einstellungen › „Google-Unternehmensprofil“, Places API (New)) liest Plakette das Profil und vergleicht Name,
  Adresse, Telefon und Öffnungszeiten mit den Firmendaten. Abweichungen lassen sich mit einem Klick übernehmen
  (rückgängig machbar). Plakette liest nur – am Profil bei Google ändert sich nichts.
- **Breakdance-Inhalte für Yoast SEO und Rank Math:** Beim Bearbeiten einer Breakdance-Seite reicht Plakette den Text
  aus Breakdance an die Inhaltsanalyse weiter (statt „0 Wörter“) und ergänzt die Wortzahl im Article-Schema von Yoast.
  Abschaltbar unter Einstellungen › Breakdance.
- **Sicherungen als erfüllt markieren:** Läuft die Sicherung über den Server, lässt sich der Punkt abhaken
  (rückgängig im Protokoll). Hoster können `define( 'PLAKETTE_BACKUPS', 'Name' );` setzen.

### Behoben
- **Breakdance-Seiten werden richtig gelesen:** „Sehr kurze Beiträge“ (bisher 0 Wörter), Bilder ohne Alternativtext,
  mehrere H1, kaputte Links, Titel- und Beschreibungsvorschläge, OS-Plattform-Link, veraltete Gesetzesnamen, Einbettungen
  (YouTube, Karten, iframes) und VG-Wort-Pixel berücksichtigen jetzt den Breakdance-Inhalt – auch in Breakdance-Headern,
  -Footern und -Vorlagen. Korrekturen werden direkt im Breakdance-Layout gespeichert und lassen sich rückgängig machen.
- **Cookie-Banner:** Cookies und Speicher-Einträge von Browser-Erweiterungen (z. B. Dark Reader, Passwortmanager,
  Grammarly, Werbeblocker) zählen nicht mehr als Fund der Website.
- **Protokoll:** Rückgängig machen von Werten mit Backslashes (z. B. JSON) beschädigt sie nicht mehr.

## [1.2.0] - 2026-11-13

### Neu
- **Bereich „Rechtliches“:** Impressum und Pflichtangaben, Datenschutz/DSGVO, Cookie-Banner, fremde Server,
  Kommentare und Barrierefreiheit (BFSG) stehen jetzt zusammen in einem eigenen Bereich. „Sicherheit“ enthält nur
  noch den Schutz vor Angriffen. Die vier Bereiche heißen: Rechtliches, Sicherheit, Geschwindigkeit, SEO.
  Gespeicherte Berichte werden beim Update einmalig umsortiert; der Verlauf der Bereichswerte beginnt neu.
- **Vorladen von Schriften und CDN-Dateien** (Einstellungen › „Bilder und lokale Kopien“): Schriften vorladen
  (mit Anzahl der Dateien), CDN-Dateien vorladen und ein Feld für weitere eigene Dateien.
- **Besucherstatistik direkt einschalten** (Einstellungen › „Besucherstatistik“) – bisher ging das nur als Ersatz
  beim Entfernen eines Tracking-Dienstes.
- **HTTPS-Weiterleitung auf Server-Ebene:** Die Behebung trägt die Weiterleitung an den Anfang der `.htaccess`
  ein (mit Selbsttest und automatischer Rücknahme), damit sie auch vor Seiten-Caches greift.

### Behoben
- **HTTPS-Befund mit Beleg:** Der Bericht zeigt genau, welche Adresse abgerufen wurde, was der Server geantwortet
  hat und – per Gegenprobe am Cache vorbei – ob ein Seiten-Cache die Ursache ist (z. B. WP-Optimize liefert die
  gespeicherte Seite auch über http aus, obwohl WordPress richtig weiterleitet).
- **Große Bilder:** Bilder, die nur in der Mediathek liegen und auf keiner Seite verwendet werden, zählen nicht
  mehr als Mangel. Plakette durchsucht dafür Inhalte, Page-Builder-Daten, Beitragsbilder, Galerien und
  Theme-Einstellungen.
- **Beschreibungen für Google:** Impressum, Datenschutzerklärung, AGB, Widerruf, Warenkorb/Kasse und Seiten, die
  für Suchmaschinen ausgeblendet sind, brauchen keine Meta-Beschreibung und werden nicht mehr bemängelt.
- **Einstellungen › Moderne Bildformate:** zeigt jetzt, wer die modernen Formate wirklich ausliefert (Plakette,
  EWWW, CompressX …) statt nur „Ausgeschaltet“.
- **Mobilansicht des Prüfberichts:** Titel der Prüfpunkte werden nicht mehr in eine schmale Spalte gequetscht,
  Bereichs-Reiter und Einstellungen laufen nicht mehr aus dem Bildschirm, lange Adressen und Dateinamen umbrechen.

## [1.1.1] - 2026-11-10

### Behoben
- Impressum und Datenschutzerklärung werden so geprüft, wie Besucher sie sehen. Plakette ruft die Seite im
  Frontend ab, Shortcodes wie von eRecht24, Page-Builder und Blöcke werden also mitgelesen. E-Mail-Adressen nur
  als `mailto:`-Link oder hinter Cloudflare-Schutz zählen ebenfalls. Damit gibt es keine Fehlbefunde mehr wie
  „E-Mail und PLZ fehlen“, obwohl sie im eingebundenen Impressum stehen.

### Geändert
- Mindestens PHP 8.2: Versionen ohne Sicherheitsupdates (8.1 und älter) werden nicht mehr unterstützt.

## [1.1.0] - 2026-11-10

### Neu
- **Bannerfreie Website als Ziel:** Die Prüfung „Cookie-Banner nötig?“ (Bereich Datenschutz) arbeitet mit Beweisen.
  Eine Messung im Browser zeigt, was beim ersten Besuch gespeichert und an fremde Server geschickt wird. Plakette
  sagt dann eindeutig: kein Banner nötig, Banner nötig und vermeidbar (mit Maßnahmen zum Anklicken) oder Banner
  überflüssig (lässt sich abschalten).
- **Plakette-Statistik:** Besucherzahlen ohne Cookies und ohne Einwilligung, als Ersatz für Google Analytics.
- **„Dienst entfernen“:** nimmt Tracking-Skripte aus der Seite oder deaktiviert das Plugin, das sie einfügt.
- **Cookie-Banner nur dort, wo er nötig ist:** Seiten ohne einwilligungspflichtige Inhalte bleiben bannerfrei.
- **VG-Wort-Zählpixel** wird erkannt und mit Quellenangabe bewertet.
- **Sicherheitslücken:** täglicher Abgleich von WordPress, allen Plugins und Themes mit der CVE-Datenbank von
  WPVulnerability (CVE/NVD, Wordfence, Patchstack, WPScan). Bei Treffern gibt es einen roten Hinweis im ganzen
  Admin-Bereich, eine Zahl am Menüpunkt und eine E-Mail. Plakette behebt Lücken per Update oder deaktiviert das
  Plugin, wenn es kein Update gibt.
- **Dashboard-Widget:** Punktzahl je Bereich, die wichtigsten offenen Punkte, Sicherheitslücken und Besucher.
  Dazu eine wöchentliche automatische Prüfung.
- **AVIF:** AVIF- und WebP-Kopien aller Bilder. Sie werden mit Rückfall auf das Original ausgeliefert, damit
  ältere Browser nie ein kaputtes Bild sehen. Im Test waren die Bilder 55–58 % kleiner.

### Geändert
- Bildprüfungen bewerten, was Besucher wirklich herunterladen: EWWW, CompressX, ShortPixel, Imagify und andere
  werden erkannt, auch Umschreibungen auf dem Server. Keine Fehlalarme mehr bei Seiten, die längst WebP/AVIF ausliefern.
- „Beiträge und Seiten ohne Beschreibung“ listet alle betroffenen Beiträge mit Links zum Ansehen und Bearbeiten.
  Mit Yoast, Rank Math, SEOPress oder The SEO Framework speichert Plakette die Beschreibungen direkt dort.
- DSGVO, Cookie-Banner und Datenschutzerklärung gehören jetzt zum Bereich **Datenschutz**.
- Mindestens PHP 8.1 (PHP 7.4 und 8.0 bekommen keine Sicherheitsupdates mehr).
- Links aus Dashboard und Hinweisen öffnen direkt den passenden Prüfpunkt.

## [1.0.0] - 2026-11-09

Erste Version als „Plakette – Website-Hauptuntersuchung“. Entstanden aus „Prüfstand – SEO & Ladezeit“ und fasst
die Plugins „i-make.media Toolkit for Breakdance“ (1.1.1) und „SEO-Helfer für Breakdance“ (1.2.0) zusammen.

### Neu
- Vier Bereiche mit eigener Punktzahl: **Datenschutz**, **Sicherheit** (inkl. Recht & DSGVO, Cookie-Banner und
  Barrierefreiheit nach BFSG), **Geschwindigkeit** und **SEO** – über 80 Prüfpunkte, fast alle mit Ein-Klick-Behebung,
  jede Änderung im Protokoll rückgängig zu machen.
- Datenschutz: eigener Cookie-Banner nach TDDDG/DSGVO (blockiert Tracking bis zur Einwilligung, funktioniert mit
  Seiten-Cache), Zwei-Klick-Platzhalter für YouTube, Vimeo, Google Maps & Co., Google Fonts und CDN-Dateien lokal,
  lokale Profilbilder statt Gravatar, gekürzte Kommentar-IPs, Datenschutzhinweis am Kommentarformular,
  Übersicht aller fremden Server.
- Sicherheit: WordPress-, Plugin- und Theme-Updates, automatische Updates, Sicherheitsschlüssel, Login-Sperre nach
  Fehlversuchen, Sicherheits-Header, gemischte Inhalte, Benutzernamen-Ausspähung, XML-RPC, Admin-Benutzername,
  Datei-Editor, Fehlerausgaben, öffentliches debug.log, Verzeichnislisten, offene Registrierung, Versionsangaben,
  ungenutzte Plugins/Themes, Backups.
- Recht: Impressum nach § 5 DDG aus den Firmendaten, Datenschutzerklärung aus den erkannten Diensten,
  fehlende Dienste in der Datenschutzerklärung ergänzen, Rechtliches auf jeder Seite verlinkt, veraltete
  OS-Plattform-Links und Gesetzesnamen (TMG, RStV, TTDSG), Shop-Bestellknopf und -Pflichtseiten,
  Barrierefreiheitserklärung (BFSG).
- Barrierefreiheit: Sprache der Seite, Zoom erlaubt, Formularfelder beschriftet, Links ohne Text beschriftet,
  barrierefreie Breakdance-Einblendungen.
- Geschwindigkeit: LCP-Bild automatisch erkannt (auch bei Page-Buildern) mit Vorrang und WebP, fehlende Bildmaße.
- SEO: Firmenprofil für Google (LocalBusiness mit Adresse, Öffnungszeiten, Angeboten), Beitragsbilder aus dem
  Inhalt, Bilder in der Yoast-/Rank-Math-Sitemap (inkl. Breakdance-Bilder).
- Breakdance: Kapitel-Navigation und Autoren-Bio als dynamische Felder (wie im SEO-Helfer).
- Übernahme der alten Plugins: Einstellungen werden übernommen, die alten Plugins deaktiviert (rückgängig machbar).
- Einstellungen im Plugin: Firmendaten (einmal eintragen für Impressum, Datenschutzerklärung und Google),
  Cookie-Banner-Texte, Breakdance, automatische Updates.
- Updates aus GitHub-Releases, automatische Installation abschaltbar. Nach Änderungen werden die Caches von
  WP-Optimize, WP Super Cache, Autoptimize, WP Rocket, W3 Total Cache und LiteSpeed geleert.
