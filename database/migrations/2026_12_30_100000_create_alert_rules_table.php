<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('script_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 16); // mail | slack
            $table->boolean('on_fail')->default(true);
            $table->boolean('on_missed')->default(true);
            $table->timestamps();
            $table->unique(['script_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_rules');
    }
};
