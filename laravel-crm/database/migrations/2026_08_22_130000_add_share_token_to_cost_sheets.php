<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cost_sheets', function (Blueprint $table) {
            if (! Schema::hasColumn('cost_sheets', 'share_token')) {
                $table->string('share_token', 64)->nullable()->unique()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('cost_sheets', function (Blueprint $table) {
            if (Schema::hasColumn('cost_sheets', 'share_token')) {
                $table->dropColumn('share_token');
            }
        });
    }
};
