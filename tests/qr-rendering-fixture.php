<?php
declare(strict_types=1);
require getenv('FLUXO_VENDOR_AUTOLOAD') ?: throw new RuntimeException('Set FLUXO_VENDOR_AUTOLOAD');
require dirname(__DIR__) . '/lib/class/qr/qr.php';
$cases = [
    'url' => qr::payload('url', ['url' => 'https://example.org/connect?code=fixture-42&next=%2Fadmin%2F']),
    'unicode' => qr::payload('url', ['url' => 'https://example.org/Grüße?name=東京']),
    'phone' => qr::payload('phone', ['phone' => '+49 (30) 123 456']),
    'sms' => qr::payload('sms', ['phone' => '+49 30 123456', 'message' => 'Hallo Grüße']),
    'email' => qr::payload('email', ['email' => 'test@example.org', 'subject' => 'Grüße & Test', 'body' => 'Line 1\nLine 2']),
    'event' => qr::payload('event', ['title' => 'Fluxo test', 'date_from' => '2026-11-24 12:00', 'date_to' => '2026-11-24 13:00', 'location' => 'Berlin']),
    'vcard' => qr::payload('vcard', ['first_name' => 'Jörg', 'last_name' => 'Test', 'email' => 'test@example.org', 'phone' => '+49 30 123456']),
];
$result = [];
foreach ($cases as $name => $payload) foreach (['L','M','Q','H'] as $ecc) {
    if ($payload === '') throw new RuntimeException('Empty payload ' . $name);
    $svg = qr::svgMarkup($payload, 6, $ecc, 'qr-code fixture');
    if ($svg === '' || str_contains($svg, '<?xml') || str_contains($svg, '<!DOCTYPE') || !str_contains($svg, 'currentColor')) throw new RuntimeException('Invalid SVG ' . $name);
    $xml = new DOMDocument();
    if (!$xml->loadXML($svg, LIBXML_NONET)) throw new RuntimeException('Malformed SVG');
    $result[] = compact('name','ecc','payload','svg');
}
if (qr::svg('') !== '' || qr::svgDataUri('') !== '' || qr::svgMarkup('') !== '') throw new RuntimeException('Empty QR helpers');
if (qr::svg('test', 0, 'invalid') !== qr::svg('test', 1, 'M')) throw new RuntimeException('QR input defaults');
$uri = qr::svgDataUri($cases['url']);
if (!str_starts_with($uri, 'data:image/svg+xml;base64,') || !str_contains(base64_decode(substr($uri,26)), '<svg')) throw new RuntimeException('SVG data URI');
echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
