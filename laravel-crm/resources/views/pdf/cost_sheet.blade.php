<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  * { font-family: DejaVu Sans, sans-serif; }
  body { margin: 0; color: #1f2937; font-size: 12px; }
  .bar { background: #14532d; color: #fff; padding: 22px 28px; }
  .bar h1 { margin: 0; font-size: 20px; letter-spacing: .5px; }
  .bar .sub { color: #bbf7d0; font-size: 11px; margin-top: 3px; }
  .wrap { padding: 22px 28px; }
  .ref { text-align: right; font-size: 10px; color: #6b7280; margin-bottom: 12px; }
  .grid { width: 100%; margin-bottom: 16px; }
  .grid td { padding: 3px 0; font-size: 11px; }
  .grid .k { color: #6b7280; width: 90px; }
  h2 { font-size: 12px; text-transform: uppercase; letter-spacing: .6px; color: #14532d; border-bottom: 2px solid #14532d; padding-bottom: 4px; margin: 18px 0 8px; }
  table.t { width: 100%; border-collapse: collapse; }
  table.t th { background: #f0fdf4; text-align: left; padding: 6px 8px; font-size: 10px; color: #374151; border-bottom: 1px solid #d1fae5; }
  table.t td { padding: 6px 8px; border-bottom: 1px solid #eef2f7; font-size: 11px; }
  .r { text-align: right; }
  .sub-row td { font-weight: bold; background: #f9fafb; }
  .totbox { margin-top: 14px; width: 100%; }
  .totbox td { padding: 5px 8px; font-size: 12px; }
  .totbox .grand { background: #14532d; color: #fff; font-size: 15px; font-weight: bold; }
  .muted { color: #6b7280; }
  .foot { margin-top: 26px; font-size: 9px; color: #9ca3af; border-top: 1px solid #e5e7eb; padding-top: 8px; }
</style>
</head>
<body>
  <div class="bar">
    <h1>CENTRAL VISTA FARMS</h1>
    <div class="sub">Cost Sheet &amp; Payment Schedule</div>
  </div>
  <div class="wrap">
    <div class="ref">Ref: CVF-CS-{{ str_pad($sheet->id, 5, '0', STR_PAD_LEFT) }} &nbsp;·&nbsp; {{ $generated_at }}</div>

    <table class="grid">
      <tr>
        <td class="k">Customer</td><td><strong>{{ $lead->name ?? '—' }}</strong></td>
        <td class="k">Plot / Farm</td><td><strong>{{ $plot->farm_no ?? ($plot->number ?? '—') }}</strong></td>
      </tr>
      <tr>
        <td class="k">Contact</td><td>{{ $lead->phone ?? '—' }}{{ $lead->email ? ' · '.$lead->email : '' }}</td>
        <td class="k">Extent</td><td>{{ $cvf ? number_format($cvf['inputs']['extent_sft'], 2).' sft · '.$cvf['inputs']['category'].' cat' : '—' }}</td>
      </tr>
      @if($cvf)
      <tr>
        <td class="k">Rate / sft</td><td>₹{{ number_format($cvf['inputs']['rate_per_sft'], 2) }}</td>
        <td class="k">PLC</td><td>{{ $cvf['inputs']['plc_label'] }}</td>
      </tr>
      @endif
    </table>

    @if($cvf)
      <h2>Part A — Land Value</h2>
      <table class="t">
        <tr><td>Basic Sale Price (BSP)</td><td class="r">₹{{ number_format($cvf['part_a']['bsp'], 2) }}</td></tr>
        <tr><td>Preferential Location Charge ({{ $cvf['inputs']['plc_label'] }})</td><td class="r">₹{{ number_format($cvf['part_a']['plc_amount'], 2) }}</td></tr>
        <tr class="sub-row"><td>Land Subtotal</td><td class="r">₹{{ number_format($cvf['part_a']['land_subtotal'], 2) }}</td></tr>
      </table>

      <h2>Part B — Charges</h2>
      <table class="t">
        <tr><th>Component</th><th class="r">Amount</th><th class="r">GST</th></tr>
        @foreach($cvf['part_b'] as $item)
          <tr>
            <td>{{ $item['label'] }}</td>
            <td class="r">₹{{ number_format($item['amount'], 2) }}</td>
            <td class="r muted">{{ $item['gst'] > 0 ? '₹'.number_format($item['gst'], 2) : '—' }}</td>
          </tr>
        @endforeach
        <tr class="sub-row"><td>Charges Subtotal / GST</td><td class="r">₹{{ number_format($cvf['other_charges_subtotal'], 2) }}</td><td class="r">₹{{ number_format($cvf['total_gst'], 2) }}</td></tr>
      </table>

      <table class="totbox">
        <tr><td class="r">Net Payable</td><td class="r" style="width:180px">₹{{ number_format($cvf['net_payable'], 2) }}</td></tr>
        @if($sheet->discount_amount)
        <tr><td class="r">Discount ({{ $sheet->discount_pct }}%)</td><td class="r">− ₹{{ number_format($sheet->discount_amount, 2) }}</td></tr>
        @endif
        <tr><td class="r grand">Total Payable</td><td class="r grand">₹{{ number_format($payable, 2) }}</td></tr>
      </table>
    @else
      <h2>Cost Summary</h2>
      <table class="t">
        <tr><td>Base Price</td><td class="r">₹{{ number_format($sheet->base_price, 2) }}</td></tr>
        <tr><td>GST ({{ $sheet->gst_rate }}%)</td><td class="r">₹{{ number_format($sheet->gst_amount, 2) }}</td></tr>
        <tr><td>Registration</td><td class="r">₹{{ number_format($sheet->registration_charges, 2) }}</td></tr>
        <tr><td>Maintenance / Other</td><td class="r">₹{{ number_format($sheet->maintenance_charges + $sheet->other_charges, 2) }}</td></tr>
        <tr class="sub-row"><td>Total Payable</td><td class="r">₹{{ number_format($payable, 2) }}</td></tr>
      </table>
    @endif

    @if(count($installments))
      <h2>Payment Schedule — {{ $plan->name ?? '' }}</h2>
      <table class="t">
        <tr><th>Milestone</th><th class="r">%</th><th class="r">Amount</th><th>Due</th></tr>
        @foreach($installments as $i)
          <tr>
            <td>{{ $i['label'] }}</td>
            <td class="r">{{ rtrim(rtrim(number_format($i['percentage'], 2), '0'), '.') }}%</td>
            <td class="r">₹{{ number_format($i['amount'], 2) }}</td>
            <td class="muted">{{ $i['due_date'] ?? 'On event' }}</td>
          </tr>
        @endforeach
      </table>
    @endif

    <div class="foot">
      This cost sheet is indicative and subject to the terms of the Agreement to Sell. Taxes/charges as applicable at the time of payment.
      Generated by Central Vista Farms CRM.
    </div>
  </div>
</body>
</html>
