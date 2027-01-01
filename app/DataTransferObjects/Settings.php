<?php

namespace App\DataTransferObjects;

readonly class Settings
{
    /**
     * @param  array<string, mixed>  $registered  Attributes that packages added through the SettingsRegistry
     */
    public function __construct(
        public ?float $defaultHourlyRate,
        public bool $descriptionIsOptionalWithTicket,
        public bool $budgetPortalIsEnabled,
        public int $entriesLockedAfterDays,
        public array $registered = [],
    ) {}
}
