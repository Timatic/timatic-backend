<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar\Http\Controllers;

use App\Models\User;
use Dedoc\Scramble\Attributes\ExcludeRouteFromDocs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Timatic\GoogleCalendar\GoogleProduct;
use Timatic\GoogleCalendar\OAuthService;

class ConnectController
{
    public function __construct(private readonly OAuthService $oauth) {}

    #[ExcludeRouteFromDocs]
    public function __invoke(User $user, GoogleProduct $product): RedirectResponse
    {
        return Redirect::away($this->oauth->buildAuthorizationUrl($user, $product));
    }
}
