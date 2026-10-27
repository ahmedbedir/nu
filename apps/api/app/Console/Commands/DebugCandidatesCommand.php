<?php

namespace App\Console\Commands;

use App\Domain\Geo\Contracts\GeoDistance;
use App\Domain\Professionals\Services\ProviderEligibility;
use App\Models\Booking;
use App\Models\ProfessionalProfile;
use App\Models\ProviderPresence;
use Illuminate\Console\Command;

/** Diagnostic: explains why each provider is or is not a dispatch candidate. */
class DebugCandidatesCommand extends Command
{
    protected $signature = 'homecare:debug-candidates {booking : Booking public_id}';
    protected $description = 'Explain provider eligibility for one booking (read-only)';

    public function handle(ProviderEligibility $eligibility, GeoDistance $geo): int
    {
        $booking = Booking::query()->where('public_id', $this->argument('booking'))->first();
        if (! $booking) { $this->error('Booking not found.'); return self::FAILURE; }

        $booking->loadMissing(['request.service', 'visitAddress']);
        $service = $booking->request?->service;
        if (! $service) { $this->error('Booking has no service.'); return self::FAILURE; }

        $address = $booking->visitAddress;
        $this->line("service={$service->code} status={$service->status} profession={$service->profession_id}");
        $this->line('address='.($address ? "{$address->latitude},{$address->longitude} verified={$address->verification_status}" : 'NULL'));
        $this->line("required_gender={$booking->request->required_gender} consent_alt=".(int) $booking->request->gender_consent_for_alternate);
        $this->newLine();

        foreach (ProfessionalProfile::query()->with('profession')->get() as $profile) {
            $reasons = [];
            if ($profile->status !== 'active') $reasons[] = "status={$profile->status}";
            if ((int) $profile->profession_id !== (int) $service->profession_id) $reasons[] = 'profession_mismatch';

            $check = $eligibility->check($profile, $service);
            if (! $check['eligible']) $reasons[] = 'eligibility:'.implode('|', $check['reasons']);
            if ($booking->request->required_gender && $profile->gender !== $booking->request->required_gender) $reasons[] = "gender={$profile->gender}";

            $presence = ProviderPresence::query()->where('professional_profile_id', $profile->id)->latest('captured_at')->first();
            if (! $presence) {
                $reasons[] = 'no_presence_row';
            } else {
                if ($presence->status !== 'online') $reasons[] = "presence={$presence->status}";
                if ($presence->latitude === null || $presence->longitude === null) $reasons[] = 'no_coordinates';
                if ($presence->captured_at === null) {
                    $reasons[] = 'no_captured_at';
                } elseif (! $presence->hasFreshLocation(120)) {
                    $age = (int) $presence->captured_at->diffInSeconds(now());
                    $reasons[] = "stale_gps({$age}s)";
                }
                if ($address && $address->hasCoordinates() && $presence->latitude !== null) {
                    $km = $geo->km((float) $address->latitude, (float) $address->longitude, (float) $presence->latitude, (float) $presence->longitude);
                    if ($km > 10) $reasons[] = "distance({$km}km)";
                }
            }

            $label = $reasons === [] ? 'CANDIDATE' : implode(', ', $reasons);
            $this->line(sprintf('#%d %-28s %s', $profile->id, mb_substr($profile->display_name, 0, 26), $label));
        }

        return self::SUCCESS;
    }
}