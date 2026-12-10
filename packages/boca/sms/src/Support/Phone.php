<?php

namespace Boca\Sms\Support;

class Phone
{
    /** '(347) 555-0142', '3475550142' or 'whatsapp:+13475550142' -> '+13475550142' */
    public static function normalize(?string $raw): string
    {
        $digits = preg_replace('/\D/', '', str_replace('whatsapp:', '', (string) $raw));
        if (strlen($digits) === 10) {
            return '+1'.$digits;
        }
        if (strlen($digits) === 11 && $digits[0] === '1') {
            return '+'.$digits;
        }

        return $digits !== '' ? '+'.$digits : '';
    }

    /** +13475550142 -> (347) 555-0142 */
    public static function pretty(?string $e164): string
    {
        $d = preg_replace('/\D/', '', (string) $e164);
        if (strlen($d) === 11 && $d[0] === '1') {
            $d = substr($d, 1);
        }

        return strlen($d) === 10 ? sprintf('(%s) %s-%s', substr($d, 0, 3), substr($d, 3, 3), substr($d, 6)) : (string) $e164;
    }

    public static function mask(?string $e164): string
    {
        $d = preg_replace('/\D/', '', (string) $e164);

        return $d === '' ? '' : '•••-•••-'.substr($d, -4);
    }
}
