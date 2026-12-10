<?php

namespace Boca\Sms\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    public const IN = 'in';
    public const OUT = 'out';
    public const NOTE = 'note';
    public const SYSTEM = 'system';

    public const STATUS_LABELS = [
        'received' => 'Received', 'queued' => 'Queued', 'scheduled' => 'Scheduled', 'sent' => 'Sent',
        'delivered' => 'Delivered', 'read' => 'Read', 'failed' => 'Failed', 'blocked' => 'Blocked',
    ];

    protected $table = 'sms_messages';
    protected $guarded = [];
    protected $casts = [
        'scheduled_for' => 'datetime',
        'rx_count' => 'integer',
        'segments' => 'integer',
        'pickup_code_manual' => 'boolean',
    ];

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'sent_by');
    }

    public function template()
    {
        return $this->belongsTo(Template::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ($this->status ?: '—');
    }

    public function getSenderLabelAttribute(): string
    {
        if (in_array($this->source, ['automation', 'keyword'], true)) {
            $label = $this->source === 'automation' ? 'Automation' : 'Keyword reply';

            return $this->kind ? "$label · {$this->kind}" : $label;
        }
        if ($this->sender) {
            $name = \Boca\Sms\Support\Roles::displayName($this->sender);

            return $this->source === 'bulk' ? "Bulk · $name" : $name;
        }

        return $this->source === 'bulk' ? 'Bulk send' : 'Staff';
    }
}
