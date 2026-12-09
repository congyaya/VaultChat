<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchRequest;
use App\Http\Resources\MessageResource;
use App\Services\Messaging\SearchService;
use Illuminate\Http\JsonResponse;

// Global search across conversations the authenticated user may access.
class SearchController extends Controller
{
    public function __construct(private readonly SearchService $search) {}

    public function __invoke(SearchRequest $request): JsonResponse
    {
        $results = $this->search->search($request->user(), $request->validated());

        return $this->ok([
            'count' => $results->count(),
            'results' => MessageResource::collection($results->load(['sender', 'channel'])),
        ]);
    }
}
