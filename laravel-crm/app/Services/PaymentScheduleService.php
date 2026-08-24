<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentMilestone;
use Carbon\Carbon;

class PaymentScheduleService
{
    private array $defaultPlan = [
        ['label' => 'On Booking', 'pct' => 10],
        ['label' => 'On Agreement', 'pct' => 15],
        ['label' => 'Construction Stage 1', 'pct' => 25],
        ['label' => 'Construction Stage 2', 'pct' => 25],
        ['label' => 'On Possession', 'pct' => 25],
    ];

    public function __construct(
        private ActivityService $activity,
        private WhatsAppService $whatsapp,
        private EmailService $email,
        private PaymentService $payments,
    ) {}

    /** Derive a milestone schedule from the booking's payment plan (P). Idempotent. */
    public function generateSchedule(Booking $booking): void
    {
        if (PaymentMilestone::where('booking_id', $booking->id)->exists()) {
            $this->syncStatuses($booking);
            return;
        }
        $booking->loadMissing('costSheet.paymentPlan');
        $plan = $booking->costSheet?->paymentPlan?->milestones ?: $this->defaultPlan;
        $base = (int) $booking->deal_value;
        $interval = (int) config('integrations.payments.milestone_interval_days', 30);
        $start = $booking->token_paid_at ? Carbon::parse($booking->token_paid_at) : now();
        $possMonths = (int) config('integrations.payments.possession_months', 18);
        $possession = $start->copy()->addMonths($possMonths);

        $plan = array_values($plan);
        $count = count($plan);
        $running = 0;
        foreach ($plan as $seq => $m) {
            $pct = (float) ($m['pct'] ?? $m['percentage'] ?? 0);
            $amount = (int) round($base * $pct / 100);
            if ($seq === $count - 1) { $amount = max(0, $base - $running); } // final absorbs rounding remainder
            $running += $amount;

            $type = $m['milestone_type'] ?? null;
            if ($type === 'booking') {
                $due = $start->copy();
            } elseif ($type === 'possession') {
                $due = $possession->copy();
            } elseif ($type === 'days' && isset($m['day_offset'])) {
                $due = $start->copy()->addDays((int) $m['day_offset']);
            } else {
                $days = isset($m['days']) ? (int) $m['days'] : (isset($m['day_offset']) ? (int) $m['day_offset'] : $seq * $interval);
                $due = $start->copy()->addDays($days);
            }

            PaymentMilestone::create([
                'booking_id' => $booking->id,
                'lead_id' => $booking->lead_id,
                'cost_sheet_id' => $booking->cost_sheet_id,
                'seq' => $seq,
                'label' => $m['label'] ?? ('Milestone '.($seq + 1)),
                'pct' => $pct,
                'amount' => $amount,
                'due_at' => $due,
                'status' => 'pending',
                'reminders_sent' => [],
            ]);
        }
        if ($booking->lead) {
            $this->activity->log($booking->lead, 'system', 'Payment schedule generated ('.count($plan).' milestones)');
        }
        $this->syncStatuses($booking);
    }

    /** Non-persisting installment preview: plan milestones × net payable (final absorbs remainder). */
    public function previewSchedule(array $milestones, float $net, ?string $bookingDate = null, ?string $possessionDate = null): array
    {
        $start = $bookingDate ? Carbon::parse($bookingDate) : now();
        $possMonths = (int) config('integrations.payments.possession_months', 18);
        $possession = $possessionDate ? Carbon::parse($possessionDate) : $start->copy()->addMonths($possMonths);
        $out = []; $running = 0.0; $count = count($milestones);
        foreach (array_values($milestones) as $i => $m) {
            $pct = (float) ($m['pct'] ?? $m['percentage'] ?? 0);
            $amount = round($net * $pct / 100, 2);
            if ($i === $count - 1) { $amount = round($net - $running, 2); }
            $running = round($running + $amount, 2);
            $type = $m['milestone_type'] ?? null;
            if ($type === 'booking') $due = $start->copy();
            elseif ($type === 'possession') $due = $possession->copy();
            elseif ($type === 'days' && isset($m['day_offset'])) $due = $start->copy()->addDays((int) $m['day_offset']);
            else $due = isset($m['day_offset']) ? $start->copy()->addDays((int) $m['day_offset']) : null;
            $out[] = ['label' => $m['label'] ?? ('Milestone '.($i + 1)), 'percentage' => $pct, 'amount' => $amount, 'due_date' => $due?->toDateString(), 'milestone_type' => $type];
        }
        return $out;
    }

    public function collectedSum(Booking $booking): int
    {
        return (int) Payment::where('booking_id', $booking->id)
            ->whereIn('status', ['received', 'verified', 'reconciled'])
            ->sum('amount');
    }

