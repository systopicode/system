<?php

#[AllowDynamicProperties]
class fsLoader {

	static $filesIncluded = [];

	static function includeCSSFiles($dirFilesOrFile, $recursive = FALSE) {
		$files = fsFiles::create()->import($dirFilesOrFile, $recursive)->filter('~\.css$~');
		$files->sort(function ($a, $b) {
			return strcasecmp($a->name, $b->name);
		});

		return $files->reduce(function ($return, $file) {
				if (!$file->exists || $file->ext !== 'css' || in_array($file, self::$filesIncluded, true)) {
					return $return; // Akkumulator zurückgeben!
				}
				self::$filesIncluded[] = $file; // skip duplicates
				$return->link()
					->href(\Systopic\System\Http\Assets::href($file->href, $file->filepath))
					->rel("stylesheet")
					->type("text/css");
				return $return; // immer zurückgeben
			}, html::nodelist());
	}

	/**
	 * The same stylesheets, but declared into a cascade layer.
	 *
	 * A link names its layer with the layer attribute. An @import inside a
	 * style tag is skipped when Chrome loads a fresh document (sign-in,
	 * signed out), so the page kept the root colour and none of the card.
	 * url() inside each file still resolves against that file.
	 *
	 * A layer decides who wins WITHOUT touching specificity. Everything the
	 * cms ui brings goes into the weaker layer, so the site css can style
	 * the page preview without out-specifying `.cms .layout` and without a
	 * single !important.
	 *
	 * Layer order is declared once, by the caller, before any of this:
	 *   <style>@layer cms, project, preview;</style>
	 */
	static function includeCSSFilesInLayer($dirFilesOrFile, string $layer, $recursive = FALSE): string
	{
		$html = '';
		$layerName = htmlspecialchars($layer, ENT_QUOTES);
		foreach (self::cssFilesOf($dirFilesOrFile, $recursive) as $file) {
			$href = htmlspecialchars(\Systopic\System\Http\Assets::href($file->href, $file->filepath), ENT_QUOTES);
			$html .= '<link rel="stylesheet" href="' . $href . '" layer="' . $layerName . '">' . "\n";
		}
		return $html;
	}

	/**
	 * Stylesheets inlined into an @scope block, so they only reach inside
	 * one element - the page preview in the cms.
	 *
	 * @scope limits WHERE rules match. For the page preview, document
	 * selectors are mapped to the scoped article instead of the admin shell.
	 * That is the whole point: the legacy did it with a regex that prefixed
	 * every selector with `article `, which broke on the first @media (the
	 * pattern cannot do nested braces), turned `:root` into something that
	 * never matches, and stripped the letters "body" out of class names.
	 *
	 * Inlined rather than linked, because a stylesheet cannot be scoped from
	 * the outside - the rules have to sit inside the block. An inlined url()
	 * resolves against the DOCUMENT, so relative ones are rewritten to the
	 * file's address. @import cannot sit inside @scope: it is lifted out and
	 * loaded unscoped, in the same layer. @font-face, :root and @keyframes do
	 * not apply inside @scope (a :root rule looks for a :root *descendant* of
	 * the scope and matches nothing). With $liftDocument they are taken out
	 * and emitted in the same layer, ahead of the scope.
	 *
	 * @param string   $scope css selector of the scoping root
	 * @param string   $layer cascade layer to put it in, '' for none
	 * @param string[] $skip  file names to leave out
	 * @param string   $limit selector of what the rules stop at, '' for none
	 * @param bool     $liftDocument lift :root, @font-face and @keyframes out of the scope
	 * @param bool     $preview map document selectors to the preview, and lift fonts and keyframes
	 */
	static function includeCSSFilesScoped($dirFilesOrFile, string $scope, string $layer = '', array $skip = [], $recursive = FALSE, string $limit = '', bool $liftDocument = false, bool $preview = false): string
	{
		$css = '';
		$imports = '';
		$document = '';
		foreach (self::cssFilesOf($dirFilesOrFile, $recursive) as $file) {
			if (in_array($file->name, $skip, TRUE)) {
				// cssFilesOf already counts the file as included. A later plain
				// link (system_overrides.css) would then be dropped.
				$kept = array_search($file, self::$filesIncluded, true);
				if ($kept !== false) {
					unset(self::$filesIncluded[$kept]);
				}
				continue;
			}
			$content = (string) $file->contents;
			if (trim($content) === '') {
				continue;
			}
			$base = dirname((string) $file->href) . '/';
			$absolute = static fn(string $url): string => preg_match('~^([a-z]+:|/|#)~i', $url) ? $url : $base . $url;
			$content = preg_replace_callback('~@import\s+(?:url\(\s*)?([\'"]?)([^\'")\s;]+)\1\s*\)?([^;]*);~i', function ($m) use (&$imports, $absolute, $layer) {
				$imports .= "@import url('" . $absolute($m[2]) . "')" . ($layer !== '' ? " layer($layer)" : '') . "$m[3];\n";
				return '';
			}, $content);
			$content = preg_replace_callback('~url\(\s*([\'"]?)([^\'")]+)\1\s*\)~i', fn($m) => "url('" . $absolute(trim($m[2])) . "')", $content);
			if ($liftDocument || $preview) {
				if ($preview) $content = self::previewMediaQueries($content);
				[$wide, $content] = self::splitScopedRules($content, $preview);
				if (trim($wide) !== '') {
					$document .= "\n/* $file->name */\n" . $wide;
				}
			}
			$css .= "\n/* $file->name */\n" . $content;
		}
		if (trim($css) === '' && trim($document) === '' && $imports === '') {
			return '';
		}
		$out = '';
		if (trim($document) !== '') {
			$out .= $document . "\n";
		}
		if (trim($css) !== '') {
			$out .= "@scope ($scope)" . ($limit !== '' ? " to ($limit)" : '') . " {\n$css\n}\n";
		}
		if ($layer !== '') {
			$out = "@layer $layer {\n$out}\n";
		}
		return "<style>\n$imports$out</style>\n";
	}

