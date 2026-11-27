# Media: Master, Seitenverhältnisse, Größenstufen

Stand 2026-11-17. Wie aus einem hochgeladenen Bild die Bilder einer Seite
werden. Plan und Entscheidungen:
`.cursor/plans/media-crop-ratios.plan.md`, Bedienung des Editors:
`.cursor/plans/media-crop-editor-gui.md` (beide nicht im Repository).

## Begriffe

| Begriff | Bedeutung |
|---|---|
| **Original** | der Upload, wird nie verändert — `var/original/<id-Pfad>/<datei>` |
| **Master** | Original → gespiegelt → gedreht → Master-Crop → Look. Die Pixel des Originals 1:1, nie hochskaliert |
| **Ratio** | Seitenverhältnis aus den Settings, immer ein gekürzter Ganzzahlbruch (`16:9`) |
| **Size** | Megapixel-Stufe aus den Settings |
| **Variante** | Master oder Ratio, in eigenen Pixeln oder in einer Size |
| **Hand-Crop** | im Editor gesetzter Ausschnitt einer Ratio; alles andere wird berechnet |
| **POI** | Point of Interest: Stelle des Bildes, die in berechneten Ausschnitten bleiben soll |

Ein Crop ist **Ratio + Ausrichtung + Scale + Basis** (`Media\CropBox`),
gelesen gegen ein Bezugsbild (Ratio-Crop: der Master; Master-Crop: der Kasten
um das gedrehte Original). Die Basis sagt, worauf sich Ausrichtung und Scale
beziehen:

| | `fill` (Bildrand bleibt außerhalb) | `fit` (Hintergrund darf sichtbar werden) |
|---|---|---|
| Berührpunkt | Punkt a des Rahmens auf Punkt a des Bildes (wie `background-position` in Prozent) | Punkt a des Rahmens auf Punkt 1 − a des Bildes |
| `a = 0` | bündig links / oben | Bild liegt links / oben neben dem Rahmen, berührt ihn (leer) |
| `a = 1` | bündig rechts / unten | Bild liegt rechts / unten neben dem Rahmen (leer) |
| `a = 0,5` | mittig | mittig |
| `scale = 1` | „fill in": größter Ausschnitt der Ratio ohne Rand | „fit in": das ganze Bild im Rahmen |
| erlaubt | 0 ≤ a ≤ 1, scale ≥ 1 — dann liegt der Rahmen innen | 0 ≤ a ≤ 1, scale beliebig |

- `align_x`, `align_y` (PHP `alignX`/`alignY`, JS und Anfragen `ax`/`ay`),
  in beiden Basen 0–1: über diesen Bereich geht der Rahmen von einem Ende
  zum anderen.
- `scale`: Vergrößerung über Scale 1 der Basis. Beim gedrehten Master ist
  „fill in" der größte Rahmen, der ganz im gedrehten Bild liegt, „fit in"
  der Rahmen um den Kasten des gedrehten Bildes.
- `basis`: `fill` oder `fit`, ohne Angabe `fill`. Automatische Crops haben
  die Basis des Masters (`CropSet::basis()`): ein Master „fit in" hat seine
  Crops „fit in" (siehe Resolver).

**Warum Ausrichtung statt Mitte:** Ändert sich das Bezugsbild (ein neuer
Master unter den Crops), behält ein Crop Ausrichtung, Scale und Basis:
bündig links bleibt bündig links und innen, „fit in" mittig bleibt „fit in"
mittig.

**Warum zwei Basen:** Umrechnung je Achse, `f` = Rahmenlänge / Bildlänge:

```
fill:  Mitte = a + f·(0,5 − a)        a = (Mitte − f/2) / (1 − f)
fit:   Mitte = 1 + f/2 − a·(1 + f)    a = (1 + f/2 − Mitte) / (1 + f)
```

In `fill` ist `f = 1` singulär: Der Rahmen füllt die Achse (bei Scale 1
immer eine), es gibt nichts zu verschieben, der Wert bleibt stehen und wirkt
erst, wenn sich das Bezugsbild ändert. In `fit` ist `1 + f` nie 0: Der
Rahmen lässt sich auf jeder Achse verschieben, auch wenn er genau so lang ist
wie das Bild (Master = Original). Der Editor rechnet beim Ziehen und Zoomen
mit der Mitte (`centredAt()`).

## Settings

In `config.json`, im Admin unter Settings › System › Config, Block „Media"
(Schema `system/config/config.schema.json`, `x-project`):

```json
"packages": { "system": { "media": {
  "ratios":  ["2:1", "191:100", "16:9", "3:2", "4:3", "1:1", "3:4", "2:3", "9:16"],
  "sizes":   [0.5, 1, 2, 5, 10],
  "aliases": { "fullWidth": { "megapixels": 5 }, "square": { "width": 800, "height": 800 } },
  "videoFormats": { … },          // VIDEO_FORMATS
  "external": ["YouTube", "Vimeo"] // EXTERNAL_MEDIAS
} } }
```

