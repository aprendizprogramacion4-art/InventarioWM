<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AdminOtp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generate(): string
    {
        $key = '';
        for ($i = 0; $i < 32; $i++) {
            $key .= self::ALPHABET[random_int(0, 31)];
        }

        return $key;
    }

    public static function enabled(): bool
    {
        return (string) config('inventory.admin_totp') !== '';
    }

    public static function version(): string
    {
        return hash_hmac('sha256', 'admin-session', (string) config('inventory.admin_totp'));
    }

    public static function consume(mixed $input): bool
    {
        $secret = (string) config('inventory.admin_totp');
        if (! is_string($input) || ! preg_match('/^[0-9]{6}$/D', $input) || ! preg_match('/^[A-Z2-7]{32}$/D', $secret)) {
            return false;
        }

        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= sprintf('%05b', strpos(self::ALPHABET, $char));
        }
        $key = implode('', array_map(fn ($byte) => chr(bindec($byte)), str_split($bits, 8)));
        $now = now()->timestamp;
        $counter = intdiv($now, 30);
        foreach ([$counter, $counter - 1, $counter + 1] as $step) {
            $digest = hash_hmac('sha1', pack('J', $step), $key, true);
            $offset = ord($digest[19]) & 15;
            $value = unpack('N', substr($digest, $offset, 4))[1] & 0x7fffffff;
            if (hash_equals(sprintf('%06d', $value % 1000000), $input)) {
                DB::table('otp_uses')->where('expires', '<', $now)->delete();

                return DB::table('otp_uses')->insertOrIgnore([
                    'token' => hash_hmac('sha256', (string) $step, $key),
                    'expires' => ($step + 2) * 30,
                ]) === 1;
            }
        }

        return false;
    }
}
