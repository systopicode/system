# Team: Vorschläge an die zuständige Person

Stand 2026-10-30.

Hier liegt, was jemand für einen Bereich vorschlägt, für den ein anderer
zuständig ist. Die zuständige Person entscheidet, ob und wie es in ihr
Konzept passt. Sie übernimmt den Vorschlag in Code und Doku, überarbeitet
ihn oder lehnt ihn ab.

## Zuständigkeiten

| Bereich | Lead | Git |
|---|---|---|
| GUI: Layout, CSS, Pylon, Navigation, Client-JS, Optik der Panels | Lars | `sabietzki` |
| Client-Kern: `public/js/core/domLayer.js`, `core/focus.js`, `core/server/server.js` (Rendern, Fokus, Requests; einzelne Edits von Lars möglich) | Oliver | `ohjay666` |
| alles andere (Rechte, ORM, Datenbank, Auth, Controlmap, Deployment …) | Oliver | `ohjay666` |

Wer eine Doku in `.cursor/docs/` verantwortet, steht in ihrer zweiten
Zeile:

```markdown
# Titel
Lead: Lars (sabietzki)
```

Fehlt die Zeile, gilt die Tabelle oben.

## Die Regel

1. **Eine Doku eines anderen Leads wird nicht direkt geändert.** Betrifft
   eine Änderung etwas, das jemand anderes dokumentiert hat oder verantwortet,
   kommt sie als Vorschlag hierher. `.cursor/docs/` bleibt unangetastet.
2. **Auch Code dieses Bereichs** (GUI: CSS, Layout, JS) wird nicht nebenbei
   umgebaut. Wer ihn für die eigene Arbeit braucht, nimmt die kleinste
   Lösung, die das bestehende Konzept benutzt, und schreibt den Rest als
   Vorschlag auf.
3. **Ein Vorschlag ist eine Datei** `JJJJ-MM-TT-thema.md` mit diesem Kopf:

   ```markdown
   # Thema
   Von: Oliver · Für: Lars · Status: offen · 2026-10-30
   ```

   Darunter stehen der Anlass, der Vorschlag (gern mit Code-Schnipsel) und
   die betroffenen Dateien.
4. **Der Lead entscheidet** und trägt das Ergebnis in die Liste ein:
   `übernommen` (mit Commit bzw. Doku), `überarbeitet` (wie), `abgelehnt`
   (warum). Die Datei bleibt liegen, bis sie übernommen oder abgelehnt ist,
   danach kommt sie nach `team/archive/`.
5. **Claude** prüft vor jeder Änderung an `.cursor/docs/` die Lead-Zeile. Ist
   der Lead nicht die Person, mit der Claude gerade arbeitet, legt Claude
   hier einen Vorschlag an und sagt Bescheid, statt die Doku zu ändern.

## Liste

| Datum | Thema | Von | Für | Status | Ergebnis |
|---|---|---|---|---|---|
| 2026-10-30 | [Pylon so breit wie sein Inhalt, gezogene Breite für jedes Panel merken](2026-10-30-pylon-breite.md) | Oliver | Lars | offen | in admin/controlmap eingebaut, zur Entscheidung |
| 2026-11-02 | [Query-Werte mit `%xx` werden beim Ajax-GET doppelt kodiert](2026-11-02-query-encoding.md) | Oliver | Lars | offen | in admin/controlmap umgangen (`nodeHref`, Punkte statt Slash) |
| 2026-11-02 | [Mehrere Karten, eine Tabelle: gleich breite Spalten über Karten hinweg](2026-11-02-card-table.md) | Oliver | Lars | offen | in admin/controlmap/discover eingebaut (`cardTable`), zur Übernahme nach 24_table.css |
| 2026-11-02 | [Nach dem Rendern verliert ein Feld im Pylon-`nav` den Fokus](2026-11-02-nav-blur.md) | Oliver | Lars | offen | in admin/controlmap umgangen (Feld außerhalb `nav`) |
| 2026-11-03 | [auth liegt oben: `auth/` statt `admin/auth/`](2026-11-03-auth-top-level.md) | Oliver | Lars | offen | verschoben; Kopf und Body-Klasse minimal angepasst, Modul-CSS/JS von admin zur Entscheidung |
| 2026-11-04 | [Anmeldung umgebaut: was an der GUI hängt](2026-11-04-auth-workflows.md) | Oliver | Lars | offen | umgesetzt wie abgesprochen, Aussehen und gui.md zur Durchsicht |
| 2026-11-17 | [Editor-Präsenz der Pages über relay statt Abfrage alle 2 s](2026-11-17-editor-presence.md) | Oliver | Lars | offen | 2026-11-20 ohne relay umgesetzt (Präsenz reist mit jedem Request, kein Timer), JS-Block in pages.js zur Durchsicht |
| 2026-11-19 | [Media Settings und alter Datei-Editor entfernt: was in der GUI übrig ist](2026-11-19-media-settings-gui.md) | Oliver | Lars | offen | Panel und alter Editor weg, totes CSS/JS und gui.md zur Entscheidung |
| 2026-11-27 | [Pages: Einstiege in den Site-Editor (Default-Site, neue Site)](2026-11-27-site-entry-points.md) | Oliver | Lars | offen | Globus in der treeNavi wieder da, „New site“ im Site-Editor; Platz/Optik zur Entscheidung |
| 2026-11-30 | [Media-Liste im Main-Panel und Media Settings: neue Oberfläche](2026-11-30-media-list-view.md) | Oliver | Lars | offen | umgesetzt mit vorhandenen Mustern (widget, tableScroll, splitApply), Optik/Mobile zur Entscheidung |
| 2026-12-01 | [Media Library: Burger-Menü an der Kachel (Copy, Duplicate, Edit, Replace)](2026-12-01-mml-burger.md) | Oliver | Lars | offen | umgesetzt mit Kontextmenü und vorhandener Ablage, Optik und Desktop-Einfügen zur Entscheidung |
| 2026-12-10 | [Pylon-Sheet: Detail scrollt am Desktop nicht](2026-12-10-pylon-sheet-scroll.md) | Oliver | Lars | offen | in admin/signage umgangen (Regel auf `.pylonSheetLayout.signage`), zur Übernahme nach 30_layout.css |
| 2026-12-11 | [Signage nach Phase 7: CMS-Export am fluxo SERVER, Player, Schlüssel](2026-12-11-signage-phase7-player.md) | Oliver | Lars | offen | Phase 7 in main gemergt; `publish --cms-export` versteht Manifest Format 2 nicht, Loader/Player zur Durchsicht, Phase 8 gebaut (Branch `oj/signage-phase8`) zur Durchsicht |
