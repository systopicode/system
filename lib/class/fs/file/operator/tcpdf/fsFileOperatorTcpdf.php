<?php

use Com\Tecnick\Pdf\Tcpdf;
use Com\Tecnick\Pdf\Font\Import as FontImport;

/** The drawing calls used by Patchwork, backed by the maintained tc-lib engine. */
class fsFileOperatorTcpdf {
    public string $colorMode = 'rgba';
    private Tcpdf $engine;
    private array $pageData;
    private array $resourceRoots;
    private float $x = 0;
    private float $y = 0;
    private string $textColor = 'black';

    public function __construct($orientation = 'P', $unit = 'mm', $format = 'A4', $unicode = true, $encoding = 'UTF-8', $diskcache = false, array $trustedPaths = []) {
        $fonts = dirname(__DIR__, 6) . '/resources/pdf/fonts/';
        if (!defined('K_PATH_FONTS')) define('K_PATH_FONTS', $fonts);
        if (class_exists('fs', false)) {
            $root = (string) (fs::$projectRoot ?? '');
            if ($root !== '') $trustedPaths[] = fs::toNative($root);
        }
        $this->resourceRoots = array_values(array_filter(array_map('realpath', [$fonts, ...$trustedPaths])));
        $this->engine = new Tcpdf($unit, (bool) $unicode, true, true, '', null, ['allowedPaths' => [$fonts, ...$trustedPaths]]);
        $this->engine->enableDefaultPageContent(false);
        $orientation = strtoupper(substr((string) $orientation, 0, 1));
        $this->pageData = is_array($format)
            ? ['width' => (float) $format[0], 'height' => (float) $format[1]]
            : ['format' => strtoupper((string) $format)];
        $this->pageData['orientation'] = $orientation;
        $this->SetMargins(0, 0, 0);
        $this->SetFont('helvetica', '', 12);
    }