    /** Allocate collected payments across milestones in order + refresh statuses (P). */
    public function syncStatuses(Booking $booking): void
    {
        $remaining = $this->collectedSum($booking);
        $milestones = PaymentMilestone::where('booking_id', $booking->id)->orderBy('seq')->get();
        foreach ($milestones as $m) {
            $alloc = min($remaining, (int) $m->amount);
            $remaining -= $alloc;
            $m->paid_amount = $alloc;
            if ($alloc >= $m->amount && $m->amount > 0) {
                $m->status = 'paid';
                $m->paid_at = $m->paid_at ?: now();
            } elseif ($alloc > 0) {
                $m->status = 'partial';
            } elseif ($m->due_at && $m->due_at->isPast()) {
                $m->status = 'overdue';
            } elseif ($m->due_at && now()->diffInDays($m->due_at, false) <= 7) {
                $m->status = 'due';
            } else {
                $m->status = 'pending';
            }
            $m->save();
        }
        $this->checkAllotment($booking);
    }

    /** O — auto-issue allotment letter once collection crosses the trigger (default 10%). */
    public function checkAllotment(Booking $booking): void
    {
        $trigger = (float) config('integrations.payments.allotment_trigger_pct', 10);
        $dealValue = max(1, (int) $booking->deal_value);
        $pctCollected = $this->collectedSum($booking) / $dealValue * 100;
        if ($pctCollected >= $trigger) {
            app(PostSalesService::class)->generateAllotment($booking);
        }
    }

    /** Record a payment against a specific milestone (P). */
    public function recordMilestonePayment(PaymentMilestone $milestone, array $data): PaymentMilestone
    {
        $booking = $milestone->booking;
        $this->payments->record($booking, [
            'type' => 'milestone',
            'amount' => (int) ($data['amount'] ?? $milestone->outstanding()),
            'method' => $data['method'] ?? 'neft',
            'reference' => $data['reference'] ?? null,
            'gateway' => 'manual',
            'meta' => ['milestone_id' => $milestone->id, 'milestone_label' => $milestone->label],
        ]);
        $milestone->forceFill([
            'received_at' => $data['received_at'] ?? now()->toDateString(),
            'received_by' => $data['received_by'] ?? \Illuminate\Support\Facades\Auth::id(),
            'notes' => $data['notes'] ?? $milestone->notes,
        ])->save();
        $this->syncStatuses($booking->fresh());
        return $milestone->fresh();
    }

    /** Undo a milestone's captured payment (reverses milestone-type payments and resets the row). */
    public function unpayMilestone(PaymentMilestone $milestone): PaymentMilestone
    {
        $booking = $milestone->booking;
        Payment::where('booking_id', $booking->id)
            ->where('type', 'milestone')
            ->where('meta->milestone_id', $milestone->id)
            ->whereIn('status', ['received', 'verified', 'reconciled'])
            ->update(['status' => 'cancelled']);
        $milestone->forceFill([
            'paid_amount' => 0,
            'status' => 'pending',
            'received_at' => null,
            'received_by' => null,
            'notes' => null,
        ])->save();
        $this->syncStatuses($booking->fresh());
        return $milestone->fresh();
    }

    /** Collections dashboard: collected vs outstanding + aging buckets (P). */
    public function collectionsDashboard(): array
    {
        $milestones = PaymentMilestone::with('booking:id,booking_ref')->get();
        $collected = (int) Payment::whereIn('status', ['received', 'verified', 'reconciled'])->sum('amount');
        $scheduled = (int) $milestones->sum('amount');
        $paid = (int) $milestones->sum('paid_amount');
        $outstanding = max(0, $scheduled - $paid);

        $buckets = ['current' => 0, '0_30' => 0, '31_60' => 0, '61_90' => 0, '90_plus' => 0];
        $overdueList = [];
        $dueSoon = [];
        foreach ($milestones as $m) {
            $out = $m->outstanding();
            if ($out <= 0) {
                continue;
            }
            if (! $m->due_at || $m->due_at->isFuture()) {
                $buckets['current'] += $out;
                if ($m->due_at && $m->due_at->lte(now()->addDays(30))) {
                    $dueSoon[] = [
                        'id' => $m->id, 'booking_ref' => $m->booking?->booking_ref, 'label' => $m->label,
                        'outstanding' => $out, 'days_to_due' => (int) now()->diffInDays($m->due_at), 'due_at' => $m->due_at,
                    ];
                }
                continue;
            }
            $days = (int) $m->due_at->diffInDays(now());
            if ($days <= 30) $buckets['0_30'] += $out;
            elseif ($days <= 60) $buckets['31_60'] += $out;
            elseif ($days <= 90) $buckets['61_90'] += $out;
            else $buckets['90_plus'] += $out;
            $overdueList[] = [
                'id' => $m->id, 'booking_ref' => $m->booking?->booking_ref, 'label' => $m->label,
                'outstanding' => $out, 'days_overdue' => $days, 'due_at' => $m->due_at,
            ];
        }

        return [
            'collected' => $collected,
            'scheduled' => $scheduled,
            'outstanding' => $outstanding,
            'aging' => $buckets,
            'overdue_milestones' => $overdueList,
            'due_soon' => $dueSoon,
        ];
    }
}
