<?php

namespace App\Services\Sources;

use App\Models\Item;
use App\Models\SyncState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * X (Twitter) bookmarks via the official API, OAuth 2.0 with PKCE.
 *
 * Reading your own bookmarks with an app you own is billed at X's
 * cheaper "owned read" rate. To keep the bill tiny, a normal sync
 * stops at the first page that contains a bookmark we already have.
 */
class XBookmarks
{
    private const AUTHORIZE_URL = 'https://x.com/i/oauth2/authorize';

    private const API = 'https://api.x.com/2';

    private const TOKEN_KEY = 'x.oauth';

    private const SCOPES = 'tweet.read users.read bookmark.read offline.access';

    public function redirectUri(): string
    {
        return route('x.callback');
    }

    /**
     * Builds the authorize URL and stores the PKCE verifier + state in the session.
     */
    public function authorizeUrl(): string
    {
        $this->assertConfigured();

        $verifier = Str::random(64);
        $state = Str::random(32);
        session(['x_oauth' => compact('verifier', 'state')]);

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return self::AUTHORIZE_URL.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('deja.x.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'scope' => self::SCOPES,
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);
    }

    public function handleCallback(string $code, string $state): void
    {
        $pending = session()->pull('x_oauth');

        if (! $pending || ! hash_equals($pending['state'], $state)) {
            throw new RuntimeException('X login expired or state mismatch. Try connecting again.');
        }

        $this->storeTokens($this->tokenRequest([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri(),
            'code_verifier' => $pending['verifier'],
        ]));

        $me = $this->apiGet('/users/me')['data'];

        $tokens = SyncState::getValue(self::TOKEN_KEY);
        $tokens['user_id'] = $me['id'];
        $tokens['username'] = $me['username'] ?? null;
        SyncState::putValue(self::TOKEN_KEY, $tokens);
    }

    public function isConnected(): bool
    {
        return ! empty(SyncState::getValue(self::TOKEN_KEY)['refresh_token'] ?? null);
    }

    public function connectedUsername(): ?string
    {
        return SyncState::getValue(self::TOKEN_KEY)['username'] ?? null;
    }

    /**
     * @return array{fetched:int, created:int}
     */
    public function sync(bool $full = false, ?callable $progress = null): array
    {
        if (! $this->isConnected()) {
            throw new RuntimeException('X is not connected yet. Open /settings and connect your account.');
        }

        $userId = SyncState::getValue(self::TOKEN_KEY)['user_id'];
        $fetched = 0;
        $created = 0;
        $paginationToken = null;

        do {
            $query = [
                'max_results' => 100,
                'tweet.fields' => 'created_at,author_id,note_tweet,attachments',
                'expansions' => 'author_id,attachments.media_keys',
                'user.fields' => 'username,name',
                'media.fields' => 'url,preview_image_url,type',
            ] + ($paginationToken ? ['pagination_token' => $paginationToken] : []);

            $response = $this->apiGet("/users/{$userId}/bookmarks", $query);

            $users = collect($response['includes']['users'] ?? [])->keyBy('id');
            $media = collect($response['includes']['media'] ?? [])->keyBy('media_key');
            $seenKnown = false;

            foreach ($response['data'] ?? [] as $tweet) {
                $author = $users->get($tweet['author_id'] ?? '');
                $firstMedia = $media->get($tweet['attachments']['media_keys'][0] ?? '');
                $handle = $author['username'] ?? 'i';

                $item = Item::upsertFromSource('x', [
                    'external_id' => $tweet['id'],
                    'body' => $tweet['note_tweet']['text'] ?? $tweet['text'] ?? '',
                    'author' => $author ? "{$author['name']} (@{$author['username']})" : null,
                    'url' => "https://x.com/{$handle}/status/{$tweet['id']}",
                    'media_url' => $firstMedia['url'] ?? $firstMedia['preview_image_url'] ?? null,
                    'original_at' => isset($tweet['created_at']) ? Carbon::parse($tweet['created_at']) : null,
                ]);

                $fetched++;

                if ($item->wasRecentlyCreated) {
                    $created++;
                } else {
                    $seenKnown = true;
                }

                if ($progress) {
                    $progress($item);
                }
            }

            $paginationToken = $response['meta']['next_token'] ?? null;
        } while ($paginationToken && ($full || ! $seenKnown));

        return ['fetched' => $fetched, 'created' => $created];
    }

    /**
     * Sends a GET request to the X API and returns the decoded JSON.
     *
     * Every read (your profile, your bookmarks) goes through here, so
     * billing errors are handled in one place.
     *
     * Why: X bills reads from prepaid credits. When they run out, X answers
     * with HTTP 402, and the raw error is long and gets cut off in the
     * settings page. This turns it into a short message that says what to do.
     */
    private function apiGet(string $path, array $query = []): array
    {
        $response = Http::withToken($this->accessToken())->get(self::API.$path, $query);

        if ($response->status() === 402) {
            throw new RuntimeException('Your X API credits are used up. Top up at https://console.x.com, then sync again.');
        }

        return $response->throw()->json();
    }

    private function accessToken(): string
    {
        $tokens = SyncState::getValue(self::TOKEN_KEY) ?? [];

        if (empty($tokens['access_token'])) {
            throw new RuntimeException('X is not connected.');
        }

        // Refresh a minute before expiry.
        if (Carbon::parse($tokens['expires_at'])->subMinute()->isPast()) {
            $this->storeTokens($this->tokenRequest([
                'grant_type' => 'refresh_token',
                'refresh_token' => $tokens['refresh_token'],
            ]));
            $tokens = SyncState::getValue(self::TOKEN_KEY);
        }

        return $tokens['access_token'];
    }

    private function tokenRequest(array $form): array
    {
        $request = Http::asForm();

        // Confidential clients (with a secret) authenticate with Basic auth;
        // public clients send only the client_id.
        if (config('deja.x.client_secret')) {
            $request = $request->withBasicAuth(config('deja.x.client_id'), config('deja.x.client_secret'));
        } else {
            $form['client_id'] = config('deja.x.client_id');
        }

        return $request->post(self::API.'/oauth2/token', $form)->throw()->json();
    }

    private function storeTokens(array $response): void
    {
        $existing = SyncState::getValue(self::TOKEN_KEY) ?? [];

        SyncState::putValue(self::TOKEN_KEY, array_merge($existing, [
            'access_token' => $response['access_token'],
            // X rotates refresh tokens; keep the old one if none came back.
            'refresh_token' => $response['refresh_token'] ?? ($existing['refresh_token'] ?? null),
            'expires_at' => now()->addSeconds((int) ($response['expires_in'] ?? 7200))->toIso8601String(),
        ]));
    }

    private function assertConfigured(): void
    {
        if (! config('deja.x.client_id')) {
            throw new RuntimeException('Set X_CLIENT_ID (and X_CLIENT_SECRET) in .env first.');
        }
    }
}
