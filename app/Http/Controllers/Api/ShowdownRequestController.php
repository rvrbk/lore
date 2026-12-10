<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShowdownRequestController extends Controller
{
    /**
     * Turn a Showdown character request from verbeek.ug into a todo card; authenticated with a shared bearer token.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $token = (string) config('services.verbeek_ug.token');
        abort_if($token === '', 503, 'The Showdown request push is not configured.');
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401);

        $data = $request->validate([
            'character' => ['required', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:300'],
            'display_name' => ['nullable', 'string', 'max:40'],
            'show_name' => ['nullable', 'boolean'],
        ]);

        $lines = [];
        if (filled($data['note'] ?? null)) {
            $lines[] = 'Note: '.$data['note'];
        }
        if (filled($data['display_name'] ?? null)) {
            $lines[] = 'From: '.$data['display_name'].(($data['show_name'] ?? false) ? ' (name may be shown in the gallery)' : ' (keep the name private)');
        }

        $task = Task::createAtBottom([
            'title' => 'Showdown character request: '.$data['character'],
            'description' => $lines === [] ? null : implode("\n", $lines),
            'status' => 'todo',
            'priority' => 'low',
        ]);

        return response()->json(['task' => $task->id], 201);
    }
}
