<?php

declare(strict_types=1);

use UAMSWeb\Aether\CampusWayfinding\Anchors\QrCode;

/**
 * The printable QR code image: the code, with the place's name in a band
 * under it, as SVG with a title, or PNG, at a size kept within limits.
 *
 * @command  vendor/bin/pest tests/Unit/Anchors/QrCodeTest.php
 */
it('draws an SVG with a title for assistive technology and the name under the code', function (): void {
    $svg = QrCode::svg('https://example.test/campus/at/k7m2p9qx', 'Clinic & Lab', 600);
    if ($svg === '') {
        throw new LogicException('No SVG was drawn.');
    }
    $document = new DOMDocument;
    $document->loadXML($svg);

    $root = $document->documentElement;

    expect($root?->getAttribute('width'))->toBe('600')
        ->and($root?->getAttribute('height'))->toBe('700')
        ->and($root?->getAttribute('role'))->toBe('img')
        ->and($root?->getAttribute('aria-labelledby'))->toBe('qr-title')
        ->and($document->getElementsByTagName('title')->item(0)?->textContent)->toBe('QR code for Clinic & Lab: https://example.test/campus/at/k7m2p9qx')
        ->and($document->getElementsByTagName('text')->item(0)?->textContent)->toBe('Clinic & Lab')
        ->and((float) $document->getElementsByTagName('text')->item(0)?->getAttribute('y'))->toBeGreaterThan(600.0)
        ->and($document->getElementsByTagName('svg')->length)->toBe(2);
});

it('draws a PNG a band taller than the code, with the name drawn in the band', function (): void {
    $png = QrCode::png('https://example.test/campus/at/k7m2p9qx', 'Clinic', 300);
    $info = getimagesizefromstring($png);
    $image = imagecreatefromstring($png);

    // Count the dark pixels in the band, where only the name is drawn
    $dark = 0;
    if ($image instanceof GdImage) {
        for ($y = 300; $y < 350; $y++) {
            for ($x = 0; $x < 300; $x++) {
                $dark += (imagecolorat($image, $x, $y) & 0xFF) < 128 ? 1 : 0;
            }
        }
    }

    expect($info[0] ?? null)->toBe(300)
        ->and($info[1] ?? null)->toBe(350)
        ->and($info['mime'] ?? null)->toBe('image/png')
        ->and($dark)->toBeGreaterThan(100);
});

it('keeps the size within its limits', function (int $asked, int $drawn): void {
    expect(QrCode::size($asked))->toBe($drawn);
})->with([
    // Literal sizes, not the class's constants: a dataset that names the class cannot load where the class is missing
    'too small' => [10, 128],
    'in range' => [600, 600],
    'too large' => [10_000, 2400],
]);

it('names the limits the sizes are kept within', function (): void {
    expect([QrCode::MIN_SIZE, QrCode::MAX_SIZE, QrCode::DEFAULT_SIZE])->toBe([128, 2400, 600]);
});
