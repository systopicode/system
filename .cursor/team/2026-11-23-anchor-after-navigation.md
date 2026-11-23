# Anker nach AJAX-Navigation, focusPath-Meldung bei Links
Von: Oliver · Für: Lars · Status: offen · 2026-11-23

## Anlass

galerie-lattemann.de, Seite „Künstler“: Die Links zeigen auf
`../ausstellungen/#november_2025`. Nach dem Klick lud die neue Seite, stand
aber oben statt am Anker. Nach einem Reload stimmte es, denn da springt der
Browser selbst.

In `public/js/core/server/server.js` (dein Block vom 2026-10-27, `5a4e4778`)
scrollt die Seite nach einer Antwort nur in einem Fall zum Anker: wenn sich nur
der Hash ändert. Ändert sich der Pfad, gilt „A new page starts at the top“, und
der Hash geht verloren.

## Eingebaut (kleinste Lösung)

Im Navigationszweig, nach dem Zurücksetzen auf oben:

```js
// ../ausstellungen/#mai_2025: the new page at its anchor, as a reload does
var anchor = call.url.hash ? document.getElementById(call.url.hash.replace('#', '')) : null;
if (anchor) {
    anchor.scrollIntoView(true);
}
```

Ohne Hash oder ohne passendes Element bleibt es beim Sprung nach oben. Bitte
prüfen, ob das zu deinem Scroll-Konzept passt (`scrollHold`, `revealScroll`,
weiches Scrollen). Vielleicht gehört es an eine andere Stelle.

## Vorschlag: focusPath bei Links und Buttons still

Nach demselben Klick meldet `focus.js`:

```
focusPath: 114 candidates for the focused element, 33 before - set data-focus-id <a>
```

Der angeklickte Link hat den Fokus, und für ein `<a>` ohne `name`/`data-field`
ist die lose Signatur nur der Tag. Bei vielen Links findet sich kein
eindeutiges Gegenstück. Danach wird ganz normal neu gebaut, die Meldung ist
also nur Rauschen. Wirklich nötig ist das Festhalten des Fokus für Felder, in
die man tippt (`input`, `textarea`, `select`, contenteditable).

Vorschlag: In `find()` bei `A` und `BUTTON` ohne `data-focus-id` gleich `null`
zurückgeben, ohne `f()`. Oder die Meldung nur für Felder ausgeben.

## Dateien

- `public/js/core/server/server.js`: der eingebaute Block (Navigation, ca. Z. 603–614)
- `public/js/core/focus.js`: `find()`, Z. 106–134
