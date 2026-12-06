<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\SyncState;
use App\Services\Sources\NotionJournal;
use App\Services\Sources\XBookmarks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Throwable;

class SettingsController extends Controller
{
    public function index(XBookmarks $x): JsonResponse
    {
        $counts = Item::visible()->selectRaw('source, count(*) as total')
            ->groupBy('source')->pluck('total', 'source');

        return response()->json([
            'sources' => config('deja.sources'),
            'counts' => (object) $counts->all(),
            'hidden' => Item::where('hidden', true)->count(),
            'starred' => Item::where('starred', true)->count(),
            'notionConfigured' => filled(config('deja.notion.token')) && filled(config('deja.notion.database_id')),
            'notionLastSync' => SyncState::getValue('notion.last_synced_at'),
            'xConfigured' => filled(config('deja.x.client_id')),
            'xConnected' => $x->isConnected(),
            'xUsername' => $x->connectedUsername(),
            'ingestConfigured' => filled(config('deja.ingest_token')),
        ]);
    }

    public function syncNotion(NotionJournal $notion): JsonResponse
    {
        return $this->runSync(fn () => $notion->sync(), 'Notion');
    }

    public function syncX(XBookmarks $x): JsonResponse
    {
        return $this->runSync(fn () => $x->sync(), 'X');
    }

    public function connectX(XBookmarks $x): RedirectResponse
    {
        try {
            return redirect()->away($x->authorizeUrl());
        } catch (Throwable $e) {
            return redirect('/settings?'.http_build_query(['error' => $e->getMessage()]));
        }
    }

    public function xCallback(Request $request, XBookmarks $x): RedirectResponse
    {
        if ($request->filled('error')) {
            return redirect('/settings?'.http_build_query(['error' => 'X said: '.$request->string('error')]));
        }

        try {
            $x->handleCallback($request->string('code'), $request->string('state'));
        } catch (Throwable $e) {
            report($e);

            return redirect('/settings?'.http_build_query(['error' => $e->getMessage()]));
        }

        return redirect('/settings?'.http_build_query(['status' => 'X connected. Run a sync to pull your bookmarks.']));
    }

    private function runSync(callable $sync, string $name): JsonResponse
    {
        try {
            $result = $sync();
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => "{$name} sync failed: ".$e->getMessage()], 422);
        }

        return response()->json([
            'message' => "{$name}: {$result['fetched']} fetched, {$result['created']} new.",
        ] + $result);
    }
}
