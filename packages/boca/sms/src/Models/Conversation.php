<?php

namespace Boca\Sms\Models;

use Boca\Sms\Support\Phone;
use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    protected $table = 'sms_conversations';
    protected $guarded = [];
    protected $casts = [
        'is_open' => 'boolean',
        'awaiting_reply' => 'boolean',
        'unread' => 'integer',
        'last_inbound_at' => 'datetime',
        'activity_at' => 'datetime',
    ];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function messages()
    {
        return $this->hasMany(Message::class)->orderBy('created_at')->orderBy('id');
    }

    public function assignee()
    {
        return $this->belongsTo(config('auth.providers.users.model'), 'assigned_to');
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->patient ? $this->patient->name : Phone::pretty($this->phone);
    }

    /** Last message that isn't a system line, for the inbox preview. */
    public function lastMessage(): ?Message
    {
        return Message::where('conversation_id', $this->id)->where('direction', '!=', 'system')
            ->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    public function hoursSinceInbound(): ?float
    {
        return $this->last_inbound_at ? $this->last_inbound_at->diffInSeconds(now(), true) / 3600 : null;
    }

    /** WhatsApp only allows free text within 24 hours of the patient's last message. */
    public function whatsappWindowOpen(): bool
    {
        $h = $this->hoursSinceInbound();

        return $h !== null && $h < 24;
    }
}
