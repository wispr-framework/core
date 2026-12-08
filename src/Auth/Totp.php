<?php

declare(strict_types=1);

namespace Wispr\Auth;

/**
 * TOTP, RFC 6238, SHA-1, six digits, thirty seconds.
 *
 * A one-step window on each side absorbs clock drift and the second it takes to
 * type a code; a wider window would only make a stolen code last longer.
 */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function __construct(
        private readonly int $digits = 6,
        private readonly int $period = 30,
        private readonly int $window = 1,
    ) {
    }

    public function verify(string $secret, string $code, ?int $now = null): bool
    {
        $code = (string) preg_replace('/\s+/', '', $code);

        if (preg_match('/^\d{' . $this->digits . '}$/', $code) !== 1) {
            return false;
        }

        $counter = intdiv($now ?? time(), $this->period);

        for ($offset = -$this->window; $offset <= $this->window; $offset++) {
            if (hash_equals($this->at($secret, $counter + $offset), $code)) {
                return true;
            }
        }

        return false;
    }

    /** The code for one exact counter: the unit the RFC defines, and what tests pin. */
    public function at(string $secret, int $counter): string
    {
        $hash = hash_hmac('sha1', pack('J', $counter), self::decode($secret), true);
        $offset = ord($hash[19]) & 0x0f;
        $value = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);

        return str_pad((string) ($value % (10 ** $this->digits)), $this->digits, '0', STR_PAD_LEFT);
    }

    /** A fresh 160-bit secret, base32, ready for an authenticator app. */
    public function generateSecret(int $bytes = 20): string
    {
        if ($bytes < 1) {
            throw new \InvalidArgumentException('A TOTP secret needs at least one byte.');
        }

        return self::encode(random_bytes($bytes));
    }

    public static function encode(string $binary): string
    {
        $bits = '';

        foreach (str_split($binary) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        $secret = '';

        foreach (str_split($bits, 5) as $chunk) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $secret .= self::ALPHABET[(int) bindec($chunk)];
        }

        return $secret;
    }

    public static function decode(string $secret): string
    {
        $secret = strtoupper((string) preg_replace('/[^A-Z2-7]/i', '', $secret));

        if ($secret === '') {
            throw new \InvalidArgumentException('Empty TOTP secret.');
        }

        $bits = '';

        foreach (str_split($secret) as $char) {
            $position = strpos(self::ALPHABET, $char);

            if ($position === false) {
                throw new \InvalidArgumentException('Invalid base32 character in the TOTP secret.');
            }

            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $binary = '';

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) < 8) {
                break;
            }

            $value = (int) bindec($byte);

            if ($value < 0 || $value > 255) {
                throw new \RuntimeException('Base32 decoded to a value outside a byte.');
            }

            $binary .= chr($value);
        }

        return $binary;
    }
}
