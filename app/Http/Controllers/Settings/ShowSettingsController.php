<?php

namespace App\Http\Controllers\Settings;

use App\DataTransferObjects\Settings;
use App\Http\Controllers\Controller;
use App\Http\Resources\Settings as SettingsResource;
use App\Integrations\Settings\SettingsRegistry;

class ShowSettingsController extends Controller
{
    public function __invoke(SettingsRegistry $registry): SettingsResource
    {
        $defaultHourlyRate = config('timatic.default_hourly_rate');

        return new SettingsResource(new Settings(
            defaultHourlyRate: is_numeric($defaultHourlyRate) ? (float) $defaultHourlyRate : null,
            descriptionIsOptionalWithTicket: config()->boolean('timatic.description_is_optional_with_ticket'),
            entriesLockedAfterDays: config()->integer('timatic.entries_locked_after_days'),
            hasCapacityPlanning: config()->boolean('timatic.feature.capacity_planning'),
            registered: $registry->resolve(),
        ));
    }
}
