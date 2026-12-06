<?php

namespace App\Http\Controllers\Internal;

use App\Harvest\HarvestDesk;
use App\Harvest\ReadyItem;
use App\Harvest\ReadyQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The internal harvest API (Task 8.7): reached only with the service token (`harvest.token`), never with a session. The checks on the record
 * and the admin live in `HarvestDesk`, shared with the in-process screen; a refusal renders itself as JSON with its status.
 */
final class HarvestController extends Controller
{
    public function ready(ReadyQuery $query): JsonResponse
    {
        $lists = $query->ready();

        return response()->json([
            'ready' => array_map(fn (ReadyItem $item) => $item->toArray(), $lists['ready']),
            'review' => array_map(fn (ReadyItem $item) => $item->toArray(), $lists['review']),
        ]);
    }

    public function promote(Request $request, HarvestDesk $desk): JsonResponse
    {
        $data = $request->validate([
            'record' => ['required', 'integer', 'min:1'],
            'admin_id' => ['required', 'integer', 'min:1'],
        ]);

        $desk->promote((int) $data['record'], (int) $data['admin_id']);

        return response()->json(['queued' => true], 202);
    }

    public function decide(Request $request, HarvestDesk $desk): JsonResponse
    {
        $data = $request->validate([
            'record' => ['required', 'integer', 'min:1'],
            'decision' => ['required', 'string', Rule::in(HarvestDesk::DECISIONS)],
            'admin_id' => ['required', 'integer', 'min:1'],
        ]);

        $desk->decide((int) $data['record'], (string) $data['decision'], (int) $data['admin_id']);

        return response()->json(['decision' => $data['decision']]);
    }
}
