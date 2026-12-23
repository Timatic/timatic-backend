<?php

use App\Models\Integration;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Timatic\GoogleCalendar\Filament\Pages\MeetSettingsPage;
use Timatic\GoogleCalendar\Models\GoogleCalendarConnection;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;

uses(RefreshDatabase::class);

it('lists the users who connected google meet, not those of the calendar', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin'));
    $this->actingAs($admin);
    Filament::setCurrentPanel('admin');
    $integration = Integration::factory()->create(['type' => 'google_meet', 'config' => []]);
    $meetConnection = GoogleMeetConnection::factory()->create();
    $calendarConnection = GoogleCalendarConnection::factory()->create();

    Livewire::test(MeetSettingsPage::class, ['record' => $integration->id])
        ->assertSee('Users connect Google Meet themselves.')
        ->assertSee($meetConnection->user->email)
        ->assertDontSee($calendarConnection->user->email);
});
