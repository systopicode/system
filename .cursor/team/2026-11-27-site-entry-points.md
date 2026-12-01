# Pages: Einstiege in den Site-Editor (Default-Site, neue Site)
Von: Oliver · Für: Lars · Status: offen · 2026-11-27

## Anlass

Mit „neue gui 0.1“ (cms `3af0a3c`) sind im Pylon der Pages zwei Einstiege
weggefallen:

- der Globus in `ul.treeNavi` → `./?site=default` (Einstellungen der
  Default-Site, die keinen Knoten im Baum hat),
- „Site“ im Add-Menü → `./?site=new` (neue Site anlegen).

`panel.php`, `site.tpl.php` und `actions.php` bedienen beide Adressen
weiterhin, nur führte kein Klick mehr hin. Sites mit Knoten (z. B.
`?id=751`) erreicht man über den Baum, die Default-Site gar nicht.

## Umgesetzt (kleinste Lösung im bestehenden Konzept)

- `cms/panels/admin/010_pages/pylon.tpl.php`: ein `<li>` mit
  `cmsIcon-globe` in `ul.treeNavi` (wie vor 3af0a3c), Titel „Edit default site“.
- `cms/panels/admin/010_pages/site.tpl.php`: Link „New site“ (`./?site=new`)
  hinter der Seitenzahl im Site-Editor.

## Zur Entscheidung

- Platz und Icon des Globus in der Toolbar.
- Wo „Neue Site“ hingehört: zurück ins Add-Menü neben „Add Page“
  oder im Site-Editor lassen.
