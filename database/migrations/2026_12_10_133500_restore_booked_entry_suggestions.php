<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Booking used to soft-delete the suggestion; deleted now only means dismissed
    public function up(): void
    {
        DB::table('entry_suggestions')
            ->whereNotNull('deleted_at')
            ->whereExists(fn (Builder $entries) => $entries->from('entries')
                ->whereColumn('entries.entry_suggestion_id', 'entry_suggestions.id')
                ->whereNull('entries.deleted_at'))
            ->update(['deleted_at' => null]);
    }
};
