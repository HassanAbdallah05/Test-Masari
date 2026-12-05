<?php

namespace App\Services;

/**
 * Time-based one-time passwords (RFC 6238) as authenticator apps produce them: six digits from a
 * shared secret, a new one every 30 seconds.
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD = 30;

    /** A new random secret, in the base32 form authenticator apps accept. */
    public static function secret(): string
    {
        $bits = '';
        foreach (str_split(random_bytes(20)) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn (string $five) => self::ALPHABET[bindec($five)], str_split($bits, 5)));
    }

    /** The six-digit code for a secret at a moment in time (now, when none is given). */
    public static function code(string $secret, ?int $timestamp = null): string
    {
        $counter = pack('N*', 0, intdiv($timestamp ?? time(), self::PERIOD));
        $hash = hash_hmac('sha1', $counter, self::decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** Whether a typed code is right, allowing one period either side for clocks that are slightly off. */
    public static function verify(string $secret, string $code, ?int $timestamp = null): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        $timestamp ??= time();
        foreach ([-1, 0, 1] as $step) {
            if (hash_equals(self::code($secret, $timestamp + $step * self::PERIOD), $code)) {
                return true;
            }
        }

        return false;
    }

    /** The address an authenticator app opens to add the account. */
    public static function uri(string $secret, string $account, string $issuer = 'Masari'): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?'.http_build_query(['secret' => $secret, 'issuer' => $issuer]);
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split(strtoupper($secret)) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn (string $eight) => chr(bindec($eight)), array_filter(str_split($bits, 8), fn (string $eight) => strlen($eight) === 8)));
    }
}
