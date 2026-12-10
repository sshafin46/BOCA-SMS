<?php

namespace Boca\Sms\Support;

use Boca\Sms\Models\Patient;
use Boca\Sms\Models\Prescription;
use Boca\Sms\Models\Template;

class Text
{
    public const VARIABLES = ['first_name', 'rx_count', 'pickup_code', 'store_phone', 'store_address', 'staff_name'];

    // Old placeholder styles found in the current PMP, plus our own unfilled {variables}.
    private const PLACEHOLDER = "/\{\w+\}|<[A-Z_']{3,}>|PATIENT'?S?_NAME|\[\s*\]/";

    public const DRUG_WORDS = ['metformin', 'lisinopril', 'atorvastatin', 'amlodipine', 'amoxicillin', 'insulin',
        'oxycodone', 'sertraline', 'levothyroxine', 'gabapentin', 'hydrocodone', 'losartan'];

    private const FRIENDLY = ['á' => 'a', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'A', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U',
        '–' => '-', '—' => '-', '“' => '"', '”' => '"', '‘' => "'", '’' => "'", '…' => '...'];

    /** Fill {variables}. Anything we can't fill stays as {name} so sending is blocked. */
    public static function fill(string $body, ?Patient $patient = null, $user = null, array $extra = []): string
    {
        $values = [
            'store_phone' => config('sms.store.phone'),
            'store_address' => config('sms.store.address'),
            'staff_name' => $user ? Roles::firstName($user) : null,
        ];
        if ($patient) {
            $ready = $patient->exists ? $patient->prescriptions()->where('status', Prescription::READY)->count() : 0;
            $values['first_name'] = $patient->first_name;
            $values['rx_count'] = (string) max($ready, 1);
        }
        $values = array_merge($values, $extra);

        return preg_replace_callback('/\{(\w+)\}/', function ($m) use ($values) {
            $v = $values[$m[1]] ?? null;

            return ($v === null || $v === '') ? $m[0] : (string) $v;
        }, $body);
    }

    public static function unfilledPlaceholder(?string $text): ?string
    {
        return preg_match(self::PLACEHOLDER, (string) $text, $m) ? $m[0] : null;
    }

    public static function mentionedDrug(?string $text): ?string
    {
        $low = mb_strtolower((string) $text);
        foreach (self::DRUG_WORDS as $d) {
            if (preg_match('/\b'.$d.'\b/u', $low)) {
                return $d;
            }
        }

        return null;
    }

    /** Swap the characters that force Unicode. é, ñ, ü, ¿ and ¡ stay. */
    public static function smsFriendly(string $text): string
    {
        $text = strtr($text, self::FRIENDLY);
        $text = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', $text);

        return trim(preg_replace('/ {2,}/', ' ', $text));
    }

    /** Problems for the template editor. ['error', msg] blocks making a template active. */
    public static function templateIssues(Template $t): array
    {
        $issues = [];
        foreach (['English' => $t->body_en, 'Spanish' => $t->body_es] as $label => $body) {
            $body = (string) $body;
            if (trim($body) === '') {
                continue;
            }
            if (mb_strtolower(trim($body)) === 'delete') {
                $issues[] = ['error', "$label text is just \"".trim($body).'".', null];
            }
            if (preg_match("/<[A-Z_']{3,}>|PATIENT'?S?_NAME|\bNAME\b|\[\s*\]/", $body, $m)) {
                $issues[] = ['error', "$label uses an old placeholder \"{$m[0]}\". Use {first_name}, {staff_name} or {pickup_code}.", null];
            }
            preg_match_all('/\{(\w+)\}/', $body, $vars);
            foreach (array_unique($vars[1]) as $v) {
                if (! in_array($v, self::VARIABLES, true)) {
                    $issues[] = ['error', "$label has an unknown variable {".$v.'}.', null];
                }
            }
            $sample = self::fill($body, null, null, ['first_name' => 'Maria', 'rx_count' => '2', 'pickup_code' => 'GT0330', 'staff_name' => 'Abdul']);
            $info = Segments::count($sample);
            if ($info['culprit'] !== '') {
                $issues[] = ['warn', "$label uses \"{$info['culprit']}\", so each text holds 70 characters instead of 160 ({$info['segments']} texts now).",
                    $label === 'English' ? 'body_en' : 'body_es'];
            } elseif ($info['segments'] > 2) {
                $issues[] = ['warn', "$label is long: {$info['segments']} texts per patient.", null];
            }
        }
        if (trim((string) $t->body_es) === '' && $t->status !== 'archived') {
            $issues[] = ['warn', 'No Spanish version. Spanish-speaking patients will get English.', null];
        }
        if ($t->kind === 'marketing' && ! str_contains((string) $t->body_en, 'STOP')) {
            $issues[] = ['error', 'Marketing texts must say how to opt out, for example "Reply STOP to opt out".', null];
        }

        return $issues;
    }
}
