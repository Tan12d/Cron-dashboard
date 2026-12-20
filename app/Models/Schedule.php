<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Override;

class Schedule extends Model
{
    /** @use HasFactory<\Database\Factories\ScheduleFactory> */
    use HasFactory;

    protected $fillable = ['script_id', 'cron_expression', 'timezone', 'enabled'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'next_run_at' => 'datetime'
        ];
    }

    public function script() 
    {
        return $this->belongsTo(Script::class);
    }

    public function runs()
    {
        return $this->hasMany(Run::class);
    }
}
