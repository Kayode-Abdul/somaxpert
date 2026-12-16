<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('lab_packages')) {
            Schema::create('lab_packages', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->string('code');
                $table->string('name');
                $table->text('description')->nullable();
                $table->decimal('price_walk_in', 12, 2)->default(0);
                $table->decimal('price_hmo', 12, 2)->default(0);
                $table->decimal('price_doctor_referred', 12, 2)->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
                $table->unique(['lab_id', 'code']);
                $table->index(['lab_id', 'is_active']);
            });
        }

        if (!Schema::hasTable('lab_package_items')) {
            Schema::create('lab_package_items', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->foreignId('lab_package_id')->constrained('lab_packages')->cascadeOnDelete();
                $table->foreignId('test_id')->constrained('tests')->cascadeOnDelete();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->softDeletes();
                $table->unique(['lab_package_id', 'test_id']);
                $table->index(['lab_id', 'lab_package_id']);
            });
        }

        if (!Schema::hasTable('package_sales')) {
            Schema::create('package_sales', function (Blueprint $table) {
                $table->id();
                $table->string('sync_id')->nullable()->index();
                $table->boolean('is_synced')->default(false);
                $table->timestamp('last_modified_at')->nullable();
                $table->foreignId('lab_id')->constrained('labs')->cascadeOnDelete();
                $table->foreignId('lab_package_id')->constrained('lab_packages')->restrictOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
                $table->string('order_number');
                $table->decimal('price', 12, 2)->default(0);
                $table->decimal('discount', 12, 2)->default(0);
                $table->decimal('amount_paid', 12, 2)->default(0);
                $table->string('payment_status', 20)->default('pending');
                $table->timestamps();
                $table->softDeletes();
                $table->index(['lab_id', 'order_number']);
                $table->index(['lab_id', 'lab_package_id']);
            });
        }

        Schema::table('test_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('test_orders', 'package_id')) {
                $table->foreignId('package_id')->nullable()->after('test_id')->constrained('lab_packages')->nullOnDelete();
            }
            if (!Schema::hasColumn('test_orders', 'package_sale_id')) {
                $table->foreignId('package_sale_id')->nullable()->after('package_id')->constrained('package_sales')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('test_orders', function (Blueprint $table) {
            if (Schema::hasColumn('test_orders', 'package_sale_id')) {
                $table->dropConstrainedForeignId('package_sale_id');
            }
            if (Schema::hasColumn('test_orders', 'package_id')) {
                $table->dropConstrainedForeignId('package_id');
            }
        });

        Schema::dropIfExists('package_sales');
        Schema::dropIfExists('lab_package_items');
        Schema::dropIfExists('lab_packages');
    }
};
