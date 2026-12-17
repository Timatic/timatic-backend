<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar;

class MeetSuggestionProvider extends SuggestionProvider
{
    protected GoogleProduct $product = GoogleProduct::Meet;
}