	/**
	 * Top-level :root, @font-face and @keyframes, split off so they are not
	 * buried in an @scope where they match nothing.
	 *
	 * @return array{0: string, 1: string} document-wide rules, then the rest
	 */
	private static function splitScopedRules(string $css, bool $preview = false): array
	{
		$document = '';
		$rest = '';
		$len = strlen($css);
		$i = 0;
		$buf = '';
		while ($i < $len) {
			if ($css[$i] === '/' && ($css[$i + 1] ?? '') === '*') {
				$end = strpos($css, '*/', $i + 2);
				$end = $end === false ? $len : $end + 2;
				$buf .= substr($css, $i, $end - $i);
				$i = $end;
				continue;
			}
			if ($css[$i] === '"' || $css[$i] === "'") {
				$q = $css[$i];
				$start = $i;
				$i++;
				while ($i < $len) {
					if ($css[$i] === '\\') {
						$i += 2;
						continue;
					}
					if ($css[$i] === $q) {
						$i++;
						break;
					}
					$i++;
				}
				$buf .= substr($css, $start, $i - $start);
				continue;
			}
			if ($css[$i] === '{') {
				$end = self::matchingBrace($css, $i);
				$block = substr($css, $i, $end - $i);
				$head = trim(preg_replace('~/\*.*?\*/~s', '', $buf) ?? $buf);
				if ($preview && preg_match('/^@(media|supports|container|layer|starting-style)\b/i', $head)) {
					[$wide, $inside] = self::splitScopedRules(substr($block, 1, -1), true);
					if (trim($wide) !== '') {
						$document .= $buf . '{' . $wide . '}';
					}
					$rest .= $buf . '{' . $inside . '}';
				} elseif (self::isDocumentWide($buf) && (!$preview || str_starts_with($head, '@'))) {
					$document .= $buf . $block;
				} else {
					$rest .= ($preview && !str_starts_with($head, '@') ? self::previewSelectors($buf) : $buf) . $block;
				}
				$buf = '';
				$i = $end;
				continue;
			}
			$buf .= $css[$i];
			$i++;
		}
		$rest .= $buf;
		return [$document, $rest];
	}

