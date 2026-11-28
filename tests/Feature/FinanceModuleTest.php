<?php

use App\Enums\UserRole;
use App\Models\BillingRun;
use App\Models\Centre;
use App\Models\FeeItem;
use App\Models\FeeItemRate;
use App\Models\FinancialRecord;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentFeeOverride;
use App\Models\User;
use App\Notifications\InvoicesPublishedNotification;
use App\Services\Finance\InvoiceService;
use App\Services\Finance\PricingService;
use App\Services\Payments\PaymentCompletionService;
use App\Services\Payments\StripeCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function finAdmin(): User
{
    return User::factory()->role(UserRole::Admin)->create();
}

function finCentre(string $code = 'finance-centre'): Centre
{
    return Centre::create(['name' => 'Finance Centre', 'code' => $code]);
}

function finStudent(Centre $centre, ?User $parent = null, string $class = '5tahun'): Student
{
    return Student::factory()->atCentre($centre->id)->create([
        'parent_id' => $parent?->id,
        'class' => $class,
        'name' => 'Finance Child '.fake()->unique()->numerify('###'),
    ]);
}

function finItem(string $name, float $amount, string $category = 'tuition'): FeeItem
{
    return FeeItem::create([
        'name' => $name,
        'category' => $category,
        'default_amount' => $amount,
        'is_recurring' => true,
        'is_active' => true,
    ]);
}

function finInvoice(Student $student, User $actor, float $amount = 300, ?int $year = null, ?int $month = null): FinancialRecord
{
    $year ??= now()->year;
    $month ??= now()->month;

    return app(InvoiceService::class)->createInvoice([
        'student_id' => $student->id,
        'billing_year' => $year,
        'billing_month' => $month,
        'due_on' => Carbon::create($year, $month, 7)->toDateString(),
        'status' => FinancialRecord::STATUS_UNPAID,
    ], [[
        'kind' => 'charge',
        'source' => 'custom',
        'description' => 'Monthly fee',
        'category' => 'tuition',
        'quantity' => 1,
        'unit_amount' => $amount,
    ]], $actor);
}

test('pricing resolves the most specific rate and a student override', function () {
    $centre = finCentre();
    $parent = User::factory()->role(UserRole::Parent)->create();
    $student = finStudent($centre, $parent);
    $item = finItem('Tuition', 100);

    FeeItemRate::create(['fee_item_id' => $item->id, 'centre_id' => $centre->id, 'amount' => 120]);
    FeeItemRate::create(['fee_item_id' => $item->id, 'centre_id' => $centre->id, 'class' => '5tahun', 'amount' => 130]);

    $pricing = app(PricingService::class);

    expect($pricing->amountFor($item, $student, today())['amount'])->toBe(130.0);

    StudentFeeOverride::create([
        'student_id' => $student->id,
        'fee_item_id' => $item->id,
        'amount' => 80,
        'reason' => 'Scholarship',
        'is_active' => true,
    ]);

    expect($pricing->amountFor($item, $student, today())['amount'])->toBe(80.0);

    StudentFeeOverride::query()->update(['amount' => null, 'discount_percent' => 10]);

    expect($pricing->amountFor($item, $student, today())['amount'])->toBe(117.0);
});

