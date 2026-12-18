<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SystemCheck;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoUsersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    public function test_it_refuses_to_run_without_a_real_admin(): void
    {
        $this->artisan('users:disable-demo')->expectsOutputToContain('no active admin')->assertFailed();
        $this->assertTrue($this->person('admin')->fresh()->is_active);
    }

    public function test_it_switches_demo_accounts_off_and_keeps_real_people(): void
    {
        $real = User::create(['name' => 'Real Admin', 'email' => 'real.admin@dryfo.example', 'role' => 'admin', 'is_active' => true, 'password' => 'secret-password-1']);
        $old = $this->person('submitter')->password;

        $this->artisan('users:disable-demo --dry-run')->expectsOutputToContain('Dry run')->assertSuccessful();
        $this->assertTrue($this->person('submitter')->fresh()->is_active);

        $this->artisan('users:disable-demo')->assertSuccessful();
        foreach (['admin', 'reviewer', 'submitter', 'operator'] as $who) {
            $u = $this->person($who)->fresh();
            $this->assertFalse($u->is_active, $who);
            $this->assertFalse(Hash::check('password', $u->password), $who);
        }
        $this->assertNotSame($old, $this->person('submitter')->fresh()->password);
        $this->assertTrue($real->fresh()->is_active);
        $this->assertTrue(Hash::check('secret-password-1', $real->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.demo_disabled']);

        // Safe to run again.
        $this->artisan('users:disable-demo')->assertSuccessful();
    }

    public function test_the_system_check_warns_when_nobody_could_sign_in(): void
    {
        $keys = fn () => array_column(app(SystemCheck::class)->report(), 'key');
        config(['portal.local_auth' => false, 'services.microsoft.client_id' => null]);
        $this->assertContains('login', $keys());
        config(['services.microsoft.client_id' => 'abc']);
        $this->assertNotContains('login', $keys());
        config(['portal.local_auth' => true, 'services.microsoft.client_id' => null]);
        $this->assertNotContains('login', $keys());
    }

    public function test_the_system_check_warns_in_production_only(): void
    {
        $keys = fn () => array_column(app(SystemCheck::class)->report(), 'key');
        $this->assertNotContains('demo', $keys());

        $this->app['env'] = 'production';
        config(['portal.local_auth' => true]);
        $this->assertContains('demo', $keys());
        $this->assertContains('local_auth', $keys());

        User::demo()->update(['is_active' => false]);
        config(['portal.local_auth' => false]);
        $this->assertNotContains('demo', $keys());
        $this->assertNotContains('local_auth', $keys());
    }
}
