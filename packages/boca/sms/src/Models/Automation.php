<?php

namespace Boca\Sms\Models;

use Illuminate\Database\Eloquent\Model;

class Automation extends Model
{
    protected $table = 'sms_automations';
    protected $guarded = [];
    protected $casts = ['enabled' => 'boolean', 'locked' => 'boolean'];

    public function template()
    {
        return $this->belongsTo(Template::class);
    }
}
