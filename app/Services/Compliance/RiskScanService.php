<?php

namespace App\Services\Compliance;

use App\Models\SensitiveWord;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Collection;

// Local sensitive-word / risk-content scanner. Uses a configurable dictionary
// table in PostgreSQL; no third-party service at runtime.
class RiskScanService
{
    private const CACHE_KEY = 'vaultchat.sensitive_words';
    private const CACHE_TTL_SECONDS = 60;

    /**
     * Scan text against the active dictionary.
     *
     * @return array{
     *     matched: bool,
     *     suppress: bool,
     *     matches: array<int, array{term: string, category: string, action: string, word_id: int|null}>
     * }
     */
    public function scan(string $text): array
    {
        $matches = [];
        $suppress = false;

        foreach ($this->dictionary() as $word) {
            $hit = $word->is_regex
                ? $this->regexMatch($word->pattern, $text)
                : $this->literalMatch($word->pattern, $text);

            if ($hit !== null) {
                $matches[] = [
                    'term' => $hit,
                    'category' => $word->category,
                    'action' => $word->action,
                    'word_id' => $word->id,
                ];

                if ($word->action === config('vaultchat.risk.action_suppress')) {
                    $suppress = true;
                }
            }
        }

        return [
            'matched' => $matches !== [],
            'suppress' => $suppress,
            'matches' => $matches,
        ];
    }

    /**
     * @return Collection<int, SensitiveWord>
     */
    private function dictionary(): Collection
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function () {
            return SensitiveWord::query()->where('active', true)->get();
        });
    }

    private function literalMatch(string $pattern, string $text): ?string
    {
        if ($pattern === '') {
            return null;
        }

        return stripos($text, $pattern) !== false ? $pattern : null;
    }

    private function regexMatch(string $pattern, string $text): ?string
    {
        // Delimit and run case-insensitively. Invalid patterns are skipped
        // defensively rather than throwing during a live send.
        $delimited = '/'.str_replace('/', '\/', $pattern).'/i';

        set_error_handler(fn () => true);
        $result = preg_match($delimited, $text, $m);
        restore_error_handler();

        if ($result === 1) {
            return $m[0] ?? $pattern;
        }

        return null;
    }

    public function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
