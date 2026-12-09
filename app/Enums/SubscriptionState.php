<?php

namespace App\Enums;

enum SubscriptionState: string
{
    case Trial = 'trial';
    case Active = 'active';
    case PastDue = 'past_due';
    case ReadOnly = 'read_only';
    case Canceled = 'canceled';
}
