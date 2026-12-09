<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\User;
use App\Services\Messaging\MessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Tenant-isolation coverage for global search: results are limited to channels
// the caller may access. A member must never see matches from a channel they do
// not belong to, even with an exact keyword hit.
class SearchScopingTest extends TestCase
{
    use RefreshDatabase;

    private const KEYWORD = 'zephyrclue';

    private Channel $ownChannel;
    private Channel $foreignChannel;
    private User $member;
    private int $ownMessageId;
    private int $foreignMessageId;

    protected function setUp(): void
    {
        parent::setUp();

        $messages = $this->app->make(MessageService::class);

        $dept = Department::factory()->create();
        $this->ownChannel = Channel::factory()->create(['department_id' => $dept->id]);
        $this->foreignChannel = Channel::factory()->create(['department_id' => $dept->id]);

        $this->member = User::factory()->create(['department_id' => $dept->id]);
        $this->joinChannel($this->ownChannel, $this->member);

        $stranger = User::factory()->create(['department_id' => $dept->id]);
        $this->joinChannel($this->foreignChannel, $stranger);

        // Identical searchable keyword in both channels; only the member's own
        // channel match must be returned. send() maintains the tsvector column.
        $this->ownMessageId = $messages->send($this->member, $this->ownChannel, 'A '.self::KEYWORD.' in my channel')->id;
        $this->foreignMessageId = $messages->send($stranger, $this->foreignChannel, 'A '.self::KEYWORD.' elsewhere')->id;
    }

    public function test_search_returns_only_messages_from_accessible_channels(): void
    {
        $ids = $this->actingAs($this->member, 'sanctum')
            ->getJson('/api/search?keyword='.self::KEYWORD)
            ->assertOk()
            ->json('data.results.*.id');

        $this->assertContains($this->ownMessageId, $ids);
        $this->assertNotContains($this->foreignMessageId, $ids);
    }

    public function test_super_admin_search_spans_all_channels(): void
    {
        $super = User::factory()->superAdmin()->create();

        $ids = $this->actingAs($super, 'sanctum')
            ->getJson('/api/search?keyword='.self::KEYWORD)
            ->assertOk()
            ->json('data.results.*.id');

        $this->assertContains($this->ownMessageId, $ids);
        $this->assertContains($this->foreignMessageId, $ids);
    }

    public function test_sender_filter_narrows_results_to_the_named_sender(): void
    {
        // A second member of the SAME accessible channel posts the same keyword.
        // Both messages are within the searcher's scope, so the sender filter —
        // not channel scoping — is what must separate them.
        $messages = $this->app->make(MessageService::class);
        $colleague = User::factory()->create(['department_id' => $this->member->department_id]);
        $this->joinChannel($this->ownChannel, $colleague);
        $colleagueMessageId = $messages->send($colleague, $this->ownChannel, 'Another '.self::KEYWORD.' from a colleague')->id;

        // Filtering by the original member returns only their message.
        $mineIds = $this->actingAs($this->member, 'sanctum')
            ->getJson('/api/search?keyword='.self::KEYWORD.'&sender_id='.$this->member->id)
            ->assertOk()
            ->json('data.results.*.id');
        $this->assertContains($this->ownMessageId, $mineIds);
        $this->assertNotContains($colleagueMessageId, $mineIds);

        // Filtering by the colleague returns only theirs — narrowing both ways.
        $colleagueIds = $this->actingAs($this->member, 'sanctum')
            ->getJson('/api/search?keyword='.self::KEYWORD.'&sender_id='.$colleague->id)
            ->assertOk()
            ->json('data.results.*.id');
        $this->assertContains($colleagueMessageId, $colleagueIds);
        $this->assertNotContains($this->ownMessageId, $colleagueIds);
    }

    public function test_department_filter_narrows_results_to_the_named_department(): void
    {
        // The searcher belongs to channels in two different departments, each
        // carrying the same keyword. The department filter must isolate one.
        $messages = $this->app->make(MessageService::class);
        $departmentA = $this->ownChannel->department_id;

        $departmentB = Department::factory()->create();
        $channelB = Channel::factory()->create(['department_id' => $departmentB->id]);
        $this->joinChannel($channelB, $this->member);
        $channelBMessageId = $messages->send($this->member, $channelB, 'A '.self::KEYWORD.' in department B')->id;

        // Department A only returns the department-A channel's message.
        $deptAIds = $this->actingAs($this->member, 'sanctum')
            ->getJson('/api/search?keyword='.self::KEYWORD.'&department_id='.$departmentA)
            ->assertOk()
            ->json('data.results.*.id');
        $this->assertContains($this->ownMessageId, $deptAIds);
        $this->assertNotContains($channelBMessageId, $deptAIds);

        // Department B only returns the department-B channel's message.
        $deptBIds = $this->actingAs($this->member, 'sanctum')
            ->getJson('/api/search?keyword='.self::KEYWORD.'&department_id='.$departmentB->id)
            ->assertOk()
            ->json('data.results.*.id');
        $this->assertContains($channelBMessageId, $deptBIds);
        $this->assertNotContains($this->ownMessageId, $deptBIds);
    }
}
