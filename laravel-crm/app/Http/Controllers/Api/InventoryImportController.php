<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plot;
use App\Models\Project;
use App\Services\CostSheetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class InventoryImportController extends Controller
{
    public function __construct(private CostSheetService $costSheet) {}

    /** Import the CVF plot inventory from an Excel/CSV sheet (FARM# + EXTENT + PLC columns). */
    public function import(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv|max:10240']);

        $projectId = (int) ($request->input('project_id') ?: optional(Project::where('name', 'Central Vista Farms')->first())->id);

        $path = $request->file('file')->getRealPath();
        $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, true, false, false);

        $headerIdx = null;
        foreach ($rows as $idx => $row) {
            $joined = strtoupper(implode('|', array_map(fn ($c) => (string) $c, $row)));
            if (str_contains($joined, 'FARM') && str_contains($joined, 'EXTENT')) { $headerIdx = $idx; break; }
        }
        if ($headerIdx === null) {
            return response()->json(['message' => 'Could not find a header row with FARM# and EXTENT (SFT).'], 422);
        }

        $col = $this->mapColumns($rows[$headerIdx]);
        if (! isset($col['farm'], $col['extent'])) {
            return response()->json(['message' => 'FARM# and EXTENT columns are required in the sheet.'], 422);
        }

        $created = 0; $updated = 0; $skipped = 0; $emptyStreak = 0;

        DB::transaction(function () use ($rows, $headerIdx, $col, $projectId, &$created, &$updated, &$skipped, &$emptyStreak) {
            for ($i = $headerIdx + 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                $isBlank = count(array_filter($row, fn ($c) => trim((string) $c) !== '')) === 0;
                if ($isBlank) { if (++$emptyStreak >= 25) break; continue; }
                $emptyStreak = 0;

                $farmRaw = $row[$col['farm']] ?? null;
                $extentRaw = $row[$col['extent']] ?? null;
                if (! is_numeric($farmRaw) || ! is_numeric($extentRaw)) { $skipped++; continue; }
                $farm = (int) $farmRaw; $extent = (float) $extentRaw;
                if ($extent <= 0) { $skipped++; continue; }

                $plc = 'none';
                $val = fn ($k) => isset($col[$k]) ? (float) ($row[$col[$k]] ?? 0) : 0;
                if ($val('two')) $plc = 'two_or_more';
                elseif ($val('cv')) $plc = 'cv_facing';
                elseif ($val('corner')) $plc = 'corner';
                elseif ($val('east')) $plc = 'east';

                $club = isset($col['club']) && is_numeric($row[$col['club']] ?? null) ? (float) $row[$col['club']] : null;
                $remarks = isset($col['remarks']) ? (string) ($row[$col['remarks']] ?? '') : null;
                $category = $this->costSheet->categoryForExtent($extent);

                $payload = ['extent_sft' => $extent, 'category' => $category, 'plc_type' => $plc];
                if ($club !== null) $payload['club_membership'] = $club;
                if ($remarks) $payload['meta'] = ['remarks' => $remarks];

                $existing = Plot::where('farm_no', $farm)->first();
                if ($existing) {
                    $existing->update($payload);
                    $updated++;
                } else {
                    Plot::create(array_merge($payload, [
                        'project_id' => $projectId,
                        'farm_no' => $farm,
                        'number' => (string) $farm,
                        'club_membership' => $club ?? 0,
                        'status' => 'available',
                    ]));
                    $created++;
                }
            }
        });

        return response()->json([
            'message' => 'Import complete.',
            'created' => $created, 'updated' => $updated, 'skipped' => $skipped,
            'total_plots' => Plot::whereNotNull('extent_sft')->count(),
        ]);
    }

    private function mapColumns(array $header): array
    {
        $map = [];
        foreach ($header as $idx => $name) {
            $n = strtoupper(trim((string) $name));
            if ($n === '') continue;
            if (! isset($map['farm']) && str_contains($n, 'FARM')) $map['farm'] = $idx;
            elseif (! isset($map['extent']) && str_contains($n, 'EXTENT')) $map['extent'] = $idx;
            elseif (! isset($map['east']) && str_contains($n, 'EAST')) $map['east'] = $idx;
            elseif (! isset($map['corner']) && str_contains($n, 'CORNER')) $map['corner'] = $idx;
            elseif (! isset($map['cv']) && (str_contains($n, 'CV FACING') || str_contains($n, 'CV '))) $map['cv'] = $idx;
            elseif (! isset($map['two']) && (str_contains($n, '2 OR MORE') || str_contains($n, '2 PLC'))) $map['two'] = $idx;
            elseif (! isset($map['club']) && str_contains($n, 'CLUB')) $map['club'] = $idx;
            elseif (! isset($map['remarks']) && str_contains($n, 'REMARK')) $map['remarks'] = $idx;
        }
        return $map;
    }
}
