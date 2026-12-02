<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->decimal('overdue_interest', 12, 2)->default(0)->after('outstanding_interest');
            $table->date('statement_synced_on')->nullable()->after('next_interest_due_date');
        });
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn(['overdue_interest', 'statement_synced_on']);
        });
    }
};
