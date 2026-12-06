<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\FeedPicker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeedController extends Controller
{
    public function __construct(private FeedPicker $picker) {}

    /**
     * Next batch of cards for the scrolling feed.
     */
    public function next(Request $request): JsonResponse
    {
        $data = $request->validate([
            'exclude' => ['array'],
            'exclude.*' => ['integer'],
            'count' => ['integer', 'min:1', 'max:20'],
        ]);

        $count = $data['count'] ?? config('deja.batch_size');
        $items = $this->picker->next($count, $data['exclude'] ?? []);
        $this->picker->markShown($items);

        return response()->json([
            'items' => $items->map->toFeedArray()->values(),
            'session_limit' => config('deja.session_limit'),
            'total' => Item::visible()->count(),
        ]);
    }

    public function star(Item $item): JsonResponse
    {
        $item->forceFill(['starred' => ! $item->starred])->save();

        return response()->json(['starred' => $item->starred]);
    }

    public function hide(Item $item): JsonResponse
    {
        $item->forceFill(['hidden' => true])->save();

        return response()->json(['hidden' => true]);
    }
}
