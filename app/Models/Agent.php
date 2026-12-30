<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Agent extends Model
{
    /** @use HasFactory<\Database\Factories\AgentFactory> */
    use HasFactory;

    protected $fillable = ['name'];

    protected function casts(): array 
    {
        return ['last_seen_at' => 'datetime', 'revoked_at' => 'datetime', 'dead_alerted_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scripts() 
    {
        return $this->hasMany(Script::class);
    }

    public function isOnline(): bool 
    {
        return $this->last_seen_at?->gt(now()->subSeconds(90)) ?? false;
    }
}