Die Vorgaben stehen im Schema (gleich `Media\Variants::RATIOS`, `SIZES`, die
ohne Config gelten, etwa in Tests). Ein Projekt mit `settings.php` kann
weiter `Variants::configure([...], [...])` und `mediaFormats::add()` rufen.
Die **Media-Gruppen** stehen in cms: `packages.cms.media.groups` (Settings ›
CMS › Config, Block „Media"); ohne sie gilt `$media_groups` einer settings.php.

Die früheren **Media Settings** (`config/media.settings.json`, eigenes Panel)
sind entfallen (2026-11-19). `bin/config.php --import-settings` zieht eine
noch vorhandene Datei nach config.json und löscht sie; `images`
(JPEG_QUALITY …) und `legacyFormats` liest nichts mehr. Ein altes
Backup-Archiv mit der Datei wird ohne sie zurückgespielt. Erledigt in
`spaceticker.app` und `rebekka-degott.com`.

**Nur Deklariertes wird gerendert.** Eine Adresse mit anderer Ratio oder Size
ist 404 — sonst ließen sich über die URL beliebig viele Dateien erzeugen.

Die kleinste Size ist die **Vorschau**: sie entsteht mit dem Upload und nach
jedem Speichern im Editor (`VariantServer::preview()`).

## Daten

`cms_media_crops`, eine Zeile je Medium und Hand-Crop:

| Spalte | Inhalt |
|---|---|
| `media_crop_format` | `original` = Master, sonst der Name der Ratio (`16:9`) |
| `media_crop_ratio` | Ratio des Zielbildes; beim Master seine freie (`753:1364`) |
| `media_crop_align_x`, `_align_y` | Ausrichtung im Bezugsbild, 0–1, `decimal(15,12)` |
| `media_crop_scale` | über Scale 1 der Basis |
| `media_crop_basis` | `fill` oder `fit`, `varchar(4)`, Vorgabe `fill` |
| `media_crop_edit` | nur Master, JSON: `{"b":100,"c":100,"s":100,"r":0,"f":0}` — Helligkeit, Kontrast, Sättigung (100 = unverändert), Winkel in Grad, gespiegelt |
| `media_crop_version` | bei jedem Speichern +1 |

`cms_medias`: `media_pois` (JSON, `[{"x":0.31,"y":0.22,"w":0,"h":0,"weight":2}]`
— Mitte und Größe als Anteil des **Originals**), `media_master_width`,
`media_master_height`.

Die Spalten `left`, `top`, `width`, `height`, `auto` und Zeilen mit anderen
Formatnamen stammen vom alten Renderer; der neue liest sie nicht. Ebenso
`media_crop_center_x`/`_center_y` (Mitte statt Ausrichtung, bis 2026-11-17):
nicht umgerechnet, ein Crop nur mit ihnen gilt als automatisch.

**Anlegen der Spalten:** Speichern allein legt nichts an. `Queries\MediaCrops`
nennt die neuen Spalten in seinen Abfragen; eine Datenbank von vorher bekommt
sie dort vom Provisioner, beim ersten Bild.

## Welcher Ausschnitt gilt (`Media\CropResolver`)

Für eine Ratio, in dieser Reihenfolge:

1. Hand-Crop dieser Ratio — unverändert, auch wenn er Hintergrund zeigt.
2. Zwischen zwei Hand-Crops: interpoliert (Ausrichtung linear, Scale geometrisch,
   nach dem Logarithmus der Ratio). Beide in derselben Basis: in dieser
   Basis. Verschieden: beide erst als `fit` gelesen (`CropBox::asFit()`,
   derselbe Rahmen), das Ergebnis ist `fit`. Als `fill` gelesen würde ein
   Rahmen mit Hintergrund bis kurz vor das `fit`-Ende ins Bild gezogen und
   spränge dort (auch beim Gleiten des Reglers).
3. POIs vorhanden und Master in `fill`: größter Ausschnitt, so verschoben,
   dass sie darin liegen; passen nicht alle, gewinnt das Fenster mit dem
   meisten Gewicht. Master in `fit`: entfällt, der ganze Master ist zu sehen.
4. Hand-Crop nur auf einer Seite: der ganze Master zählt als Anker bei
   seiner eigenen Ratio, in der Basis des nächsten Hand-Crops (mittig bei
   Scale 1 ist er in beiden derselbe Rahmen). Außerhalb aller Anker ist die
   äußerste deklarierte Ratio dieser Seite **automatisch**: mittig, Scale 1,
   in der Basis des Masters („fill in" bzw. „fit in"); sie erbt vom nächsten
   Hand-Crop weder Ausrichtung noch Basis. Dazwischen wird vom nächsten
   Hand-Crop zu ihr hin interpoliert. Ohne Liste der deklarierten Ratios:
   gleich automatisch.
5. Sonst zentriert, Scale 1, in der Basis des Masters.

Berechnete Ausschnitte in `fill` liegen immer im Master; `fit` entsteht aus
`fit`-Hand-Crops oder einem Master in `fit`. Die Fälle stehen als Daten in
`tests/media-crop-resolver.cases.json`; PHP und Browser müssen sie bestehen.

## Dateien und Adressen

Ein Ordner je Medium, die Variante im Dateinamen:

```
var/formats/000/42/bild--master.webp       Master, eigene Pixel
var/formats/000/42/bild--2mp.webp          Master, ca. 2 MP
var/formats/000/42/bild--16by9.webp        16:9, eigene Pixel
var/formats/000/42/bild--2mp16by9.webp     16:9, ca. 2 MP
var/formats/000/42/bild--original.webp     unbearbeitetes Original, ca. 2 MP (für den Editor)
var/formats/000/42/bild--shareImage.jpg    festes Format: exakte Pixel, sein Typ (siehe unten)
```

- Typen: `webp`, `jpg`, `png` — die Endung der Anfrage entscheidet.
- Eine fehlende Datei entsteht bei der ersten Anfrage: `media.php` →
  `Media\VariantServer` → `Media\VariantRenderer`. Die nächste Anfrage
  liefert der Webserver direkt, mit `immutable` für ein Jahr.
- Deshalb trägt jede Adresse **`?v=<Token>`** (`CropSet::version()`): das
  Token ändert sich mit jedem Crop, Look, POI und neuem Original.
- Jede Änderung löscht **alle** Varianten des Mediums
  (`Files::removeVariants()`), weil ein Hand-Crop die berechneten Nachbarn
  mitbewegt.

### Platzgrenze

Es werden höchstens drei Bilder gleichzeitig gemacht, für alle Besucher
zusammen (`VariantServer::SLOTS`, `MEDIA_RENDER_SLOTS` überschreibt;
Lock-Dateien in `var/formats/.slots/`). Eine Anfrage mit `?queue=1` (der
Lader) bekommt ohne freien Platz sofort `503` + `Retry-After`; jede andere
wartet bis 25 Sekunden.

## Templates

```php
$media->getCrop('16:9')->toPictureHtml()                 // <picture><img> mit srcset, sizes, width, height
$media->getCrop('16:9')->toPictureHtml([], ['class' => 'hero', 'sizes' => '(min-width: 900px) 50vw, 100vw'])
$media->getCrop('16:9')->toPictureHtml(['(max-width: 600px)' => '1:1'])   // andere Ratio je Media Query
$media->getCrop('16:9')->getUrl(2)                   // eine Adresse, ca. 2 MP
$media->getCrop()->toPictureHtml()                       // ohne Ratio: der Master
$media->toAutoHtml(['style' => 'width:100%;height:40vh'])   // die Box entscheidet Ratio und Size
```

- `toPictureHtml()` ist die einheitliche Ausgabe: immer ein `<picture>` mit
  einem `<img>`, auch für einen Master oder einen festen Crop ohne Gerätewechsel.
  Nur bei abweichenden Crops pro Media Query kommen `<source>`-Elemente hinzu.
- `toImgHtml($attributes)` bleibt als **deprecated Weiterleitung** auf
  `toPictureHtml([], $attributes)` erhalten. Alte Templates funktionieren weiter;
  neue Templates verwenden `toPictureHtml()`. Alte Aufrufe melden über den
  vorhandenen `p()`-Debughelfer einen Deprecated-Hinweis; die Weiterleitung
  enthält keine eigene Ausgabelogik.
- Die Seite nennt die Ratio, **der Browser wählt die Größe** (`srcset` mit
  Breiten).
- Eine nicht deklarierte Ratio wird in der nächsten deklarierten gezeigt.
- `toAutoHtml()`: das Template gibt dem enthaltenen Bild per CSS eine Größe;
  zunächst erscheint der responsive Master. Der optionale Lader wählt danach
  den Container-Crop. Für das Hauptbild die Ratio mit `toPictureHtml()` nennen.
- Ein svg oder Dokument ist sein Original.
- Die Crops aller Medien einer Seite werden zusammen gelesen
  (`MediaCrops::announce()` / `lazy()`).

### Benannte Formate

`$media->setFormat('fullWidth')` gibt es weiter, als **Alias**: der Name
steht für Ratio + Size (`Variants::alias()`), ohne eigenen Crop und ohne
exakte Pixelmaße. Die Namen: `packages.system.media.aliases` (beim Laden
in `mediaFormats`, `Variants::addAliases()`), die des Systems (`portrait`,
`shareImage` …) und was eine settings.php noch hinzufügt. Ein unbekannter
Name ist der Master in 1 MP.

| Format | wird zu |
|---|---|
| `megapixels: 4` | Master, `5mp` |
| `megapixels: 3, aspect_ratio: 16:9` | `5mp16by9` |
| `width: 1920, height: 1920` | `5mp1by1` |
| `width: 1788, height: 2160` | nächste deklarierte Ratio: `5mp3by4` |
| `width: 1200, height: 630` (nur als Alias) | `1mp2by1` |

Ein Name, der ein **festes Format** ist, geht vor (`Media::fixed()`).

### Feste Formate (2026-11-20)

Bilder mit **exakten Pixeln**, eine Datei je Medium, ein eigener Crop:
das Share-Bild, ein Feed-Bild. `packages.system.media.formats`
(`Variants::formats()`), Vorgabe des Systems:
`shareImage: {width: 1200, height: 630, type: "jpg"}` (jpg, weil nicht
jede Plattform webp liest).

- **Name:** ein Buchstabe zuerst (`^[a-z][a-zA-Z0-9]*$`), nie `master`/
  `original` — so liest ihn `Variants::parse()` nie als Variante.
- **Datei:** `bild--shareImage.jpg`, genau `width × height`, nur im
  eigenen Typ (`--shareImage.webp` ist 404). `VariantServer` →
  `VariantRenderer::makeFormat()` / `exactly()`. Hat der Ausschnitt weniger
  Pixel, wird **vergrößert** — die Größe ist der Zweck; der Editor sagt es
  in der Statuszeile.
- **Crop:** Zeile in `media_crops` mit `media_crop_format = <Name>`,
  `media_crop_ratio` = die exakte Ratio (1200×630 → `40:21`).
  Ohne eigene Zeile: **berechnet aus den Crops der Ratios** an seiner
  Ratio (`CropSet::formatCrop()` / `computedFormatCrop()`), wie eine nicht
  gesetzte Ratio. Ein eigener Crop wirkt **nur auf dieses Bild**: er ist
  kein Anker (`CropSet::manual()` nimmt nur Zeilen, deren Format ihre
  Ratio ist). Passt die gespeicherte Ratio nicht mehr zur Config (Pixel
  geändert), gilt wieder der berechnete.
- **Speichern:** `saveFormatCrops crops=[{format, ax, ay, scale, basis} |
  {format, auto: true}]` (`CropEdits::formats()`, Gründe
  `formatsProblem()`). Zurück auf berechnet löscht die Zeile — eine Zeile
  des alten Editors unter demselben Namen (Spalten left/top …) bleibt und
  verliert nur den neuen Crop.
- **Viertel-Drehung/Spiegeln des Masters** dreht auch diese Crops mit; die
  Zeile behält ihren Namen (`Operator::put(…, format:)`).
- Im Template: `$media->setFormat('shareImage')->src` (so auch
  `appSite::buildShareImage()`).
Seit 2026-11-19 gibt es **keinen Schalter zurück** zum alten Renderer mehr
(`Variants::live()`, `legacyFormats`, `MEDIA_LEGACY_FORMATS` entfallen), den
alten Editor im Datei-Editor nicht mehr, und alte Adressen
(`var/formats/<format>/…`) werden nicht mehr auf die neuen umgeleitet: eine
vorhandene alte Datei liefert der Webserver, eine fehlende macht noch der
alte Teil von `media.php`. Das Aufräumen des alten Renderers steht unter
„Offen".

## Im Browser

`public/js/core/media.js` (`sys.media`), auf jeder Seite:

- **Native Bilder:** `toPictureHtml()` schreibt sofort echte `src`-/`srcset`-
  Adressen. Fehlende Dateien erzeugt der Server beim Abruf; der Browser wählt
  die Auflösung und lädt sichtbare Bilder selbst. Dafür ist kein Lader nötig.
  Die Warteschlange bleibt für ältere Platzhalter und optionale Container-Crops.
- **`sizes`:** Bilder mit `sizes="auto, …"` bekommen ihre gemessene Breite.
- **`toAutoHtml()`:** nächste deklarierte Ratio zur Box, kleinste Size mit
  genug echten Pixeln.

Bilder über `setFormat()` haben nur ein `src`: ohne Vorschau, sie warten auf
einen freien Platz.

## Editor

Datei-Editor (`admin/pages/editor/file/`), `public/js/gui/cropEditor.js`
(`sys.cropEditor`), Rechnung in `public/js/gui/cropMath.js`
(`sys.cropMath` — dieselbe wie auf dem Server).

- **Drei Modi als Reiter, jeder eine Adresse** (cms, seit 2026-11-20):
  „Edit master", „Edit crops", „Edit formats" (nur wenn es feste Formate
  gibt) — `…/editor/file/image/master|crops|formats/?target_id=…`. Das
  Panel schreibt sie als Links in den Kopf des Fensters hinter den Titel
  (`Editor\File\Image\Panel::tabs()`, `nav.ceTabs`, die Reiter von
  `50_forms.css`, `[role="tab"]`); auf dem Telefon als horizontal scrollbare
  Reihe mit Textbeschriftungen. Ein
  Reiter öffnet den Editor neu in seinem Modus (`open({mode, ratio})`, der
  vorige wird mit `close(true)` weggeräumt); ungespeicherte Änderungen
  fragt der Wächter für Links nach draußen ab. `&format=` an der Adresse
  des Datei-Editors wählt Reiter und Startbild: ein festes Format → Formats,
  eine Ratio oder ein Alias (`16by9`, `fullWidth`) → Crops bei dieser Ratio.
