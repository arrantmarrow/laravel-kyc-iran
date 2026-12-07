<?php
declare(strict_types=1);

namespace KycIran\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use KycIran\KycServiceProvider;
use KycIran\Tests\Stubs\RecordingSms;
use KycIran\Tests\Stubs\User;
use Orchestra\Testbench\TestCase as Base;

abstract class TestCase extends Base
{
    protected function getPackageProviders($app): array
    {
        return [KycServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('kyc.sms', RecordingSms::class);
        $app['config']->set('kyc.provider', \KycIran\Providers\MockProvider::class);
        $app['config']->set('kyc.storage.disk', 'local');
        $app['config']->set('kyc.rate_limit.submissions_per_hour', 0);
    }

    protected function setUp(): void
    {
        parent::setUp();
        RecordingSms::$sent = [];
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('mobile')->nullable();
            $t->boolean('is_admin')->default(false);
            $t->timestamps();
        });
        Gate::define('manage-kyc', fn ($u) => (bool) $u->is_admin);
        $this->artisan('migrate', ['--database' => 'testing'])->run();
    }

    protected function user(array $a = []): User
    {
        return User::create($a + ['name' => 'u' . random_int(1, 99999)]);
    }

    protected function admin(): User
    {
        return $this->user(['is_admin' => true]);
    }

    /** A real 1x1 PNG. */
    protected function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    }
}
