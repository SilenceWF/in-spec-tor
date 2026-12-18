<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DisableDemoUsers extends Command
{
    protected $signature = 'users:disable-demo {--dry-run : Only list what would change}';

    protected $description = 'Deactivate the fictional demo accounts (@'.User::DEMO_DOMAIN.'): random password, no sessions. Refuses to leave the platform without an active real admin.';

    public function handle(): int
    {
        $demo = User::demo()->get();
        if ($demo->isEmpty()) {
            $this->info('No demo accounts found.');

            return self::SUCCESS;
        }
        foreach ($demo as $u) {
            $this->line(sprintf('  %-40s %-9s %s', $u->email, $u->role, $u->is_active ? 'active' : 'already off'));
        }
        $realAdmins = User::where('role', 'admin')->where('is_active', true)->whereNot(fn ($q) => $q->where('email', 'like', '%@'.User::DEMO_DOMAIN))->count();
        if ($realAdmins === 0) {
            $this->error('There is no active admin outside the demo accounts. Add or approve a real admin first (Admin → Users), or you would lock yourself out.');

            return self::FAILURE;
        }
        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing changed.');

            return self::SUCCESS;
        }

        $ids = $demo->pluck('id');
        $changed = 0;
        foreach ($demo as $u) {
            $u->forceFill(['is_active' => false, 'password' => Hash::make(Str::random(64)), 'remember_token' => null])->save();
            if ($u->wasChanged('is_active')) {
                $changed++;
                Audit::log('user.demo_disabled', $u, ['email' => $u->email]);
            }
        }
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->whereIn('user_id', $ids)->delete();
        }
        $this->info("Demo accounts are off ({$changed} newly deactivated). Their inspections, if any, stay for the audit trail.");

        return self::SUCCESS;
    }
}
