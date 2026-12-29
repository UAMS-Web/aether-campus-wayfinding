<?php

declare(strict_types=1);

// The decoder's namespace, a name that cannot be respelled; cspell:words Zxing
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Statamic\Facades\Entry;
use Statamic\Fields\Fields;
use Statamic\Fields\Validator as FieldsValidator;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use UAMSWeb\Aether\CampusWayfinding\Actions\DownloadAnchorQrCode;
use Zxing\QrReader;

uses(PreventsSavingStacheItemsToDisk::class);

/**
 * The Control Panel action that downloads a QR code start point's image.
 * Seeded by `seedAnchors()` (tests/Support/anchors.php).
 *
 * @command  vendor/bin/pest tests/Integration/DownloadAnchorQrCodeTest.php
 */
it('is offered on one anchor with a code, and nowhere else', function (): void {
    seedAnchors();
    $action = new DownloadAnchorQrCode;
    $codeless = anchorEntry('anchor-clinic');
    $codeless->set('code', null);

    $elsewhere = anchorEntry('poi-clinic');
    $elsewhere->set('code', 'k7m2p9qx');

    expect($action->visibleTo(Entry::find('anchor-building')))->toBeTrue()
        ->and($action->visibleTo($codeless))->toBeFalse()
        ->and($action->visibleTo($elsewhere))->toBeFalse()
        ->and($action->visibleTo('anchor-building'))->toBeFalse()
        ->and($action->visibleToBulk(collect([Entry::find('anchor-building')])))->toBeFalse();
});

it('is not offered when the code pages are turned off', function (): void {
    seedAnchors();
    config()->set('aether-campus-wayfinding.anchors.url', '');

    expect((new DownloadAnchorQrCode)->visibleTo(Entry::find('anchor-building')))->toBeFalse();
});

it('downloads the SVG by default, named by the code, with the place under it', function (): void {
    seedAnchors();

    $response = (new DownloadAnchorQrCode)->download(collect([Entry::find('anchor-clinic')]), []);

    expect($response)->toBeInstanceOf(Response::class);
    $body = $response instanceof Response ? (string) $response->getContent() : '';
    expect($response instanceof Response ? $response->headers->get('Content-Type') : null)->toBe('image/svg+xml')
        ->and($response instanceof Response ? $response->headers->get('Content-Disposition') : null)->toBe('attachment; filename="qr-k7m2p9qx.svg"')
        ->and($body)->toContain('<title id="qr-title">QR code for Clinic: '.url('/campus/at/k7m2p9qx').'</title>')
        ->toContain('>Clinic</text>')
        ->toContain('width="600" height="700"');
});

it('downloads a PNG at the size chosen', function (): void {
    seedAnchors();

    $response = (new DownloadAnchorQrCode)->download(collect([Entry::find('anchor-building')]), ['format' => 'png', 'size' => '240']);
    $info = $response instanceof Response ? getimagesizefromstring((string) $response->getContent()) : false;

    expect($response instanceof Response ? $response->headers->get('Content-Disposition') : null)->toBe('attachment; filename="qr-h4t8w3za.png"')
        ->and($info === false ? null : [$info[0], $info[1], $info['mime']])->toBe([240, 280, 'image/png']);
});

it('downloads nothing for an anchor without a code', function (): void {
    seedAnchors();
    $entry = anchorEntry('anchor-clinic');
    $entry->set('code', '');

    expect((new DownloadAnchorQrCode)->download(collect([$entry]), []))->toBeFalse();
});

it('downloads a PNG that decodes back to the exact page address', function (string $anchor, string $code, int $size): void {
    seedAnchors();

    $response = (new DownloadAnchorQrCode)->download(collect([anchorEntry($anchor)]), ['format' => 'png', 'size' => $size]);
    $png = $response instanceof Response ? (string) $response->getContent() : '';
    $text = new QrReader($png, QrReader::SOURCE_TYPE_BLOB, false)->text();

    expect($text)->toBe(url('/campus/at/'.$code));
})->with([
    'a point of interest, at the default size' => ['anchor-clinic', 'k7m2p9qx', 600],
    'a building, at the smallest size' => ['anchor-building', 'h4t8w3za', 128],
]);

it('draws the SVG from the same code matrix as the decoded PNG', function (): void {
    seedAnchors();

    $response = (new DownloadAnchorQrCode)->download(collect([anchorEntry('anchor-clinic')]), ['format' => 'svg']);
    $svg = $response instanceof Response ? (string) $response->getContent() : '';
    $expected = new Writer(new ImageRenderer(new RendererStyle(600, 4), new SvgImageBackEnd))->writeString(url('/campus/at/k7m2p9qx'));

    expect($svg)->toContain((string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $expected));
});

it('refuses a width outside the limits, as the Control Panel checks it', function (?int $size, bool $accepted): void {
    // The rules Statamic's action controller applies to the values sent
    $fields = (new DownloadAnchorQrCode)->fields();
    $validator = $fields instanceof Fields ? $fields->validator() : null;
    $rules = $validator instanceof FieldsValidator ? $validator->rules() : null;
    if (! is_array($rules)) {
        throw new LogicException('The action gave no rules for its fields.');
    }

    expect(Validator::make(['format' => 'svg', 'size' => $size], $rules)->passes())->toBe($accepted);
})->with([
    'under the smallest' => [127, false],
    'the smallest' => [128, true],
    'the largest' => [2400, true],
    'over the largest' => [2401, false],
    'none, which takes the default' => [null, true],
]);
