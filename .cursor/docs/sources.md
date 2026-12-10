# Sources — Adressen von Dateien und Seiten an einer Stelle
Lead: Oliver (ohjay666)

Stand 2026-12-09. Code: `src/Http/Sources.php`, `src/Http/SourceContext.php`.

## Wozu

Eine Seite nennt beim Rendern viele Adressen: Medien, Bildformate,
Assets, Links auf andere Seiten. Werden sie überall von Hand gebaut
(`http::$root . 'var/…'`), kann niemand sie umlenken oder mitlesen. Sources
ist die eine Stelle, an der sie entstehen. Darauf setzen auf:

- **Mitschreiben** — der Signage-Builder lässt jede Seite aufschreiben,
  welche Dateien und Seiten sie benutzt (`systopic/signage`
  `src/Export/Recording.php`, Plan dort §12). Damit landet genau das in
  einer Version, was die Seiten brauchen.
- **Umlenken** (später) — ein CDN (S3/CloudFront o. ä.) für `var/original/`,
  ein anderer Host für Medien. Die Ordner einer Signage-Version
  (`/v23/var/…`, Signage E11) setzt seit 2026-12-10 der Builder beim Export
  ein (`Rebase`, nach dem Rendern) — Voraussetzung ist auch dort, dass die
  Adresse fertig im HTML steht, nicht erst im JS entsteht.

## API

| Aufruf | Ergebnis ohne Kontext | Für |
|---|---|---|
| `Sources::url('var/original/001/00023/film.mp4')` | `<http::$root>var/original/…` | Dateien unter `public/`, relativ zur Wurzel der Site |
| `Sources::href('var/avatars/7.png')` | `<http::$siteUrl>var/avatars/…` | absolut: Mail, Feeds, Share-Bilder |
| `Sources::prefix('var/formats/001/00023/bild--')` | `<http::$root>var/formats/…--` | eine Familie von Dateien, die der Client selbst vervollständigt (Bildgrößen) |
| `Sources::page(42, '/insel_01/')` | die Adresse unverändert | Link auf Seite (Knoten) 42 |
| `Sources::address('/…/public/assets/sys/x.css?t=1')` | unverändert | eine Adresse, die anderswo gebaut wurde (`Assets::href`); gesteuert, wenn sie unter `http::$root` liegt |

`$path` ist relativ zu `public/`, ohne Query. Wer seine Datei versioniert
(`?t=<mtime>`), hängt das an die zurückgegebene Adresse an.

## Kontexte

```php
final class Cdn implements \Systopic\System\Http\SourceContext
{
	public function file(string $path, string $address): string
	{
		return str_starts_with($path, 'var/original/') ? 'https://cdn.example/' . $path : $address;
	}

	public function prefix(string $path, string $address): string { return $address; }

	public function page(int $node, string $address): string { return $address; }
}

Sources::push($cdn);
try {
	// rendern
} finally {
	Sources::pop($cdn);
}
```

- Ein Kontext bekommt den Pfad und die bisher gebaute Adresse und gibt
  die Adresse zurück — geändert oder nicht. Der zuletzt gepushte kommt
  zuerst dran.
- `pop()` nimmt ihn und alles danach Gepushte wieder herunter.
- `Sources::steered()`: ist überhaupt ein Kontext aktiv?

## Wer schon darüber läuft

| Wo | Was |
|---|---|
| `src/Tables/Medias/Media.php` | `url`, `poster`, Poster in `__toString` |
| `src/Tables/Medias/Picture.php` | `base` (prefix), `address()`, `originalUrl()` |
| `src/Media/VariantList.php`, `src/Auth/Portrait.php` | Varianten, Avatare |
| `src/Http/Assets.php` | `href()` über `Sources::address()` |
| `systopic/cms` `Tables/Pages/Rewritepaths.php` | `link`, `href` einer Seite über `Sources::page()` (nicht im CMS-Editor) |
| Projekt-Templates | z. B. Dekarium: Logo, App-Icon, Manifest über `Sources::url()` |

Noch von Hand: Legacy `lib/class/media` (bewusst nicht angefasst) und
Adressen, die Redakteure in HTML-Felder geschrieben haben. Der
Signage-Build meldet solche `var/`-Adressen als Hinweis.

## Regeln für neuen Code

- Keine Adresse auf eine Datei unter `public/` mit `http::$root . '…'`
  oder `http::$siteRoot . '…'` bauen — `Sources::url()` bzw. `href()`.
- Einen Link auf eine Seite über `$page->link` / `->href` holen (läuft
  über `Sources::page()`), nicht aus Pfaden zusammensetzen.
- Ein Kontext darf nichts ausgeben und nichts werfen; er läuft mitten im
  Rendern.
