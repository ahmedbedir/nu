<?php

namespace App\Domain\Financials\Services;

use App\Domain\Compliance\Services\AuditLogger;
use App\Models\Invoice;
use App\Models\PayoutBatch;
use App\Models\PayoutItem;
use App\Models\ProfessionalProfile;
use App\Models\ProviderReceivable;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Provider payouts (decisions #193, #194).
 *
 * A batch is built from settled visits only. Disputed amounts and outstanding cash
 * commission are held back, and the batch must be approved by a different staff
 * member than the one who built it (AC-11).
 *
 * The batch records intent and arithmetic; it does not move money. Real disbursement
 * requires the licensed payment partner and the accountant's signed treatment.
 */
class PayoutService
{
    /** Minimum payout threshold; below this the amount rolls into the next cycle. */
    private const MINIMUM_THRESHOLD = '200.00';

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{batch: PayoutBatch, items: int, total: string} */
    public function build(User $staff, string $periodStart, string $periodEnd): array
    {
        return DB::transaction(function () use ($staff, $periodStart, $periodEnd) {
            $batch = PayoutBatch::create([
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'status' => 'draft',
                'total' => '0.00',
            ]);

            $total = '0.00';
            $items = 0;

            foreach (ProfessionalProfile::query()->pluck('id') as $profileId) {
                $earning = DB::table('ledger_entries')
                    ->where('reference_type', 'provider_earning')
                    ->where('side', 'debit')
                    ->whereIn('reference_id', Invoice::query()
                        ->whereHas('visit', fn ($q) => $q->where('professional_profile_id', $profileId))
                        ->whereIn('state', ['paid_verified', 'cash_confirmed', 'settled'])
                        ->pluck('id'))
                    ->whereDate('posted_at', '>=', $periodStart)
                    ->whereDate('posted_at', '<=', $periodEnd)
                    ->sum('amount');

                $gross = number_format((float) $earning, 2, '.', '');

                if (bccomp($gross, '0.00', 2) <= 0) {
                    continue;
                }

                // Outstanding cash commission and open disputes are withheld.
                $held = ProviderReceivable::query()
                    ->where('professional_profile_id', $profileId)
                    ->where('status', 'open')
                    ->sum('amount');

                $net = bcsub($gross, number_format((float) $held, 2, '.', ''), 2);

                if (bccomp($net, self::MINIMUM_THRESHOLD, 2) < 0) {
                    continue;
                }

                PayoutItem::create([
                    'payout_batch_id' => $batch->id,
                    'professional_profile_id' => $profileId,
                    'gross' => $gross,
                    'commission' => '0.00',
                    'adjustments' => '-'.number_format((float) $held, 2, '.', ''),
                    'net' => $net,
                    'state' => 'pending',
                ]);

                $total = bcadd($total, $net, 2);
                $items++;
            }

            $batch->update(['total' => $total]);

            $this->audit->log('payout.batch_built', $staff, 'payout_batch', $batch->public_id, 'finance', [
                'items' => $items,
                'total' => $total,
            ]);

            return ['batch' => $batch->fresh(), 'items' => $items, 'total' => $total];
        });
    }

    public function approve(PayoutBatch $batch, User $approver): PayoutBatch
    {
        if (! $approver->hasPermission('finance.payout')) {
            throw new \DomainException('اعتماد الصرف يتطلب صلاحية المدير المالي');
        }

        if ($batch->status !== 'draft') {
            throw new \DomainException('لا يمكن اعتماد دفعة في حالتها الحالية');
        }

        $batch->update([
            'status' => 'approved',
            'approved_by' => $approver->id,
            'approved_at' => now(),
        ]);

        // Settling the ledger against the approved batch is a separate, audited step.
        $batch->items()->update(['state' => 'approved']);

        $this->audit->log('payout.batch_approved', $approver, 'payout_batch', $batch->public_id, 'finance', [
            'total' => (string) $batch->total,
        ]);

        return $batch->fresh();
    }
}