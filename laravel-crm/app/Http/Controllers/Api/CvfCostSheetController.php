<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentPlan;
use App\Models\Plot;
use App\Services\CostSheetService;
use App\Services\PaymentScheduleService;
use Illuminate\Http\Request;

class CvfCostSheetController extends Controller
{
    public function __construct(
        private CostSheetService $costSheet,
        private PaymentScheduleService $schedule,
    ) {}

    /** Active users available as Post-Sales Rep / "Sold by". */
    public function reps()
    {
        return response()->json(['reps' => \App\Models\User::where('is_active', true)->orderBy('name')->get(['id', 'name'])]);
    }

    /** CVF inventory list (plots with extent), with an indicative net payable at default rate. */
    public function plots(Request $request)
    {
        $q = Plot::whereNotNull('extent_sft')->orderBy('farm_no');
        if ($request->filled('status')) { $q->where('status', $request->query('status')); }
        if ($request->filled('category')) { $q->where('category', $request->query('category')); }
        $plots = $q->get()->map(function (Plot $p) {
            $cvf = $this->costSheet->computeCvf((float) $p->extent_sft, CostSheetService::DEFAULT_RATE, $p->plc_type ?? 'none', (float) $p->club_membership);
            return [
                'id' => $p->id, 'farm_no' => $p->farm_no, 'extent_sft' => (float) $p->extent_sft,
                'category' => $p->category, 'plc_type' => $p->plc_type, 'plc_label' => CostSheetService::PLC_LABELS[$p->plc_type] ?? 'None',
                'club_membership' => (float) $p->club_membership, 'status' => $p->status,
                'indicative_net_payable' => $cvf['net_payable'],
            ];
        });
        return response()->json(['plots' => $plots, 'default_rate' => CostSheetService::DEFAULT_RATE, 'total' => $plots->count()]);
    }

    /** Live CVF cost-sheet + payment-schedule preview (no persistence). */
    public function preview(Request $request)
    {
        $data = $request->validate([
            'plot_id' => 'required|exists:plots,id',
            'rate_per_sft' => 'nullable|numeric|min:1',
            'plc_type' => 'nullable|in:none,east,corner,cv_facing,two_or_more',
            'club_membership' => 'nullable|numeric|min:0',
            'payment_plan_id' => 'nullable|exists:payment_plans,id',
            'booking_date' => 'nullable|date',
            'possession_date' => 'nullable|date',
            'discount_pct' => 'nullable|numeric|min:0|max:100',
        ]);

        $plot = Plot::findOrFail($data['plot_id']);
        $rate = $data['rate_per_sft'] ?? CostSheetService::DEFAULT_RATE;
        $plc = $data['plc_type'] ?? $plot->plc_type ?? 'none';
        $club = $data['club_membership'] ?? $plot->club_membership ?? 0;

        $sheet = $this->costSheet->computeCvf((float) $plot->extent_sft, (float) $rate, $plc, (float) $club);
        $net = $sheet['net_payable'];
        $discountPct = (float) ($data['discount_pct'] ?? 0);
        $discountAmt = round($net * $discountPct / 100, 2);
        $payable = round($net - $discountAmt, 2);

        $installments = []; $plan = null;
        if (! empty($data['payment_plan_id'])) {
            $plan = PaymentPlan::find($data['payment_plan_id']);
            if ($plan) {
                $installments = $this->schedule->previewSchedule($plan->milestones ?? [], $payable, $data['booking_date'] ?? null, $data['possession_date'] ?? null);
            }
        }

        return response()->json([
            'plot' => $plot,
            'payment_plan' => $plan,
            'cost_sheet' => $sheet,
            'discount_pct' => $discountPct,
            'discount_amount' => $discountAmt,
            'net_payable' => $net,
            'payable' => $payable,
            'installments' => $installments,
        ]);
    }
}
