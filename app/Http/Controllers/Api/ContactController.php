<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\Template;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Contact blocking and quick-template drawer retrieval.
class ContactController extends Controller
{
    public function block(Request $request): JsonResponse
    {
        $data = $request->validate([
            'blocked_id' => ['required', 'integer', 'exists:users,id', 'different:'.$request->user()->id],
        ]);

        Block::firstOrCreate([
            'blocker_id' => $request->user()->id,
            'blocked_id' => (int) $data['blocked_id'],
        ]);

        return $this->ok(null, 'Contact blocked.', 201);
    }

    public function unblock(Request $request): JsonResponse
    {
        $data = $request->validate([
            'blocked_id' => ['required', 'integer'],
        ]);

        Block::query()
            ->where('blocker_id', $request->user()->id)
            ->where('blocked_id', (int) $data['blocked_id'])
            ->delete();

        return $this->ok(null, 'Contact unblocked.');
    }

    public function templates(Request $request): JsonResponse
    {
        $user = $request->user();

        $templates = Template::query()
            ->where(function ($q) use ($user) {
                $q->whereNull('department_id');
                if ($user->department_id !== null) {
                    $q->orWhere('department_id', $user->department_id);
                }
            })
            ->orderBy('title')
            ->get();

        return $this->ok($templates->map(fn (Template $t) => [
            'id' => $t->id,
            'title' => $t->title,
            'body' => $t->body,
        ]));
    }
}
