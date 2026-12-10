<?php

namespace Boca\Sms\Support;

/**
 * Carriers bill per "segment". Plain text (GSM-7) fits 160 characters in one segment.
 * One character outside that alphabet (á, í, ó, ú, emoji, curly quotes) switches the
 * whole text to Unicode, which fits only 70. é, ñ, ü, ¿ and ¡ are plain GSM and fine.
 */
class Segments
{
    private const BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?"
        ."¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
    private const EXTENDED = "^{}\\[~]|€\f"; // count as 2

    /** @return array{encoding:string,length:int,segments:int,per_segment:int,culprit:string} */
    public static function count(string $text): array
    {
        static $basic = null, $ext = null;
        $basic ??= array_flip(mb_str_split(self::BASIC));
        $ext ??= array_flip(mb_str_split(self::EXTENDED));

        $length = 0;
        foreach (mb_str_split($text) as $ch) {
            if (isset($basic[$ch])) {
                $length++;
            } elseif (isset($ext[$ch])) {
                $length += 2;
            } else {
                $units = intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
                $n = $units === 0 ? 0 : ($units <= 70 ? 1 : (int) ceil($units / 67));

                return ['encoding' => 'Unicode', 'length' => $units, 'segments' => $n,
                        'per_segment' => $units <= 70 ? 70 : 67, 'culprit' => $ch];
            }
        }
        $n = $length === 0 ? 0 : ($length <= 160 ? 1 : (int) ceil($length / 153));

        return ['encoding' => 'GSM-7', 'length' => $length, 'segments' => $n,
                'per_segment' => $length <= 160 ? 160 : 153, 'culprit' => ''];
    }

    public static function label(string $text): string
    {
        $n = self::count($text)['segments'];

        return $n.' text'.($n === 1 ? '' : 's');
    }
}
