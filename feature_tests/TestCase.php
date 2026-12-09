<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

// Base case for HTTP / Livewire feature tests. Boots the real application
// kernel (no mocks) so middleware, policies, and the PostgreSQL schema are all
// exercised end-to-end, mirroring the unit suite's TestCase.
abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        /** @var Application $app */
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    /**
     * Attach a user to a channel with the given pivot role.
     */
    protected function joinChannel(Channel $channel, User $user, string $role = 'member'): void
    {
        $channel->members()->syncWithoutDetaching([
            $user->id => ['channel_role' => $role],
        ]);
    }
}
