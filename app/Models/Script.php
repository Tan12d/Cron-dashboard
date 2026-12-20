<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Script extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'agent_id', 'script_key', 'timeout'];

    public function agent()
    { 
        return $this->belongsTo(Agent::class); 
    }

    public function schedules() 
    { 
        return $this->hasMany(Schedule::class); 
    }
    
    public function runs()
    { 
        return $this->hasMany(Run::class);
    }
}
