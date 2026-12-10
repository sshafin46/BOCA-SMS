<?php

namespace Boca\Sms\Models;

use Illuminate\Database\Eloquent\Model;

class Template extends Model
{
    public const GROUPS = ['Pickup', 'Refills', 'eRx', 'Calls', 'Verification', 'Insurance', 'Delivery', 'General', 'Marketing'];
    public const KINDS = ['rx' => 'Prescription and service', 'marketing' => 'Marketing (needs marketing consent)'];
    public const STATUSES = ['active' => 'Active', 'draft' => 'Draft (hidden from staff)', 'archived' => 'Archived'];

    protected $table = 'sms_templates';
    protected $guarded = [];

    /** Spanish if asked for and available, otherwise English. */
    public function body(?string $lang): string
    {
        if ($lang === 'es' && trim((string) $this->body_es) !== '') {
            return $this->body_es;
        }

        return (string) $this->body_en;
    }

    public function getIsMarketingAttribute(): bool
    {
        return $this->kind === 'marketing';
    }

    public function scopeActive($q)
    {
        return $q->where('status', 'active');
    }
}
