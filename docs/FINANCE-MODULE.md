# Finance module

The finance module is deliberately split into a small set of composable pieces. Everything configurable (payment methods, categories, prefixes, aging buckets) lives in `config/finance.php`; controllers and views read from that config rather than hard-coding labels or list values.

## Domain model

```
FeeItem ──< FeeItemRate
   │
   └──< StudentFeeOverride

BillingRun ──< Invoice (financial_records) ──< InvoiceItem
                         │
                         └──< PaymentAllocation >── Payment ──< PaymentRefund
```

| Model | Table | Purpose |
|---|---|---|
| `FeeItem` | `fee_items` | Reusable charge catalogue: tuition, books, uniform, club, activity, etc. |
| `FeeItemRate` | `fee_item_rates` | Optional centre/class price override for an item. |
| `StudentFeeOverride` | `student_fee_overrides` | A standing amount or percentage override for one child. |
| `BillingRun` | `billing_runs` | One draft/published generation exercise for a year, month, centre/class and due date. |
| `FinancialRecord` | `financial_records` | The invoice header. Keeps billing year/month, invoice number, subtotal, discounts, total, amount paid and status. |
| `InvoiceItem` | `invoice_items` | Charge or discount line. Per-child changes live here with a reason and audit entry. |
| `Payment` | `payments` | Money actually received, online or offline, with method/reference/receiver. |
| `PaymentAllocation` | `payment_allocations` | Links a payment to an invoice. Supports partial payments and family payments. |
| `PaymentRefund` | `payment_refunds` | Partial/full refund history. |

## Statuses

- **Invoice:** `draft`, `unpaid`, `partial`, `paid`, `void`.
- **Payment:** `pending`, `paid`, `failed`, `refunded`, `partially_refunded`.

`FinancialRecord::balance` is derived (`amount - amount_paid`). Outstanding means `unpaid` or `partial`.

## Pricing precedence

For a fee item on a date, `PricingService` resolves:

1. Active student override (fixed amount or % discount).
2. Centre + class rate.
3. Centre rate.
4. Class rate.
5. Fee item default.

This keeps per-centre, per-class and per-child flexibility in one service.

## End-to-end flow

### 1. Set up the catalogue
`Admin → Fee items`:
- create reusable charges;
- set default prices;
- add centre/class rates;
- add student overrides with a reason and effective dates.

### 2. Create a billing run
`Admin → Billing runs → Create billing run`:
- year, month, due date;
- centre/class scope;
- tick the standard fee items.

The run and its invoices are created as **draft**. Parents cannot see them yet.

### 3. Review and adjust
On the run page:
- add/remove items on one invoice;
- bulk add/remove a catalogue item across selected invoices;
- change description, quantity, unit amount and reason;
- remove a child from the run;
- add a prorated item or custom charge/discount;
- see a live total per invoice.

### 4. Publish
Publishing:
- assigns invoice numbers;
- marks invoices issued/unpaid;
- notifies each parent **once per family**, not once per child.

### 5. Parent payment
`Parent → Financials`:
- year selector;
- outstanding, billed, paid and credit summary;
- invoice list with expandable line items;
- payment history with method, reference, receipts and refunds;
- family “pay all” / pay selected across siblings;
- annual PDF statement.

### 6. Reconciliation
`Admin → Payments` is the invoice list. `Admin → Transactions` is the payment ledger:
- Stripe, cash, bank transfer, cheque and other;
- record an offline payment and allocate it automatically or to chosen invoices;
- partial payments;
- partial/full refunds (Stripe or internal);
- unallocated payment credit can be applied to another invoice from the invoice page.

### 7. Reporting
`Admin → Finance reports`:
- billed, collected, outstanding and overdue;
- aging buckets from config;
- by class, item and payment method;
- CSV exports.

## Receipts and statements

- `pdf/financial-receipt.blade.php` — itemised invoice/statement of account.
- `pdf/receipt.blade.php` — payment receipt with allocated invoices and refunds.
- `pdf/parent-statement.blade.php` — annual family statement.

## Migration and compatibility

- Existing monthly fee records are backfilled with a billing year/month, invoice number and one migration line item.
- Existing Stripe payments get a receipt number and payment allocations derived from the legacy `financial_record_ids` snapshot.
- Legacy “marked paid” records without a payment row keep their paid status and amount paid.
- The old `(student_id, month)` uniqueness rule was replaced by `(student_id, billing_year, billing_month)`, so the same month can exist in different years.

## Extension points

- Add a new payment method: update `config/finance.php` and `StripeCheckoutService` only if the method needs an external gateway.
- Add a new invoice line behaviour: extend `InvoiceItem` sources/kinds and `InvoiceService`.
- Add a new billing rule: extend `PricingService` or `BillingRunService`, not individual controllers.
- Add a new report: add a method to `FinanceReportService` and a tab/section in `Admin/FinanceReports`.
- Add a new notification: extend `BaseNotification` categories only; email defaults are centralised in `EMAIL_DEFAULT_CATEGORIES`.
