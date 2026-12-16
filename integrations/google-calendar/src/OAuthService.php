<?php

declare(strict_types=1);

namespace Timatic\GoogleCalendar;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;
use Timatic\GoogleCalendar\Exceptions\GoogleConnectionFailedException;
use Timatic\GoogleCalendar\Models\GoogleMeetConnection;
use Timatic\GoogleCalendar\Requests\ExchangeCodeRequest;
use Timatic\GoogleCalendar\Requests\RefreshTokenRequest;
use Timatic\GoogleCalendar\Requests\RevokeTokenRequest;

class OAuthService
{
    /**
     * Access is asked for here rather than at login, so a user who does not want their calendar or
     * calls read never sees the consent screen. Consent is forced because Google hands out a
     * refresh token on a first authorization only, and the sync cannot run without one.
     *
     * The state ties the code Google sends back to the user who asked for it, so a code from anywhere
     * else is refused. The cache holds it because the flow starts from a signed url rather than a session.
     */
    public function buildAuthorizationUrl(User $user, GoogleProduct $product): string
    {
        $nonce = Str::random(32);

        Cache::put($product->stateCacheKey($nonce), $user->id, now()->addMinutes(10));

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('google_calendar.client_id'),
            'redirect_uri' => config('google_calendar.redirect'),
            'response_type' => 'code',
            'scope' => $product->scope(),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $nonce,
        ]);
    }

    /**
     * @throws GoogleConnectionFailedException
     */
    public function handleCallback(string $code, string $state): GoogleConnection
    {
        $product = collect(GoogleProduct::cases())->first(fn (GoogleProduct $product): bool => Cache::has($product->stateCacheKey($state)))
            ?? throw GoogleConnectionFailedException::unknownState();

        $user = User::find((int) Cache::pull($product->stateCacheKey($state)))
            ?? throw GoogleConnectionFailedException::unknownState();

        $response = new OAuthConnector()->send(new ExchangeCodeRequest($code));

        if ($response->failed()) {
            throw GoogleConnectionFailedException::codeRefused($response->status());
        }

        $tokens = $response->dto();

        $connection = $product->connectionClass()::firstOrNew(['user_id' => $user->id]);

        // Google may leave the refresh token out on a reconnect; the one already held stays valid.
        $connection->fill([
            'access_token' => $tokens->accessToken,
            'refresh_token' => $tokens->refreshToken
                ?? $connection->refresh_token
                ?? throw GoogleConnectionFailedException::missingRefreshToken(),
            'expires_at' => $tokens->expiresAt(),
        ]);

        if ($connection instanceof GoogleMeetConnection) {
            $connection->google_user_id = $tokens->googleUserId ?? throw GoogleConnectionFailedException::missingGoogleUserId();
        }

        $connection->save();

        return $connection;
    }

    /**
     * Null means the connection is gone: disconnected while this waited, or refused by Google.
     *
     * @template TConnection of GoogleConnection
     *
     * @param  TConnection  $connection
     * @return TConnection|null
     */
    public function refreshIfExpired(GoogleConnection $connection): ?GoogleConnection
    {
        if (! $connection->hasExpired()) {
            return $connection;
        }

        $lock = Cache::lock("{$connection->getTable()}.token.refresh.{$connection->user_id}", 10);

        return $lock->block(10, function () use ($connection): ?GoogleConnection {
            $current = $connection->fresh();

            if ($current === null || ! $current->hasExpired()) {
                return $current;
            }

            return $this->refreshTokens($current);
        });
    }

    /**
     * Revokes the grant at Google before forgetting it. Google only hands out a refresh token on a
     * first authorization, so a grant left standing would leave the user unable to reconnect.
     * Revoking one refresh token ends everything the user granted Timatic, so it waits for the last one.
     */
    public function disconnect(GoogleConnection $connection): void
    {
        $connection->delete();

        $hasOtherConnection = collect(GoogleProduct::cases())
            ->contains(fn (GoogleProduct $product): bool => $product->connectionClass()::query()->where('user_id', $connection->user_id)->exists());

        if ($hasOtherConnection) {
            return;
        }

        try {
            new OAuthConnector()->send(new RevokeTokenRequest((string) $connection->refresh_token));
        } catch (FatalRequestException|RequestException) {
            // Unreachable or already gone at Google; forgetting it here is the whole point.
        }
    }

    /**
     * A refusal means Google no longer honours the grant, which the user can only answer by
     * connecting again, so the connection is dropped rather than kept in a state that cannot work.
     *
     * @template TConnection of GoogleConnection
     *
     * @param  TConnection  $connection
     * @return TConnection|null
     */
    private function refreshTokens(GoogleConnection $connection): ?GoogleConnection
    {
        $response = new OAuthConnector()->send(
            new RefreshTokenRequest((string) $connection->refresh_token)
        );

        // 401 unauthorized_client: the refresh token belongs to another OAuth client, e.g. after replacing ours.
        if ($response->status() === 400 || $response->json('error') === 'unauthorized_client') {
            $connection->delete();

            return null;
        }

        if ($response->failed()) {
            throw new RuntimeException('Google token refresh failed.');
        }

        $tokens = $response->dto();

        $connection->update([
            'access_token' => $tokens->accessToken,
            'refresh_token' => $tokens->refreshToken ?? $connection->refresh_token,
            'expires_at' => $tokens->expiresAt(),
        ]);

        return $connection;
    }
}
