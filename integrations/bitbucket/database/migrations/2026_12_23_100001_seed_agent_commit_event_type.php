<?php

use App\Enums\CommitEventType;
use App\Models\EventType;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        EventType::query()->updateOrCreate(
            ['id' => CommitEventType::CreatedByAgent->value],
            ['name' => 'Commit created by an agent', 'weight' => 70, 'is_agent_work' => true],
        );
    }

    public function down(): void
    {
        EventType::query()->whereKey(CommitEventType::CreatedByAgent->value)->delete();
    }
};
