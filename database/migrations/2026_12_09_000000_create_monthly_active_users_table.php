<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_active_users', function (Blueprint $table) {
            $table->id();
            $table->char('period', 7);
            $table->foreignId('user_id')->constrained();
            $table->dateTime('first_activity_at');
            $table->timestamps();

            $table->unique(['period', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_active_users');
    }
};
