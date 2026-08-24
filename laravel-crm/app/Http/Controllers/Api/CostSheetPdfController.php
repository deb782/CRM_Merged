<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CostSheet;
use App\Services\PaymentScheduleService;
use Barryvdh\DomPDF\Facade\Pdf;

class CostSheetPdfController extends Controller
{
    public function __construct(private PaymentScheduleService $schedule) {}

    /** Authenticated download (BDM/staff). */
    public function download(CostSheet $costSheet)
    {
        return $this->build($costSheet)->download($this->ref($costSheet).'.pdf');
    }

    /** Public, token-based inline view — the link sent to the customer over WhatsApp/email. */
    public function publicDownload(string $token)
    {
        $costSheet = CostSheet::where('share_token', $token)->firstOrFail();
        return $this->build($costSheet)->stream($this->ref($costSheet).'.pdf');
    }

    private function ref(CostSheet $costSheet): string
    {
        return 'CVF-CS-'.str_pad((string) $costSheet->id, 5, '0', STR_PAD_LEFT);
    }

    private function build(CostSheet $costSheet)
    {
        $costSheet->loadMissing(['lead:id,name,email,phone', 'plot', 'paymentPlan', 'project:id,name', 'soldBy:id,name']);

        $payable = (float) $costSheet->total;
        $installments = [];
        if ($costSheet->paymentPlan && $costSheet->paymentPlan->milestones) {
            $installments = $this->schedule->previewSchedule($costSheet->paymentPlan->milestones, $payable, now()->toDateString());
        }

        return Pdf::loadView('pdf.cost_sheet', [
            'sheet' => $costSheet,
            'cvf' => $costSheet->meta['cvf'] ?? null,
            'lead' => $costSheet->lead,
            'plot' => $costSheet->plot,
            'plan' => $costSheet->paymentPlan,
            'installments' => $installments,
            'payable' => $payable,
            'generated_at' => now()->format('d M Y, h:i A'),
        ])->setPaper('a4');
    }
}