- **Auswahl links (2026-11-24):** Im Master die deklarierten Ratios und
  das Originalverhältnis; zwischen den Rastpunkten bleibt der Regler frei.
  Ein eigener frei ziehbarer Rahmen ist nicht vorgesehen. Im Crops-Reiter
  stehen ausschließlich die deklarierten Ratios, im Formats-Reiter
  ausschließlich die konfigurierten festen Formate. Keine ausgegrauten
  Vergleichs-Ratios oder zusätzliche Original-Referenz in diesen beiden
  Reitern. Text und Vorschau bilden gemeinsam einen Button; nahe Punkte
  werden mit ausreichend Abstand angezeigt, der Regler folgt derselben
  Anzeige-Skala. Der gespeicherte Ausschnitt behält sein exaktes Verhältnis.
- **Telefon bis 720 px (2026-11-25):** Werkzeuge als eine horizontal
  wischbare Reihe oberhalb der Bildfläche, ohne Menüknopf oder Rollbalken.
  Der aktive Farbregler schwebt darunter über dem Schachbrett, mit derselben
  abgerundeten Fläche wie auf dem Desktop; die Bildfläche bleibt gleich groß. Unten
  stehen die Verhältnisse direkt über einem festen Slider. Beim Ziehen und
  Gleiten des Sliders scrollen sie mit; die aktuelle Auswahl bleibt über
  dem Knopf. Manuelles Wischen verschiebt nur die Auswahlleiste und bleibt
  bis zur nächsten Verhältnisänderung erhalten. Beide Leisten nutzen
  natives horizontales Scrollen; Bildgesten bleiben auf der Bildfläche.
  Die unteren Verhältnisbuttons sind 40 px hoch und seitlich enger gepolstert.
  Beim Ziehen und Zwei-Finger-Zoom auf der Bildfläche verschwindet die
  Statusplakette; ein Tap auf das Bild zeigt sie wieder. Fehlermeldungen
  bleiben sichtbar. Der Zoom-Fixpunkt-Button entfällt auf Touchgeräten,
  einschließlich breiter Touch- und Hybrid-Ansichten; Pinch-Zoom bleibt.
  Das Fenster lässt sich nur am oberen Anfasser ziehen. Vor dem Schließen
  fragt `cms:beforeclose` dieselben Änderungswächter wie der Schließen-Knopf;
  Abbrechen setzt die Drag-Stile zurück und erhält Fenster und Bilddaten.
  Die Tabs unter der Überschrift scrollen nur horizontal. Die gemeinsame
  Ausrichtung (auch User Edit) zentriert eine neue Auswahl oder nach einer
  Größenänderung; manuelles Scrollen bleibt bis dahin unangetastet.
