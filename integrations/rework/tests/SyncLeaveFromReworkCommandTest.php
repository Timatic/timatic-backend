<?php

use App\Models\Integration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Timatic\Rework\Exceptions\LeaveSyncMisconfiguredException;

uses(RefreshDatabase::class);

it('succeeds without a Rework integration', function () {
    $this->artisan('rework:sync-leave')->assertSuccessful();
});

it('throws when no leave budget exists', function () {
    Integration::create(['name' => 'Rework Test', 'type' => 'rework', 'config' => []]);

    $this->artisan('rework:sync-leave');
})->throws(LeaveSyncMisconfiguredException::class);
