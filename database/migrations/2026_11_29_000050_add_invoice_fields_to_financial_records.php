<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_records', function (Blueprint $table) {
            $table->unsignedSmallInteger('billing_year')->nullable()->after('month');
            $table->unsignedTinyInteger('billing_month')->nullable()->after('billing_year');
            $table->string('invoice_no', 50)->nullable()->unique()->after('billing_month');
            $table->foreignId('billing_run_id')->nullable()->after('invoice_no')
                ->constrained('billing_runs')->nullOnDelete();
            $table->decimal('subtotal', 10, 2)->default(0)->after('overtime_hours');
            $table->decimal('discount_total', 10, 2)->default(0)->after('subtotal');
            $table->decimal('amount_paid', 10, 2)->default(0)->after('amount');
            $table->timestamp('issued_at')->nullable()->after('due_on');
            $table->timestamp('voided_at')->nullable()->after('issued_at');
            $table->text('notes')->nullable()->after('voided_at');

            $table->index(['billing_year', 'month']);
            $table->index('status');
        });

        // A default catalogue entry makes a fresh install usable immediately.
        if (DB::table('fee_items')->count() === 0) {
            $global = DB::table('fee_settings')
                ->whereNull('centre_id')
                ->where('is_active', true)
                ->latest('id')
                ->first();

            DB::table('fee_items')->insert([
                'name' => config('finance.default_fee_item_name'),
                'category' => config('finance.default_fee_item_category', 'tuition'),
                'default_amount' => $global->monthly_fee ?? 0,
                'is_recurring' => true,
                'is_active' => true,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $defaultItemId = DB::table('fee_items')->orderBy('id')->value('id');
        $prefix = config('finance.invoice_prefix', 'INV');

        DB::table('financial_records')->orderBy('id')->chunkById(200, function ($rows) use ($defaultItemId, $prefix): void {
            foreach ($rows as $row) {
                $date = $row->due_on
                    ? Carbon::parse($row->due_on)
                    : Carbon::parse($row->created_at ?? now());
                $year = (int) $date->year;
                $month = $row->month
                    ? (int) Carbon::parse('1 '.$row->month)->month
                    : (int) $date->month;

                $invoiceNo = $prefix.'-'.$year.'-'.str_pad((string) $row->id, 6, '0', STR_PAD_LEFT);
                $paid = (float) $row->amount_paid;

                DB::table('financial_records')->where('id', $row->id)->update([
                    'billing_year' => $year,
                    'billing_month' => $month,
                    'invoice_no' => $invoiceNo,
                    'subtotal' => $row->amount,
                    'discount_total' => 0,
                    'amount_paid' => $row->status === 'paid' ? $row->amount : $paid,
                    'issued_at' => $row->created_at ?? now(),
                ]);

                if (DB::table('invoice_items')->where('financial_record_id', $row->id)->doesntExist()) {
                    DB::table('invoice_items')->insert([
                        'financial_record_id' => $row->id,
                        'fee_item_id' => $defaultItemId,
                        'kind' => 'charge',
                        'source' => 'migrated',
                        'description' => config('finance.migrated_item_name', 'Previous balance'),
                        'category' => config('finance.default_fee_item_category', 'tuition'),
                        'quantity' => 1,
                        'unit_amount' => $row->amount,
                        'total' => $row->amount,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });

        // Add the replacement unique index BEFORE dropping the old one.
        // MySQL uses this index to satisfy the student_id foreign key, so
        // dropping the old index first fails with error 1553 on a fresh
        // MySQL install.
        Schema::table('financial_records', function (Blueprint $table) {
            $table->unique(['student_id', 'billing_year', 'billing_month']);
        });

        Schema::table('financial_records', function (Blueprint $table) {
            $table->dropUnique(['student_id', 'month']);
        });
    }

    public function down(): void
    {
        // Reverse the order for the same reason: keep an index on student_id
        // available while the foreign key still exists.
        Schema::table('financial_records', function (Blueprint $table) {
            $table->unique(['student_id', 'month']);
        });

        Schema::table('financial_records', function (Blueprint $table) {
            $table->dropUnique(['student_id', 'billing_year', 'billing_month']);
        });

        Schema::table('financial_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('billing_run_id');
            $table->dropUnique(['invoice_no']);
            $table->dropColumn([
                'billing_year',
                'billing_month',
                'invoice_no',
                'subtotal',
                'discount_total',
                'amount_paid',
                'issued_at',
                'voided_at',
                'notes',
            ]);
        });
    }
};
