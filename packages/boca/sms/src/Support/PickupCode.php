<?php

namespace Boca\Sms\Support;

use Boca\Sms\Models\Patient;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Pickup codes are made automatically when a text is actually sent:
 * the patient's two initials + the pharmacy's local time (hhmm).
 *
 *   TAVERAS GLENNI (last name Taveras, first name Glenni), sent at 3:30 PM New York time  ->  GT0330
 *
 * Templates use {pickup_code} and it is filled at the moment of sending, so a text that waits
 * for quiet hours to end gets the time it really went out. Staff can still type their own code
 * before sending (see clean()); that code is used as-is and marked as edited.
 */
class PickupCode
{
    public const PLACEHOLDER = '{pickup_code}';

    public static function make(?Patient $patient, ?CarbonInterface $at = null): string
    {
        return self::initials($patient).self::time($at);
    }

    /** Two letters: first-name initial, then last-name initial (Glenni Taveras -> GT), unless Settings says otherwise. */
    public static function initials(?Patient $patient): string
    {
        $first = self::letter($patient?->first_name);
        $last = self::letter($patient?->last_name);

        return self::order() === 'last_first' ? $last.$first : $first.$last;
    }

    /** hhmm in the pharmacy's time zone, always 12-hour: 3:30 PM -> 0330, 11:05 AM -> 1105. */
    public static function time(?CarbonInterface $at = null): string
    {
        return Clock::local($at)->format('hi');
    }

    /** Settings page first, then config/sms.php. */
    public static function order(): string
    {
        $o = self::setting('pickup_code_order') ?: config('sms.pickup_code.order', 'first_last');

        return $o === 'last_first' ? 'last_first' : 'first_last';
    }

    private static function setting(string $key)
    {
        try {
            return \Boca\Sms\Models\Setting::current()->{$key};
        } catch (\Throwable) {
            return null;   // before migrations have run
        }
    }

    /**
     * A code typed by staff: spaces and dashes removed, upper-cased. Null if left empty (= make it automatically).
     * Throws if it isn't 2-12 letters or digits.
     */
    public static function clean(?string $typed): ?string
    {
        $code = strtoupper(preg_replace('/[\s\-]+/', '', (string) $typed));
        if ($code === '') {
            return null;
        }
        if (! preg_match('/^[A-Z0-9]{2,12}$/', $code)) {
            throw new \Boca\Sms\Exceptions\SendBlocked('A pickup code can only use letters and numbers, 2 to 12 characters (for example GT0330).');
        }

        return $code;
    }

    /** First A-Z letter of a name. Accents are dropped (Ángel -> A). X if there is none. */
    private static function letter(?string $name): string
    {
        $ascii = strtoupper(Str::ascii((string) $name));

        return preg_match('/[A-Z]/', $ascii, $m) ? $m[0] : 'X';
    }

    public static function needed(?string $body): bool
    {
        return str_contains((string) $body, self::PLACEHOLDER);
    }

    /** Fill {pickup_code} for this patient at this moment. Returns [text, code]. */
    public static function apply(string $body, ?Patient $patient, ?CarbonInterface $at = null): array
    {
        if (! self::needed($body)) {
            return [$body, null];
        }
        $code = self::make($patient, $at);

        return [str_replace(self::PLACEHOLDER, $code, $body), $code];
    }
}
