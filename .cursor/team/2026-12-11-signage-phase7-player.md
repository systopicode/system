# Signage nach Phase 7: CMS-Export am fluxo SERVER, Player, Schlüssel
Von: Oliver · Für: Lars · Status: offen · 2026-12-11

## Anlass

Phase 7 von `systopic/signage` (Versionen je Server, Ordner `/v<n>/`,
`current.json`, DEV-Server) ist seit `d4ee0df` in `main`, zusammengeführt mit
deinen 13 Commits (NanoPi-Provisioning, Android-Player, Offline-Playback).
Drei Dinge daraus liegen in deinem Bereich. Punkt 1 braucht deine Arbeit,
Punkt 2 deine Durchsicht, Punkt 3 deine Meinung, bevor etwas gebaut wird.

## 1. `fluxo-server publish --cms-export` versteht das neue Format nicht

Eine Version aus dem CMS sieht seit Phase 7 anders aus (Manifest Format 2,
`src/Export/Manifest.php`, `src/Export/Builder.php`):

- Ein Versionsordner enthält nur, was mit dieser Version neu kam. Jede Datei
  nennt im Manifest ihren Ordner (`v`), und die Version adressiert sie dort:
  `/v19/img/a.jpg`, `/v20/css/site.css`.
- In `structure.json` ist `pages[n].layer` eine solche Adresse
  (`"/v20/layers/2.json"`), kein relativer Pfad mehr.
- Ein einzelner Versionsordner ist nicht mehr für sich spielbar. Was spielt,
  sagt `current.json` an der Wurzel (`version`, `structure`, `player`,
  `channels`). Der Agent schreibt sie beim Aktivieren, dazu die Loader
  `index.html` und `player/index.html`. Der Loader liest `current.json` und
  startet `/v<n>/player/player.js`.

`server/fluxo/media.py` prüft noch das alte Format, mindestens hier:

- `verify_cms_export()`: `layer not in actual` schlägt fehl, weil der Layer
  als `/v20/layers/2.json` im Manifest steht und als `layers/2.json` im Ordner
  liegt („Für eine CMS-Seite fehlt der zugehörige Layer“).
- Im Hub-Ordner einer Version liegen `source.json` und `changes.txt` neben
  `manifest.json`. Sie stehen nicht im Manifest („Eine Datei fehlt im
  CMS-Manifest“).
- Nach `publish` gibt es keine `current.json`, und die Dateien liegen nicht
  unter `/v<n>/`. Der Player bliebe bei „Waiting for content“.

Der Abschnitt „CMS-Export am NanoPi und im Browser prüfen“ in
`packages/signage/.cursor/docs/signage.md` beschreibt noch den alten Weg
(„Signage → Packages“; die Versionen hängen jetzt am Server unter Devices).

### Vorschlag

Das CMS schreibt für diesen Weg einen fertigen Export-Ordner, den der fluxo
SERVER nur kopieren und prüfen muss. Mit *Consolidate* gibt es schon eine
Version, deren Dateien alle im eigenen Ordner liegen. Daraus:

```
<export>/
  current.json            {"version": 20, "structure": "/v20/structure.json", "player": "/v20/player/player.js"}
  index.html              Loader
  player/index.html       Loader
  v20/                    die konsolidierte Version, mit manifest.json
```

`media.publish()` kopiert den Ordner wie heute nach `releases/<version>` und
schaltet `current` um. `verify_cms_export()` prüft die Dateien unter `v<n>/`
gegen `v<n>/manifest.json` und löst `layer` als Adresse ab der Wurzel auf.
Den Export-Ordner im CMS baue ich (Oliver); der Teil in `server/fluxo/` ist
deiner.

Die Alternative wäre, dass der fluxo SERVER das Layout des Agenten übernimmt
(`site/v<k>/`, `manifests/`, `current.json`) und inkrementelle Versionen
annimmt. Das passt besser zur späteren Anbindung an *Deliver*, ist aber mehr
Arbeit.

## 2. Was der Merge in `public/player/` geändert hat (zur Durchsicht)

- `player.js`: Dein `ContentPending` mit neuen Versuchen und dein
  `assignedPlayer` sind unverändert drin. Dazu kommen aus Phase 7 die
  Adressen der Version (`current?.structure`, `/v<n>/layers/…`), `debug` und
  `ws` (nur DEV). In deinem `url`-Zweig prüft `allowed()` jetzt mit, ob der
  Player die Seite zeigen darf.
- `player/index.html` (Loader): Er wartet auf `current.json` so, wie
  `player.js` auf Inhalt wartet (kein Netz, 404, 408, 429, 5xx, noch keine
  Version: neuer Versuch, höchstens alle 30 s). Ohne das blieb ein Gerät ohne
  Version bei „No content“ stehen, weil `player.js` gar nicht geladen wurde.
