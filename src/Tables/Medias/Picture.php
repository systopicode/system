<?php

declare(strict_types=1);

namespace Systopic\System\Tables\Medias;

use Systopic\System\Media\Ratio;
use Systopic\System\Media\VariantRenderer;
use Systopic\System\Media\Variants;
use Systopic\System\Queries\MediaCrops\CropSet;

/**
 * A medium in one ratio, as a page shows it - what `$media->getCrop('16:9')`
 * hands out. The master when no ratio is given.
 *
 *   <?= $media->getCrop('16:9')->toPictureHtml() ?>
 *   <?= $media->getCrop('16:9')->toPictureHtml(['(max-width: 600px)' => '1:1']) ?>
 *   <?= $media->getCrop('16:9')->getUrl(2) ?>
 *
 * The page names the ratio, **the browser picks the size**: the tag lists
 * every size the picture has pixels for (`srcset` with widths), and the
 * browser takes the one that fits the box and the screen's real pixels. A
 * file that is not there yet is made on its first request.
 *
 * Real src/srcset addresses are emitted even before their files exist. The
 * browser can choose and load a variant without JavaScript; the server makes
 * a missing variant when requested. Native lazy loading defers offscreen images.
 *
 * Every address carries the medium's version (`?v=`): finished files are
 * cached by browsers for a year, and a new crop has to be a new address.
 *
 * `width` and `height` are known without any file: the master's size is in
 * the row, the crop follows from the rules - so the page does not jump when
 * the picture arrives.
 *
 * A medium nothing can be cut from (an svg, a document) is its original.
 */
final class Picture
{
    /** @var array{0: int, 1: int}|null the crop's own pixels; null = size unknown */
    private ?array $own = null;
    /** @var array{0: int, 1: int}|null the master's pixels */
    private ?array $master = null;
    private bool $measured = false;
    /** @var array<int, array<string, int>> media id => file name => time, one look per folder and request */
    private static array $files = [];

    public function __construct(
        private readonly CropSet $set,
        public readonly ?Ratio $ratio = null,
    ) {}

    /** The crop in its own pixels - 0 when the size of the picture is not known yet. */
    public int $width { get => $this->own()[0] ?? 0; }
    public int $height { get => $this->own()[1] ?? 0; }

    /** Can variants be made of this medium at all? */
    public bool $cut { get => VariantRenderer::supports($this->set->media->mimetype); }

    /**
     * One fixed address: this ratio at a size - megapixels null: the size a
     * page without `srcset` would show (about one megapixel).
     */
    public function getUrl(?float $megapixels = null, string $type = 'webp'): string
    {
        if (!\Systopic\System\Auth\ContentAccess::mayRead($this->set->media->node)) return '';
        if (!$this->cut) {
            return $this->originalUrl();
        }
        if ($megapixels === null) {
            return $this->fallback($this->sources($type))['url'];
        }
        return $this->address(Variants::suffix($this->ratio, Variants::sizeFor($megapixels)), $type);
    }

    /**
     * Every size this picture has pixels for, small to large.
     *
     * @return list<array{url: string, width: int, height: int, megapixels: ?float, made: bool}>
     *         megapixels null = the crop's own pixels; made = the file is there
     */
    public function sources(string $type = 'webp'): array
    {
        if (!\Systopic\System\Auth\ContentAccess::mayRead($this->set->media->node)) return [];
        $own = $this->own();
        if (!$this->cut) {
            return [];
        }
        if ($own === null) {
            // Size unknown (never rendered, no size in the row): the preview size, made on request.
            $suffix = Variants::suffix($this->ratio, Variants::smallest());
            return [['url' => $this->address($suffix, $type), 'width' => 0, 'height' => 0, 'megapixels' => Variants::smallest(), 'made' => $this->made($suffix, $type)]];
        }
        [$width, $height] = $own;
        $sources = [];
        foreach (Variants::sizesWithin($width, $height) as $size) {
            // The same arithmetic as the renderer's: cut() for a ratio, scaled() for the master.
            if ($this->ratio !== null) {
                [$w, $h] = Variants::pixels($this->ratio, $size);
                if ($w >= $width) {
                    [$w, $h] = [$width, $height];
                }
            } else {
                $factor = min(1.0, sqrt($size * 1e6 / ($width * $height)));
                [$w, $h] = [max(1, (int) round($width * $factor)), max(1, (int) round($height * $factor))];
            }
            $suffix = Variants::suffix($this->ratio, $size);
            $sources[] = [
                'url' => $this->address($suffix, $type),
                'width' => $w,
                'height' => $h,
                'megapixels' => $size,
                'made' => $this->made($suffix, $type),
            ];
        }
        // The picture's own pixels on top, where they are clearly more than the largest size.
        if ($width > end($sources)['width'] * 1.15) {
            $suffix = Variants::suffix($this->ratio, null);
            $sources[] = ['url' => $this->address($suffix, $type), 'width' => $width, 'height' => $height, 'megapixels' => null, 'made' => $this->made($suffix, $type)];
        }
        return $sources;
    }

