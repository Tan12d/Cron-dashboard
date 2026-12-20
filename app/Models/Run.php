<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Run extends Model
{
    /** @use HasFactory<\Database\Factories\RunFactory> */
    use HasFactory;

    protected function casts(): array 
    {
        return [
            'scheduled_for' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime'
        ];
    }

    public function script() 
    {
        return $this->belongsTo(Script::class);
    }

    public function schedule() 
    {
        return $this->belongsTo(Schedule::class);
    }
}
