<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 50)->nullable()->unique();
            $table->string('category', 50)->default('other');
            $table->decimal('default_amount', 10, 2)->default(0);
            $table->boolean('is_recurring')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('fee_item_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_item_id')->constrained('fee_items')->cascadeOnDelete();
            $table->foreignId('centre_id')->nullable()->constrained('centres')->nullOnDelete();
            $table->string('class', 50)->nullable();
            $table->decimal('amount', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['fee_item_id', 'centre_id', 'class']);
        });

        Schema::create('student_fee_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('fee_item_id')->constrained('fee_items')->cascadeOnDelete();
            $table->decimal('amount', 10, 2)->nullable();
            $table->decimal('discount_percent', 5, 2)->nullable();
            $table->string('reason', 255)->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'fee_item_id', 'is_active']);
        });

        Schema::create('billing_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('billing_year');
            $table->unsignedTinyInteger('billing_month');
            $table->date('due_on');
            $table->foreignId('centre_id')->nullable()->constrained('centres')->nullOnDelete();
            $table->string('class', 50)->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['billing_year', 'billing_month', 'status']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financial_record_id')->constrained('financial_records')->cascadeOnDelete();
            $table->foreignId('fee_item_id')->nullable()->constrained('fee_items')->nullOnDelete();
            $table->string('kind', 20)->default('charge'); // charge | discount
            $table->string('source', 20)->default('catalogue'); // catalogue|override|custom|discount|waiver|migrated
            $table->string('description');
            $table->string('category', 50)->nullable();
            $table->decimal('quantity', 8, 2)->default(1);
            $table->decimal('unit_amount', 10, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['financial_record_id', 'kind']);
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('financial_record_id')->constrained('financial_records')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->decimal('refunded_amount', 10, 2)->default(0);
            $table->timestamps();

            $table->index(['payment_id', 'financial_record_id']);
            $table->index('financial_record_id');
        });

        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('reason', 255)->nullable();
            $table->string('stripe_refund_id', 255)->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refunded_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('billing_runs');
        Schema::dropIfExists('student_fee_overrides');
        Schema::dropIfExists('fee_item_rates');
        Schema::dropIfExists('fee_items');
    }
};
