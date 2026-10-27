<?php

namespace App\Console\Commands;

use App\Models\Patient;
use App\Models\PatientAddress;
use App\Models\PatientUserLink;
use App\Models\ProfessionalCredential;
use App\Models\ProfessionalProfile;
use App\Models\Profession;
use App\Models\ProviderPresence;
use App\Models\ProviderServiceApproval;
use App\Models\Service;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Creates synthetic local demo data for the connected web showroom.
 *
 * Safety rules:
 *  - local environment only;
 *  - deterministic phone namespace (+201000000xxx), never real customer data;
 *  - upsert only, never deletes or resets existing rows;
 *  - all providers are explicitly credentialed and service-approved so the normal
 *    eligibility/matching path is exercised rather than bypassed.
 */
class SeedDemoCommand extends Command
{
    protected $signature = 'homecare:seed-demo {--providers=12 : Number of synthetic online providers}';

    protected $description = 'Seed synthetic local demo providers, patients and online presence';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Demo data is allowed only in local/testing environments.');
            return self::FAILURE;
        }

        $count = max(1, min(50, (int) $this->option('providers')));

        DB::transaction(function () use ($count) {
            $profession = Profession::firstOrCreate(
                ['code' => 'nurse'],
                ['name_ar' => 'ممرض/ممرضة', 'name_en' => 'Nurse', 'category' => 'nursing', 'is_active' => true],
            );

            $services = Service::query()
                ->where('profession_id', $profession->id)
                ->where('status', 'published')
                ->get();

            if ($services->isEmpty()) {
                throw new \RuntimeException('No published nurse services. Run homecare:seed-catalog --publish first.');
            }

            $names = [
                ['ar' => 'سارة أحمد الشاذلي', 'en' => 'Sara A.'],
                ['ar' => 'محمد سامي عبد الله', 'en' => 'Mohamed S.'],
                ['ar' => 'نورا محمود حسن', 'en' => 'Noura M.'],
                ['ar' => 'عمر طارق الجندي', 'en' => 'Omar T.'],
                ['ar' => 'ريم خالد فؤاد', 'en' => 'Reem K.'],
                ['ar' => 'ياسمين علي منصور', 'en' => 'Yasmine A.'],
                ['ar' => 'كريم حمدي إبراهيم', 'en' => 'Karim H.'],
                ['ar' => 'منى وائل السيد', 'en' => 'Mona W.'],
                ['ar' => 'أحمد فؤاد الشناوي', 'en' => 'Ahmed F.'],
                ['ar' => 'هبة مصطفى سالم', 'en' => 'Heba M.'],
                ['ar' => 'يوسف عادل مراد', 'en' => 'Youssef A.'],
                ['ar' => 'إيمان نبيل صبري', 'en' => 'Iman N.'],
                ['ar' => 'طارق رجب حسن', 'en' => 'Tarek R.'],
                ['ar' => 'منة الله سامح', 'en' => 'Menna S.'],
            ];

            // Synthetic Cairo-area points, intentionally near a demo address.
            $points = [
                [30.0452, 31.2368], [30.0481, 31.2324], [30.0408, 31.2412], [30.0530, 31.2285],
                [30.0365, 31.2307], [30.0577, 31.2441], [30.0289, 31.2470], [30.0612, 31.2201],
                [30.0210, 31.2582], [30.0701, 31.2505], [30.0129, 31.2320], [30.0504, 31.2608],
                [30.0335, 31.2180], [30.0790, 31.2390],
            ];

            for ($i = 0; $i < $count; $i++) {
                $name = $names[$i % count($names)];
                $phone = '+201000000'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT);
                $user = User::updateOrCreate(
                    ['phone' => $phone],
                    [
                        'name' => $name['ar'],
                        'phone_country' => '+20',
                        'locale' => 'ar',
                        'status' => 'active',
                        'identity_status' => 'verified',
                        'identity_verified_at' => now(),
                        'gender' => $i % 3 === 0 ? 'male' : 'female',
                    ],
                );

                $profile = ProfessionalProfile::updateOrCreate(
                    ['user_id' => $user->id, 'profession_id' => $profession->id],
                    [
                        'display_name' => $name['ar'],
                        'bio' => 'ممارس تجريبي مؤهل لعرض تدفق المطابقة والحجز.',
                        'years_experience_self_declared' => 3 + ($i % 12),
                        'status' => 'active',
                        'gender' => $user->gender,
                        'home_lat' => $points[$i % count($points)][0],
                        'home_lng' => $points[$i % count($points)][1],
                    ],
                );

                ProfessionalCredential::updateOrCreate(
                    ['professional_profile_id' => $profile->id, 'credential_type' => 'license'],
                    [
                        'title' => 'ترخيص مزاولة المهنة — DEMO',
                        'issuing_body' => 'Synthetic local fixture',
                        'number_ciphertext' => encrypt('DEMO-LICENSE-'.$i),
                        'issued_at' => now()->subYear(),
                        'expires_at' => now()->addYear(),
                        'status' => 'verified',
                    ],
                );

                foreach ($services as $service) {
                    ProviderServiceApproval::updateOrCreate(
                        ['professional_profile_id' => $profile->id, 'service_code' => $service->code],
                        [
                            'status' => 'approved',
                            'approved_at' => now(),
                            'notes' => 'Synthetic local demo approval; not a clinical sign-off.',
                        ],
                    );
                }

                ProviderPresence::updateOrCreate(
                    ['professional_profile_id' => $profile->id],
                    [
                        'status' => 'online',
                        'latitude' => $points[$i % count($points)][0],
                        'longitude' => $points[$i % count($points)][1],
                        'captured_at' => now(),
                    ],
                );
            }

            // One ready-to-book synthetic customer/patient/address for demo walkthroughs.
            $customer = User::updateOrCreate(
                ['phone' => '+201000009999'],
                [
                    'name' => 'عميل تجريبي',
                    'phone_country' => '+20',
                    'locale' => 'ar',
                    'status' => 'active',
                    'identity_status' => 'verified',
                    'identity_verified_at' => now(),
                ],
            );

            $patient = Patient::updateOrCreate(
                ['created_by' => $customer->id, 'full_name' => 'مريض تجريبي — أحمد'],
                [
                    'birth_date' => now()->subYears(42)->toDateString(),
                    'sex' => 'male',
                    'conditions_state' => 'unknown',
                    'medications_state' => 'unknown',
                    'allergies_state' => 'unknown',
                    'status' => 'active',
                ],
            );

            PatientUserLink::updateOrCreate(
                ['patient_id' => $patient->id, 'user_id' => $customer->id],
                [
                    'relationship' => 'self',
                    'verification_status' => 'verified',
                    'verified_at' => now(),
                    'is_primary' => true,
                ],
            );

            PatientAddress::updateOrCreate(
                ['patient_id' => $patient->id, 'label' => 'عنوان تجريبي'],
                [
                    'address_line' => 'شارع تجريبي، المعادي، القاهرة',
                    'landmark' => 'Demo address — synthetic only',
                    'latitude' => 30.0444,
                    'longitude' => 31.2357,
                    'accuracy_m' => 10,
                    'geocode_source' => 'synthetic_demo',
                    'verification_status' => 'verified',
                    'verified_at' => now(),
                    'is_default' => true,
                ],
            );
        });

        $this->info("Seeded {$count} synthetic online providers and one demo customer/patient/address.");
        $this->warn('DEMO ONLY: all names, phones, credentials and health fields are synthetic.');
        $this->line('Demo customer phone: +201000009999');
        $this->line('Run: php artisan homecare:seed-catalog --publish before this command if needed.');

        return self::SUCCESS;
    }
}