- **Formats-Modus** (`fixed` im Script, intern `mode = 'crops'`): feste
  Formate mit Namen an ihrer Ratio-Stelle (außerhalb geklemmt). Zwischen
  ihnen wird nichts interpoliert (`cropAt()` = das nächste), Ziehen am
  Regler springt. Der Pin-Schalter rechts wechselt zwischen festgehaltenem
  und berechnetem Crop; der Radiergummi setzt alle festen Crops zurück.
  Apply schickt `saveFormatCrops`. Aliasse aus `media.aliases` sind keine
  eigenen festen Formate und bekommen hier keinen Eintrag.
- **Der Ort sagt, worauf etwas wirkt** (2026-11-24):
  - **Links der Regler:** was bearbeitet wird (im Crops-/Formats-Modus Navigation).
  - **Mitte das Bild:** verschieben, zoomen, drehen; keine schwebenden
    Crop-Aktionen mehr in der Bildecke.
  - **Rechts oben die Werkzeuge**, zwei je Zeile: zuerst Basis fill/fit und
    Verschieben (Vier-Pfeil-Symbol), darunter Raster und Schachbrett-Kontrast.
    Im Master folgen Zoom um einen Fixpunkt und Spiegeln, freies Drehen und
    90°, danach der graue Radiergummi für die Geometrie. Die Farbgruppe
    enthält Helligkeit, Kontrast, Sättigung und ihren grauen Radiergummi.
    Die Resets sind deaktiviert, solange ihre Gruppe unverändert ist.
    Reset Geometrie setzt auf automatisch (ganzes Bild), nicht gedreht,
    nicht gespiegelt, `fill`; der Look bleibt (`resetGeometry()`). Reset
    Farbe setzt den Look auf 100/100/100, die Geometrie bleibt (`resetLook()`).
    Der Regler eines Farbwerkzeugs öffnet links daneben.
    In Crops/Formats stehen stattdessen Pin-Schalter und ein Radiergummi
    für alle Crops: Pin hält den gezeigten Ausschnitt fest oder schaltet ihn
    zurück auf automatisch. Alles wartet auf Apply. Ein festgehaltener
    Ratio-Crop beeinflusst seine berechneten Nachbarn, ein fester Format-Crop
    nur sein eigenes Format.
  - **Basis-Symbol** (eigenes SVG, `BASIS` in cropEditor.js): gestrichelt
    das Bild (16:9, halbe Deckkraft), durchgezogen der Crop (1:1), dünne
    Linien, kleine Radien. fill: der Crop im Bild, fit: das Bild im Crop.
    Hover zeigt animiert den anderen Zustand — das Bild schrumpft auf 9/16,
    der Crop bleibt; nach dem Umschalten erst wieder, wenn die Maus den Knopf
    verlassen hat (`.is-switched`; ohne Animation bei `prefers-reduced-motion`).
  - **Rechts unten „Discard" und „Apply"** (Text, kein Symbol; „Apply (n)",
    wenn mehrere Crops warten) für alles, was im Modus wartet. Beide bleiben
    sichtbar und sind ohne ausstehende Änderungen deaktiviert.
  - Telefon: Regler unten quer, Werkzeuge im Menü, Discard/Apply als Zeile
    ganz unten.
- **Was nicht geht, wird nicht gezeigt** (statt ausgegraut): Look, Drehen,
  90°, Spiegeln nur im Master-Modus.
- **Speichern:** Im Crops-Modus warten Änderungen beim Wechsel der Ratio
  (`pending`); die berechneten Crops daneben rechnet der Editor sofort neu,
  nach denselben Regeln wie der Server (`cropMath.resolve`, POIs wie
  `poisToMaster()`). Apply schickt alle in einer Anfrage (`saveRatioCrops`).
  Zurücksetzen auf Automatik und 📌 sind ebenfalls solche Änderungen. Enter
  = Apply. Rückfrage nur
  beim Verlassen: Moduswechsel, Schließen, ein Link oder Schließknopf
  außerhalb des Editors (Klick-Wächter in der Capture-Phase), Verlassen der
  Seite (`beforeunload`). Escape mit Werkzeug legt es weg, sonst schließt es
  wie gewohnt (mit Rückfrage).
- **Master-Modus:** zeigt das Original; Ratio per Klick oder frei am Regler,
  Drehen, Spiegeln, Helligkeit / Kontrast / Sättigung. Der Dreh-Knopf
  nimmt nur das Werkzeug auf (ziehen = freier Winkel um den Fixpunkt; der
  Winkel steht in der Statuszeile); der 90°-Knopf
  (Tabler `file-orientation`) dreht auf den nächsten rechten Winkel im
  Uhrzeigersinn (30,4° → 90°, nicht 120,4°) — die verlustfreien Drehungen.
  Gedreht wird immer um die Mitte des Rahmens; dieses Fadenkreuz lässt sich
  nicht verschieben, ein Klick legt das Werkzeug weg. Spiegeln ist ein
  Schalter (gedrückt = gespiegelt). Jeder Farbregler hat zusätzlich ↺
  „unverändert". Alles aufs Original = Reset Geometrie + Reset Farbe.
- **Der Regler im Master** stellt die Ratio des Masters ein: ein Druck
  allein ändert nichts, erst Ziehen; eine Ratio, die er schon hat, ist keine
  Änderung, der Master bleibt automatisch (`unchangedMaster()`).
- **Gedreht ohne eigenen Master-Crop** gilt der Rahmen mit der größten
  Fläche im gedrehten Bild (`MasterGeometry::largest()`, `cropMath.largest`),
  geschlossen in zwei Fällen: nahe dem rechten Winkel berühren alle vier
  Ecken eine Kante, nahe der Diagonale stoßen zwei Ecken an die langen
  Kanten. Die Fälle gehen ohne Sprung ineinander über. Das Format folgt dem
  Winkel: bei 0° das Bild, erst breiter, bei 45° 1:1, bei 90° hochkant.
- **Festes Format bei Scale 1** bleibt beim Drehen Scale 1: der größte
  Rahmen dieses Formats im gedrehten Bild. Ein anderer Scale behält die
  Pixel des Rahmens.
