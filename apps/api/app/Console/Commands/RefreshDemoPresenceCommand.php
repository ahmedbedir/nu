<?php

namespace App\Console\Commands;

use App\Models\ProviderPresence;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Refreshes synthetic providers' presence so they are eligible for instant dispatch.
 *
 * Instant matching requires a fresh GPS fix (#118/#119), so demo providers must be
 * "online now". This only touches the synthetic `+201000000xxx` demo accounts.
 */
class RefreshDemoPresenceCommand extends Command
{
    protected $signature = 'homecare:demo-refresh {--offline : Take demo providers offline instead}';

    protected $description = 'Refresh synthetic demo providers to online with a fresh location';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Demo presence refresh is allowed only in local/testing.');
            return self::FAILURE;
        }

        $demoUserIds = User::query()
            ->where('phone', 'like', '+201000000%')
            ->pluck('id');

        if ($demoUserIds->isEmpty()) {
            $this->warn('No synthetic demo providers found. Run homecare:seed-demo first.');
            return self::SUCCESS;
        }

        $presences = ProviderPresence::query()
            ->whereHas('profile', fn ($q) => $q->whereIn('user_id', $demoUserIds))
            ->get();

        $offline = (bool) $this->option('offline');

        foreach ($presences as $presence) {
            $presence->update([
                'status' => $offline ? 'offline' : 'online',
                'captured_at' => $offline ? null : now(),
            ]);
        }

        $this->info(sprintf(
            '%d demo providers set to %s%s.',
            $presences->count(),
            $offline ? 'offline' : 'online',
            $offline ? '' : ' with a fresh location',
        ));

        return self::SUCCESS;
    }
}