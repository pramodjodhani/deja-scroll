<?php

namespace Tests\Feature;

use App\Models\SyncState;
use App\Services\Sources\XBookmarks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class XBookmarksTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_explains_when_x_credits_are_used_up(): void
    {
        SyncState::putValue('x.oauth', [
            'access_token' => 'access',
            'refresh_token' => 'refresh',
            'expires_at' => now()->addHour()->toIso8601String(),
            'user_id' => '42',
        ]);

        Http::fake([
            'api.x.com/2/users/42/bookmarks*' => Http::response([
                'title' => 'Payment Required',
                'detail' => 'credits depleted',
                'status' => 402,
            ], 402),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Your X API credits are used up. Top up at https://console.x.com, then sync again.');

        app(XBookmarks::class)->sync();
    }
}
