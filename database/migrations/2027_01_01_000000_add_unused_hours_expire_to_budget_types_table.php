<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_types', function (Blueprint $table) {
            $table->boolean('unused_hours_expire')->default(false)->after('ticket_is_required');
        });
    }

    public function down(): void
    {
        Schema::table('budget_types', function (Blueprint $table) {
            $table->dropColumn('unused_hours_expire');
        });
    }
};
