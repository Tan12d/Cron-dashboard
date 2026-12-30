<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertRule extends Model
{
    public const CHANNELS = ['mail' => 'Email', 'slack' => 'Slack'];

    protected $fillable = ['script_id', 'channel', 'on_fail', 'on_missed'];

    protected function casts(): array
    {
        return ['on_fail' => 'boolean', 'on_missed' => 'boolean'];
    }

    public function script()
    {
        return $this->belongsTo(Script::class);
    }
}
