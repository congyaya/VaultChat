<?php

namespace VaultChat\UnitTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

// Sec#1 object-level / tenant isolation at the policy layer:
//   - view/post require channel membership;
//   - administer is granted to a Department Admin ONLY within their own
//     department, denied across departments, and blanket-allowed for a Super
//     Admin via Gate::before.
class ChannelPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_view_and_post_require_membership(): void
    {
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $channel = Channel::factory()->create();
        $channel->members()->attach($member->id, ['channel_role' => 'member']);

        $this->assertTrue(Gate::forUser($member)->allows('view', $channel));
        $this->assertTrue(Gate::forUser($member)->allows('post', $channel));

        $this->assertFalse(Gate::forUser($outsider)->allows('view', $channel));
        $this->assertFalse(Gate::forUser($outsider)->allows('post', $channel));
    }

    public function test_department_admin_can_administer_own_department_channel(): void
    {
        $dept = Department::factory()->create();
        $admin = User::factory()->departmentAdmin()->create(['department_id' => $dept->id]);
        $channel = Channel::factory()->create(['department_id' => $dept->id]);

        $this->assertTrue(Gate::forUser($admin)->allows('administer', $channel));
    }

    public function test_department_admin_cannot_administer_other_department_channel(): void
    {
        $own = Department::factory()->create();
        $other = Department::factory()->create();
        $admin = User::factory()->departmentAdmin()->create(['department_id' => $own->id]);
        $foreign = Channel::factory()->create(['department_id' => $other->id]);

        $this->assertFalse(Gate::forUser($admin)->allows('administer', $foreign));
    }

    public function test_super_admin_can_administer_any_channel(): void
    {
        $dept = Department::factory()->create();
        $super = User::factory()->superAdmin()->create();
        $channel = Channel::factory()->create(['department_id' => $dept->id]);

        $this->assertTrue(Gate::forUser($super)->allows('administer', $channel));
    }

    public function test_plain_member_cannot_administer(): void
    {
        $dept = Department::factory()->create();
        $member = User::factory()->create(['department_id' => $dept->id]);
        $channel = Channel::factory()->create(['department_id' => $dept->id]);
        $channel->members()->attach($member->id, ['channel_role' => 'member']);

        $this->assertFalse(Gate::forUser($member)->allows('administer', $channel));
    }
}