- `server/README.md` ist deine NanoPi-Anleitung. Der Text zum Agenten aus
  Phase 7 (`site/v<k>/`, `manifests/`, Poke über SSE) steht jetzt in
  `server/CMS-AGENT.md`.

Getestet am 2026-12-11 auf dem DEV-Server: Build, Deliver, Activate, Player
online über Centrifugo, *Identify*, warten ohne Inhalt, Zuordnung schlägt
`url`, Vorschau ohne Schlüssel, unbekannter Schlüssel. Nicht getestet: der
NanoPi und die Android-App.

## 3. Phase 8: Schlüssel und Adressen im Player (gebaut, Branch `oj/signage-phase8`)

Konzept und Stand: `packages/signage/.cursor/plans/signage-phase8.md` (§11),
Bedienung in `packages/signage/.cursor/docs/signage.md`. Der Player benutzt
denselben Client-Code wie die Website, mit echten Seitenadressen. Oliver hat
entschieden, es zu bauen und dir zur Durchsicht zu geben, bevor es nach
`main` geht (2026-12-11, getestet auf dem DEV-Server; seit 2026-12-13 lokal
auf dem Branch `oj/signage-phase8` in `packages/signage`). Der bisherige Weg (Body tauschen)
bleibt daneben: für Versionen ohne `client`, in der Vorschau und mit
`&mode=body`. Für deinen Bereich heißt das:

- Die Start-Adresse am Gerät bleibt `/player/?key=…`. Die Android-App ändert
  sich nicht.
- Der Player legt den Schlüssel beim Einstieg in `sessionStorage` ab. Danach
  stehen saubere Adressen in der Adresszeile (`/<seite>/<unterseite>/`).
- Der Befehl *Reload* geht auf `/player/?key=…` zurück, nicht auf die
  aktuelle Adresse.
- An jeder Adresse der Version liegt eine Kopie des Loaders als
  `index.html`. Der Webserver braucht dafür keine Regel. Der CMS-Agent (0.6)
  legt sie beim Aktivieren an; der fluxo SERVER müsste dasselbe tun.
- `assignedPlayer` gilt weiter an der Start-Adresse. An der Adresse einer
  Seite zählt die Adresse, wenn der Player die Seite zeigen darf: Ein
  Neuladen einer Unterseite bleibt dort (Oliver, 2026-12-13). *Reload* aus
  dem CMS geht über die Start-Adresse und damit auf die Seite aus dem CMS.
- Das Warten auf Inhalt bleibt. Fehlt Inhalt, nachdem
  der Client der Website begonnen hat zu laden, lädt der Player die
  Start-Adresse neu (mit wachsendem Abstand), statt im selben Dokument neu
  zu starten.
- In `player.js` ersetzt der Player in seinem Fenster `XMLHttpRequest`, um
  die Anfragen des Clients selbst zu beantworten.

## 4. Player-Status wird gemeldet, nicht abgefragt (2026-12-13, in `main`)

Betrifft den Agenten und die Centrifugo-Config am Server, nicht `player.js`.

- Agent 0.7.0 hört auf seiner SSE-Verbindung zusätzlich `join`/`leave` auf
  `signage:player.<key>`, `signage:status.<key>` und `signage:hello` und
  meldet dem Hub sofort. Die Runde alle 10 s bleibt als Rückfall.
- Dafür braucht der Namespace `signage` am Centrifugo des Servers
  `join_leave` und `force_push_join_leave`. `server/install.sh` setzt beide
  und zieht eine vorhandene Config beim nächsten Lauf nach. Ohne sie läuft
  alles wie bisher, ein Player erscheint dann erst mit der nächsten Runde.
- Der Agent steht dadurch selbst in der Presence der Player-Kanäle; für
  „online“ zählt er nur Clients, die nicht `signage-agent` sind.
- Am CMS wird eine Meldung nur noch gespeichert, wenn sie etwas Sichtbares
  ändert; sonst nur `last_seen`. Vorher hat jede Meldung jede offene
  Geräteseite neu gezeichnet.
- Getestet am DEV-Centrifugo 6.9.7 (Verbindung geschlossen, Prozess beendet,
  stumm abgerissen, Tab im Hintergrund, Tab eingefroren). Nicht getestet:
  NanoPi, Android-App, Wechsel auf eine Version mit anderen Playern.

## 5. Merge von Phase 8 in `main` (2026-12-13)

