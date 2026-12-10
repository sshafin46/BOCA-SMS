<?php

namespace Boca\Sms\Support;

use Boca\Sms\Models\Setting;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Times in the pharmacy's time zone (config sms.timezone). */
class Clock
{
    public static function tz(): string
    {
        return config('sms.timezone', 'America/New_York');
    }

    public static function local(?CarbonInterface $when = null): Carbon
    {
        return Carbon::instance($when ?? now())->copy()->setTimezone(self::tz());
    }

    private static function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [0, 0]);

        return $h * 60 + $m;
    }

    public static function inQuietHours(?CarbonInterface $when = null): bool
    {
        $s = Setting::current();
        $t = self::local($when);
        $now = $t->hour * 60 + $t->minute;
        $start = self::minutes($s->quiet_start);
        $end = self::minutes($s->quiet_end);

        return $start > $end ? ($now >= $start || $now < $end) : ($now >= $start && $now < $end);
    }

    public static function quietHoursEnd(?CarbonInterface $when = null): Carbon
    {
        $now = self::local($when);
        [$h, $m] = array_map('intval', explode(':', Setting::current()->quiet_end));
        $end = $now->copy()->setTime($h, $m);
        if ($end->lessThanOrEqualTo($now)) {
            $end->addDay();
        }

        return $end->setTimezone(config('app.timezone', 'UTC'));
    }

    public static function storeIsOpen(?CarbonInterface $when = null): bool
    {
        $s = Setting::current();
        $t = self::local($when);
        if ($t->dayOfWeek === 0) { // Sunday
            return false;
        }
        $now = $t->hour * 60 + $t->minute;

        return $now >= self::minutes($s->open_time) && $now < self::minutes($s->close_time);
    }

    public static function quietLabel(): string
    {
        $s = Setting::current();

        return 'Quiet hours '.self::pretty($s->quiet_start).' to '.self::pretty($s->quiet_end).' ET';
    }

    public static function pretty(string $hhmm): string
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [0, 0]);

        return ($h % 12 ?: 12).($m ? sprintf(':%02d', $m) : '').($h < 12 ? ' AM' : ' PM');
    }

    /** Format a stored time for display, e.g. "Nov 27, 3:44 PM". */
    public static function show(?CarbonInterface $dt, string $format = 'M j, g:i A'): string
    {
        return $dt ? self::local($dt)->format($format) : '';
    }
}
