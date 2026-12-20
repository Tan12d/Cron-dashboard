<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Agent extends Model
{
    /** @use HasFactory<\Database\Factories\AgentFactory> */
    use HasFactory;

    protected $fillable = ['name'];

    protected function casts(): array 
    {
        return ['last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function user() 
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
