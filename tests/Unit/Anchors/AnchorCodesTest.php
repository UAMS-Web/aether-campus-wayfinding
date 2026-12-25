<?php

declare(strict_types=1);

use UAMSWeb\Aether\CampusWayfinding\Anchors\AnchorCodes;

/**
 * The codes in QR code start point addresses: random, from an alphabet
 * without confusable characters, read back in any case.
 *
 * @command  vendor/bin/pest tests/Unit/Anchors/AnchorCodesTest.php
 */
it('draws eight characters from the alphabet, at random', function (): void {
    $codes = array_map(AnchorCodes::random(...), range(1, 200));

    foreach ($codes as $code) {
        expect($code)->toMatch('/^['.AnchorCodes::ALPHABET.']{8}$/');
    }
    expect(count(array_unique($codes)))->toBe(200)
        ->and(implode('', $codes))->not->toMatch('/[01ilo]/');
});

it('draws again while a code is taken, and gives up after twenty draws', function (): void {
    $draws = ['aaaaaaaa', 'bbbbbbbb', 'cccccccc'];
    $next = static function () use (&$draws): string {
        return array_shift($draws) ?? 'zzzzzzzz';
    };

    expect(AnchorCodes::unused(static fn (string $code): bool => $code !== 'cccccccc', $next))->toBe('cccccccc')
        ->and(static fn (): string => AnchorCodes::unused(static fn (string $code): bool => true, static fn (): string => 'aaaaaaaa'))
        ->toThrow(RuntimeException::class, 'No unused QR code start point code was found in 20 draws.');

    $count = 0;
    try {
        AnchorCodes::unused(static fn (string $code): bool => true, static function () use (&$count): string {
            $count++;

            return 'aaaaaaaa';
        });
    } catch (RuntimeException) {
    }
    expect($count)->toBe(20);
});

it('reads a code in any case, and refuses what cannot be one', function (string $value, ?string $code): void {
    expect(AnchorCodes::normalize($value))->toBe($code);
})->with([
    'lower case' => ['k7m2p9qx', 'k7m2p9qx'],
    'upper case, spaced' => [' K7M2P9QX ', 'k7m2p9qx'],
    'too short' => ['k7m2p9q', null],
    'too long' => ['k7m2p9qxa', null],
    'a zero' => ['k7m2p9q0', null],
    'a letter l' => ['k7m2p9ql', null],
    'punctuation' => ['k7m2-9qx', null],
    'empty' => ['', null],
]);