    /**
     * Compatibility entry point; emits the same `<picture>` as toPictureHtml().
     *
     * @deprecated Use toPictureHtml([], $attributes).
     * @param array<string, string|null> $attributes attributes of the contained img
     */
    public function toImgHtml(array $attributes = []): string
    {
        if (\function_exists('p')) {
            \p(__METHOD__ . ' is deprecated; use toPictureHtml([], $attributes).');
        }
        return $this->toPictureHtml([], $attributes);
    }

    /**
     * The image output: always `<picture>` with one responsive `<img>`,
     * including when no alternative crops are requested. A media query may
     * choose another crop - a square on a phone, the wide crop on a desk.
     *
     * @param array<string, string> $byMedia media query => ratio, first match wins
     * @param array<string, string|null> $attributes attributes of the contained img:
     *        alt, class, sizes, loading (null leaves one out). A template with
     *        known column widths supplies sizes; otherwise the browser measures
     *        the image itself (auto, with 100vw as the fallback).
     */
    public function toPictureHtml(array $byMedia = [], array $attributes = []): string
    {
        if (!\Systopic\System\Auth\ContentAccess::mayRead($this->set->media->node)) return '';
        $html = '<picture>';
        foreach ($byMedia as $query => $ratio) {
            $other = new self($this->set, Variants::ratio((string) $ratio) ?? (Ratio::of((string) $ratio) === null ? null : Variants::nearestRatio(Ratio::of((string) $ratio))));
            $sources = $other->sources();
            if ($sources === []) {
                continue;
            }
            $html .= self::tag('source', [
                'media' => (string) $query,
                'srcset' => self::srcset($sources),
                'sizes' => $attributes['sizes'] ?? 'auto, 100vw',
                'width' => $other->width > 0 ? (string) $other->width : null,
                'height' => $other->height > 0 ? (string) $other->height : null,
            ]);
        }
        return $html . self::tag('img', $this->imgAttributes($attributes)) . '</picture>';
    }

    /**
     * `<picture>` without a ratio of its own: **the box decides.** The template
     * gives the element a size by CSS; the page's loader measures it, takes
     * the declared ratio nearest to the box and the size the screen needs.
     * Until then, and without a script, the master has its native srcset,
     * filling the box (`object-fit: cover`).
     *
     * The container-specific crop starts after the script ran. For the main
     * picture of a page, name its ratio (`toPictureHtml()`).
     *
     * @param array<string, string|null> $attributes `alt`, `class`, `style` ...
     */
    public function toAutoHtml(array $attributes = []): string
    {
        if (!\Systopic\System\Auth\ContentAccess::mayRead($this->set->media->node)) return '';
        $media = $this->set->media;
        $master = new self($this->set);
        if (!$this->cut || $master->own() === null) {
            return $master->toPictureHtml([], $attributes);
        }
        $ratios = [];
        foreach (Variants::ratios() as $ratio) {
            $ratios[$ratio->suffix] = [$ratio->w, $ratio->h, (new self($this->set, $ratio))->width];
        }
        $id = (int) $media->id;
        $data = [
            'base' => \Systopic\System\Http\Sources::prefix('var/formats/' . Files::idPath($id) . Files::variantStem((string) $media->filename) . '--'),
            'type' => 'webp',
            'v' => $this->set->version(),
            'sizes' => Variants::sizes(),
            'ratios' => $ratios,
        ];
        return $master->toPictureHtml([], array_replace($attributes, [
            'data-media-auto' => (string) json_encode($data, JSON_UNESCAPED_SLASHES),
            'class' => trim('media-auto ' . ($attributes['class'] ?? '')),
            'style' => trim('object-fit:cover;' . ($attributes['style'] ?? '')),
        ]));
    }

