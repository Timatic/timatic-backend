<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Filament\Pages;

use Timatic\GoogleCalendar\GoogleProduct;

class MeetSettingsPage extends SettingsPage
{
    protected static GoogleProduct $product = GoogleProduct::Meet;
}
