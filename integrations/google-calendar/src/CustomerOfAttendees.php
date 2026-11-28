<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar;

use App\Models\TrackedDomain;
use Illuminate\Support\Str;

/**
 * Says which customer a meeting is for, going by who was invited. Someone with an address at a
 * domain that is tracked for a customer counts for that customer. Colleagues say nothing about the
 * customer, so the own organisation never counts.
 *
 * Only shared mappings count. A mapping a user keeps to themselves says where they browse for a
 * customer, which they never meant as a statement about who mails from there.
 */
class CustomerOfAttendees
{
    /**
     * The customer most attendees belong to, or null when nobody belongs to one or two customers
     * have as many.
     *
     * @param  list<string>  $emailAddresses
     */
    public function find(array $emailAddresses): ?int
    {
        $domains = collect($emailAddresses)->map(fn (string $emailAddress): string => Str::lower(Str::afterLast($emailAddress, '@')));

        // A mapping with a path covers part of a website, which says nothing about a mail domain.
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
