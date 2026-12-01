# Media Library: Burger-Menü an der Kachel
Von: Oliver · Für: Lars · Status: offen · 2026-12-01

## Anlass

Wunsch des Benutzers (Skizze): jede Kachel der Media Library im Pylon bekommt
ein Burger-Menü mit Copy to clipboard, Duplicate, Edit und Replace. Edit und
Replace gibt es schon als Knöpfe auf der Kachel, das Menü bietet sie noch
einmal mit Text an.

## Umgesetzt (kleinste Lösung mit vorhandenen Mustern)

- **Knopf** `button.thumbMenu` in `.thumbActions` (`mml.tpl.php`), oben
  rechts auf der Kachel, Icon `bars`. Er öffnet dasselbe Kontextmenü wie der
  Rechtsklick (`data-on_click='mml/getMmlContextmenu'`). `openContextMenu()`
  setzt das Menü an den Knopf, wenn er per Tastatur ausgelöst wird.
  Das CSS steht in `pages.mml.css` direkt vor der Regel für den File-Input:
  transparent, weiß, 1.1rem, auf Touch 1.6rem.
- **Menü** `mml/contextmenu.tpl.php`: Einträge mit Text (Copy to clipboard,
  Duplicate, Edit, Replace…), darunter die bisherige Icon-Zeile (Original,
  Download, Delete). Das alte Edit-Icon (crop) fällt dort weg, weil Edit jetzt
  oben mit Text steht. Duplicate, Replace und Delete erscheinen nur, wenn
  der Benutzer schreiben darf. Bei einem Alias gibt es kein Duplicate.
- **Clipboard**: Es ist die vorhandene interne Ablage aus `panel.js` (bisher
  nur über langes Drücken auf dem Handy erreichbar). Neu sind
  `sys.pagesMedia.copy(id)` und `sys.pagesMedia.replace(id)`. Replace klickt
  den Replace-Input der Kachel.
- **Einfügen am Desktop**: `HTMLeditor.contextmenu.js` (`contextMenuWW`) zeigt
  „Paste media“ jetzt auch mit der Maus, wenn etwas in der Ablage liegt, als
  ersten Knopf der Leiste. Vorher gab es ihn nur auf Touch und Mobile.

## Zur Entscheidung

- Platz und Optik des Burgers. In der Skizze sitzt der Griff oben links, bei
  uns ist er oben mittig.
- Der Einfüge-Knopf am Desktop: Icon, Reihenfolge, ob er ein Label braucht.
- Die gemischte Menüform (Text-Einträge über einer Icon-Zeile) in
  `10_dropdown.css` (`.mediaContextMenu`).

## Dateien

- `packages/cms/panels/admin/010_pages/mml.tpl.php`, `pages.mml.css`, `panel.js`
- `packages/cms/panels/admin/010_pages/mml/contextmenu.tpl.php`, `mml/actions.php` (`duplicateMedia`)
- `packages/system/public/js/gui/HTMLeditor.contextmenu.js`
- Server: `packages/system/src/Tables/Medias/Duplicate.php` (neu), `Removal.php`
