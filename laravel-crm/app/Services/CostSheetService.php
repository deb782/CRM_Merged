<?php

namespace App\Services;

use App\Models\CostSheet;
use App\Models\DiscountApproval;
use App\Models\Lead;
use App\Models\PaymentPlan;
use App\Models\Plot;
use App\Models\Proposal;
use App\Models\Task;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class CostSheetService
{
    public function __construct(
        private ActivityService $activity,
        private EmailService $email,
        private WhatsAppService $whatsapp,
    ) {}

    // ---- CVF pricing engine constants (authoritative) ----
    const LEGAL_FEE = 20000;
    const ELECTRICITY = 125000;
    const KHATA = 60000;
    const IFMS = 100000;
    const SINKING_FUND = 100000;
    const GST_RATE = 0.18;
    const STAMP_DUTY_RATE = 0.075;
    const MAINTENANCE_PER_SFT = 24;   // ₹1/sft/month × 24 months
    const DEFAULT_RATE = 850;
    const PLC_RATES = ['none' => 0.0, 'east' => 0.03, 'corner' => 0.05, 'cv_facing' => 0.05, 'two_or_more' => 0.075];
    const PLC_LABELS = ['none' => 'None', 'east' => 'East Facing (3% of BSP)', 'corner' => 'Corner (5% of BSP)', 'cv_facing' => 'Central Vista Facing (5% of BSP)', 'two_or_more' => '2 PLCs or more (7.5% of BSP)'];

    public function categoryForExtent(float $extent): string
    {
        if ($extent < 7500) return '7000';
        if ($extent <= 9000) return '8000';
        return '10000';
    }

    /** CVF cost-sheet breakdown for a plot: BSP = extent × rate, + PLC + Part-B charges + GST. */
    public function computeCvf(float $extent, float $rate, string $plcType, float $clubMembership): array
    {
        $plcRate = self::PLC_RATES[$plcType] ?? 0.0;
        $bsp = round($extent * $rate, 2);
        $plc = round($bsp * $plcRate, 2);
        $landSubtotal = round($bsp + $plc, 2);

        $legalGst = round(self::LEGAL_FEE * self::GST_RATE, 2);
        $elecGst = round(self::ELECTRICITY * self::GST_RATE, 2);
        $khataGst = round(self::KHATA * self::GST_RATE, 2);
        $maintenance = round($extent * self::MAINTENANCE_PER_SFT, 2);
        $maintenanceGst = round($maintenance * self::GST_RATE, 2);
        $stampDuty = round($bsp * self::STAMP_DUTY_RATE, 2);
        $clubGst = round($clubMembership * self::GST_RATE, 2);

        $partB = [
            ['key' => 'legal', 'label' => 'Legal Documentation Fee', 'amount' => (float) self::LEGAL_FEE, 'gst' => $legalGst],
            ['key' => 'electricity', 'label' => 'Electricity Infrastructure Charges', 'amount' => (float) self::ELECTRICITY, 'gst' => $elecGst],
            ['key' => 'khata', 'label' => 'Khata & Registration Charges', 'amount' => (float) self::KHATA, 'gst' => $khataGst],
            ['key' => 'maintenance', 'label' => '2 Years Advance Maintenance @ ₹1/sft', 'amount' => $maintenance, 'gst' => $maintenanceGst],
            ['key' => 'ifms', 'label' => 'Interest Free Maintenance Advance', 'amount' => (float) self::IFMS, 'gst' => 0.0],
            ['key' => 'sinking', 'label' => 'Sinking Fund', 'amount' => (float) self::SINKING_FUND, 'gst' => 0.0],
            ['key' => 'stamp_duty', 'label' => 'Stamp Duty @ 7.5%', 'amount' => $stampDuty, 'gst' => 0.0],
            ['key' => 'club', 'label' => 'Club Membership', 'amount' => $clubMembership, 'gst' => $clubGst],
        ];

        $otherChargesSubtotal = 0.0; $totalGst = 0.0;
        foreach ($partB as $item) { $otherChargesSubtotal += $item['amount']; $totalGst += $item['gst']; }
        $otherChargesSubtotal = round($otherChargesSubtotal, 2);
        $totalGst = round($totalGst, 2);
        $netPayable = round($landSubtotal + $otherChargesSubtotal + $totalGst, 2);

        return [
            'inputs' => ['extent_sft' => $extent, 'rate_per_sft' => $rate, 'plc_type' => $plcType, 'plc_label' => self::PLC_LABELS[$plcType] ?? 'None', 'category' => $this->categoryForExtent($extent), 'club_membership' => $clubMembership],
            'part_a' => ['bsp' => $bsp, 'plc_rate' => $plcRate, 'plc_amount' => $plc, 'land_subtotal' => $landSubtotal],
            'part_b' => $partB,
            'other_charges_subtotal' => $otherChargesSubtotal,
            'total_gst' => $totalGst,
            'net_payable' => $netPayable,
        ];
    }

    /** Compute charges + discount band, persist, and trigger approval workflow (L1.1, L1.3). */
    public function create(Lead $lead, array $data): CostSheet
    {
        $plot = ! empty($data['plot_id']) ? Plot::find($data['plot_id']) : null;
        $cvf = null;
        $otherLabel = $data['other_label'] ?? null;

        if ($plot && $plot->extent_sft) {
            // CVF pricing engine.
            $rate = (float) ($data['rate_per_sft'] ?? self::DEFAULT_RATE);
            $plcType = $data['plc_type'] ?? $plot->plc_type ?? 'none';
            $club = (float) ($data['club_membership'] ?? $plot->club_membership ?? 0);
            $cvf = $this->computeCvf((float) $plot->extent_sft, $rate, $plcType, $club);

            $base = (int) round($cvf['part_a']['bsp']);
            $gstRate = self::GST_RATE * 100;
            $gst = (int) round($cvf['total_gst']);
            $maintenance = (int) round(collect($cvf['part_b'])->firstWhere('key', 'maintenance')['amount'] ?? 0);
            $registration = 0;
            $other = (int) round($cvf['part_a']['plc_amount'] + $cvf['other_charges_subtotal'] - $maintenance);
            $otherLabel = 'PLC + statutory & society charges';
            $subtotalPre = (int) round($cvf['net_payable']);
        } else {
            $base = (int) ($data['base_price'] ?? 0);
            if (! $base && $plot) {
                $base = (int) ($plot->price ?? 0);
            }
            $gstRate = isset($data['gst_rate']) ? (float) $data['gst_rate'] : 5.0;
            $gst = (int) round($base * $gstRate / 100);
            $registration = (int) ($data['registration_charges'] ?? round($base * 0.01));
            $maintenance = (int) ($data['maintenance_charges'] ?? 0);
            $other = (int) ($data['other_charges'] ?? 0);
            $subtotalPre = $base + $gst + $registration + $maintenance + $other;
        }

        $discountBaseFor = $subtotalPre;
        $discountPct = (float) ($data['discount_pct'] ?? 0);
        $discountAmt = $discountPct > 0 ? (int) round($discountBaseFor * $discountPct / 100) : (int) ($data['discount_amount'] ?? 0);
        if ($discountAmt > 0 && $discountPct == 0 && $discountBaseFor > 0) {
            $discountPct = round($discountAmt / $discountBaseFor * 100, 2);
        }

        [$band, $status] = $this->band($discountPct);

        $subtotal = $subtotalPre;
        $total = max(0, $subtotal - $discountAmt);

        $meta = $data['meta'] ?? [];
        if ($cvf) { $meta['cvf'] = $cvf; }

        $sheet = CostSheet::create([
            'lead_id' => $lead->id,
            'project_id' => $data['project_id'] ?? $lead->project_id,
            'plot_id' => $data['plot_id'] ?? null,
            'payment_plan_id' => $data['payment_plan_id'] ?? null,
            'created_by' => Auth::id(),
            'sold_by' => $data['sold_by'] ?? Auth::id(),
            'base_price' => $base,
            'gst_rate' => $gstRate,
            'gst_amount' => $gst,
            'registration_charges' => $registration,
            'maintenance_charges' => $maintenance,
            'other_charges' => $other,
            'other_label' => $otherLabel,
            'discount_pct' => $discountPct,
            'discount_amount' => $discountAmt,
            'discount_reason' => $data['discount_reason'] ?? null,
            'discount_band' => $band,
            'discount_status' => $status,
            'subtotal' => $subtotal,
            'total' => $total,
            'status' => 'draft',
            'meta' => $meta,
        ]);

        // Discount > 5% requires manager approval (L1.3 / R4.1)
        if (in_array($band, ['over_5', 'over_10'])) {
            DiscountApproval::create([
                'cost_sheet_id' => $sheet->id,
                'lead_id' => $lead->id,
                'requested_by' => Auth::id(),
                'discount_pct' => $discountPct,
                'discount_amount' => $discountAmt,
                'band' => $band,
                'reason' => $data['discount_reason'] ?? null,
                'status' => 'pending',
            ]);
            Task::create([
                'lead_id' => $lead->id,
                'assigned_to' => $lead->owner_id,
                'title' => "Approve discount {$discountPct}% for {$lead->name}",
                'type' => 'escalation',
                'due_at' => now()->addHours(8),
                'priority' => 'high',
                'escalated' => true,
                'meta' => ['cost_sheet_id' => $sheet->id],
            ]);
            $this->activity->log($lead, 'system', "Discount {$discountPct}% requested — pending manager approval");
        } else {
            $this->activity->log($lead, 'note', "Cost sheet created · total ₹".\App\Support\Money::group($total));
        }

        return $sheet->fresh(['plot', 'paymentPlan', 'approvals']);
    }

    private function band(float $pct): array
    {
        if ($pct <= 0) return ['none', 'none'];
        if ($pct <= 5) return ['within_5', 'approved']; // auto-approved
        if ($pct <= 10) return ['over_5', 'pending'];
        return ['over_10', 'pending'];
    }

    /** Manager decision on a discount request (L1.3). */
    public function decide(DiscountApproval $approval, string $decision, ?string $note, ?float $counterPct): DiscountApproval
    {
        $sheet = $approval->costSheet;
        $approval->status = $decision; // approved|rejected|counter
        $approval->decision_note = $note;
        $approval->counter_pct = $counterPct;
        $approval->decided_by = Auth::id();
        $approval->decided_at = now();
        $approval->save();

        if ($decision === 'approved') {
            $sheet->update(['discount_status' => 'approved', 'approved_by' => Auth::id()]);
            if ($sheet->lead && $sheet->lead->email) {
                $this->email->send($sheet->lead, 'Your special offer is approved', "Good news! A discount of {$sheet->discount_pct}% has been approved on your selected unit.");
            }
        } elseif ($decision === 'counter' && $counterPct !== null) {
            $base = $sheet->base_price;
            $amt = (int) round($base * $counterPct / 100);
            $sheet->update([
                'discount_pct' => $counterPct,
                'discount_amount' => $amt,
                'discount_status' => 'approved',
                'discount_band' => $counterPct <= 5 ? 'within_5' : ($counterPct <= 10 ? 'over_5' : 'over_10'),
                'approved_by' => Auth::id(),
                'total' => max(0, $sheet->subtotal - $amt),
            ]);
        } else {
            $sheet->update(['discount_status' => 'rejected']);
        }

        $this->activity->log($sheet->lead, 'system', "Discount request {$decision}".($note ? ": {$note}" : ''));
        return $approval->fresh();
    }

    public function selectPlan(CostSheet $sheet, int $planId): CostSheet
    {
        $sheet->update(['payment_plan_id' => $planId]);
        return $sheet->fresh('paymentPlan');
    }

    /** Share cost sheet via email + WhatsApp (L1.1). */
    public function share(CostSheet $sheet): CostSheet
    {
        $lead = $sheet->lead;
        if (! $sheet->share_token) {
            $sheet->update(['share_token' => \Illuminate\Support\Str::random(40)]);
        }
        $pdfUrl = $this->publicPdfUrl($sheet);

        $summary = "Base ₹".\App\Support\Money::group($sheet->base_price).", GST ₹".\App\Support\Money::group($sheet->gst_amount).
            ", Reg ₹".\App\Support\Money::group($sheet->registration_charges).
            ($sheet->discount_amount ? ", Discount ₹".\App\Support\Money::group($sheet->discount_amount) : '').
            " — Total ₹".\App\Support\Money::group($sheet->total);

        $this->whatsapp->send($lead, "Here is your cost sheet: {$summary}\n\n📄 Download your detailed cost sheet & payment schedule (PDF): {$pdfUrl}");
        if ($lead->email) {
            $this->email->send($lead, 'Your cost sheet', "Hi {$lead->name},<br><br>{$summary}<br><br>📄 Download your detailed cost sheet &amp; payment schedule (PDF): <a href=\"{$pdfUrl}\">{$pdfUrl}</a><br><br>Reply to proceed with booking.");
        }
        $sheet->update(['status' => 'shared']);
        // Inventory: hold the plot when its cost sheet is shared with the customer.
        if ($sheet->plot_id) {
            $plot = Plot::find($sheet->plot_id);
            if ($plot && in_array($plot->status, ['available', 'held'])) {
                $plot->update(['status' => 'held', 'held_by_lead_id' => $lead->id, 'hold_expires_at' => now()->addDays(7)]);
            }
        }
        $this->activity->log($lead, 'note', 'Cost sheet shared', $summary.' · PDF: '.$pdfUrl);
        return $sheet->fresh();
    }

    /** Host-aware public PDF link (uses the /crm-api proxy prefix on the preview host, /api on live). */
    private function publicPdfUrl(CostSheet $sheet): string
    {
        $base = rtrim(config('app.url'), '/');
        $prefix = str_contains($base, 'emergentagent') ? '/crm-api/v1' : '/api/v1';
        return $base.$prefix.'/public/cost-sheet/'.$sheet->share_token.'/pdf';
    }

    /** Generate a formal proposal with reference number (L1.4). */
    public function generateProposal(CostSheet $sheet): Proposal
    {
        $lead = $sheet->lead->fresh('project');
        $sheet->loadMissing('plot', 'paymentPlan', 'project');

        if (in_array($sheet->discount_band, ['over_5', 'over_10']) && $sheet->discount_status !== 'approved') {
            abort(422, 'Discount pending manager approval — cannot generate proposal yet.');
        }

        $ref = 'PROP-'.now()->format('Ymd').'-'.strtoupper(Str::random(4));
        $proposal = Proposal::create([
            'lead_id' => $lead->id,
            'cost_sheet_id' => $sheet->id,
            'reference_no' => $ref,
            'snapshot' => [
                'project' => optional($sheet->project)->name,
                'unit' => optional($sheet->plot)->number,
                'unit_type' => optional($sheet->plot)->unit_type,
                'carpet_area' => optional($sheet->plot)->carpet_area,
                'base_price' => $sheet->base_price,
                'gst' => $sheet->gst_amount,
                'registration' => $sheet->registration_charges,
                'maintenance' => $sheet->maintenance_charges,
                'discount' => $sheet->discount_amount,
                'total' => $sheet->total,
            ],
            'payment_plan_snapshot' => $sheet->paymentPlan ? [
                'name' => $sheet->paymentPlan->name,
                'milestones' => $sheet->paymentPlan->milestones,
            ] : null,
            'status' => 'draft',
        ]);

        $this->activity->log($lead, 'note', "Proposal generated · {$ref}");
        return $proposal;
    }

    public function sendProposal(Proposal $proposal): Proposal
    {
        $lead = $proposal->lead;
        $this->whatsapp->send($lead, "Your formal proposal {$proposal->reference_no} is ready. Total ₹".\App\Support\Money::group($proposal->snapshot['total'] ?? 0).". Tap to confirm and proceed with booking.");
        if ($lead->email) {
            $this->email->send($lead, "Proposal {$proposal->reference_no}", "Hi {$lead->name},\n\nPlease find your proposal {$proposal->reference_no}. Confirm to proceed with booking.");
        }
        $proposal->update(['status' => 'sent', 'sent_at' => now()]);
        $this->activity->log($lead, 'note', "Proposal {$proposal->reference_no} sent");
        return $proposal->fresh();
    }

    public function captureConsent(Proposal $proposal, string $name): Proposal
    {
        $proposal->update(['consent_captured' => true, 'consent_name' => $name, 'consent_at' => now(), 'status' => 'accepted']);
        $this->activity->log($proposal->lead, 'system', "Proposal {$proposal->reference_no} accepted — consent by {$name}");
        return $proposal->fresh();
    }
}
