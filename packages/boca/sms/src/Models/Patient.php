<?php

namespace Boca\Sms\Models;

use Boca\Sms\Support\Phone;
use Illuminate\Database\Eloquent\Model;

class Patient extends Model
{
    protected $table = 'sms_patients';
    protected $guarded = [];
    protected $casts = [
        'dob' => 'date',
        'opted_out_at' => 'datetime',
        'sms_consent' => 'boolean',
        'whatsapp_consent' => 'boolean',
        'marketing_consent' => 'boolean',
        'is_landline' => 'boolean',
    ];

    public function prescriptions()
    {
        return $this->hasMany(Prescription::class);
    }

    public function conversations()
    {
        return $this->hasMany(Conversation::class);
    }

    public function getNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function getInitialsAttribute(): string
    {
        return mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr($this->last_name, 0, 1));
    }

    public function getMaskedPhoneAttribute(): string
    {
        return Phone::mask($this->phone);
    }

    public function getPrettyPhoneAttribute(): string
    {
        return Phone::pretty($this->phone);
    }

    public function getOptedOutAttribute(): bool
    {
        return $this->opted_out_at !== null;
    }

    public function getLanguageLabelAttribute(): string
    {
        return $this->language === 'es' ? 'Spanish' : 'English';
    }
}
