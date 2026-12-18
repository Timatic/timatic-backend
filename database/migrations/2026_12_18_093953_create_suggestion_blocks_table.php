<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suggestion_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_suggestion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('source_id');
            $table->foreign('source_id')->references('id')->on('sources');
            $table->string('customer_id')->nullable();
            $table->foreignId('budget_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('ticket_id')->nullable();
            $table->string('ticket_number')->nullable();
            $table->string('ticket_type')->nullable();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_internal')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('event_suggestion_block', function (Blueprint $table) {
            $table->foreignId('suggestion_block_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->primary(['suggestion_block_id', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_suggestion_block');
        Schema::dropIfExists('suggestion_blocks');
    }
};
