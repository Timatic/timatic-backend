<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Services;

use App\Models\TrackedDomain;
use Illuminate\Support\Str;

class AttendeeCustomerService
{
    /** @param list<string> $emailAddresses */
    public function findCustomerId(array $emailAddresses): ?int
    {
        $domains = collect($emailAddresses)->map(fn (string $emailAddress): string => Str::lower(Str::afterLast($emailAddress, '@')));

        $customerOfDomain = TrackedDomain::query()
            ->shared()
            ->whereNull('path')
            ->whereIn('domain', $domains->unique())
            ->whereRelation('customer', 'is_own_organization', false)
            ->pluck('customer_id', 'domain');

        $attendeesPerCustomer = $domains
            ->map(fn (string $domain): ?int => $customerOfDomain->get($domain))
            ->filter()
            ->countBy()
            ->sortDesc();

        if ($attendeesPerCustomer->count() > 1 && $attendeesPerCustomer->first() === $attendeesPerCustomer->skip(1)->first()) {
            return null;
        }

        $customerId = $attendeesPerCustomer->keys()->first();

        return $customerId === null ? null : (int) $customerId;
    }
}