- **Crops-Modus:** zeigt den Master; eine Ratio je Klick am Regler oder durch
  Ziehen des Knopfs. Beim Ziehen folgt der Rahmen der Interpolation zwischen
  den beiden Nachbar-Ratios (`cropAt()`), beim Loslassen gleitet der Knopf
  auf die nächste deklarierte Ratio. Dunkle Symbole sind Hand-Crops, das
  gelbe ist das gezeigte.
- **Regler:** Text und Verhältnis-Vorschau sind gemeinsam klickbar.
  Nahe Verhältnisse werden auseinandergerückt; Auswahl und Slider verwenden
  dieselben Anzeigepositionen, ohne das gespeicherte Verhältnis zu ändern.
- **CSS-Falle:** `50_forms.css` kommt nach `14_cropEditor.css` und setzt für
  `.cms .button` / `.cms button` `display: inline-flex`, Ränder und
  `box-shadow: none !important`. Eigene Regeln für Knöpfe brauchen mehr
  Spezifität (`.cropEditor .ceToolGroup > .button`), Schatten gehen nur über `filter`.
- Der Rahmen steht, das Bild bewegt sich: ziehen, Rad oder zwei Finger.
- **Zoom-Werkzeug** und **Dreh-Werkzeug** arbeiten um einen Fixpunkt
  (Fadenkreuz; beim Zoom verschiebbar, rastet an den neun Punkten des
  Rahmens — beim Ziehen des Kreuzes als Kreise gezeigt, Durchmesser =
  Fangweite `editor.snap`); Klick auf das Fadenkreuz oder Escape legt sie
  weg (zurück auf Pan). Beim Zoom ist der Zeiger ein Pfeil vom Fixpunkt
  weg, in 45°-Schritten (`ARROWS`, `arrow()`). Mit
  gedrückter **Shift**-Taste ist es in beiden Werkzeugen die Hand: Ziehen
  verschiebt das Bild.
- **Rad:** zoomt stufenlos. **Strg + Rad:** in Schritten von 0,05 der
  Scale, auf das nächste Vielfache (1,37 → 1,4 → 1,45;
  `editor.step`). Kleine Schritte eines Touchpad-Pinch werden zu einer
  Raste gesammelt.
- **POIs:** vorerst ausgeblendet (`editor.pois = false`: kein Werkzeug, keine
  Marken); Code und Konzept bleiben, gespeicherte POIs wirken weiter. Mit
  dem Werkzeug: Klick setzt, ziehen verschiebt, die Leiste gewichtet und
  löscht; sie werden sofort gespeichert. Beim ersten POI fragt der Editor,
  ob die Hand-Crops gelöscht werden sollen.
- **Basis:** der erste Knopf der Werkzeuge, in beiden Modi; das
  Symbol zeigt die Basis des Rahmens (eigenes SVG, s. o.). Umschalten setzt den Rahmen zurück auf mittig, Scale 1 — „fill
  in" bzw. „fit in", so zeigt sich gleich, was der Modus heißt. Ein Master
  ohne Crop ist `fill`; `fit` macht ihn zum Crop, zurück ohne weitere
  Änderung ist er wieder automatisch. Ersetzt die früheren Knöpfe Schloss
  zu/offen, fit-in und fill-in.

Endpunkte: beantwortet von `Media\CropEditorEndpoint` (system), aufgerufen
aus dem Panel der Anwendung, das vorher die Rechte prüft — in cms
`…/editor/file/<aktion>?target_id=<Media-Node>`. Jeder antwortet mit dem
Zustand danach (`Media\CropEdits::state()`):

| Aktion | Parameter |
|---|---|
| `cropState` | — |
| `saveMasterCrop` | `ratio ax ay scale basis` oder `auto=1`; `brightness contrast saturation angle flip` |
| `saveRatioCrop` | `ratio ax ay scale basis` |
| `saveRatioCrops` | `crops=<json>`: `[{ratio, ax, ay, scale, basis}` oder `{ratio, auto: true}, …]` — alle oder keiner; der Editor nutzt nur diesen |

`basis` ist `fill` oder `fit`, ohne Angabe `fill`. Was die Basis nicht
erlaubt (Ausrichtung außerhalb 0–1, in `fill` Scale unter 1), ist 422.
| `resetCrop` | `format=<ratio>` oder `format=original` |
| `savePois` | `pois=<json>`, optional `drop_crops=1` |

Eine andere Anwendung (z. B. spaceticker, ohne cms) bindet den Editor so ein:

```php
// in ihrem Panel, nach der eigenen Rechteprüfung
if (CropEditorEndpoint::handles($action)) {
    CropEditorEndpoint::send(CropEditorEndpoint::answer($action, $scope, $mediaId,
        static fn(string $name, mixed $default = null): mixed => http::get($name, $default)));
}
```

```js
sys.cropEditor.open({stage: element, url: '<Adresse dieses Panels>/', nodeId: <wie das Panel das Medium findet>});
```

Ein neuer Master lässt die Hand-Crops stehen: Ausrichtung, Scale und Basis
bleiben, sie gelten jetzt im neuen Master (`CropEdits::master()`). Nur Drehen um
Vierteldrehungen und Spiegeln nehmen die Ausrichtung mit: Ein Crop links im
Bild sitzt nach 90° oben (`CropEdits::reoriented()`, ein schräger Winkel
zählt als nächste Vierteldrehung). `clipped` bleibt leer.

### Wo der Editor im cms sitzt

```
admin/pages/editor/file/                 Rahmen: Kopf, Stage der Art, Seitenleiste; Löschen, Name, Label, Typ, Tags
  image/                                 Bild-Editor: stage.tpl.php, actions.php (CropEditorEndpoint), Reiter-Panels
    master/  crops/  formats/            Reiter (nur lightbox.tpl.php, tags.tpl.php → eine Ebene höher)
    files/                               Reiter „Show files“ (der letzte): alle Dateien des Bildes
  video/   svg/                          stage.tpl.php + actions.php (Poster, Quelltext)
  audio.tpl.php pdf.tpl.php skp.tpl.php  Betrachter ohne Requests, Templates des Rahmens
```

- **Links** auf den Datei-Editor bauen ihre Adresse mit der Art
  (`Media\Presentation::editorPath($node, $mime, $filename, $type, $format)`
  → `editor/file/image/?target_id=…`, `…/svg/…`, `…/video/…`; PDF, Audio
  … bleiben `editor/file/`): Mediathek, Kontextmenü, Dashboard, Share-Bild
  der Seitenleiste, Tags. Der HTML-Editor öffnet Bilder unter
  `editor/file/image/?…&format=`. `editor/file/?target_id=…` geht weiter.
- **Show files** (`image/files/`, `Media\VariantList::of()`): oben das
  Original (`var/original/`), dann ein Raster - quer die Größen und die
  eigenen Pixel, längs Master und Ratios, je Zelle der Variantenname
  (`2mp4by3`) mit Pixeln; eine Größe über dem Bild entsteht in seinen
  eigenen Pixeln (schraffiert). Darunter Listen: feste Formate und übrige
  Dateien im Ordner. Kompatibilitäts-Aliasse sind keine zusätzlichen Varianten
  und werden weder aufgelistet noch mitgezählt. Gemacht: grün. Ein Klick öffnet die Datei in einem neuen Fenster -
  eine noch nicht gemachte entsteht dabei.
