<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropForeign(['entry_suggestion_id']);
            $table->dropColumn('entry_suggestion_id');
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->foreignId('entry_suggestion_id')->nullable()->constrained()->cascadeOnDelete()->cascadeOnUpdate();
        });
    }
};
