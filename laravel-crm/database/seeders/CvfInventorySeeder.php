<?php

namespace Database\Seeders;

use App\Models\PaymentPlan;
use App\Models\Plot;
use App\Models\Project;
use Illuminate\Database\Seeder;

class CvfInventorySeeder extends Seeder
{
    public function run(): void
    {
        // 1) Central Vista Farms project
        $project = Project::firstOrCreate(
            ['name' => 'Central Vista Farms'],
            ['code' => 'CVF', 'project_type' => 'plots', 'status' => 'active']
        );

        // 2) CVF time-linked payment plans (replace legacy plans)
        PaymentPlan::query()->update(['active' => false]);

        $plan7000 = [
            ['label' => 'On the Date of Booking', 'pct' => 10, 'day_offset' => 0, 'milestone_type' => 'booking'],
            ['label' => 'On Agreement To Sell & Construction Agreement', 'pct' => 20, 'day_offset' => 30, 'milestone_type' => 'days'],
            ['label' => 'Instalment 1', 'pct' => 10, 'day_offset' => 60, 'milestone_type' => 'days'],
            ['label' => 'Instalment 2', 'pct' => 20, 'day_offset' => 120, 'milestone_type' => 'days'],
            ['label' => 'Instalment 3', 'pct' => 10, 'day_offset' => 180, 'milestone_type' => 'days'],
            ['label' => 'Instalment 4', 'pct' => 20, 'day_offset' => 240, 'milestone_type' => 'days'],
            ['label' => 'On Offer of Possession', 'pct' => 10, 'day_offset' => null, 'milestone_type' => 'possession'],
        ];
        $planLarge = [
            ['label' => 'On the Date of Booking', 'pct' => 10, 'day_offset' => 0, 'milestone_type' => 'booking'],
            ['label' => 'On Agreement To Sell & Construction Agreement', 'pct' => 20, 'day_offset' => 30, 'milestone_type' => 'days'],
            ['label' => 'Instalment 1', 'pct' => 10, 'day_offset' => 60, 'milestone_type' => 'days'],
            ['label' => 'Instalment 2', 'pct' => 10, 'day_offset' => 120, 'milestone_type' => 'days'],
            ['label' => 'Instalment 3', 'pct' => 10, 'day_offset' => 180, 'milestone_type' => 'days'],
            ['label' => 'Instalment 4', 'pct' => 10, 'day_offset' => 240, 'milestone_type' => 'days'],
            ['label' => 'Instalment 5', 'pct' => 10, 'day_offset' => 300, 'milestone_type' => 'days'],
            ['label' => 'Instalment 6', 'pct' => 10, 'day_offset' => 360, 'milestone_type' => 'days'],
            ['label' => 'On Offer of Possession', 'pct' => 10, 'day_offset' => null, 'milestone_type' => 'possession'],
        ];
        $plans = [
            ['name' => 'Time Linked Plan - 7000 sqft', 'code' => 'CVF-TLP-7000', 'category' => '7000', 'milestones' => $plan7000],
            ['name' => 'Time Linked Plan - 8000 sqft', 'code' => 'CVF-TLP-8000', 'category' => '8000', 'milestones' => $planLarge],
            ['name' => 'Time Linked Plan - 10000 sqft', 'code' => 'CVF-TLP-10000', 'category' => '10000', 'milestones' => $planLarge],
        ];
        foreach ($plans as $p) {
            PaymentPlan::updateOrCreate(
                ['code' => $p['code']],
                ['name' => $p['name'], 'description' => 'CVF time-linked construction plan ('.$p['category'].' sqft).', 'milestones' => $p['milestones'], 'active' => true]
            );
        }

        // 3) Seed 47 CVF farm plots
        $plots = [
            [32, 7911.5, '8000', 'two_or_more', 500000], [38, 8096.0, '8000', 'cv_facing', 600000],
            [40, 8146.0, '8000', 'corner', 600000], [41, 8096.0, '8000', 'none', 600000],
            [42, 8096.0, '8000', 'none', 600000], [43, 8096.0, '8000', 'corner', 600000],
            [44, 7104.6, '7000', 'two_or_more', 500000], [45, 7101.85, '7000', 'cv_facing', 500000],
            [46, 7095.35, '7000', 'none', 500000], [47, 7096.54, '7000', 'none', 500000],
            [48, 7101.3, '7000', 'none', 500000], [53, 7134.0, '7000', 'none', 500000],
            [54, 7143.6, '7000', 'corner', 500000], [55, 7156.2, '7000', 'corner', 500000],
            [56, 7155.0, '7000', 'none', 500000], [57, 7147.0, '7000', 'none', 500000],
            [58, 7132.8, '7000', 'none', 500000], [59, 7127.5, '7000', 'none', 500000],
            [60, 7117.85, '7000', 'none', 500000], [61, 7098.25, '7000', 'corner', 500000],
            [62, 6708.0, '7000', 'corner', 500000], [63, 7138.25, '7000', 'none', 500000],
            [64, 9757.2, '10000', 'none', 600000], [65, 10450.6, '10000', 'corner', 750000],
            [66, 7131.7, '7000', 'two_or_more', 500000], [67, 7084.5, '7000', 'east', 500000],
            [68, 7084.5, '7000', 'east', 500000], [69, 7084.5, '7000', 'east', 500000],
            [70, 7131.8, '7000', 'two_or_more', 500000], [71, 8145.65, '8000', 'two_or_more', 600000],
            [72, 8096.0, '8000', 'east', 600000], [73, 8096.0, '8000', 'east', 600000],
            [74, 8096.0, '8000', 'east', 600000], [75, 8096.0, '8000', 'east', 600000],
            [76, 8096.0, '8000', 'east', 600000], [77, 8096.0, '8000', 'east', 600000],
            [78, 7954.0, '8000', 'two_or_more', 500000], [85, 7131.8, '7000', 'corner', 500000],
            [86, 7084.5, '7000', 'none', 500000], [87, 7084.5, '7000', 'none', 500000],
            [88, 7084.5, '7000', 'none', 500000], [89, 7131.5, '7000', 'corner', 500000],
            [95, 12179.4, '10000', 'two_or_more', 750000], [96, 10117.2, '10000', 'east', 750000],
            [97, 10117.2, '10000', 'east', 750000], [98, 10117.2, '10000', 'east', 750000],
            [101, 8711.0, '8000', 'corner', 600000],
        ];
        foreach ($plots as [$farm, $extent, $cat, $plc, $club]) {
            Plot::updateOrCreate(
                ['farm_no' => $farm],
                [
                    'project_id' => $project->id,
                    'number' => (string) $farm,
                    'extent_sft' => $extent,
                    'category' => $cat,
                    'plc_type' => $plc,
                    'club_membership' => $club,
                    'status' => 'available',
                ]
            );
        }
    }
}
