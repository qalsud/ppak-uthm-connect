<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AdministratorController;
use App\Http\Controllers\Admin\BillingRunController;
use App\Http\Controllers\Admin\CentreController;
use App\Http\Controllers\Admin\ConversationController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FeeItemController;
use App\Http\Controllers\Admin\FeeSettingController;
use App\Http\Controllers\Admin\FinanceReportController;
use App\Http\Controllers\Admin\ListController;
use App\Http\Controllers\Admin\MemoController;
use App\Http\Controllers\Admin\ParentController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PaymentTransactionController;
use App\Http\Controllers\Admin\RegistrationController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StudentContactController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\TeacherController;
use App\Http\Controllers\Admin\TrashController;
use App\Http\Controllers\CspReportController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MessageController as MessageOpsController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\Parent\AbsenceController as ParentAbsenceController;
use App\Http\Controllers\Parent\ActivityController as ParentActivityController;
use App\Http\Controllers\Parent\AttendanceController as ParentAttendanceController;
use App\Http\Controllers\Parent\ChildController as ParentChildController;
use App\Http\Controllers\Parent\ContactController as ParentContactController;
use App\Http\Controllers\Parent\DashboardController as ParentDashboardController;
use App\Http\Controllers\Parent\FinancialController as ParentFinancialController;
use App\Http\Controllers\Parent\MedicationController as ParentMedicationController;
use App\Http\Controllers\Parent\MemoController as ParentMemoController;
use App\Http\Controllers\Parent\MessageController as ParentMessageController;
use App\Http\Controllers\Parent\PaymentController as ParentPaymentController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\Teacher\AbsenceController as TeacherAbsenceController;
use App\Http\Controllers\Teacher\ActivityController as TeacherActivityController;
use App\Http\Controllers\Teacher\AttendanceController as TeacherAttendanceController;
use App\Http\Controllers\Teacher\DashboardController as TeacherDashboardController;
use App\Http\Controllers\Teacher\GrowthController as TeacherGrowthController;
use App\Http\Controllers\Teacher\MedicationController as TeacherMedicationController;
use App\Http\Controllers\Teacher\MemoController as TeacherMemoController;
use App\Http\Controllers\Teacher\MessageController as TeacherMessageController;
use App\Http\Controllers\Teacher\ProgressController as TeacherProgressController;
use App\Models\Memo;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Public landing
Route::get('/', function () {
    $announcements = Memo::query()
        ->publicLanding()
        ->with('attachments')
        ->limit(max(1, (int) config('landing.notice_limit', 6)))
        ->get()
        ->map(fn (Memo $memo) => $memo->publicLandingPayload());

    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
        'announcements' => $announcements,
        'carouselInterval' => max(3000, (int) config('landing.carousel_interval', 8000)),
    ]);
});

// Public photo for a live landing notice. Authorization lives in the controller.
Route::get('/landing/notices/{memo}/photos/{photo}', [PhotoController::class, 'publicMemo'])
    ->name('landing.memo-photos.show');

// Browser CSP violation reports. No session/CSRF token is available here;
// the controller only logs a bounded, sanitised subset of the payload.
Route::post('/csp-report', CspReportController::class)
    ->middleware('throttle:120,1')
    ->name('csp.report');

// Language switch (public - sets session locale)
Route::get('/locale/{locale}', [LocaleController::class, 'switch'])
    ->whereIn('locale', ['en', 'ms'])
    ->name('locale.switch');

