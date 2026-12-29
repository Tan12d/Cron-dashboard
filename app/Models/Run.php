<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Run extends Model
{
    /** @use HasFactory<\Database\Factories\RunFactory> */
    use HasFactory;

    public const STATUS_COLOURS = [
        'pending' => 'bg-gray-100 text-gray-700',
        'running' => 'bg-blue-100 text-blue-700',
        'success' => 'bg-green-100 text-green-700',
        'failed'  => 'bg-red-100 text-red-700',
        'timeout' => 'bg-orange-100 text-orange-700',
        'missed'  => 'bg-yellow-100 text-yellow-700',
    ];

    protected function casts(): array 
    {
        return [
            'scheduled_for' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime'
        ];
    }

    public function isFinished(): bool
    {
        return ! in_array($this->status, ['pending', 'running'], true);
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