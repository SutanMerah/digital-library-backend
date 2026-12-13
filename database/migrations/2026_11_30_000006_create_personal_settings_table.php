<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('theme_mode', 32)->default('system');
            $table->string('preferred_reader_mode', 32)->default('vertical');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_settings');
    }
};
