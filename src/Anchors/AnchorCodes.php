<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\CampusWayfinding\Anchors;

use Closure;

/**
 * The short codes in QR code start point addresses.
 *
 * A code is eight characters drawn at random from an alphabet without the
 * letters and digits people confuse (`0`, `1`, `i`, `l`, `o`), so one code
 * tells nothing about another: with 31 characters there are about 8.5 * 10^11
 * codes, and a campus uses a few hundred.
 */
final class AnchorCodes
{
    /**
     * The characters a code is drawn from.
     */
    // The digits and lower-case letters, less 0, 1, i, l and o; cspell:disable-next-line
    public const string ALPHABET = '23456789abcdefghjkmnpqrstuvwxyz';

    /**
     * How many characters a code has.
     */
    public const int LENGTH = 8;

    /**
     * How many draws to try before giving up on a code nobody uses.
     */
    private const int ATTEMPTS = 20;

    /**
     * Draw a code that is not in use.
     *
     * @param  Closure(string): bool  $taken  Whether a code is already in use.
     * @param  ?Closure(): string  $draw  The draw, replaced in tests; a random code by default.
     *
     * @throws \RuntimeException When every draw is taken, which only a broken draw makes happen.
     */
    public static function unused(Closure $taken, ?Closure $draw = null): string
    {
        // Draw until a code is free; a collision is about one in a billion per draw
        $draw ??= self::random(...);
        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $code = $draw();
            if (! $taken($code)) {
                return $code;
            }
        }

        throw new \RuntimeException('No unused QR code start point code was found in '.self::ATTEMPTS.' draws.');
    }

    /**
     * A random code.
     */
    public static function random(): string
    {
        $code = '';
        for ($index = 0; $index < self::LENGTH; $index++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    /**
     * A code as it is stored, from an address: lowercased and trimmed, or null
     * when it cannot be a code at all.
     *
     * @param  string  $value  The code from the address.
     */
    public static function normalize(string $value): ?string
    {
        $code = strtolower(trim($value));

        return preg_match('/^['.self::ALPHABET.']{'.self::LENGTH.'}$/', $code) === 1 ? $code : null;
    }
}