// Stripe webhook (public, signature-verified)
Route::post('/stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

// Authenticated + verified + active accounts only
Route::middleware(['auth', 'verified', 'account.active'])->group(function () {

    // Notifications (shared by all roles)
    Route::get('/notifications', [NotificationsController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/feed', [NotificationsController::class, 'feed'])->name('notifications.feed');
    Route::post('/notifications/{notification}/read', [NotificationsController::class, 'read'])->name('notifications.read');
    Route::post('/notifications/{notification}/unread', [NotificationsController::class, 'unread'])->name('notifications.unread');
    Route::delete('/notifications/{notification}', [NotificationsController::class, 'destroy'])->name('notifications.destroy');
    Route::post('/notifications/read-all', [NotificationsController::class, 'readAll'])->name('notifications.read-all');

    // Global search (shared by all roles)
    Route::get('/search', SearchController::class)->name('search');

    // Stored photos (authorised per role)
    Route::get('/attendance/photos/{photo}', [PhotoController::class, 'attendance'])
        ->name('attendance.photos.show');
    Route::get('/progress/photos/{photo}', [PhotoController::class, 'progress'])
        ->name('progress.photos.show');
    Route::get('/progress/group-photos/{photo}', [PhotoController::class, 'groupProgress'])
        ->name('progress.group-photos.show');
    Route::get('/message-attachments/{photo}', [PhotoController::class, 'message'])
        ->name('message.photos.show');
    Route::get('/memo-attachments/{photo}', [PhotoController::class, 'memo'])
        ->name('memo.photos.show');
    Route::get('/absence-documents/{attachment}', [PhotoController::class, 'absence'])
        ->name('absence.documents.show');
    Route::get('/students/{student}/photo', [PhotoController::class, 'student'])
        ->name('student.photos.show');
    Route::get('/collectors/{collector}/photo', [PhotoController::class, 'collector'])
        ->name('collector.photos.show');

    // Message operations (polling, unread, edit, delete, search)
    Route::get('/messages/unread', [MessageOpsController::class, 'unread'])->name('messages.unread');
    Route::get('/messages/search', [MessageOpsController::class, 'search'])->name('messages.search');
    Route::get('/messages/{conversation}/updates', [MessageOpsController::class, 'updates'])->name('messages.updates');
    Route::patch('/messages/record/{message}', [MessageOpsController::class, 'update'])->name('messages.update');
    Route::delete('/messages/record/{message}', [MessageOpsController::class, 'destroy'])->name('messages.destroy');

    // Role home dashboards
    Route::get('/admin', AdminDashboardController::class)
        ->middleware('role:admin')
        ->name('admin.dashboard');

    Route::get('/teacher', TeacherDashboardController::class)
        ->middleware('role:teacher')
        ->name('teacher.dashboard');

    Route::get('/parent', ParentDashboardController::class)
        ->middleware('role:parent')
        ->name('parent.dashboard');

    // Admin area
    Route::prefix('admin')
        ->middleware('role:admin')
        ->name('admin.')
        ->group(function () {
            Route::get('/registrations', [RegistrationController::class, 'index'])->name('registrations.index');
            Route::post('/users/{user}/approve', [RegistrationController::class, 'approve'])->name('users.approve');
            Route::post('/users/{user}/reject', [RegistrationController::class, 'reject'])->name('users.reject');
            Route::post('/registrations/bulk', [RegistrationController::class, 'bulk'])->name('users.bulk');

            Route::get('/activity', [ActivityLogController::class, 'index'])->name('activity.index');
            Route::get('/activity/export', [ActivityLogController::class, 'export'])->name('activity.export');

            Route::get('/conversations', [ConversationController::class, 'index'])->name('conversations.index');
            Route::get('/conversations/export', [ConversationController::class, 'export'])->name('conversations.export');
            Route::get('/conversations/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');
            Route::post('/conversations/{conversation}', [ConversationController::class, 'send'])->name('conversations.send');
            Route::patch('/conversations/{conversation}/teacher', [ConversationController::class, 'reassign'])->name('conversations.reassign');
            Route::patch('/conversations/{conversation}/close', [ConversationController::class, 'close'])->name('conversations.close');
            Route::patch('/conversations/{conversation}/reopen', [ConversationController::class, 'reopen'])->name('conversations.reopen');

            Route::get('/teachers', [TeacherController::class, 'index'])->name('teachers.index');
            Route::get('/teachers/export', [TeacherController::class, 'export'])->name('teachers.export');
            Route::post('/teachers/import', [TeacherController::class, 'import'])->name('teachers.import');
            Route::post('/teachers/bulk', [TeacherController::class, 'bulk'])->name('teachers.bulk');
            Route::post('/teachers', [TeacherController::class, 'store'])->name('teachers.store');
            Route::put('/teachers/{user}', [TeacherController::class, 'update'])->name('teachers.update');
            Route::delete('/teachers/{user}', [TeacherController::class, 'destroy'])->name('teachers.destroy');

            Route::get('/students', [StudentController::class, 'index'])->name('students.index');
            Route::get('/students/export', [StudentController::class, 'export'])->name('students.export');
            Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show');
            Route::post('/students/bulk', [StudentController::class, 'bulk'])->name('students.bulk');
            Route::post('/students/import', [StudentController::class, 'import'])->name('students.import');
            Route::post('/students', [StudentController::class, 'store'])->name('students.store');
            Route::put('/students/{student}', [StudentController::class, 'update'])->name('students.update');
            Route::post('/students/{student}/status', [StudentController::class, 'status'])->name('students.status');
            Route::delete('/students/{student}', [StudentController::class, 'destroy'])->name('students.destroy');

            // Recoverable records (soft-deleted).
            Route::get('/trash', [TrashController::class, 'index'])->name('trash.index');
            Route::post('/trash/{type}/{id}', [TrashController::class, 'restore'])->name('trash.restore');

            // Guardians, emergency contacts and authorised collectors.
            Route::post('/students/{student}/guardians', [StudentContactController::class, 'storeGuardian'])->name('students.guardians.store');
            Route::put('/guardians/{guardian}', [StudentContactController::class, 'updateGuardian'])->name('guardians.update');
            Route::delete('/guardians/{guardian}', [StudentContactController::class, 'destroyGuardian'])->name('guardians.destroy');
            Route::post('/students/{student}/emergency-contacts', [StudentContactController::class, 'storeEmergencyContact'])->name('students.contacts.store');
            Route::put('/emergency-contacts/{contact}', [StudentContactController::class, 'updateEmergencyContact'])->name('contacts.update');
            Route::delete('/emergency-contacts/{contact}', [StudentContactController::class, 'destroyEmergencyContact'])->name('contacts.destroy');
            Route::post('/students/{student}/collectors', [StudentContactController::class, 'storeCollector'])->name('students.collectors.store');
            Route::post('/collectors/{collector}', [StudentContactController::class, 'updateCollector'])->name('collectors.update');
            Route::delete('/collectors/{collector}', [StudentContactController::class, 'destroyCollector'])->name('collectors.destroy');

            Route::get('/parents', [ParentController::class, 'index'])->name('parents.index');
            Route::get('/parents/export', [ParentController::class, 'export'])->name('parents.export');
            Route::post('/parents', [ParentController::class, 'store'])->name('parents.store');
            Route::put('/parents/{user}', [ParentController::class, 'update'])->name('parents.update');
            Route::delete('/parents/{user}', [ParentController::class, 'destroy'])->name('parents.destroy');

            // Administrator accounts (create/edit/deactivate; guard the last one).
            Route::get('/administrators', [AdministratorController::class, 'index'])->name('administrators.index');
            Route::post('/administrators', [AdministratorController::class, 'store'])->name('administrators.store');
            Route::put('/administrators/{user}', [AdministratorController::class, 'update'])->name('administrators.update');
            Route::delete('/administrators/{user}', [AdministratorController::class, 'destroy'])->name('administrators.destroy');

            Route::get('/memos', [MemoController::class, 'index'])->name('memos.index');
            Route::post('/memos', [MemoController::class, 'store'])->name('memos.store');
            Route::put('/memos/{memo}', [MemoController::class, 'update'])->name('memos.update');
            Route::delete('/memos/{memo}', [MemoController::class, 'destroy'])->name('memos.destroy');

            Route::get('/fees', [FeeSettingController::class, 'index'])->name('fees.index');
            Route::post('/fees', [FeeSettingController::class, 'store'])->name('fees.store');
            Route::put('/fees', [FeeSettingController::class, 'update'])->name('fees.update');
            Route::delete('/fees/{fee}', [FeeSettingController::class, 'destroy'])->name('fees.destroy');

            Route::get('/fee-items', [FeeItemController::class, 'index'])->name('fee-items.index');
            Route::post('/fee-items', [FeeItemController::class, 'store'])->name('fee-items.store');
            Route::put('/fee-items/{feeItem}', [FeeItemController::class, 'update'])->name('fee-items.update');
            Route::delete('/fee-items/{feeItem}', [FeeItemController::class, 'destroy'])->name('fee-items.destroy');
            Route::post('/fee-items/rates', [FeeItemController::class, 'storeRate'])->name('fee-items.rates.store');
            Route::put('/fee-items/rates/{rate}', [FeeItemController::class, 'updateRate'])->name('fee-items.rates.update');
            Route::delete('/fee-items/rates/{rate}', [FeeItemController::class, 'destroyRate'])->name('fee-items.rates.destroy');
            Route::post('/fee-item-overrides', [FeeItemController::class, 'storeOverride'])->name('fee-items.overrides.store');
            Route::put('/fee-item-overrides/{override}', [FeeItemController::class, 'updateOverride'])->name('fee-items.overrides.update');
            Route::delete('/fee-item-overrides/{override}', [FeeItemController::class, 'destroyOverride'])->name('fee-items.overrides.destroy');

            Route::get('/billing-runs', [BillingRunController::class, 'index'])->name('billing-runs.index');
            Route::post('/billing-runs', [BillingRunController::class, 'store'])->name('billing-runs.store');
            Route::get('/billing-runs/{run}', [BillingRunController::class, 'show'])->name('billing-runs.show');
            Route::post('/billing-runs/{run}/publish', [BillingRunController::class, 'publish'])->name('billing-runs.publish');
            Route::post('/billing-runs/{run}/cancel', [BillingRunController::class, 'cancel'])->name('billing-runs.cancel');
            Route::post('/billing-runs/{run}/invoices/{invoice}/items', [BillingRunController::class, 'addItem'])->name('billing-runs.items.store');
            Route::put('/billing-runs/{run}/invoices/{invoice}/items/{item}', [BillingRunController::class, 'updateItem'])->name('billing-runs.items.update');
            Route::delete('/billing-runs/{run}/invoices/{invoice}/items/{item}', [BillingRunController::class, 'removeItem'])->name('billing-runs.items.destroy');
            Route::post('/billing-runs/{run}/bulk-items', [BillingRunController::class, 'bulkItems'])->name('billing-runs.bulk-items');
            Route::delete('/billing-runs/{run}/invoices/{invoice}', [BillingRunController::class, 'removeInvoice'])->name('billing-runs.invoices.destroy');

            // Editable operational settings (fee due day, absence window, …).
            Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
            Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');

            // Admin-editable fixed lists (classes, blood types, …).
            Route::get('/lists', [ListController::class, 'index'])->name('lists.index');
            Route::post('/lists', [ListController::class, 'store'])->name('lists.store');
            Route::put('/lists/{option}', [ListController::class, 'update'])->name('lists.update');
            Route::delete('/lists/{option}', [ListController::class, 'destroy'])->name('lists.destroy');

            // Centres + the active-centre switcher.
            Route::get('/centres', [CentreController::class, 'index'])->name('centres.index');
            Route::post('/centres', [CentreController::class, 'store'])->name('centres.store');
            Route::post('/centres/switch', [CentreController::class, 'switch'])->name('centres.switch');
            Route::put('/centres/{centre}', [CentreController::class, 'update'])->name('centres.update');
            Route::delete('/centres/{centre}', [CentreController::class, 'destroy'])->name('centres.destroy');

            // Payments ledger: online + offline payments, refunds and allocation.
            Route::get('/transactions', [PaymentTransactionController::class, 'index'])->name('transactions.index');
            Route::post('/transactions', [PaymentTransactionController::class, 'store'])->name('transactions.store');
            Route::post('/transactions/{payment}/refund', [PaymentTransactionController::class, 'refund'])->name('transactions.refund');

            Route::get('/finance-reports', [FinanceReportController::class, 'index'])->name('finance-reports.index');
            Route::get('/finance-reports/export/{type}', [FinanceReportController::class, 'export'])->name('finance-reports.export');

            Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
            Route::get('/payments/{record}', [PaymentController::class, 'show'])->name('payments.show');
            Route::get('/payments/{record}/receipt', [PaymentController::class, 'receipt'])->name('payments.receipt');
            Route::post('/payments/{record}/items', [PaymentController::class, 'addItem'])->name('payments.items.store');
            Route::put('/payments/{record}/items/{item}', [PaymentController::class, 'updateItem'])->name('payments.items.update');
            Route::delete('/payments/{record}/items/{item}', [PaymentController::class, 'removeItem'])->name('payments.items.destroy');
            Route::post('/payments/{record}/void', [PaymentController::class, 'void'])->name('payments.void');
            Route::post('/payments/{record}/apply-credit', [PaymentController::class, 'applyCredit'])->name('payments.apply-credit');
            Route::post('/payments/{record}/prorate', [PaymentController::class, 'prorate'])->name('payments.prorate');
            Route::post('/payments/generate', [PaymentController::class, 'generate'])->name('payments.generate');
            Route::post('/payments', [PaymentController::class, 'store'])->name('payments.store');
            Route::put('/payments/{record}', [PaymentController::class, 'update'])->name('payments.update');
            Route::patch('/payments/{record}', [PaymentController::class, 'updateStatus'])->name('payments.status');
            Route::delete('/payments/{record}', [PaymentController::class, 'destroy'])->name('payments.destroy');

            // ---- Phase A: admin can act everywhere a teacher can ----------
            // These deliberately reuse the teacher controllers (no duplicated
            // logic). `canManage()` already grants admins, and `assignedClass()`
            // is null for them, so they get the unrestricted view.
            Route::get('/register/attendance', [TeacherAttendanceController::class, 'index'])->name('register.attendance');
            Route::post('/register/attendance/mark-all', [TeacherAttendanceController::class, 'markAll'])->name('register.attendance.mark-all');
            Route::post('/register/attendance/{student}/checkout', [TeacherAttendanceController::class, 'checkout'])->name('register.attendance.checkout');
            Route::post('/register/attendance/{student}', [TeacherAttendanceController::class, 'store'])->name('register.attendance.store');
            Route::post('/register/attendance/{student}/absent', [TeacherAttendanceController::class, 'absent'])->name('register.attendance.absent');

            Route::post('/register/medications/{medication}', [TeacherMedicationController::class, 'update'])->name('register.medications.update');
            Route::post('/register/absences/{absence}', [TeacherAbsenceController::class, 'update'])->name('register.absences.update');

            Route::get('/register/growth', [TeacherGrowthController::class, 'index'])->name('register.growth.index');
            Route::post('/register/growth', [TeacherGrowthController::class, 'store'])->name('register.growth.store');

            Route::get('/register/activities', [TeacherActivityController::class, 'index'])->name('register.activities.index');
            Route::post('/register/activities', [TeacherActivityController::class, 'store'])->name('register.activities.store');

            Route::get('/register/progress', [TeacherProgressController::class, 'index'])->name('register.progress.index');
            Route::post('/register/progress', [TeacherProgressController::class, 'store'])->name('register.progress.store');
            Route::post('/register/progress/group/conflicts', [TeacherProgressController::class, 'groupConflicts'])->name('register.progress.group.conflicts');
            Route::post('/register/progress/group', [TeacherProgressController::class, 'storeGroup'])->name('register.progress.group.store');
            Route::delete('/register/progress/group/{group}', [TeacherProgressController::class, 'destroyGroup'])->name('register.progress.group.destroy');
            Route::get('/register/progress/{student}/report', [TeacherProgressController::class, 'report'])->name('register.progress.report');
            Route::delete('/register/progress/{record}', [TeacherProgressController::class, 'destroy'])->name('register.progress.destroy');

            Route::get('/register/messages', [TeacherMessageController::class, 'index'])->name('register.messages.index');
            Route::get('/register/messages/{conversation}', [TeacherMessageController::class, 'show'])->name('register.messages.show');
            Route::post('/register/messages/{conversation}', [TeacherMessageController::class, 'store'])->name('register.messages.store');
            Route::post('/register/messages/student/{student}', [TeacherMessageController::class, 'openWithStudent'])->name('register.messages.open');
        });

    // Teacher portal
    Route::prefix('teacher')
        ->middleware('role:teacher')
        ->name('teacher.')
        ->group(function () {
            Route::get('/activities', [TeacherActivityController::class, 'index'])->name('activities.index');
            Route::post('/activities', [TeacherActivityController::class, 'store'])->name('activities.store');
            Route::get('/progress', [TeacherProgressController::class, 'index'])->name('progress.index');
            Route::post('/progress', [TeacherProgressController::class, 'store'])->name('progress.store');
            Route::post('/progress/group/conflicts', [TeacherProgressController::class, 'groupConflicts'])->name('progress.group.conflicts');
            Route::post('/progress/group', [TeacherProgressController::class, 'storeGroup'])->name('progress.group.store');
            Route::delete('/progress/group/{group}', [TeacherProgressController::class, 'destroyGroup'])->name('progress.group.destroy');
            Route::get('/progress/{student}/report', [TeacherProgressController::class, 'report'])->name('progress.report');
            Route::delete('/progress/{record}', [TeacherProgressController::class, 'destroy'])->name('progress.destroy');
            Route::get('/growth', [TeacherGrowthController::class, 'index'])->name('growth.index');
            Route::post('/growth', [TeacherGrowthController::class, 'store'])->name('growth.store');
            Route::get('/attendance', [TeacherAttendanceController::class, 'index'])->name('attendance.index');
            Route::post('/attendance/mark-all', [TeacherAttendanceController::class, 'markAll'])->name('attendance.mark-all');
            Route::post('/attendance/{student}/checkout', [TeacherAttendanceController::class, 'checkout'])->name('attendance.checkout');
            Route::post('/attendance/{student}', [TeacherAttendanceController::class, 'store'])->name('attendance.store');
            Route::post('/attendance/{student}/absent', [TeacherAttendanceController::class, 'absent'])->name('attendance.absent');
            Route::get('/memos', [TeacherMemoController::class, 'index'])->name('memos.index');
            Route::post('/memos', [TeacherMemoController::class, 'store'])->name('memos.store');
            Route::post('/medications/{medication}', [TeacherMedicationController::class, 'update'])->name('medications.update');
            Route::post('/absences/{absence}', [TeacherAbsenceController::class, 'update'])->name('absences.update');

            Route::get('/messages', [TeacherMessageController::class, 'index'])->name('messages.index');
            Route::get('/messages/{conversation}', [TeacherMessageController::class, 'show'])->name('messages.show');
            Route::post('/messages/{conversation}', [TeacherMessageController::class, 'store'])->name('messages.store');
            Route::post('/messages/student/{student}', [TeacherMessageController::class, 'openWithStudent'])->name('messages.open');
        });

    // Parent portal
    Route::prefix('parent')
        ->middleware('role:parent')
        ->name('parent.')
        ->group(function () {
            Route::get('/activities', [ParentActivityController::class, 'index'])->name('activities.index');
            Route::get('/children/{student}', [ParentChildController::class, 'show'])->name('children.show');
            Route::patch('/children/{student}/profile', [ParentChildController::class, 'updateProfile'])->name('children.profile');
            Route::get('/children/{student}/progress-report', [ParentChildController::class, 'report'])->name('children.progress-report');
            Route::post('/children/{student}/medications', [ParentMedicationController::class, 'store'])->name('medications.store');
            Route::post('/children/{student}/absences', [ParentAbsenceController::class, 'store'])->name('absences.store');
            Route::post('/absences/{absence}/document', [ParentAbsenceController::class, 'attach'])->name('absences.attach');
            Route::delete('/absences/{absence}', [ParentAbsenceController::class, 'destroy'])->name('absences.destroy');
            Route::get('/teachers', [ParentContactController::class, 'index'])->name('teachers.index');
            Route::get('/financials', [ParentFinancialController::class, 'index'])->name('financials.index');
            Route::get('/financials/statement', [ParentFinancialController::class, 'statement'])->name('financials.statement');
            Route::get('/financials/{record}/receipt', [ParentFinancialController::class, 'receipt'])->name('financials.receipt');
            Route::get('/memos', [ParentMemoController::class, 'index'])->name('memos.index');

            Route::get('/attendance', [ParentAttendanceController::class, 'index'])->name('attendance.index');
            Route::post('/payments/checkout', [ParentPaymentController::class, 'checkout'])->name('payments.checkout');
            Route::get('/payments/{payment}/success', [ParentPaymentController::class, 'success'])->name('payments.success');
            Route::get('/payments/{payment}/receipt', [ParentPaymentController::class, 'receipt'])->name('payments.receipt');

            Route::get('/messages', [ParentMessageController::class, 'index'])->name('messages.index');
            Route::get('/messages/{conversation}', [ParentMessageController::class, 'show'])->name('messages.show');
            Route::post('/messages/{conversation}', [ParentMessageController::class, 'store'])->name('messages.store');
            Route::post('/messages/student/{student}', [ParentMessageController::class, 'openWithStudent'])->name('messages.open');
        });

    // Profile (shared)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
