# Roadmap

Was für Plakette geplant ist. Erledigtes wandert von hier ins [CHANGELOG](CHANGELOG.md).

Stand: Version 1.12.0, 2026-12-22

## Geplant

### Hintergrundbilder aus CSS-Dateien erkennen
**Warum:** Der Prüfpunkt „Bilder sind nicht unnötig groß“ kennt `<img>`, `<picture>` und seit 1.11.1 Hintergründe direkt am Element
(`style="background-image: …"`). Hintergründe aus CSS-Dateien und `<style>`-Blöcken fehlen. Bei Page Buildern stehen dort oft die
großen Bilder von Kopfbereichen und Abschnitten – Plakette kann hier fälschlich Entwarnung geben.

**Schwierigkeit:** Die Adressen im CSS zu finden ist leicht. Offen bleibt dabei, ob der Browser das Bild auf dieser Seite und in dieser
Bildschirmbreite wirklich lädt: Selektor ohne Treffer, `@media`, überschriebene Regeln, ausgeblendete Elemente, Variablen,
`image-set()`. Einfach alle Adressen zu melden, gäbe falschen Alarm.

**Weg:** Den Browser fragen statt CSS nachzubauen. Die Messung in `admin.js` lädt Seiten schon in einem Rahmen in Handybreite und liest
`performance.getEntriesByType( 'resource' )`.
1. Einträge mit `initiatorType` = `css` und Bildformat sammeln (Adresse, Bytes, Seite), Schriften aussortieren. Durch die Seite
   scrollen, damit nachgeladene Hintergründe dabei sind.
2. Ergebnis per REST speichern (Adressen nur nach Prüfung) und in `speed_images` wie die Zeilen mit `via` = `css` auswerten.
   Inline-Hintergründe nicht doppelt zählen.
3. Nicht nur die Startseite messen, sondern auch die Seiten der Stichprobe.
4. Ohne Messung (z. B. wöchentliche Prüfung per Cron): Adressen aus dem CSS nur als Hinweis „bitte im Browser messen“, nie als Mangel.

**Beachten:** Die Pixeldichte ist die des Rechners, an dem gemessen wird, nicht die eines Handys. Dateien von fremden Servern melden ohne
`Timing-Allow-Origin` keine Größe – dann über `Plakette_Image_Delivery::probe()` nachmessen.

**Fertig, wenn** eine Testseite mit diesen Fällen stimmt:
- großes Hintergrundbild aus einer CSS-Datei → Befund mit Dateiname, Größe und Seite
- Regel ohne passendes Element, überschriebene Regel, nur für den Desktop gedachtes Bild → kein Befund am Handy
- dasselbe Bild inline und im CSS → ein Befund
- die gemeldeten Dateien entsprechen denen, die Chromium in derselben Breite lädt