- `File\Panel::$kind` (`Presentation::editorKind()`) wählt die Stage; Panels der Arten erben die Klasse
  (`bequests`), `image/` hat eine eigene (Reiter) und vererbt sie an die
  Reiter. `targetId`, `format` stehen im State des Datei-Editors
  (`file()`), jede Ebene schreibt dorthin.
- **Requests an jeder Adresse:** `File\Panel::runActions()` führt erst die
  `actions.php` der Art aus, dann die des Rahmens. So kommt `updateSVG` an
  `editor/file/` an und `updateMediaLabel` an `editor/file/image/crops/`
  (die Seitenleiste sendet an die Adresse, die offen ist). Discover sieht
  die Actions im Ordner der Art; die Rechte erben.
- Der Bild-Editor schickt seine Requests an `…/editor/file/image/`
  (`url`); `image/actions.php` prüft `PageAccess` (403 mit `{error}`) und
  gibt an `Media\CropEditorEndpoint` weiter.
- Jedes Panel, das die Adresse wählen kann, braucht `lightbox.tpl.php`
  (der Body rendert `withSelected('lightbox')`) und `tags.tpl.php`
  (`withView('tags')` sucht im Ordner des aktiven Panels).

## Klassen

| Klasse | Aufgabe |
|---|---|
| `Media\Ratio`, `CropBox` | Werte: Ratio; Crop als Ratio + Ausrichtung + Scale + Basis |
| `Media\CropResolver` | Ausschnitt einer Ratio aus Hand-Crops und POIs |
| `Media\MasterGeometry` | Original ↔ Master, mit Spiegeln und beliebigem Winkel |
| `Media\Variants` | deklarierte Ratios und Sizes (aus config.json), Dateinamen, Aliasse |
| `Media\VariantRenderer` | Master, Ausschnitt, Skalieren, Schreiben (Imagick) |
| `Media\VariantServer` | Anfrage einer fehlenden Datei, Platzgrenze, Vorschau, Umleitung |
| `Media\CropEdits` | was der Editor speichert und erfährt |
| `Media\CropEditorEndpoint` | die Anfragen des Editors, für jede Anwendung gleich |
| `Queries\MediaCrops\MediaCrops`, `CropSet` | Medien mit ihren Crop-Zeilen |
| `Tables\MediaCrops\Operator` | `put()` / `box()`, `look()` / `withLook()` |
| `Tables\Medias\Picture` | Ausgabe: `<img>`, `<picture>`, Adressen |
| `Tables\Medias\Files` | `variantPath()`, `variants()`, `removeVariants()` |

## Tests

```
php tests/media-crop-geometry.php       Ratio, CropBox, Resolver, MasterGeometry
php tests/media-variants.php            Ratios/Sizes, Dateinamen, Aliasse, Crop-Zeilen, Look
php tests/media-variants-settings.php   die Listen im Settings-GUI
php tests/media-variant-render.php      Renderer mit echtem Imagick auf gezeichneten Bildern
php tests/media-picture.php             Ausgabe: srcset, Vorschau, toAutoHtml
php tests/media-crop-edits.php          Editor-Logik ohne Datenbank
node tests/media-loader.mjs             Lader: Auswahl, Warteschlange, 503
node tests/media-crop-math.mjs          Browser-Rechnung gegen die des Servers
node tests/media-crop-editor.mjs        Bedienlogik des Editors ohne Browser
```

## Fallen

