<?php

namespace VaultChat\UnitTests;

use App\Models\SensitiveWord;
use App\Services\Compliance\RiskScanService;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Risk scanner against the real PostgreSQL-backed dictionary.
class RiskScanServiceTest extends TestCase
{
    use RefreshDatabase;

    private RiskScanService $scanner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scanner = $this->app->make(RiskScanService::class);
        $this->scanner->flushCache();
    }

    public function test_literal_term_is_flagged(): void
    {
        SensitiveWord::query()->create([
            'pattern' => 'wire transfer',
            'category' => 'wire_transfer',
            'action' => 'flag',
            'is_regex' => false,
            'active' => true,
        ]);
        $this->scanner->flushCache();

        $result = $this->scanner->scan('Please initiate a WIRE TRANSFER to this account.');

        $this->assertTrue($result['matched']);
        $this->assertFalse($result['suppress']);
        $this->assertSame('wire_transfer', $result['matches'][0]['category']);
    }

    public function test_suppress_action_sets_suppress_flag(): void
    {
        SensitiveWord::query()->create([
            'pattern' => 'send me your password',
            'category' => 'credential_request',
            'action' => 'suppress',
            'is_regex' => false,
            'active' => true,
        ]);
        $this->scanner->flushCache();

        $result = $this->scanner->scan('Hey, send me your password right now.');

        $this->assertTrue($result['matched']);
        $this->assertTrue($result['suppress']);
    }

    public function test_regex_pattern_matches(): void
    {
        SensitiveWord::query()->create([
            'pattern' => '\bssn\b',
            'category' => 'credential_request',
            'action' => 'flag',
            'is_regex' => true,
            'active' => true,
        ]);
        $this->scanner->flushCache();

        $this->assertTrue($this->scanner->scan('Provide your SSN below.')['matched']);
        $this->assertFalse($this->scanner->scan('Assassin is a long word.')['matched']);
    }

    public function test_inactive_words_are_ignored(): void
    {
        SensitiveWord::query()->create([
            'pattern' => 'insider tip',
            'category' => 'social_engineering',
            'action' => 'flag',
            'is_regex' => false,
            'active' => false,
        ]);
        $this->scanner->flushCache();

        $this->assertFalse($this->scanner->scan('Here is an insider tip for you.')['matched']);
    }

    public function test_clean_text_does_not_match(): void
    {
        SensitiveWord::query()->create([
            'pattern' => 'wire transfer',
            'category' => 'wire_transfer',
            'action' => 'flag',
            'is_regex' => false,
            'active' => true,
        ]);
        $this->scanner->flushCache();

        $result = $this->scanner->scan('Good morning, see you at the meeting.');
        $this->assertFalse($result['matched']);
        $this->assertSame([], $result['matches']);
    }
}