test('a billing run creates draft invoices and publishing exposes them to parents', function () {
    Notification::fake();

    $admin = finAdmin();
    $parent = User::factory()->role(UserRole::Parent)->create();
    $centre = finCentre();
    $student = finStudent($centre, $parent);
    $tuition = finItem('Tuition', 300);
    $books = finItem('Books', 80, 'books');

    $response = $this->actingAs($admin)->post(route('admin.billing-runs.store'), [
        'billing_year' => now()->year,
        'billing_month' => 2,
        'due_on' => now()->year.'-02-07',
        'centre_id' => $centre->id,
        'class' => '5tahun',
        'fee_item_ids' => [$tuition->id, $books->id],
    ]);

    $response->assertRedirect();

    $run = BillingRun::sole();
    $invoice = FinancialRecord::sole();

    expect($run->status)->toBe('draft')
        ->and($invoice->status)->toBe('draft')
        ->and((float) $invoice->amount)->toBe(380.0)
        ->and($invoice->items()->count())->toBe(2)
        ->and($invoice->invoice_no)->not->toBeNull();

    $this->actingAs($parent)
        ->get(route('parent.financials.index', ['year' => now()->year]))
        ->assertInertia(fn (Assert $page) => $page->has('invoices', 0));

    $this->actingAs($admin)
        ->post(route('admin.billing-runs.publish', $run))
        ->assertRedirect();

    expect($run->fresh()->status)->toBe('published')
        ->and($invoice->fresh()->status)->toBe('unpaid');

    Notification::assertSentTo($parent, InvoicesPublishedNotification::class);

    $this->actingAs($parent)
        ->get(route('parent.financials.index', ['year' => now()->year]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('invoices', 1)
            ->where('invoices.0.amount', 380)
            ->has('invoices.0.items', 2));
});

test('billing runs skip an existing same-year invoice but allow the same month next year', function () {
    $admin = finAdmin();
    $parent = User::factory()->role(UserRole::Parent)->create();
    $centre = finCentre();
    $student = finStudent($centre, $parent);
    $item = finItem('Tuition', 300);

    $existing = finInvoice($student, $admin, 300, 2026, 3);

    $this->actingAs($admin)->post(route('admin.billing-runs.store'), [
        'billing_year' => 2026,
        'billing_month' => 3,
        'due_on' => '2026-03-07',
        'centre_id' => $centre->id,
        'class' => '5tahun',
        'fee_item_ids' => [$item->id],
    ])->assertRedirect();

    expect(FinancialRecord::where('student_id', $student->id)->count())->toBe(1)
        ->and(FinancialRecord::whereKey($existing->id)->exists())->toBeTrue();

    $this->actingAs($admin)->post(route('admin.billing-runs.store'), [
        'billing_year' => 2027,
        'billing_month' => 3,
        'due_on' => '2027-03-07',
        'centre_id' => $centre->id,
        'class' => '5tahun',
        'fee_item_ids' => [$item->id],
    ])->assertRedirect();

    expect(FinancialRecord::where('student_id', $student->id)->count())->toBe(2);
});

test('draft invoice items can be added, edited and removed before publishing', function () {
    $admin = finAdmin();
    $centre = finCentre();
    $student = finStudent($centre);
    $item = finItem('Tuition', 300);

    $this->actingAs($admin)->post(route('admin.billing-runs.store'), [
        'billing_year' => now()->year,
        'billing_month' => 4,
        'due_on' => now()->year.'-04-07',
        'centre_id' => $centre->id,
        'class' => '5tahun',
        'fee_item_ids' => [$item->id],
    ]);

    $run = BillingRun::sole();
    $invoice = FinancialRecord::sole();

    $this->actingAs($admin)->post(route('admin.billing-runs.items.store', [$run, $invoice]), [
        'kind' => 'charge',
        'description' => 'Activity fee',
        'quantity' => 1,
        'unit_amount' => 50,
    ])->assertRedirect();

    expect((float) $invoice->fresh()->amount)->toBe(350.0)
        ->and($invoice->items()->count())->toBe(2);

    $custom = $invoice->items()->where('description', 'Activity fee')->firstOrFail();

    $this->actingAs($admin)->put(route('admin.billing-runs.items.update', [$run, $invoice, $custom]), [
        'description' => 'Activity fee',
        'quantity' => 2,
        'unit_amount' => 40,
    ])->assertRedirect();

    expect((float) $invoice->fresh()->amount)->toBe(380.0);

    $this->actingAs($admin)->delete(route('admin.billing-runs.items.destroy', [$run, $invoice, $custom]))
        ->assertRedirect();

    expect((float) $invoice->fresh()->amount)->toBe(300.0);
});

test('unallocated payment credit can be applied to another invoice', function () {
    $admin = finAdmin();
    $parent = User::factory()->role(UserRole::Parent)->create();
    $centre = finCentre('finance-centre-credit');
    $student = finStudent($centre, $parent);
    $first = finInvoice($student, $admin, 300, now()->year, 11);
    $second = finInvoice($student, $admin, 50, now()->year, 12);

    $this->actingAs($admin)->post(route('admin.transactions.store'), [
        'user_id' => $parent->id,
        'amount' => 350,
        'method' => 'cash',
        'invoice_ids' => [$first->id],
    ])->assertRedirect();

    $payment = Payment::sole();

    expect((float) $first->fresh()->amount_paid)->toBe(300.0)
        ->and($second->fresh()->balance)->toBe(50.0);

    $this->actingAs($admin)->get(route('admin.payments.show', $second))
        ->assertInertia(fn (Assert $page) => $page
            ->has('credits', 1)
            ->where('credits.0.available', 50));

    $this->actingAs($admin)->post(route('admin.payments.apply-credit', $second), [
        'payment_id' => $payment->id,
        'amount' => 50,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($second->fresh()->status)->toBe('paid')
        ->and($payment->allocations()->count())->toBe(2);
});

test('a parent can pay invoices for siblings in one checkout', function () {
    $admin = finAdmin();
    $parent = User::factory()->role(UserRole::Parent)->create();
    $centre = finCentre();
    $a = finStudent($centre, $parent);
    $b = finStudent($centre, $parent);

    $first = finInvoice($a, $admin, 300, now()->year, 5);
    $second = finInvoice($b, $admin, 250, now()->year, 5);

    $this->app->instance(StripeCheckoutService::class, new class extends StripeCheckoutService
    {
        public function isConfigured(): bool
        {
            return true;
        }

        public function createSession(Payment $payment, User $parent, ?Student $student = null): array
        {
            return ['id' => 'cs_family', 'url' => 'https://checkout.stripe.test'];
        }
    });

    $this->actingAs($parent)
        ->post(route('parent.payments.checkout'), ['invoice_ids' => [$first->id, $second->id]])
        ->assertRedirect('https://checkout.stripe.test');

    $payment = Payment::sole();

    expect((float) $payment->amount)->toBe(550.0)
        ->and($payment->student_id)->toBeNull()
        ->and($payment->allocations()->count())->toBe(2);

    app(PaymentCompletionService::class)->complete($payment);

    expect($first->fresh()->status)->toBe('paid')
        ->and($second->fresh()->status)->toBe('paid');

    $this->actingAs($parent)
        ->get(route('parent.financials.index', ['year' => now()->year]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments', 1)
            ->where('payments.0.payment_no', $payment->fresh()->payment_no));
});

test('manual cash payments can be recorded partially and completed later', function () {
    $admin = finAdmin();
    $parent = User::factory()->role(UserRole::Parent)->create();
    $centre = finCentre();
    $student = finStudent($centre, $parent);
    $invoice = finInvoice($student, $admin, 300, now()->year, 6);

    $this->actingAs($admin)->post(route('admin.transactions.store'), [
        'user_id' => $parent->id,
        'amount' => 100,
        'method' => 'cash',
        'reference' => 'CASH-1',
        'paid_at' => today()->toDateString(),
        'invoice_ids' => [$invoice->id],
    ])->assertRedirect();

    expect($invoice->fresh()->status)->toBe('partial')
        ->and((float) $invoice->fresh()->amount_paid)->toBe(100.0)
        ->and(Payment::sole()->method)->toBe('cash');

    $this->actingAs($admin)->post(route('admin.transactions.store'), [
        'user_id' => $parent->id,
        'amount' => 200,
        'method' => 'bank_transfer',
        'reference' => 'BANK-2',
        'invoice_ids' => [$invoice->id],
    ])->assertRedirect();

    expect($invoice->fresh()->status)->toBe('paid')
        ->and((float) $invoice->fresh()->amount_paid)->toBe(300.0)
        ->and(Payment::count())->toBe(2);
});

test('a partial refund reopens the invoice balance and records a refund', function () {
    $admin = finAdmin();
    $parent = User::factory()->role(UserRole::Parent)->create();
    $centre = finCentre();
    $student = finStudent($centre, $parent);
    $invoice = finInvoice($student, $admin, 300, now()->year, 7);

    $this->actingAs($admin)->post(route('admin.transactions.store'), [
        'user_id' => $parent->id,
        'amount' => 300,
        'method' => 'cash',
        'invoice_ids' => [$invoice->id],
    ])->assertRedirect();

    $payment = Payment::sole();

    $this->actingAs($admin)->post(route('admin.transactions.refund', $payment), [
        'amount' => 100,
        'reason' => 'Partial refund',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($payment->fresh()->status)->toBe('partially_refunded')
        ->and((float) $payment->fresh()->refunded_amount)->toBe(100.0)
        ->and((float) $invoice->fresh()->amount_paid)->toBe(200.0)
        ->and($invoice->fresh()->status)->toBe('partial');

    $this->actingAs($admin)->post(route('admin.transactions.refund', $payment), [
        'amount' => 200,
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($payment->fresh()->status)->toBe('refunded')
        ->and((float) $invoice->fresh()->amount_paid)->toBe(0.0)
        ->and($invoice->fresh()->status)->toBe('unpaid');
});

test('billing run detail renders and publishing siblings sends one family notification', function () {
    Notification::fake();

    $admin = finAdmin();
    $parent = User::factory()->role(UserRole::Parent)->create();
    $centre = finCentre('finance-centre-2');
    $a = finStudent($centre, $parent);
    $b = finStudent($centre, $parent);
    $item = finItem('Tuition', 300);

    $this->actingAs($admin)->post(route('admin.billing-runs.store'), [
        'billing_year' => now()->year,
        'billing_month' => 9,
        'due_on' => now()->year.'-09-07',
        'centre_id' => $centre->id,
        'class' => '5tahun',
        'fee_item_ids' => [$item->id],
    ])->assertRedirect();

    $run = BillingRun::sole();

    $this->actingAs($admin)->get(route('admin.billing-runs.show', $run))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/BillingRun')
            ->has('run.invoices', 2));

    $this->actingAs($admin)->post(route('admin.billing-runs.publish', $run))->assertRedirect();

    Notification::assertSentToTimes($parent, InvoicesPublishedNotification::class, 1);
});

test('a void invoice is hidden from the parent portal', function () {
    $admin = finAdmin();
    $parent = User::factory()->role(UserRole::Parent)->create();
    $centre = finCentre('finance-centre-3');
    $student = finStudent($centre, $parent);
    $invoice = finInvoice($student, $admin, 300, now()->year, 10);

    $this->actingAs($admin)->post(route('admin.payments.void', $invoice), ['reason' => 'Issued in error'])
        ->assertRedirect();

    expect($invoice->fresh()->status)->toBe('void');

    $this->actingAs($parent)
        ->get(route('parent.financials.index', ['year' => now()->year]))
        ->assertInertia(fn (Assert $page) => $page->has('invoices', 0));
});

test('admin can create fee items, centre rates and student overrides through the catalogue screen', function () {
    $admin = finAdmin();
    $centre = finCentre('finance-centre-catalogue');
    $parent = User::factory()->role(UserRole::Parent)->create();
    $student = finStudent($centre, $parent);

    $this->actingAs($admin)->post(route('admin.fee-items.store'), [
        'name' => 'Book fee',
        'category' => 'books',
        'default_amount' => 80,
        'is_recurring' => true,
        'is_active' => true,
        'sort_order' => 1,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $item = FeeItem::where('name', 'Book fee')->firstOrFail();

    $this->actingAs($admin)->post(route('admin.fee-items.rates.store'), [
        'fee_item_id' => $item->id,
        'centre_id' => $centre->id,
        'class' => '5tahun',
        'amount' => 75,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($admin)->post(route('admin.fee-items.overrides.store'), [
        'student_id' => $student->id,
        'fee_item_id' => $item->id,
        'amount' => 60,
        'reason' => 'Sibling discount',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect(app(PricingService::class)->amountFor($item, $student, today())['amount'])->toBe(60.0)
        ->and($student->feeOverrides()->count())->toBe(1);

    $this->actingAs($admin)->get(route('admin.fee-items.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/FeeItems')
            ->has('items', 2)
            ->has('overrides', 1));
});

test('a prorated item is calculated from the days inside the invoice month', function () {
    $admin = finAdmin();
    $parent = User::factory()->role(UserRole::Parent)->create();
    $centre = finCentre('finance-centre-prorate');
    $student = finStudent($centre, $parent);
    $invoice = finInvoice($student, $admin, 300, 2026, 2);

    $this->actingAs($admin)->post(route('admin.payments.prorate', $invoice), [
        'monthly_amount' => 280,
        'from' => '2026-02-10',
        'to' => '2026-02-20',
    ])->assertRedirect()->assertSessionHasNoErrors();

    // 11 days out of 28, on RM 280 = RM 110.
    expect((float) $invoice->fresh()->items()->latest('id')->first()->total)->toBe(110.0);
});

test('finance pages render and the parent statement downloads', function () {
    $admin = finAdmin();
    $parent = User::factory()->role(UserRole::Parent)->create();
    $centre = finCentre();
    $student = finStudent($centre, $parent);
    $item = finItem('Tuition', 300);
    $invoice = finInvoice($student, $admin, 300, now()->year, 8);

    $this->actingAs($admin)->get(route('admin.fee-items.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/FeeItems'));
    $this->actingAs($admin)->get(route('admin.billing-runs.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/BillingRuns'));
    $this->actingAs($admin)->get(route('admin.payments.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Payments'));
    $this->actingAs($admin)->get(route('admin.payments.show', $invoice))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Invoice'));
    $this->actingAs($admin)->get(route('admin.transactions.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Transactions'));
    $this->actingAs($admin)->get(route('admin.finance-reports.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/FinanceReports'));

    $this->actingAs($admin)->get(route('admin.finance-reports.export', 'class'))->assertOk();

    $this->actingAs($parent)
        ->get(route('parent.financials.statement', ['year' => now()->year]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});