- **Ende des Reglers erbt die Ausrichtung des nächsten Hand-Crops**
  (Symptom: 9:16 sitzt am Rand wie 4:3, alle Ratios dahinter auch; zweimal
  aufgetreten). Ursache: der Randanker bekam Ausrichtung des Nachbarn statt
  mittig. Lösung: die Enden sind automatisch (mittig, Scale 1) — Fälle in
  `media-crop-resolver.cases.json` („the outermost declared ratio itself").
  Nach einer Regeländerung im Resolver sind schon gemachte Varianten
  veraltet, bis das Medium neu gespeichert oder `var/formats/` geleert wird.

- **Look im Crops-Modus anders als im Master-Modus** (Kontrast vergraut,
  Sättigung 0 andere Grautöne). Ursache: der Master-Modus zeigt das Original
  mit CSS-Filtern, der Crops-Modus den vom Server gerechneten Master — und
  der rechnete Kontrast in zwei Schritten (mal, dann plus: die Lichter wurden
  bei Weiß abgeschnitten, bevor sie wieder herunterkamen) und Sättigung über
  HSL (`modulateImage`). Lösung (2026-11-20): `VariantRenderer::levels()`
  rechnet genau wie `brightness() contrast() saturate()` — Kontrast in einem
  Schritt (`FUNCTION_POLYNOMIAL`), Sättigung mit der Matrix von CSS
  `saturate()`; Test gegen die CSS-Formel in `media-variant-render.php`, im
  Browser (Canvas-Filter) nachgemessen. Schon gemachte Master mit Look sind
  veraltet: ihre Varianten löschen (`Files::removeVariants()`) oder das
  Medium neu speichern — lokal erledigt für 95 und 325, auf Staging/Live
  noch zu tun.

- **Übergang zwischen einem `fill`- und einem `fit`-Crop springt** (beim
  Gleiten des Reglers und bei den berechneten Ratios dazwischen). Ursache:
  beide wurden als `fill` interpoliert und auf Scale ≥ 1 geklemmt — ein
  Rahmen mit Hintergrund blieb bis kurz vor dem `fit`-Ende im Bild.
  Lösung (2026-11-20): gemischt wird in `fit` gerechnet (`asFit()`), `fit`
  kann jeden `fill`-Rahmen ausdrücken.

- **`og:image` mit doppeltem Pfad** in einer Installation im Unterordner
  (`…/public/projects/x/public/var/…`). Ursache: `Media::$src` ist ab der
  Wurzel (`/projects/x/public/var/…`), `appSite` hängte das an
  `http::$siteUrl`, das schon auf den Unterordner endet. Lösung
  (2026-11-20, cms): `appSite::absoluteUrl()` nimmt die Wurzel vorher ab,
  `crawlerTags()` nutzt es. Live (Wurzel `/`) war nicht betroffen.

## Offen

- **Drehen:** Modell „größte Fläche" seit 2026-11-17. Offen, ob das Format
  zusätzlich zwischen dem bei 0° und 90° begrenzt werden soll (dann geht das
  Format nicht erst breiter, kostet bei kleinen Winkeln 3–7 % Fläche).
- **Aufräumen:** alter Renderer (`mediaImage`, `mediaEditor`,
  `imageEditor.js`), Alias-Ordner und Formatordner, `var/adjust/look.json`,
  die alten Crop-Zeilen und Spalten, Live-Area, der alte Teil von
  `media.php` — der Schalter zurück ist seit 2026-11-19 weg, das Aufräumen
  steht an. Ebenso totes CSS/JS der früheren Media Settings und des alten
  Datei-Editors (GUI, Lars: `.cursor/team/2026-11-19-media-settings-gui.md`).
- **Formatnamen aus settings.php** (systopic.net, beautiful-technology.de,
  expo, smp, galerie …: `mediaFormats::add()`, `$media_groups`) gelten weiter.
  `--import-settings` nimmt sie seit 2026-11-20 mit (als reine Literale;
  Gruppen → `packages.cms.media.groups` mit label/file_extension/templates,
  Formate → `packages.system.media.aliases` ohne die Namen des Systems).
  systopic.net ist umgezogen (2026-11-20, settings.php gelöscht), galerie
  (2026-11-23, von Hand: `16 / 9` ist kein Literal); offen sind
  beautiful-technology.de, expo, smp …
- **Templates** von `setFormat()` auf `getCrop()` umstellen.
- **Zuschneiden direkt in der Seite** (`runImageEditor`, inline): erkennt die
  neuen Adressen nicht und tut nichts.
- **Erster Aufruf nach dem Umschalten:** jedes Medium braucht einmal seinen
  Master (etwa eine Sekunde je großem Bild, drei gleichzeitig). Eine
  Medienliste mit hunderten Bildern zeigt beim ersten Mal Lücken, bis alle
  gemacht sind; ein Vorwärm-Lauf fehlt.
- **Backup:** der Master in der kleinsten Size soll mitreisen.
- Der Lader und der Editor sind nur teilweise in einem echten Browser
  geprüft (kein Playwright in der Agenten-Umgebung).

### Bildauswahl und MML (2026-11-25)

Die Bildauswahl im WYSIWYG und Link-Dialog bietet Master und die konfigurierten
Ratios, ohne Aliasnamen, Pixelmaße oder Megapixelstufen. Gespeichert wird etwa
`media:42?format=16by9` oder `media:42?format=master`. Die Anzeige verwendet
`MediaRefs::imageSource()` mit der vorhandenen Master-/Crop-Ausgabe. Ein Download
ohne Format bleibt das Original. Bereits gespeicherte Aliasse bleiben für andere
Projekte kompatibel; sie sind keine neuen Auswahlmöglichkeiten.

Raster-Vorschauen der MML und des Dashboards verwenden den Master in der kleinsten
Größenstufe (`Panel::thumbOf()`), nicht mehr das alte mmlThumb-Format. SVGs bleiben
ihr Original; GIFs bekommen in der Bibliothek weiterhin ein statisches Thumbnail,
während ihr Original und die Frontend-Ausgabe animiert bleiben. Videos verwenden
ein vorhandenes Poster.


### WYSIWYG: Verhältnis je Geräteansicht (2026-11-25)

Einzelne Bilder im Text können für Desktop, Tablet und Smartphone verschiedene
Ratios wählen. Oben die Vorschau wechseln, am Bild das Menü „Aspect ratio · …“
öffnen und das Verhältnis wählen. „Master“ verwendet wieder das Master-Verhältnis
für diese Ansicht. Ohne eigene Gerätewahl bleibt das bisherige `format` die Basis
(bei neuen Bildern Master). Dasselbe Medium an einer anderen Textstelle hat seine
eigene Auswahl. Die gespeicherten Crops des Mediums werden dadurch nicht geändert.

Die Referenz trägt die Zuordnung, zum Beispiel
`media:42?format=master&desktop=16by9&tablet=1by1&mobile=9by16`.
`PreviewWidths::of()` liest die Grenzen aus dem Projekt-CSS; Vorschau-Schalter,
Bildmenü und Frontend verwenden dieselben Werte. In „Fit“ zählt die tatsächliche
Breite von `article.cmsContent`. Projekte ohne Gerätegrenzen behalten die globale
Verhältnisauswahl.

`Resolver` gibt im Frontend für solche Referenzen ein `<picture>` mit `source`
für Smartphone und Tablet sowie einem Desktop-`img` aus. Die vorhandene
`Picture::toPictureHtml()`-Ausgabe liefert die Crops, `srcset`, `sizes` und Maße;
die Auflösungsstufe wählt weiterhin der Browser. Im Texteditor bleibt es ein
bearbeitbares `img`. Temporäre `data-ref-image-views` und `data-ref-image-size`
steuern die Vorschau und werden beim Normalisieren entfernt; Vorschauwechsel
speichern nicht und hinterlassen keine generierten Breiten/Höhen im Text.

Fest in Templates eingebaute Bilder haben diese Auswahl nicht. Dort bestimmt CSS
die Bildfläche; für eine mit der Fläche wechselnde Ratio dient die vorhandene
`toAutoHtml()`-Ausgabe.

Prüfungen: `cms/tests/image-device-fixture.php --check` und lokaler HTTP-Server
mit derselben Fixture, dazu `cms/tests/image-device-ui.mjs`: echte Referenzauflösung,
Bilddateien und PHP-Aktion, getrennte Testdaten ohne Projektschreibzugriff.


### Auflösung und Template-Test (2026-11-25)

Auch ein einfaches WYSIWYG-Bild mit `format=master` oder einer Ratio bekommt im
Frontend jetzt die bestehende `Picture::toPictureHtml()`-Ausgabe mit `srcset`,
`sizes="auto, 100vw"` und echten Bildadressen auch für noch nicht gerenderte Dateien. Zuvor
bekamen nur Referenzen mit Gerätezuordnung diese Auswahl; einfache Bilder
blieben bei einer einzelnen Vorschauadresse. Explizites `format=original`
bleibt das hochgeladene Original. Im Texteditor ändert sich dadurch nichts.

Die Größenstufen 0,5 / 1 / 2 / 5 / 10 MP bestimmen die Pixelmenge, nicht die
Kompression. Bei `toAutoHtml()` wählt der vorhandene Lader zuerst anhand der
CSS-Bildfläche die nächste deklarierte Ratio und dann eine ausreichende Size
für deren Breite/Höhe mal Display-Pixeldichte. Er rechnet nicht über die
nativen Pixel des Crops hinaus. Beim Verkleinern darf die größere, bereits
geladene Size bleiben. Die Kompression der erzeugten WebP-Dateien ist für alle
Stufen gleich.

Das temporäre Testfeld im Projekt Stefan Pohl wurde nach der vollständigen
Prüfung am 2026-11-25 samt Projekt-CSS, Diagnose-JavaScript und spezieller
Test-Partial entfernt. Die allgemeinen nativen Bild- und Geräteprüfungen bleiben.


### Native Bildausgabe ohne zusätzlichen Lader (2026-11-25)

`Picture::toPictureHtml()` geben auch bei leerem Varianten-Cache
sofort echte `src`-/`srcset`-Adressen aus. Der Browser wählt eine Größe und fordert
sie direkt an; `VariantServer` erzeugt die fehlende Datei mit seiner vorhandenen
Begrenzung der gleichzeitigen Renderings. Kein Placeholder mit `data-media-src`
und keine zusätzliche Master-Vorschau für normale Bilder. Standard bleibt
`loading="lazy"`; Einstiegsbilder setzen `loading="eager"`, sinnvolle `sizes`
und gegebenenfalls `fetchpriority="high"`.

Die native Auflösungswahl funktioniert ohne JavaScript. Bei `sizes="auto, 100vw"`
dient `100vw` als Rückfall; ein Template mit bekannter Spaltenbreite gibt genaue
`sizes` an. Browser ohne automatische Layoutgrößen können sonst zu große
Kandidaten wählen. Der bestehende Größenhelfer ist nur eine optionale Ergänzung.

`toAutoHtml()` behält für frei wechselnde Container-Crops seine optionale
Erweiterung: HTML-`source media` hat keine Abfrage des beliebigen Elterncontainers.
Ohne Erweiterung erscheint jetzt ein responsiver Master mit nativem `srcset`.
Sobald ein Container-Crop bereit ist, entfernt die Erweiterung dessen Master-
`srcset`, damit es die ausgewählte Crop-Adresse nicht überstimmt. Gerät-/Fenster-
abhängige Crops über `picture` brauchen diese Erweiterung nicht.

Lazy Loading braucht kein eingebundenes Bildskript. Wird JavaScript in den
Browsereinstellungen vollständig deaktiviert, laden Browser Lazy-Bilder aus
Datenschutzgründen sofort; Bildauswahl und Darstellung funktionieren trotzdem.

Verifiziert mit `cms/tests/native-image-fixture.php` (PHP-Server Port 18797) und
`cms/tests/native-image-ui.mjs`: produktiver Renderer und VariantServer,
ausschließlich Wegwerfdateien, leerer Cache vor jeder Prüfung; 1440/834/390 px,
1×/2×, JavaScript aus/an. Richtige native Quellen, echte erstmalige Erzeugung,
Master-/Container-Fallback, Touch-Anker und Lazy Loading ohne HEAD-/Script-
Requests. Dazu vorhandene WYSIWYG-Geräte- und Projekt-Container-Prüfungen.


### Projektbezogene Geräteabfragen und Konfliktschutz (2026-11-26)

Die Zuordnung Smartphone/Tablet steht direkt vor der vorhandenen Media Query im
Projekt-CSS. Die Grenze wird damit nur einmal gepflegt; jedes Projekt darf eigene
Bedingungen verwenden:

```css
/* cms-preview: mobile */
@media only screen and (max-width: 768px) { /* Smartphone-Layout */ }

/* cms-preview: tablet 900px */
@media screen and (40rem <= width <= 64rem) { /* Tablet-Layout */ }
```

`PreviewWidths::read()` liefert sowohl die Vorschaugrößen als auch die vollständigen
Abfragen. Eine optionale Pixelzahl nach dem Gerätenamen legt nur die repräsentative
Vorschaubreite fest; ohne sie wird die obere Grenze verwendet. Bei Abfragen ohne
obere Breitenbegrenzung ist die Pixelzahl erforderlich. Nicht vorhandene Geräte
werden nicht künstlich ergänzt. Die mobile Quelle steht vor der Tablet-Quelle.
Im Frontend landen die Abfragen unverändert in `source[media]`; dort entscheidet
der Browser ohne Bildskript. Im Editor nutzt „Fit“ dieselben Bedingungen über die
bestehende Container-Vorschau. Die Umwandlung gilt für alle Projekt-CSS-Dateien,
auch wenn Media Queries direkt in `site.css` stehen. Fehlt im Seitentemplate der
äußere `<main>`-Rahmen, gelten dessen führende CSS-Selektoren für die Vorschaufläche;
so bleiben zum Beispiel `main img`-Regeln zur proportionalen Höhe wirksam. `screen`/`only screen` werden dabei entfernt und
`em`/`rem` auf die initialen 16px umgerechnet, damit Projekt-Schriftgrößen nicht die
Vorschaugrenzen verschieben.

Ohne Kennzeichnung bleibt die bisherige Erkennung als Übergang bestehen; bevorzugt
wird `x_responsive.css`, damit Player- oder Lightbox-Regeln nicht die Geräte bestimmen.
Ein einzelner Breakpoint (auch 768px) gilt als Smartphone-Grenze. Für neue oder
mehrdeutige Projekte die tatsächlichen Regeln ausdrücklich kennzeichnen.
Galerie Lattemann: Smartphone bis 768px; Stefan Pohl: Smartphone bis 560px,
Tablet bis 960px. Die CSS-Bedingungen selbst wurden nicht geändert.

Auch Kurzreferenzen wie `{media:169}` laufen durch die gemeinsame Picture-Ausgabe.
Explizites `format=original` bleibt die Originaldatei, ebenfalls innerhalb eines
Picture-Elements. SVG und GIF behalten durchgereichte Attribute, einschließlich
`alt=""`, `loading="eager"` und `fetchpriority`.

Jede verändernde Crop-Editor-Anfrage sendet die geladene `version` aus `cropState`.
Der Server sperrt den Mediendatensatz, lädt den aktuellen Stand neu und vergleicht
die Version innerhalb derselben Transaktion. Veraltete oder fehlende Versionen
liefern HTTP 409; sie schreiben keine Änderungen. Der Editor behält den lokalen
Entwurf und fordert zum erneuten Öffnen auf. Auch gleichzeitige Anfragen über zwei
getrennte Datenbankverbindungen können nicht beide denselben alten Stand speichern.

Prüfungen: `cms/tests/preview-widths.php`, `project-image-queries-ui.mjs`,
`image-device-fixture.php --check`, `image-editor-gui.mjs` sowie der isolierte
Datenbanktest `media-crop-conflicts.php` mit `FLUXO_ACL_TEST_CONFIG`.


### Release-Abnahme und Übergabe (2026-11-27, GUI 0.6.0)

Der gemeinsame Datei-Editor verwendet Tabs für den Medientyp und File details.
Tags, Verwendung, technische Angaben, Content-Permissions und Löschen liegen in
Widgets; Original/Download im Footer des Datei-Widgets. Mobil liegen Werkzeuge
über dem Bild und Formate darunter. Tabwechsel und stilles Speichern starten die
Sheet-Animation nicht erneut. Ein kurzer Library-Tap öffnet Aktionen, Halten und
Loslassen kopiert. Apply verwendet die gemeinsame Ladeanzeige.

`Systopic\System\Auth\ContentAccess` bildet die Content-Gruppen der besitzenden
Seite beziehungsweise expliziter Datei-Gruppen ab. Die projektweite Einstellung
Page permissions schaltet diese Prüfung ein. Nicht lesbare Medien bleiben aus
Picture-, Referenz- und Downloadlink-Ausgaben heraus. Das ersetzt keinen Schutz
physischer öffentlicher Dateien: vorhandene Originale und Varianten kann der
Webserver direkt liefern. Vertrauliche Downloads benötigen einen eigenen
abgesicherten Auslieferungsweg.

Die Bedienungs- und Ausgabe-Referenz liegt im CMS-Paket unter
`docs/media-editor-and-output.md`, die Suchausgabe unter
`docs/public-search-output.md`, die lokale Release-Abnahme unter
`docs/qa/media-search-release-2026-11-27.md`. Die GUI-Version ist von den
Composer-Paketversionen unabhängig. Vor einem LIVE-Update gehört außerdem die
Passwortprüfung aus `auth-workflows.md` dazu: standardmäßig mindestens 15 Zeichen
auf LIVE, sechs auf DEV/STAGING; bereits vorhandene kürzere Passwörter werden auf
LIVE nicht weiter akzeptiert. Ein erfolgreicher lokaler Login prüft diese
LIVE-Anforderung deshalb nicht.
