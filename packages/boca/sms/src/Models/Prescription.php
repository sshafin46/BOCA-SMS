<?php

namespace Boca\Sms\Models;

use Illuminate\Database\Eloquent\Model;

class Prescription extends Model
{
    public const IN_PROCESS = 'in_process';
    public const READY = 'ready';
    public const PICKED_UP = 'picked_up';
    public const OUT_FOR_DELIVERY = 'out_for_delivery';
    public const INSURANCE_HOLD = 'insurance_hold';
    public const REFILL_DUE = 'refill_due';

    public const STATUSES = [
        self::IN_PROCESS => 'In process',
        self::READY => 'Ready',
        self::PICKED_UP => 'Picked up',
        self::OUT_FOR_DELIVERY => 'Out for delivery',
        self::INSURANCE_HOLD => 'Insurance hold',
        self::REFILL_DUE => 'Refill due',
    ];

    protected $table = 'sms_prescriptions';
    protected $guarded = [];
    protected $casts = [
        'status_changed_at' => 'datetime',
        'notified_ready_at' => 'datetime',
        'reminder_count' => 'integer',
    ];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
