<?php

use App\Models\Source;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Source::firstOrCreate(['id' => 'azure-devops'], ['title' => 'Azure DevOps']);
    }

    public function down(): void
    {
        Source::where('id', 'azure-devops')->delete();
    }
};
