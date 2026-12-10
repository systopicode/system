# Pylon-Sheet: Detail scrollt am Desktop nicht
Von: Oliver · Für: Lars · Status: offen · 2026-12-10

## Anlass

In admin/signage/devices war der untere Teil eines Servers (Versionen,
Ereignisse) am Desktop nicht erreichbar: Die Seite ließ sich nicht scrollen.

Gemessen in Edge bei 2217 × 890:

| Element | sichtbar | Inhalt | overflow-y |
|---|---|---|---|
| `section.cms.pylonSheetDetail` | 4151 | 4211 | auto |
| `div.pylonSheetLayout` | 4211 | 4211 | visible |
| `div.flexColumn` | 754 | 4211 | visible |
| `body` | 797 | 4219 | hidden |

Der Wrapper `div.pylonSheetLayout` ist ein Block mit `min-height: auto` als
Kind von `.flexColumn`. Er wächst mit seinem Inhalt, deshalb hat
`section.cms` (`height: calc(100% - 60px)`, `overflow-y: auto`) nichts zum
Scrollen, und `body` schneidet ab. Panel Map
(`admin/access/panelmap`) hat dieselbe Struktur und vermutlich denselben
Fehler, sobald ihr Detail höher als das Fenster wird.

## Vorschlag

In `public/css/30_layout.css` beim Desktop-Block der Pylon-Sheets:

```css
@media (min-width: 1025px) and (orientation: landscape), (min-width: 1401px) {
    .cms .pylonSheetLayout { display: flex; flex-direction: column; min-height: 0; }
    .cms .pylonSheetLayout > .pylonSheetDetail { height: auto; min-height: 0; }
}
```

Mobil bleibt alles, wie es ist.

## Übergangslösung

Bis zur Entscheidung steht genau diese Regel, beschränkt auf
`.pylonSheetLayout.signage`, in `packages/signage/panels/admin/015_signage/signage.css`.
In Edge geprüft: Das Detail scrollt bis zum letzten Ereignis. Wird die Regel
in `30_layout.css` übernommen, kann sie dort raus.

## Betroffene Dateien

- `system/public/css/30_layout.css`
- `signage/panels/admin/015_signage/signage.css` (Übergang)
- `system/panels/admin/080_access/030_panelmap/` (gleiche Struktur)
