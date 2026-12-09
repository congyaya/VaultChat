<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\SensitiveWord;
use App\Services\Compliance\ComplianceNotificationService;
use App\Services\Compliance\RiskScanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// CRUD for the local sensitive-word / risk dictionary. Changes flush the
// scanner cache so they take effect on the next message send.
class SensitiveWordAdminController extends Controller
{
    public function __construct(
        private readonly RiskScanService $scanner,
        private readonly ComplianceNotificationService $compliance,
    ) {}

    public function index(): JsonResponse
    {
        $words = SensitiveWord::query()->orderBy('category')->orderBy('pattern')->get();

        return $this->ok($words->map(fn (SensitiveWord $w) => $this->present($w)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request, creating: true);

        $word = SensitiveWord::create($validated);
        $this->scanner->flushCache();
        $this->announcePolicyChange($request, 'A sensitive-word policy rule was added.');

        return $this->ok($this->present($word), 'Sensitive word added.', 201);
    }

    public function update(Request $request, SensitiveWord $sensitiveWord): JsonResponse
    {
        $validated = $this->validatePayload($request, creating: false);

        $sensitiveWord->fill($validated)->save();
        $this->scanner->flushCache();
        $this->announcePolicyChange($request, 'A sensitive-word policy rule was updated.');

        return $this->ok($this->present($sensitiveWord->refresh()), 'Sensitive word updated.');
    }

    public function destroy(Request $request, SensitiveWord $sensitiveWord): JsonResponse
    {
        $sensitiveWord->delete();
        $this->scanner->flushCache();
        $this->announcePolicyChange($request, 'A sensitive-word policy rule was removed.');

        return $this->ok(['id' => $sensitiveWord->id], 'Sensitive word removed.');
    }

    /**
     * Route a dictionary/policy change to every active user's notification
     * center, consistent with the org-retention notification UX (issue #3).
     */
    private function announcePolicyChange(Request $request, string $body): void
    {
        $this->compliance->announceOrganization(
            'policy',
            'Content policy updated',
            $body,
            $request->user()?->id,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, bool $creating): array
    {
        $rule = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'pattern' => [$rule, 'string', 'max:255'],
            'category' => [$rule, 'string', 'max:64'],
            'action' => [$rule, 'string', 'in:flag,suppress'],
            'is_regex' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(SensitiveWord $word): array
    {
        return [
            'id' => $word->id,
            'pattern' => $word->pattern,
            'category' => $word->category,
            'action' => $word->action,
            'is_regex' => $word->is_regex,
            'active' => $word->active,
        ];
    }
}
