<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cost_sheets', function (Blueprint $table) {
            if (! Schema::hasColumn('cost_sheets', 'sold_by')) {
                $table->unsignedBigInteger('sold_by')->nullable()->after('created_by');
            }
        });
        Schema::table('payment_milestones', function (Blueprint $table) {
            if (! Schema::hasColumn('payment_milestones', 'received_at')) {
                $table->date('received_at')->nullable()->after('status');
            }
            if (! Schema::hasColumn('payment_milestones', 'received_by')) {
                $table->unsignedBigInteger('received_by')->nullable()->after('received_at');
            }
            if (! Schema::hasColumn('payment_milestones', 'notes')) {
                $table->string('notes', 500)->nullable()->after('received_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('cost_sheets', fn (Blueprint $t) => $t->dropColumn('sold_by'));
        Schema::table('payment_milestones', fn (Blueprint $t) => $t->dropColumn(['received_at', 'received_by', 'notes']));
    }
};
