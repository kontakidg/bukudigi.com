<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('mayar_payment_id', 64)->nullable()->index();
            $table->string('mayar_transaction_id', 64)->nullable()->index();
            $table->string('mayar_link')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['mayar_payment_id']);
            $table->dropIndex(['mayar_transaction_id']);
            $table->dropColumn(['mayar_payment_id', 'mayar_transaction_id', 'mayar_link']);
        });
    }
};