	/** Remap document selectors only at the start of each selector list item. */
	private static function previewSelectors(string $prelude): string
	{
		$pattern = <<<'REGEX'
~ /\* .*? \*/ | "(?:\\.|[^"\\])*" | '(?:\\.|[^'\\])*' | \\. | [(),\[\]] ~sx
REGEX;
		preg_match_all($pattern, $prelude, $tokens, PREG_OFFSET_CAPTURE);
		$start = $depth = 0;
		$out = '';
		$replace = static function (string $selector): string {
			$selector = preg_replace(
				'~^((?:\\s|/\\*.*?\\*/)*)' .
				'(?:(?:html|:root)(?:\\s*>\\s*|\\s+)body|:root|html|body)(?![\\w\\-\\x80-\\xff\\\\])~is',
				'$1:scope',
				$selector,
			) ?? $selector;
			// Page templates may omit the public layout's <main> wrapper. In
			// that case the preview article is its canvas too (e.g. main img).
			// A main actually rendered by a template keeps its own selectors.
			return preg_replace(
				'~^((?:\\s|/\\*.*?\\*/)*)main(?![\\w\\-\\x80-\\xff\\\\])~is',
				'$1:is(main, :where(:scope:not(:has(main))))',
				$selector,
			) ?? $selector;
		};
		foreach ($tokens[0] as [$token, $at]) {
			if ($token === '(' || $token === '[') {
				$depth++;
			} elseif ($token === ')' || $token === ']') {
				$depth--;
			} elseif ($token === ',' && $depth === 0) {
				$out .= $replace(substr($prelude, $start, $at - $start)) . ',';
				$start = $at + 1;
			}
		}
		return $out . $replace(substr($prelude, $start));
	}

	/** Responsive project rules use the same selector mapping as the main stylesheet. */
	public static function previewResponsiveCss(string $css): string
	{
		[$document, $scoped] = self::splitScopedRules(self::previewMediaQueries($css), true);
		return $document . "\n@scope (article.cmsContent) to (.cmsOwn) {\n$scoped\n}";
	}

	/** A project may keep its responsive queries in any stylesheet. */
	private static function previewMediaQueries(string $css): string
	{
		return preg_replace_callback('~@media\\s*([^{}]+)\\{~i', static function (array $match): string {
			$query = trim($match[1]);
			// Screen/only-screen are media types, not container conditions.
			if (preg_match('~\\bprint\\b~i', $query) || !preg_match('~\\b(width|height|aspect-ratio|orientation)\\b~i', $query)) return $match[0];
			$query = preg_replace('~(^|,)\\s*(?:only\\s+)?(?:screen|all)\\s+and\\s*~i', '$1 ', $query) ?? $query;
			// Media em/rem use the initial font size; scoped project typography
			// must not move the preview breakpoint when converted to a container.
			$query = preg_replace_callback('~(\\d+(?:\\.\\d+)?)(?:rem|em)\\b~i', static fn(array $m): string => ((float) $m[1] * 16) . 'px', $query) ?? $query;
			return '@container cms-preview ' . trim($query) . ' {';
		}, $css) ?? $css;
	}

	private static function isDocumentWide(string $prelude): bool
	{
		$head = preg_replace('~/\*.*?\*/~s', '', $prelude) ?? $prelude;
		$head = trim($head);
		if ($head === '') {
			return false;
		}
		if (preg_match('/^@font-face\b/i', $head) === 1 || preg_match('/^@(-webkit-|-moz-)?keyframes\b/i', $head) === 1) {
			return true;
		}
		$head = preg_replace('/\s+/', '', $head) ?? $head;
		return preg_match('/^(?::root,)*:root$/i', $head) === 1;
	}

	/** Index just after the `}` that closes the `{` at `$open`. */
	private static function matchingBrace(string $css, int $open): int
	{
		$len = strlen($css);
		$depth = 0;
		$i = $open;
		while ($i < $len) {
			$c = $css[$i];
			if ($c === '/' && ($css[$i + 1] ?? '') === '*') {
				$end = strpos($css, '*/', $i + 2);
				$i = $end === false ? $len : $end + 2;
				continue;
			}
			if ($c === '"' || $c === "'") {
				$q = $c;
				$i++;
				while ($i < $len) {
					if ($css[$i] === '\\') {
						$i += 2;
						continue;
					}
					if ($css[$i] === $q) {
						$i++;
						break;
					}
					$i++;
				}
				continue;
			}
			if ($c === '{') {
				$depth++;
			} elseif ($c === '}') {
				$depth--;
				if ($depth === 0) {
					return $i + 1;
				}
			}
			$i++;
		}
		return $len;
	}

	/**
	 * Shared discovery for the two methods above: the .css files of a folder
	 * (or one file), sorted by name, duplicates skipped -
	 * the same selection includeCSSFiles() makes, without the markup.
	 *
	 * @return object[] fsFile
	 */
	private static function cssFilesOf($dirFilesOrFile, $recursive = FALSE): array
	{
		$files = fsFiles::create()->import($dirFilesOrFile, $recursive)->filter('~\.css$~');
		$files->sort(function ($a, $b) {
			return strcasecmp($a->name, $b->name);
		});
		$out = [];
		foreach ($files as $file) {
			if (!$file->exists || $file->ext !== 'css' || in_array($file, self::$filesIncluded, TRUE)) {
				continue;
			}
			self::$filesIncluded[] = $file;
			$out[] = $file;
		}
		return $out;
	}

	static function includeScriptFiles($dirFilesOrFile, $recursive = TRUE) {
		if (defined('JSOFF')) {
			return '';
		}
		$files = fsFiles::create()->import($dirFilesOrFile, $recursive)->filter('~\.js$~');
		$files->sort('fsLoader::scriptFilesSorting');
		return $files->reduce(function ($return, $file) {
				if (!$file->exists || $file->ext !== 'js' || in_array($file, self::$filesIncluded, TRUE)) {
					return;
				}
				self::$filesIncluded[] = $file; // skip duplicates
				$return->script()
					->src(\Systopic\System\Http\Assets::href($file->href, $file->filepath))
					->type("text/javascript");
			}, html::nodelist());
	}

	static function scriptFilesSorting($a, $b) {
		if (empty($a->filebase)) {
			// p("$a->name");
			// p($a->pathinfo);
			// p($a);
			return -1;
		}
		if (empty($b->filebase)) {
			// p("$a->name $b->name");
			return 1;
		}
		// sorgt dafür, dass server.js vor server.command.js geladen wird
		if (strpos($a->filebase, $b->filebase) === 0) {
			return 1;
		}
		if (strpos($b->filebase, $a->filebase) === 0) {
			return -1;
		}
		// notwendig, da files mit grossbuchstaben sonst vor jquery geladen werden
	}
}
