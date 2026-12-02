<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Access;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Guruh chati (o'qituvchi + guruh o'quvchilari). Polling: ?afterId=. */
class ChatController extends Controller
{
    public function groups(Request $r): JsonResponse
    {
        return response()->json(ChatService::groupsFor($r->user()));
    }

    public function members(Request $r, int $id): JsonResponse
    {
        $g = Access::chatGroup($r->user(), $id);
        return response()->json(ChatService::members($g));
    }

    public function messages(Request $r, int $id): JsonResponse
    {
        $g = Access::chatGroup($r->user(), $id);
        $d = $r->validate(['afterId' => 'nullable|integer|min:0', 'beforeId' => 'nullable|integer|min:1', 'limit' => 'nullable|integer|min:1|max:100']);
        $msgs = ChatService::messages((int) $g->id, isset($d['afterId']) ? (int) $d['afterId'] : null, isset($d['beforeId']) ? (int) $d['beforeId'] : null, (int) ($d['limit'] ?? 50));
        return response()->json(['messages' => $msgs, 'hasMore' => !isset($d['afterId']) && count($msgs) === (int) ($d['limit'] ?? 50)]);
    }

    public function send(Request $r, int $id): JsonResponse
    {
        $g = Access::chatGroup($r->user(), $id);
        $d = $r->validate([
            'body' => 'nullable|string|max:'.ChatService::MAX_BODY, 'fileId' => 'nullable|integer|min:1',
            'kind' => 'nullable|in:AUDIO,VIDEO', 'durationSec' => 'nullable|integer|min:0|max:7200',
        ]);
        $msg = ChatService::send($r->user(), $g, $d['body'] ?? null, isset($d['fileId']) ? (int) $d['fileId'] : null, $d['kind'] ?? null, isset($d['durationSec']) ? (int) $d['durationSec'] : null);
        return response()->json($msg, 201);
    }

    public function destroy(Request $r, int $id, int $messageId): JsonResponse
    {
        $g = Access::chatGroup($r->user(), $id);
        ChatService::delete($r->user(), $g, $messageId);
        return response()->json(['ok' => true]);
    }

    public function read(Request $r, int $id): JsonResponse
    {
        $g = Access::chatGroup($r->user(), $id);
        ChatService::markRead((int) $r->user()->id, (int) $g->id);
        return response()->json(['ok' => true]);
    }
}
