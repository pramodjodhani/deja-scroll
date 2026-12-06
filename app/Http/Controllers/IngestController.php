<?php

namespace App\Http\Controllers;

use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Receives items pushed by the browser extension (Kindle highlights)
 * or anything else you script later.
 */
class IngestController extends Controller
{
    public function ping(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'items' => Item::count(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'source' => ['required', 'string', Rule::in(array_keys(config('deja.sources')))],
            'items' => ['required', 'array', 'max:2000'],
            'items.*.external_id' => ['required', 'string', 'max:255'],
            'items.*.title' => ['nullable', 'string', 'max:255'],
            'items.*.body' => ['nullable', 'string', 'max:20000'],
            'items.*.note' => ['nullable', 'string', 'max:20000'],
            'items.*.author' => ['nullable', 'string', 'max:255'],
            'items.*.url' => ['nullable', 'string', 'max:2048'],
            'items.*.media_url' => ['nullable', 'string', 'max:2048'],
            'items.*.original_at' => ['nullable', 'date'],
            'items.*.meta' => ['nullable', 'array'],
        ]);

        $created = 0;

        DB::transaction(function () use ($data, &$created) {
            foreach ($data['items'] as $row) {
                if (isset($row['original_at'])) {
                    $row['original_at'] = Carbon::parse($row['original_at']);
                }

                $item = Item::upsertFromSource($data['source'], $row);

                if ($item->wasRecentlyCreated) {
                    $created++;
                }
            }
        });

        return response()->json([
            'received' => count($data['items']),
            'created' => $created,
        ]);
    }
}
