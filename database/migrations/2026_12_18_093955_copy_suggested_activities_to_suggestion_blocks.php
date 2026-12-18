<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const array COLUMNS = [
        'id', 'entry_suggestion_id', 'user_id', 'source_id', 'customer_id', 'budget_id', 'ticket_id', 'ticket_number',
        'ticket_type', 'title', 'description', 'is_internal', 'started_at', 'ended_at', 'created_at', 'updated_at',
    ];

    public function up(): void
    {
        DB::table('suggestion_blocks')->insertUsing(
            self::COLUMNS,
            DB::table('activities')->select(self::COLUMNS)->whereNotNull('entry_suggestion_id'),
        );

        DB::table('event_suggestion_block')->insertUsing(
            ['suggestion_block_id', 'event_id'],
            DB::table('activity_event')
                ->select(['activity_event.activity_id', 'activity_event.event_id'])
                ->join('activities', 'activities.id', '=', 'activity_event.activity_id')
                ->whereNotNull('activities.entry_suggestion_id'),
        );
    }
};
