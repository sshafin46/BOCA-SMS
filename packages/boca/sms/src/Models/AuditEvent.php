<?php

namespace Boca\Sms\Models;

use Illuminate\Database\Eloquent\Model;

class AuditEvent extends Model
{
    protected $table = 'sms_audit_events';
    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'user_id');
    }

    public static function record(string $action, ?string $detail = null): void
    {
        static::create(['user_id' => auth()->id(), 'action' => $action, 'detail' => $detail]);
    }
}
