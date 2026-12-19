<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('stripe_session_id')->nullable()->change();
            $table->string('stripe_idempotency_key')->nullable()->unique();
        });
    }

    public function down(): void
    {
        if (DB::table('payments')->whereNull('stripe_session_id')->exists()) {
            throw new RuntimeException('Cannot roll back checkout idempotency while an unresolved payment reservation has no Stripe session ID.');
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['stripe_idempotency_key']);
            $table->string('stripe_session_id')->nullable(false)->change();
            $table->dropColumn('stripe_idempotency_key');
        });
    }
};
