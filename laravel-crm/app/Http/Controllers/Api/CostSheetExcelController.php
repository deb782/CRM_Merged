<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CostSheet;
use App\Services\PaymentScheduleService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class CostSheetExcelController extends Controller
{
    public function __construct(private PaymentScheduleService $schedule) {}

    /** Download the cost sheet + payment schedule as an Excel workbook. */
    public function download(CostSheet $costSheet)
    {
        $costSheet->loadMissing(['lead:id,name,email,phone', 'plot', 'paymentPlan', 'soldBy:id,name']);
        $cvf = $costSheet->meta['cvf'] ?? null;

        $ss = new Spreadsheet();
        $s = $ss->getActiveSheet();
        $s->setTitle('Cost Sheet');
        $s->getColumnDimension('A')->setWidth(42);
        $s->getColumnDimension('B')->setWidth(20);
        $s->getColumnDimension('C')->setWidth(16);
        $s->getColumnDimension('D')->setWidth(16);

        $r = 1;
        $hdr = function ($text) use ($s, &$r) {
            $s->setCellValue("A{$r}", $text);
            $s->mergeCells("A{$r}:D{$r}");
            $s->getStyle("A{$r}")->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $s->getStyle("A{$r}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF14532D');
            $r++;
        };
        $row = function ($a, $b = '', $c = '', $d = '') use ($s, &$r) {
            $s->setCellValue("A{$r}", $a);
            $s->setCellValue("B{$r}", $b);
            $s->setCellValue("C{$r}", $c);
            $s->setCellValue("D{$r}", $d);
            $r++;
        };

        $hdr('CENTRAL VISTA FARMS — Cost Sheet');
        $row('Customer', $costSheet->lead->name ?? '—');
        $row('Contact', trim(($costSheet->lead->phone ?? '').' '.($costSheet->lead->email ?? '')));
        $row('Plot / Farm', $costSheet->plot->farm_no ?? ($costSheet->plot->number ?? '—'));
        $row('Sold by (Rep)', $costSheet->soldBy->name ?? '—');
        if ($cvf) {
            $row('Extent (sft)', $cvf['inputs']['extent_sft'], 'Rate/sft', $cvf['inputs']['rate_per_sft']);
            $row('Category', $cvf['inputs']['category'], 'PLC', $cvf['inputs']['plc_label']);
            $r++;
            $hdr('Part A — Land Value');
            $row('Basic Sale Price (BSP)', $cvf['part_a']['bsp']);
            $row('PLC', $cvf['part_a']['plc_amount']);
            $row('Land Subtotal', $cvf['part_a']['land_subtotal']);
            $r++;
            $hdr('Part B — Charges');
            $row('Component', 'Amount', 'GST');
            foreach ($cvf['part_b'] as $i) {
                $row($i['label'], $i['amount'], $i['gst']);
            }
            $row('Charges Subtotal / GST', $cvf['other_charges_subtotal'], $cvf['total_gst']);
            $r++;
            $row('Net Payable', $cvf['net_payable']);
        }
        if ($costSheet->discount_amount) {
            $row('Discount ('.$costSheet->discount_pct.'%)', -$costSheet->discount_amount);
        }
        $s->setCellValue("A{$r}", 'TOTAL PAYABLE');
        $s->setCellValue("B{$r}", (float) $costSheet->total);
        $s->getStyle("A{$r}:B{$r}")->getFont()->setBold(true);
        $r += 2;

        if ($costSheet->paymentPlan && $costSheet->paymentPlan->milestones) {
            $inst = $this->schedule->previewSchedule($costSheet->paymentPlan->milestones, (float) $costSheet->total, now()->toDateString());
            $hdr('Payment Schedule — '.$costSheet->paymentPlan->name);
            $row('Milestone', '%', 'Amount', 'Due');
            foreach ($inst as $i) {
                $row($i['label'], $i['percentage'], $i['amount'], $i['due_date'] ?? 'On event');
            }
        }

        $ref = 'CVF-CS-'.str_pad((string) $costSheet->id, 5, '0', STR_PAD_LEFT);
        $writer = new Xlsx($ss);
        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $ref.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