    /**
     * The address of any variant of this medium by its file name part
     * (`original`, `master`, `2mp16by9`) - for the editor, which shows the
     * untouched original and the master themselves.
     */
    public function variantUrl(string $suffix, string $type = 'webp'): string
    {
        if (!\Systopic\System\Auth\ContentAccess::mayRead($this->set->media->node)) return '';
        return $this->address($suffix, $type);
    }

    /** Forget what was seen in the folders - after pictures were made or removed in the same request. */
    public static function forgetFiles(): void
    {
        self::$files = [];
    }

    // ---------------------------------------------------------------- private

    /** @return array<string, string|null> */
    private function imgAttributes(array $attributes): array
    {
        $media = $this->set->media;
        $class = trim(($this->ratio === null ? 'master' : 'ratio-' . $this->ratio->suffix) . ' ' . ($attributes['class'] ?? ''));
        $sources = $this->sources();
        if ($sources === []) {
            return array_replace(['src' => $this->originalUrl(), 'alt' => (string) $media->label, 'loading' => 'lazy'], $attributes, ['class' => $class]);
        }
        $fallback = $this->fallback($sources);
        $srcset = count($sources) > 1 || $sources[0]['width'] > 0 ? self::srcset($sources) : null;
        return array_replace([
            'src' => $fallback['url'],
            'srcset' => $srcset,
            'sizes' => 'auto, 100vw',
            'width' => $this->width > 0 ? (string) $this->width : null,
            'height' => $this->height > 0 ? (string) $this->height : null,
            'alt' => (string) $media->label,
            'loading' => 'lazy',
        ], $attributes, ['class' => $class]);
    }

    /** The size a browser without `srcset` gets: the largest up to about one megapixel. */
    private function fallback(array $sources): array
    {
        $pick = $sources[0];
        foreach ($sources as $source) {
            if ($source['megapixels'] !== null && $source['megapixels'] <= 1.0) {
                $pick = $source;
            }
        }
        return $pick;
    }

    /** `url 943w, url 1333w` - a source of unknown width has no descriptor. */
    private static function srcset(array $sources): string
    {
        return implode(', ', array_map(static fn(array $s): string => $s['url'] . ($s['width'] > 0 ? ' ' . $s['width'] . 'w' : ''), $sources));
    }

    /** @return array{0: int, 1: int}|null */
    private function own(): ?array
    {
        if ($this->measured) {
            return $this->own;
        }
        $this->measured = true;
        $media = $this->set->media;
        // The master as it was last made; before that, as it follows from the original's size.
        $width = (int) $media->masterWidth;
        $height = (int) $media->masterHeight;
        if ($width <= 0 || $height <= 0) {
            $master = $this->set->master();
            if ($master === null) {
                return null;
            }
            [$width, $height] = [$master->width, $master->height];
        }
        $this->master = [$width, $height];
        if ($this->ratio === null) {
            return $this->own = [$width, $height];
        }
        $pixels = $this->set->cropIn($this->ratio, $width, $height)->pixels($width, $height);
        return $this->own = [$pixels['w'], $pixels['h']];
    }

    /** The address of a variant, with the medium's version: a new crop is a new address. */
    private function address(string $suffix, string $type): string
    {
        $media = $this->set->media;
        $id = (int) $media->id;
        return \Systopic\System\Http\Sources::url('var/formats/' . Files::idPath($id) . Files::variantName((string) $media->filename, $suffix, $type))
            . '?v=' . $this->set->version();
    }

    /** Is the file of a variant there? One look into the medium's folder per request. */
    private function made(string $suffix, string $type): bool
    {
        $media = $this->set->media;
        $id = (int) $media->id;
        self::$files[$id] ??= Files::variants($id);
        return isset(self::$files[$id][Files::variantName((string) $media->filename, $suffix, $type)]);
    }

    private function originalUrl(): string
    {
        $media = $this->set->media;
        return \Systopic\System\Http\Sources::url('var/original/' . Files::idPath((int) $media->id) . $media->filename);
    }

    /** @param array<string, string|null> $attributes */
    private static function tag(string $name, array $attributes): string
    {
        $html = '<' . $name;
        foreach ($attributes as $key => $value) {
            if ($value !== null && $value !== '' || $key === 'alt' && $value !== null) {
                $html .= ' ' . $key . '="' . htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            }
        }
        return $html . '>';
    }
}
