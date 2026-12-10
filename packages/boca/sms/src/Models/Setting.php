<?php

namespace Boca\Sms\Models;

use Illuminate\Database\Eloquent\Model;

/** One row only. Use Setting::current(). */
class Setting extends Model
{
    protected $table = 'sms_settings';
    protected $guarded = [];
    protected $casts = [
        'merge_window_minutes' => 'integer',
        'confirm_bulk_over' => 'integer',
        'mask_phone_numbers' => 'boolean',
        'warn_on_drug_names' => 'boolean',
    ];

    protected static ?Setting $cached = null;

    public static function current(): Setting
    {
        if (static::$cached === null || ! static::$cached->exists) {
            static::$cached = static::query()->first() ?? static::query()->create([]);
            static::$cached->refresh();
        }

        return static::$cached;
    }

    public static function forget(): void
    {
        static::$cached = null;
    }
}
