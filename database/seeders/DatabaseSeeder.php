<?php

namespace Database\Seeders;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Models\AbsenceRequest;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\AuthorisedCollector;
use App\Models\Centre;
use App\Models\Conversation;
use App\Models\DailyActivity;
use App\Models\EmergencyContact;
use App\Models\FeeItem;
use App\Models\FeeSetting;
use App\Models\FinancialRecord;
use App\Models\GrowthRecord;
use App\Models\Guardian;
use App\Models\MedicationRequest;
use App\Models\Memo;
use App\Models\Message;
use App\Models\Payment;
use App\Models\ProgressRecord;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Idempotent: safe to run on every container boot.
        if (User::query()->exists()) {
            $this->command?->warn('Data already present — skipping demo seed.');

            return;
        }

        // ---- Pricing -------------------------------------------------------
        FeeSetting::create(['monthly_fee' => 310.00, 'overtime_rate' => 6.00, 'is_active' => true]);

        FeeItem::query()
            ->where('category', 'tuition')
            ->where('default_amount', 0)
            ->update(['default_amount' => 310.00]);

        foreach ([
            ['name' => 'Yuran Buku', 'category' => 'books', 'amount' => 80.00, 'sort' => 10],
            ['name' => 'Yuran Baju', 'category' => 'uniform', 'amount' => 120.00, 'sort' => 20],
            ['name' => 'Yuran Kelab', 'category' => 'club', 'amount' => 30.00, 'sort' => 30],
        ] as $catalogue) {
            FeeItem::firstOrCreate(
                ['name' => $catalogue['name']],
                [
                    'category' => $catalogue['category'],
                    'default_amount' => $catalogue['amount'],
                    'is_recurring' => true,
                    'is_active' => true,
                    'sort_order' => $catalogue['sort'],
                ],
            );
        }

        // ---- Admin ---------------------------------------------------------
        $admin = User::create([
            'name' => 'Pentadbir PPAK UTHM',
            'email' => 'admin@ppakuthm.com',
            'password' => 'password123',
            'role' => UserRole::Admin,
            'status' => AccountStatus::Active,
        ]);

        // ---- Teachers ------------------------------------------------------
        $teacherData = [
            ['Nurul Syazana binti Abdu Ghani', 'teacher@ppakuthm.com', '950120-03-5512', '0111234567', '6bintang'],
            ['Farha Nur binti Ismail', 'farha@example.com', '930408-02-5524', '0128765432', '5tahun'],
            ['Ahmad Zaki bin Osman', 'zaki@example.com', '910911-14-5549', '0135557788', '5tahun'],
            ['Siti Hajar binti Mohamad Asbar', 'hajar@example.com', '960223-06-5535', '0147778899', '5tahun'],
        ];

        $teachers = collect($teacherData)->map(fn ($t) => User::create([
            'name' => $t[0],
            'email' => $t[1],
            'ic_number' => str_replace('-', '', $t[2]),
            'phone' => $t[3],
            'password' => 'password123',
            'role' => UserRole::Teacher,
            'class' => $t[4],
            'status' => AccountStatus::Active,
            'email_verified_at' => now(),
        ]));

        $demoTeacher = $teachers->first();

        // ---- Parents -------------------------------------------------------
        $parentData = [
            ['Ahmad Faizal bin Hassan', 'parent@ppakuthm.com', '800101-01-5523', '0134567890', AccountStatus::Active],
            ['Noraini binti Yusof', 'noraini@example.com', '850312-08-5566', '0192345678', AccountStatus::Active],
            ['Mohd Syafiq bin Rahman', 'syafiq@example.com', '900524-14-5531', '0178889900', AccountStatus::Active],
            ['Siti Nurhaliza binti Omar', 'pending@ppakuthm.com', '870705-06-5588', '0166667788', AccountStatus::Pending],
            ['Abdul Rahim bin Ismail', 'rahim@example.com', '820219-04-5577', '0112223344', AccountStatus::Active],
            ['Zaleha binti Ahmad', 'zaleha@example.com', '780915-08-5544', '0159998877', AccountStatus::Active],
        ];

        $parents = collect($parentData)->map(fn ($p) => User::create([
            'name' => $p[0],
            'email' => $p[1],
            'ic_number' => str_replace('-', '', $p[2]),
            'phone' => $p[3],
            'password' => 'password123',
            'role' => UserRole::Parent,
            'status' => $p[4],
            'email_verified_at' => $p[4] === AccountStatus::Active ? now() : null,
            'activation_token' => $p[4] === AccountStatus::Pending ? Str::random(64) : null,
        ]));

        $demoParent = $parents->first();

        // ---- Children (child name + bin/binti <father>) --------------------
        // [parent index, name, age, class, gender, extra profile fields]
        $childData = [
            [0, 'Muhammad Adam bin Ahmad Faizal', 6, '6bintang', 'male', [
                'mykid' => '200314-01-0521', 'allergies' => 'Peanuts, shellfish',
                'blood_type' => 'O+', 'immunisation_status' => 'complete',
                'doctor_name' => 'Dr. Tan Wei Ming', 'doctor_phone' => '07-434 1122',
                'medical_consent' => true, 'ethnicity' => 'Melayu', 'religion' => 'Islam',
            ]],
            [0, 'Nur Aisyah binti Ahmad Faizal', 5, '5tahun', 'female', [
                'mykid' => '210628-01-0188', 'blood_type' => 'A+',
                'immunisation_status' => 'complete', 'medical_consent' => true,
                'ethnicity' => 'Melayu', 'religion' => 'Islam',
            ]],
            [0, 'Nur Fatihah binti Ahmad Faizal', 4, '5tahun', 'female', [
                'mykid' => '220905-01-0334', 'immunisation_status' => 'partial',
                'immunisation_notes' => 'Booster due in December', 'blood_type' => 'A+',
                'medical_consent' => true, 'ethnicity' => 'Melayu', 'religion' => 'Islam',
            ]],
            [1, 'Ahmad Danial bin Amran', 6, '6bintang', 'male', [
                'mykid' => '200421-01-0777', 'allergies' => 'Dust, pollen',
                'blood_type' => 'B+', 'immunisation_status' => 'complete',
                'medical_consent' => true, 'ethnicity' => 'Melayu', 'religion' => 'Islam',
            ]],
            [2, 'Muhammad Harith bin Mohd Syafiq', 5, '5tahun', 'male', [
                'mykid' => '210110-01-0412', 'blood_type' => 'O+',
                'immunisation_status' => 'complete', 'has_special_needs' => true,
                'special_needs_notes' => 'Speech therapy every Tuesday; responds well to routines.',
                'dietary_restrictions' => 'No nuts (see allergies)', 'allergies' => 'Cashews',
                'doctor_name' => 'Dr. Siti Nurhaliza', 'doctor_phone' => '07-431 8899',
                'medical_consent' => true, 'ethnicity' => 'Melayu', 'religion' => 'Islam',
            ]],
            [2, 'Muhammad Luqman bin Mohd Syafiq', 6, '6bintang', 'male', [
                'mykid' => '200719-01-0250', 'blood_type' => 'O+',
                'immunisation_status' => 'complete', 'medical_consent' => true,
                'ethnicity' => 'Melayu', 'religion' => 'Islam',
            ]],
            [3, 'Nur Safiya binti Rizal', 5, '5tahun', 'female', [
                'mykid' => '210501-01-0963', 'blood_type' => 'AB+',
                'immunisation_status' => 'complete', 'medical_consent' => true,
                'ethnicity' => 'Melayu', 'religion' => 'Islam',
            ]],
            [4, 'Muhamad Zikry bin Abdul Rahim', 6, '6bintang', 'male', [
                'mykid' => '200802-01-0104', 'blood_type' => 'B-',
                'immunisation_status' => 'exempt', 'immunisation_notes' => 'Medical exemption on file.',
                'medical_consent' => true, 'ethnicity' => 'Melayu', 'religion' => 'Islam',
            ]],
            [4, 'Nur Aliya binti Abdul Rahim', 4, '5tahun', 'female', [
                'mykid' => '220111-01-0620', 'blood_type' => 'B-',
                'immunisation_status' => 'partial', 'dietary_restrictions' => 'Lactose intolerant',
                'medical_consent' => true, 'ethnicity' => 'Melayu', 'religion' => 'Islam',
            ]],
            [5, 'Nurul Iman binti Kamal', 5, '5tahun', 'female', [
                'mykid' => '210923-01-0881', 'blood_type' => 'A-',
                'immunisation_status' => 'complete', 'medical_consent' => true,
                'ethnicity' => 'Melayu', 'religion' => 'Islam',
            ]],
        ];

        $streets = ['Dahlia', 'Kenanga', 'Melor', 'Cempaka', 'Anggerik', 'Seroja', 'Teratai', 'Bunga Raya'];

        $students = collect($childData)->map(function ($c) use ($parents, $streets) {
            $extra = $c[5] ?? [];

            return Student::create([
                'parent_id' => $parents[$c[0]]->id,
                'name' => $c[1],
                'age' => $c[2],
                'class' => $c[3],
                'gender' => $c[4],
                'nationality' => 'malaysian',
                'address' => 'No. '.random_int(1, 60).', Jalan '.$streets[array_rand($streets)].', Parit Raja, Batu Pahat, Johor',
                'date_of_birth' => today()->subYears($c[2])->subDays(random_int(10, 300))->toDateString(),
                'enrolment_date' => today()->subMonths(random_int(3, 20))->toDateString(),
                'medical_consent_at' => ! empty($extra['medical_consent']) ? now() : null,
                ...$extra,
            ]);
        });

        $demoStudent = $students->first();

        // ---- Centres -------------------------------------------------------
        // Spread the demo children and staff across the two centres so the
        // centre switcher, per-centre dashboards and fee rates are all
        // demonstrable on a fresh seed. (The backfill migration only covers
        // rows that already existed when centres were introduced.)
        $khalifah = Centre::where('code', 'khalifah-junior')->first();
        $taska = Centre::where('code', 'taska-hikmah')->first();

        if ($khalifah && $taska) {
            $students->each(fn (Student $student, int $i) => $student->update([
                'centre_id' => $i >= $students->count() - 3 ? $taska->id : $khalifah->id,
            ]));

            $teachers->each(fn (User $teacher, int $i) => $teacher->centres()->sync(match ($i) {
                3 => [$taska->id],            // second centre
                2 => [$taska->id],            // Taska class teacher
                default => [$khalifah->id],
            }));
        }

        // A centre-specific rate overrides the global one (demonstrates G-i5).
        if ($taska) {
            FeeSetting::create([
                'centre_id' => $taska->id,
                'monthly_fee' => 290.00,
                'overtime_rate' => 6.00,
                'is_active' => true,
            ]);
        }

        // ---- Guardians, emergency contacts & authorised collectors --------
        // Every child gets a mother + father; a couple get an extra contact or
        // collector so the safeguarding flows are demonstrable.
        $jobs = ['Guru', 'Jurutera', 'Kerani', 'Penolong Kanan', 'Penjaga Kedai', 'Jururawat'];

        foreach ($students as $index => $student) {
            $father = $student->parent;
            $family = explode(' ', $father?->name ?? 'Ahmad')[0];

            Guardian::create([
                'student_id' => $student->id,
                'user_id' => $father?->id,
                'name' => $father?->name ?? 'Bapa '.$student->name,
                'relationship' => 'father',
                'ic_number' => '80'.random_int(100000, 999999).'01',
                'phone' => '01'.random_int(10000000, 99999999),
                'email' => $father?->email,
                'occupation' => $jobs[array_rand($jobs)],
                'is_primary' => true,
                'can_collect' => true,
            ]);

            Guardian::create([
                'student_id' => $student->id,
                'name' => 'Nor '.$family.' binti '.$family,
                'relationship' => 'mother',
                'ic_number' => '81'.random_int(100000, 999999).'01',
                'phone' => '01'.random_int(10000000, 99999999),
                'occupation' => $jobs[array_rand($jobs)],
                'is_primary' => false,
                'can_collect' => true,
            ]);

            EmergencyContact::create([
                'student_id' => $student->id,
                'name' => $family.' bin Hassan',
                'relationship' => 'grandparent',
                'phone' => '01'.random_int(10000000, 99999999),
                'priority' => 1,
            ]);

            // A couple of children also have a non-family authorised collector.
            if ($index % 4 === 0) {
                EmergencyContact::create([
                    'student_id' => $student->id,
                    'name' => 'Puan Selvi a/p Raman',
                    'relationship' => 'other',
                    'phone' => '01'.random_int(10000000, 99999999),
                    'priority' => 2,
                ]);

                AuthorisedCollector::create([
                    'student_id' => $student->id,
                    'name' => 'Abang '.$family,
                    'relationship' => 'uncle',
                    'phone' => '01'.random_int(10000000, 99999999),
                    'ic_number' => '90'.random_int(100000, 999999).'01',
                    'is_active' => true,
                    'notes' => 'Authorised for Thursday pickups only.',
                ]);
            }
        }

        // ---- Memos ---------------------------------------------------------
        Memo::create([
            'author_id' => $admin->id,
            'centre_id' => $khalifah?->id,
            'title' => 'Sambutan Hari Kanak-Kanak — "Bintang Kecil Bersinar"',
            'description' => "Tarikh: 23 Oktober 2025 (Khamis)\nMasa: 8:30 pagi – 12:00 tengah hari\nTempat: Dewan Serbaguna, PPAK UTHM\n\nAcara ini bertujuan meraikan setiap kanak-kanak. Program dimulakan dengan perarakan kostum, persembahan nyanyian dan tarian, sukaneka ringan, serta sesi bercerita.",
        ]);

        Memo::create([
            'author_id' => $admin->id,
            'centre_id' => $khalifah?->id,
            'title' => 'Karnival Mini Merdeka — "Saya Sayang Malaysia"',
            'description' => "Tarikh: 28 Ogos 2025 (Khamis)\nMasa: 9:00 pagi – 11:30 pagi\nTempat: PPAK UTHM\n\nPerarakan dengan bendera kecil, nyanyian lagu patriotik, bengkel kraf dan kuiz mudah untuk menyemai semangat patriotik.",
        ]);

        Memo::create([
            'author_id' => $admin->id,
            'centre_id' => $taska?->id,
            'title' => 'Hari Sains & Alam Sekitar — "Cilik Eksperimen"',
            'description' => "Tarikh: 12 November 2025 (Rabu)\nMasa: 8:30 pagi – 11:45 pagi\nTempat: PPAK UTHM\n\nAktiviti eksperimen mudah seperti gunung berapi baking soda dan penanaman biji kacang, bagi mencetuskan minat terhadap sains dan alam sekitar.",
        ]);

        // ---- Financial records --------------------------------------------
        // Coherent months: due on the 7th, paid on the 5th. April + June stay
        // unpaid, so they render as Overdue (those due dates are in the past).
        $feeMonths = [
            ['January', 0.0, 'paid'],
            ['February', 0.0, 'paid'],
            ['March', 0.0, 'paid'],
            ['April', 0.0, 'unpaid'],
            ['May', 1.0, 'paid'],
            ['June', 0.0, 'unpaid'],
        ];

        foreach ($feeMonths as [$month, $ot, $status]) {
            FinancialRecord::create([
                'student_id' => $demoStudent->id,
                'month' => $month,
                'due_on' => Carbon::parse("7 {$month} ".now()->year)->toDateString(),
                'overtime_hours' => $ot,
                'amount' => 310.00 + ($ot * 6.00),
                'status' => $status,
                'paid_on' => $status === 'paid'
                    ? Carbon::parse("5 {$month} ".now()->year)->toDateString()
                    : null,
            ]);
        }

        // Unpaid records for other children (Khalifah → the global RM 310 rate).
        FinancialRecord::create([
            'student_id' => $students[3]->id,
            'month' => 'June',
            'due_on' => Carbon::parse('7 June '.now()->year)->toDateString(),
            'overtime_hours' => 0,
            'amount' => 310.00,
            'status' => 'unpaid',
        ]);

        FinancialRecord::create([
            'student_id' => $students[4]->id,
            'month' => 'June',
            'due_on' => Carbon::parse('7 June '.now()->year)->toDateString(),
            'overtime_hours' => 2,
            'amount' => 322.00,
            'status' => 'unpaid',
        ]);

        // A Taska child on the centre's own rate (RM 290).
        FinancialRecord::create([
            'student_id' => $students[7]->id,
            'month' => 'June',
            'due_on' => Carbon::parse('7 June '.now()->year)->toDateString(),
            'overtime_hours' => 0,
            'amount' => 290.00,
            'status' => 'unpaid',
        ]);

        // Give legacy/demo fee records a visible line item so the itemised
        // invoice and receipt screens have something to show on a fresh seed.
        $defaultFeeItem = FeeItem::query()->active()->where('category', 'tuition')->orderBy('sort_order')->first();

        FinancialRecord::query()->whereDoesntHave('items')->get()->each(function (FinancialRecord $record) use ($defaultFeeItem) {
            $record->items()->create([
                'fee_item_id' => $defaultFeeItem?->id,
                'kind' => 'charge',
                'source' => 'migrated',
                'description' => $defaultFeeItem?->name ?? __('monthly_fee'),
                'category' => 'tuition',
                'quantity' => 1,
                'unit_amount' => (float) $record->amount,
                'total' => (float) $record->amount,
            ]);

            $record->forceFill([
                'subtotal' => $record->amount,
                'discount_total' => 0,
            ])->saveQuietly();
        });

        // Give the demo parent a real payment ledger for the already-paid
        // invoices, so payment history, receipts and the admin ledger all have
        // representative data on a fresh seed.
        FinancialRecord::query()
            ->where('status', FinancialRecord::STATUS_PAID)
            ->whereDoesntHave('allocations')
            ->with('student.parent')
            ->get()
            ->each(function (FinancialRecord $record, int $index) {
                $parent = $record->student?->parent;

                if (! $parent) {
                    return;
                }

                $payment = Payment::create([
                    'user_id' => $parent->id,
                    'student_id' => $record->student_id,
                    'amount' => (float) $record->amount,
                    'method' => $index % 2 === 0 ? 'cash' : 'bank_transfer',
                    'reference' => 'DEMO-'.str_pad((string) $record->id, 4, '0', STR_PAD_LEFT),
                    'status' => Payment::STATUS_PAID,
                    'paid_at' => $record->paid_on?->copy()->setTime(9, 0) ?? now(),
                    'financial_record_ids' => [$record->id],
                ]);

                $payment->allocations()->create([
                    'financial_record_id' => $record->id,
                    'amount' => (float) $record->amount,
                ]);
            });

        // ---- Today/yesterday records for the demo child --------------------
        DailyActivity::create([
            'student_id' => $demoStudent->id,
            'teacher_id' => $demoTeacher->id,
            'date' => now()->subDay()->toDateString(),
            'afternoon_sleep' => 'yes',
            'medication' => 'no',
            'shower' => 'yes',
            'brush_teeth' => 'yes',
            'drink_milk' => 'yes',
            'breakfast' => 'yes',
            'lunch' => 'yes',
            'afternoon_snack' => 'yes',
            'eat_fruits' => 'yes',
            'tantrum_crying' => 'no',
            'health_issues' => 'no',
            'injuries' => 'no',
            'treatment_notes' => 'Selesa hari ini.',
        ]);

        ProgressRecord::create([
            'student_id' => $demoStudent->id,
            'teacher_id' => $demoTeacher->id,
            'date' => now()->subDay()->toDateString(),
            'sub_theme' => 'dalaman',
            'activity_done' => 'Good',
            'child_proficiency' => 'Good',
            'permata_activity' => 'Drawing',
            'free_activity' => 'Learning',
            'development_proficiency' => 'Social Skills',
            'notes' => 'Aktif dan menunjukkan kemajuan.',
        ]);

        // ---- Attendance ----------------------------------------------------
        // Today: several children arrive (one with an elevated temperature and
        // a health note, one goes home with a collector). Taska children too,
        // so the centre switcher shows data in both registers. Yesterday: a
        // full day for the demo child (history).
        $at = fn (string $hm, ?Carbon $day = null) => ($day ?? today())->copy()
            ->setTime((int) substr($hm, 0, 2), (int) substr($hm, 3, 2));

        Attendance::create([
            'student_id' => $demoStudent->id,
            'date' => today()->toDateString(),
            'arrived_at' => $at('07:30'),
            'arrived_by' => $demoTeacher->id,
            'temperature' => 37.8,
            'health_note' => 'Slight fever this morning — monitoring.',
        ]);

        Attendance::create([
            'student_id' => $students[1]->id,
            'date' => today()->toDateString(),
            'arrived_at' => $at('07:45'),
            'arrived_by' => $demoTeacher->id,
        ]);

        Attendance::create([
            'student_id' => $students[3]->id,
            'date' => today()->toDateString(),
            'arrived_at' => $at('08:05'),
            'arrived_by' => $demoTeacher->id,
            'departed_at' => $at('16:30'),
            'departed_by' => $demoTeacher->id,
            'collected_by' => 'Grandmother',
            'checkout_note' => 'Collected by grandmother.',
        ]);

        Attendance::create([
            'student_id' => $students[5]->id,
            'date' => today()->toDateString(),
            'arrived_at' => $at('07:50'),
            'arrived_by' => $demoTeacher->id,
        ]);

        // Taska Hikmah children (teacher 3 works there).
        foreach ([$students[7], $students[8]] as $i => $child) {
            Attendance::create([
                'student_id' => $child->id,
                'date' => today()->toDateString(),
                'arrived_at' => $at($i === 0 ? '08:10' : '07:55'),
                'arrived_by' => $teachers[3]->id,
            ]);
        }

        Attendance::create([
            'student_id' => $demoStudent->id,
            'date' => now()->subDay()->toDateString(),
            'arrived_at' => $at('07:30', now()->subDay()),
            'arrived_by' => $demoTeacher->id,
            'departed_at' => $at('17:15', now()->subDay()),
            'departed_by' => $demoTeacher->id,
            'collected_by' => 'Father',
        ]);

        // ---- Medication ----------------------------------------------------
        MedicationRequest::create([
            'student_id' => $demoStudent->id,
            'requested_by' => $demoParent->id,
            'date' => today()->toDateString(),
            'medicine' => 'Paracetamol',
            'dosage' => '5ml',
            'time_due' => '13:00',
            'notes' => 'Only if the fever returns.',
            'status' => 'pending',
        ]);

        MedicationRequest::create([
            'student_id' => $demoStudent->id,
            'requested_by' => $demoParent->id,
            'date' => now()->subDay()->toDateString(),
            'medicine' => 'Vitamin C',
            'dosage' => '1 tablet',
            'time_due' => '11:00',
            'status' => 'given',
            'given_at' => now()->subDay()->setTime(11, 5),
            'given_by' => $demoTeacher->id,
            'administered_note' => 'Taken with water.',
        ]);

        // ---- Growth --------------------------------------------------------
        foreach ([[now()->subMonths(3), 110.0, 17.5], [now()->subDay(), 113.0, 19.0]] as [$date, $h, $w]) {
            GrowthRecord::create([
                'student_id' => $demoStudent->id,
                'date' => $date->toDateString(),
                'height_cm' => $h,
                'weight_kg' => $w,
                'bmi' => GrowthRecord::bmiFor($h, $w),
                'recorded_by' => $demoTeacher->id,
            ]);
        }

        // A couple of classmates, so the class-average BMI is meaningful.
        foreach ([$students[1], $students[3]] as $child) {
            $h = 108.0 + random_int(0, 8);
            $w = 16.0 + random_int(0, 5);

            GrowthRecord::create([
                'student_id' => $child->id,
                'date' => now()->subDay()->toDateString(),
                'height_cm' => $h,
                'weight_kg' => $w,
                'bmi' => GrowthRecord::bmiFor($h, $w),
                'recorded_by' => $demoTeacher->id,
            ]);
        }

        // ---- Absence request ----------------------------------------------
        AbsenceRequest::create([
            'student_id' => $students[1]->id,
            'requested_by' => $demoParent->id,
            'start_date' => now()->addDays(2)->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
            'type' => 'sick',
            'reason' => 'Doctor appointment and fever.',
            'status' => 'pending',
        ]);

        // ---- Activity log --------------------------------------------------
        ActivityLog::create([
            'user_id' => $admin->id,
            'action' => 'student.created',
            'subject_type' => Student::class,
            'subject_id' => $demoStudent->id,
            'description' => $demoStudent->name,
            'ip' => '127.0.0.1',
        ]);

        ActivityLog::create([
            'user_id' => $admin->id,
            'action' => 'fees.updated',
            'description' => 'Global monthly fee set to RM 310.',
            'properties' => ['monthly_fee' => 310.00],
            'ip' => '127.0.0.1',
        ]);

        ActivityLog::create([
            'user_id' => $admin->id,
            'action' => 'memo.created',
            'description' => 'Sambutan Hari Kanak-Kanak',
            'ip' => '127.0.0.1',
        ]);

        // ---- Conversation between the demo parent & teacher ---------------
        $conversation = Conversation::create([
            'student_id' => $demoStudent->id,
            'teacher_id' => $demoTeacher->id,
        ]);

        Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $demoTeacher->id,
            'body' => 'Selamat pagi! Anak tuan menunjukkan perkembangan yang baik hari ini.',
        ]);

        Message::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $demoParent->id,
            'body' => 'Alhamdulillah, terima kasih cikgu!',
        ]);

        $this->command?->info('Seeded admin, teachers, parents, children, centres, attendance, health, growth, fees and chat.');
    }
}
