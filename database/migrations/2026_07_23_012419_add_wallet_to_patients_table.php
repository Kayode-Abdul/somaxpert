<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->decimal('wallet_balance', 15, 2)->default(0.00)->after('is_active');
        });

        Schema::create('patient_wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->onDelete('cascade');
            $table->decimal('amount', 15, 2);
            $table->string('type'); // deposit, payment, refund
            $table->string('order_number')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('lab_id')->constrained('labs')->onDelete('cascade');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patient_wallet_transactions');
        
        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn('wallet_balance');
        });
    }
};
