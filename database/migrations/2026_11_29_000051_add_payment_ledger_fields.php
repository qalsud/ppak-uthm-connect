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
        Schema::table('payments', function (Blueprint $table) {
            $table->string('payment_no', 50)->nullable()->unique()->after('id');
            $table->string('method', 30)->default('stripe')->after('amount');
            $table->string('reference', 255)->nullable()->after('method');
            $table->foreignId('received_by')->nullable()->after('reference')
                ->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable()->after('received_by');

            $table->index(['status', 'method']);
            $table->index('paid_at');
        });

        // A family payment is not owned by a single child.
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id')->nullable()->change();
        });

        $prefix = config('finance.payment_prefix', 'RCPT');

        DB::table('payments')->orderBy('id')->chunkById(200, function ($rows) use ($prefix): void {
            foreach ($rows as $row) {
                $year = (int) Carbon::parse($row->paid_at ?? $row->created_at ?? now())->year;

                DB::table('payments')->where('id', $row->id)->update([
                    'payment_no' => $prefix.'-'.$year.'-'.str_pad((string) $row->id, 6, '0', STR_PAD_LEFT),
                    'method' => $row->method ?? 'stripe',
                ]);

                $recordIds = json_decode($row->financial_record_ids ?? '[]', true) ?: [];
                $remaining = (float) $row->amount;

                foreach ($recordIds as $recordId) {
                    if ($remaining <= 0) {
                        break;
                    }

                    $record = DB::table('financial_records')->where('id', $recordId)->first();

                    if (! $record) {
                        continue;
                    }

                    // Legacy snapshots usually contain fully covered months.
                    $allocated = min((float) $record->amount, $remaining);
                    $remaining -= $allocated;
                    $refunded = $row->status === 'refunded'
                        ? $allocated
                        : min($allocated, (float) ($row->refunded_amount ?? 0));

                    DB::table('payment_allocations')->insert([
                        'payment_id' => $row->id,
                        'financial_record_id' => $record->id,
                        'amount' => $allocated,
                        'refunded_amount' => $refunded,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                if ($row->status === 'refunded' && (float) ($row->refunded_amount ?? 0) > 0) {
                    DB::table('payment_refunds')->insert([
                        'payment_id' => $row->id,
                        'amount' => $row->refunded_amount,
                        'reason' => $row->refund_reason,
                        'stripe_refund_id' => $row->refund_id,
                        'refunded_at' => $row->refunded_at ?? now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });

        // Re-sync legacy invoices from the allocations we just built.
        DB::table('financial_records')->orderBy('id')->chunkById(200, function ($rows): void {
            foreach ($rows as $record) {
                $paid = (float) DB::table('payment_allocations')
                    ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
                    ->where('payment_allocations.financial_record_id', $record->id)
                    ->whereIn('payments.status', ['paid', 'refunded', 'partially_refunded'])
                    ->sum(DB::raw('payment_allocations.amount - payment_allocations.refunded_amount'));

                $status = match (true) {
                    $record->status === 'void' => 'void',
                    $paid <= 0 => 'unpaid',
                    $paid + 0.005 >= (float) $record->amount => 'paid',
                    default => 'partial',
                };

                $amountPaid = max(0, $paid);

                // Preserve legacy "marked paid" records that never had a
                // Payment row: only invoices with allocation history should be
                // re-opened by this backfill.
                if ($paid <= 0 && $record->status === 'paid'
                    && DB::table('payment_allocations')->where('financial_record_id', $record->id)->doesntExist()) {
                    $status = 'paid';
                    $amountPaid = (float) $record->amount;
                }

                DB::table('financial_records')->where('id', $record->id)->update([
                    'amount_paid' => $amountPaid,
                    'status' => $status,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['status', 'method']);
            $table->dropIndex(['paid_at']);
            $table->dropConstrainedForeignId('received_by');
            $table->dropUnique(['payment_no']);
            $table->dropColumn(['payment_no', 'method', 'reference', 'notes']);
        });
    }
};
