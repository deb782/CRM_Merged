<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plots', function (Blueprint $table) {
            if (! Schema::hasColumn('plots', 'farm_no')) {
                $table->integer('farm_no')->nullable()->index()->after('number');
            }
            if (! Schema::hasColumn('plots', 'extent_sft')) {
                $table->decimal('extent_sft', 12, 2)->nullable()->after('built_up_area');
            }
            if (! Schema::hasColumn('plots', 'plc_type')) {
                $table->string('plc_type', 20)->nullable()->after('facing');
            }
            if (! Schema::hasColumn('plots', 'club_membership')) {
                $table->decimal('club_membership', 12, 2)->default(0)->after('price');
            }
        });
    }

    public function down(): void
    {
        Schema::table('plots', function (Blueprint $table) {
            foreach (['farm_no', 'extent_sft', 'plc_type', 'club_membership'] as $c) {
                if (Schema::hasColumn('plots', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
