# Media-Liste im Main-Panel: neue Oberfläche zur Durchsicht
Von: Oliver · Für: Lars · Status: offen · 2026-11-30

## Anlass

Die Media Library einer Seite lässt sich jetzt als Liste im Main-Panel öffnen
(`admin/pages/?id=<seite>&media=<gruppe>`): Vorschau, Dateiinfos, Media
Settings, Tags, Sortieren per Ziehen oder ↑/↓. Dazu gibt es das Panel
`admin/settings/media` (Media Settings). Hintergrund und Datenmodell:
`packages/cms/docs/media-settings-and-gallery.md`.

## Was an der GUI neu ist (kleinste Lösung im bestehenden Konzept)

- **Pylon, Media Library:** Listen-Knopf (`.mediaGroupList`, Icon `list`)
  neben dem Info-Knopf am Gruppentitel. Das h4-Grid hat dafür eine dritte
  Spalte bekommen (`pages.medialist.css` überschreibt
  `grid-template-columns` aus `pages.mml.css`). Die aktive Gruppe ist gelb.
- **Kopf (`media/controls.tpl.php`):** in der Liste `Crumbs inkl. Seite`, dann
  `Media Library › [Gruppe ▾]` als `splitApply` (Optik vom Sprachschalter
  abgeschrieben: `.mediaGroupSwitch`), rechts ein ✕ zurück zur Vorschau.
  Die Gerätebreiten-Leiste fehlt in der Liste.
- **Liste (Panel `admin/pages/media/`, `main.tpl.php`):** `widget` +
  `tableScroll`, Ziehen über die vorhandenen `div.sort.v` mit
  `drop_accept="media"` (dieselben Drop-Actions wie die Kacheln). Spalten:
  Reihenfolge | Datei (Thumb 9rem, 4:3, Stift → Editor) | Settings (Grid
  4 Spalten, unter 1280px 2). Die Poster-Zeile (erstes Medium) ist leicht
  gelb hinterlegt, die gewählte Zeile stärker mit Balken links.
- **Sidebar der Liste (`media/sidebar/`):** Markup der Seiten-Sidebar
  (`aside.cms`, `details.sidebarSection`), ohne Tabs; Kopf mit Name des
  gewählten Mediums, Sektionen Tags und Permissions. Breite/Eingeklappt sind
  die der Seiten-Sidebar.
- **Upload am Listenende:** gestrichelte Fläche mit +, dasselbe Markup wie
  das + der Pylon-Library (`li.title` > `li.upload[data-upload-many]`), damit
  `upload/panel.js` unverändert greift; Optik in `pages.medialist.css`
  (`.mediaListUpload`) aus `pages.mml.css` abgeschrieben.
- **Drag & Drop in die Liste:** `upload/panel.js` (Client-JS, dein Bereich)
  minimal erweitert: `dropHost` nimmt auch `.mediaListView`; ein Drop irgendwo
  auf der Liste geht in deren Gruppe (`listPlus()` → das + am Ende, markiert
  mit `fileOver`). Ein Drop auf eine Zeile ersetzt nichts – Ersetzen bleibt
  bei den Kacheln im Pylon. Diff: 12 Zeilen.
- **Media-Settings-Panel:** `020_media/media.css` importiert
  `../010_page/page.css` (`@import … layer(cms)`), damit die Liste und die
  Lightbox aussehen wie die Page Settings, ohne CSS zu kopieren.

## Zur Entscheidung

1. Platz und Optik von Listen-Knopf, Gruppenschalter und ✕, Auswahl-Optik.
2. Mobile: die Tabelle ist nicht `stacked`; auf schmalen Ansichten wird
   gescrollt. Soll sie wie andere Listen stapeln?
3. Ob die Muster (Settings-Grid) nach `24_table.css`/`tags.css`
   gehören und `pages.medialist.css` dann schrumpft.
4. `@import` in `media.css` – oder lieber page.css in einen gemeinsamen Ort.

## Betroffene Dateien

- `packages/cms/panels/admin/010_pages/media/` (neu: Liste, Kopf, Sidebar)
- `packages/cms/panels/admin/010_pages/pages.medialist.css` (neu)
- `packages/cms/panels/admin/010_pages/controls.tpl.php`, `main.tpl.php`, `sidebar.tpl.php` (geben an media/ weiter), `mml.tpl.php`
- `packages/cms/panels/admin/030_settings/020_media/` (neu, `media.css`)