`oj/signage-phase8` ist mit deinem `main` vom 2026-12-12 zusammengeführt.
Konflikte gab es in `player.js`, `index.html`, `signage-agent.py`,
`player.tpl.php`, `CMS-AGENT.md` und `signage.md`. Entscheidungen von Oliver:

- **Kein Polling im Player.** `checkCurrentVersion()` und `pollOnly` sind
  aus `player.js`, dem Agenten und den Tests entfernt. Ein Player erfährt
  von einer neuen Version nur über das `reload` des Agenten am Websocket.
  **Folge für die Content-only-Auslieferung** (`server/fluxo/cms.py`, kein
  Centrifugo für die Player): Dort kommt eine neue Version erst mit dem
  nächsten vollen Laden an. Die Betriebsart braucht ein Relay für die
  Player. `CMS-AGENT.md` sagt das jetzt so.
- **Offen bleibt dieselbe Lücke im Normalbetrieb:** Ein Player, der beim
  *Activate* nicht verbunden war, behält seine Version bis zum nächsten
  vollen Laden. Vorschlag: beim Subscribe auf `signage:all` die History des
  Kanals nachholen (Centrifugo Recovery, `history_size` ist gesetzt), kein
  Abfragen von `current.json`.
- **`debug` und `ws` hängen nicht an localhost**, und `ws` nicht an
  `debug=1`. Der DEV-Server wird auch von anderen Geräten im LAN geöffnet.
- **Der Schlüssel bleibt wie in Phase 8** (`kept()`, je Tab). Im Body-Modus
  steht er weiter in der Adresse, und ein volles Laden der Start-Adresse
  zeigt die im CMS zugewiesene Seite. `server/tests/player-browser.mjs`
  prüft jetzt dieses Verhalten. Dein `no-referrer` im Loader ist drin.
- **Übernommen aus deinem Stand:** `show()` verwirft überholte Seiten und
  zeigt nur erlaubte, Navigationsfehler gehen als Status ans CMS, ein nicht
  dekodierbarer Anker wirft nicht mehr, der Loader prüft die Adressen aus
  `current.json` und lädt das Skript nach einem Fehler erneut.

Getestet: `player-browser.mjs` (3 Größen), `test_phase7.py` und
`test_maintenance.py` unter WSL, auf dem DEV-Server Build, Deliver,
Activate (Reload nach 0,8 s), 70 s ohne Abfrage, Link, Reload einer Seite,
Online/Offline im CMS. Nicht gelaufen: `test_fluxo.py` (hängt unter WSL bei
`test_login_banner_keeps_noninteractive_ssh_output_clean`), die Smoke-Tests,
`preview-browser.mjs`, NanoPi und Android.

Aufgefallen: Der Export prüft jetzt das Zertifikat des CMS. Auf einem
DEV-Platz mit dem Laragon-LAN-Zertifikat scheitert *Build* mit
„self-signed certificate“, bis `SIGNAGE_CMS_CA_FILE` in der Umgebung des
CMS gesetzt ist. Der DEV-Daemon kommt unter Windows ohne aus, weil Python
den Zertifikatsspeicher des Systems liest.

## Zur Entscheidung

- Punkt 1: der Export-Ordner wie vorgeschlagen, oder das Layout des Agenten
  am fluxo SERVER?
- Punkt 2: passt der Loader so, auch für die Android-App?
- Punkt 3: Spricht bei Kiosk-Browsern oder der Android-WebView etwas gegen
  `sessionStorage` und gegen *Reload* über die Start-Adresse?
- Punkt 4: Setzt dein Provisioning die Centrifugo-Config des Servers über
  `install.sh`, oder muss `join_leave` dort an anderer Stelle hinein?
- Punkt 5: Wie bekommt die Content-only-Auslieferung ein Relay für die
  Player? Und spricht etwas gegen Recovery auf `signage:all`?

## Dateien

- `packages/signage/server/fluxo/media.py` (`is_cms_export`, `verify_cms_export`, `publish`), `server/tests/test_fluxo.py`
- `packages/signage/public/player/player.js`, `public/player/index.html`
- `packages/signage/server/agent/signage-agent.py` (`page_loaders()`, `listen()`, `heard()`, `players()`)
- `packages/signage/server/install.sh` (`SIGNAGE_NAMESPACE`), `src/Hub/Intake.php`
- `packages/signage/server/CMS-AGENT.md`, `server/README.md`
- `packages/signage/.cursor/docs/signage.md` (Abschnitt „CMS-Export am NanoPi und im Browser prüfen“)
- `packages/signage/src/Export/Manifest.php`, `src/Export/Builder.php` (Format 2)
- `packages/signage/.cursor/plans/signage-phase8.md`