    /** Cache imported metrics beside project caches, never inside a font/source package. */
    public static function addFontFile(string $file, string $cache): string {
        if (!is_file($file)) return 'helvetica';
        $dir = rtrim($cache, '/\\') . '/' . hash_file('sha256', $file) . '/';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException('Cannot create PDF font cache');
        $lock = fopen($dir . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) throw new RuntimeException('Cannot lock PDF font cache');
        try {
            $metrics = glob($dir . '*.json') ?: [];
            if ($metrics === []) {
                try {
                    $font = new FontImport($file, $dir, 'TrueTypeUnicode');
                    return $dir . $font->getFontName() . '.json';
                } catch (\Com\Tecnick\Pdf\Font\Exception | \Com\Tecnick\File\Exception $e) {
                    return 'helvetica';
                }
            }
            return $metrics[0];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function SetFont($family, $style = '', $size = 12): void {
        $file = is_file($family) ? $family : '';
        $name = $file !== '' ? pathinfo($file, PATHINFO_FILENAME) : $family;
        $font = $this->engine->font->insert($this->engine->pon, $name, $style, (float) $size, ifile: $file);
        if ($this->engine->page->getPageId() >= 0) $this->append($font['out']);
    }

    public function SetTitle($value): void { $this->engine->setTitle((string) $value); }
    public function SetSubject($value): void { $this->engine->setSubject((string) $value); }
    public function SetAuthor($value): void { $this->engine->setAuthor((string) $value); }
    public function setPrintHeader($enabled): void {
        if ($enabled) throw new LogicException('Draw PDF headers explicitly');
    }
    public function setPrintFooter($enabled): void {
        if ($enabled) throw new LogicException('Draw PDF footers explicitly');
    }
    public function SetMargins($left, $top, $right): void {
        $this->pageData['margin'] = ['PL' => (float) $left, 'PT' => (float) $top, 'PR' => (float) $right, 'PB' => 0];
    }
    public function SetAutoPageBreak($enabled, $margin = 0): void {
        if ($enabled) throw new LogicException('Add drawing pages explicitly');
        $this->pageData['margin']['PB'] = (float) $margin;
    }
    public function AddPage(): void { $this->engine->addPage($this->pageData); }
    public function StartTransform(): void { $this->append($this->engine->graph->getStartTransform()); }
    public function StopTransform(): void { $this->append($this->engine->graph->getStopTransform()); }
    public function Rotate($angle, $x, $y): void { $this->append($this->engine->graph->getRotation((float) $angle, (float) $x, (float) $y)); }
    public function SetAlpha($alpha): void { $this->append($this->engine->graph->getAlpha((float) $alpha)); }
    public function setXY($x, $y): void { $this->x = (float) $x; $this->y = (float) $y; }
    public function SetTextColorArray($color): void { $this->textColor = self::color($color); }

    private static function color(array $color): string {
        return match (count($color)) {
            4 => 'cmyk(' . implode(',', $color) . ')',
            3 => 'rgb(' . implode(',', $color) . ')',
            default => 'g(' . ($color[0] ?? 0) . ')',
        };
    }
    private static function lineStyle(array $style): array {
        $result = [];
        if (isset($style['width'])) $result['lineWidth'] = (float) $style['width'];
        if (isset($style['color'])) $result['lineColor'] = self::color($style['color']);
        if (!empty($style['dash'])) $result['dashArray'] = array_map('floatval', explode(',', (string) $style['dash']));
        return $result;
    }
    public function Rect($x, $y, $w, $h, $mode = 'D', $border = [], $fill = []): void {
        if ($mode === '') return;
        $style = self::lineStyle((array) ($border['all'] ?? []));
        if ($fill !== []) $style['fillColor'] = self::color($fill);
        $this->append($this->engine->graph->getRect((float) $x, (float) $y, (float) $w, (float) $h, $mode, ['all' => $style]));
    }
    public function Line($x1, $y1, $x2, $y2, array $style = []): void {
        $this->append($this->engine->graph->getLine((float) $x1, (float) $y1, (float) $x2, (float) $y2, self::lineStyle($style)));
    }
    public function ImageSVG($svg, $x, $y, $w, $h): void {
        if ($this->colorMode === 'cmyk') $svg = $this->cmykSvg($svg);
        $id = $this->engine->addSVG($svg, (float) $x, (float) $y, (float) $w, (float) $h);
        $this->append($this->engine->getSetSVG($id));
    }
    private function cmykSvg(string $svg): string {
        if (str_starts_with($svg, '@')) $data = substr($svg, 1);
        else {
            $file = realpath($svg);
            $allowed = false;
            foreach ($this->resourceRoots as $root) {
                if ($file !== false && str_starts_with($file, rtrim($root, '/\\') . DIRECTORY_SEPARATOR)) $allowed = true;
            }
            if (!$allowed || !is_file($file)) throw new InvalidArgumentException('SVG outside configured PDF resource paths');
            $data = file_get_contents($file);
        }
        $doc = new DOMDocument();
        if (!$doc->loadXML($data, LIBXML_NONET)) throw new InvalidArgumentException('Invalid PDF SVG');
        foreach ($doc->getElementsByTagName('*') as $element) {
            foreach (['fill', 'stroke'] as $property) {
                if (!$element->hasAttribute('data-' . $property)) continue;
                $color = $element->getAttribute('data-' . $property);
                $element->setAttribute($property, $color);
                $element->setAttribute('style', $element->getAttribute('style') . ';' . $property . ':' . $color);
            }
        }
        return '@' . $doc->saveXML();
    }
    public function Image($image, $x, $y, $w, $h): void {
        $id = $this->engine->image->add($image);
        $this->append($this->engine->image->getSetImage($id, (float) $x, (float) $y, (float) $w, (float) $h, $this->engine->page->getPage()['height']));
    }
    public function Cell($width, $height, $text, $border = 0, $ln = 0, $align = 'L', $fill = false, $link = '', $stretch = 0, $ignoreMinHeight = false, $calign = 'T', $valign = 'T'): void {
        $this->append($this->engine->color->getPdfFillColor($this->textColor));
        // Cell is one line in the existing drawing API; wrapping belongs to pdf_text.
        $font = $this->engine->font->getCurrentFont();
        $fontHeight = $this->engine->toUnit($font['height']);
        $offset = match (strtoupper($valign)) { 'B' => $height - $fontHeight, 'M', 'C' => ($height - $fontHeight) / 2, default => 0 };
        $x = $this->x + match (strtoupper($align)) { 'R' => (float) $width, 'C' => (float) $width / 2, default => 0 };
        $anchor = match (strtoupper($align)) { 'R' => 'E', 'C' => 'M', default => 'S' };
        $baseline = $this->y + $offset + $this->engine->toUnit($font['ascent']);
        $this->append($this->engine->getTextLine((string) $text, $x, $baseline, txtanchor: $anchor));
        if ($ln) { $this->y += (float) $height; $this->x = 0; }
        else $this->x += (float) $width;
    }
    private function append(string $content): void { $this->engine->page->addContent($content); }
    public function Output($filename = 'doc.pdf', $destination = 'S'): string {
        $bytes = $this->engine->getOutPDFString();
        if (strtoupper($destination) === 'S') return $bytes;
        if (strtoupper($destination) === 'F') {
            if (file_put_contents($filename, $bytes) === false) throw new RuntimeException('Cannot write PDF');
            return '';
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . (strtoupper($destination) === 'D' ? 'attachment' : 'inline') . '; filename="' . rawurlencode(basename($filename)) . '"');
        echo $bytes;
        return '';
    }
}
