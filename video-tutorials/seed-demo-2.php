<?php
// Accounting + HR demo data for the DEMO database only. Run AFTER seed-demo.php.
use App\Models\User;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Services\LedgerService;
use App\Modules\Accounting\Services\PeriodService;
use App\Modules\Branches\Models\Branch;
use App\Modules\Core\Permissions;
use App\Modules\Expenses\Models\Expense;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Services\ExpenseService;
use App\Modules\HR\Services\HrService;
use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Services\PayrollService;
use App\Modules\Treasury\Models\BankAccount;
use App\Modules\Treasury\Services\TreasuryService;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (app()->isProduction() || ! str_contains((string) config('database.connections.sqlite.database'), 'demo.sqlite')) {
    exit("Refusing: not the demo database.\n");
}
$step = function (string $name, callable $fn) {
    try { $r = $fn(); echo "ok   $name\n"; return $r; } catch (Throwable $e) { echo "FAIL $name: ".Str::limit($e->getMessage(), 220)."\n"; return null; }
};

$demoPw = getenv('VIDEO_DEMO_PASSWORD') ?: exit("Set VIDEO_DEMO_PASSWORD first.\n");
$admin = User::where('email', 'admin@example.test')->first();
$cashier = User::where('email', 'cashier@example.test')->first();
$second = User::firstOrCreate(['email' => 'accountant@example.test'], ['name' => 'Demo Accountant', 'password' => $demoPw, 'locale' => 'ar']);
$second->assignRole(Permissions::SUPER_ADMIN_ROLE);
[$b1, $b2, $b3] = Branch::orderBy('id')->get()->all();
$second->branches()->syncWithoutDetaching([$b1->id, $b2->id, $b3->id]);
auth()->login($admin);

$acc = fn (string $code) => (int) Account::where('code', $code)->value('id');
$treasury = app(TreasuryService::class);
$register = $treasury->defaultRegister($b1->id);
$bank = BankAccount::orderBy('id')->first();

// Owner capital paid into the bank so that rent and salaries can be paid from it.
$ledger0 = app(LedgerService::class);
$step('capital injection', function () use ($ledger0, $b1, $bank, $acc) {
    $e = $ledger0->createManual(['entry_date' => now()->subDays(25)->toDateString(), 'branch_id' => $b1->id, 'memo' => 'رأس مال مضاف للبنك'], [
        ['account' => $bank->account_id, 'debit' => 6000000], ['account' => $acc('3100'), 'credit' => 6000000],
    ]);
    return $ledger0->postDraft($e);
});
// Money moved from the drawer to the bank.
$step('cash -> bank transfer', fn () => $treasury->recordMovement(['type' => 'transfer', 'branch_id' => $b1->id, 'amount' => 150000, 'from' => $register, 'to' => $bank, 'notes' => 'إيداع إيراد الأسبوع']));

// Expenses (created by admin, approved by the second user: self-approval is forbidden).
$cats = ExpenseCategory::where('is_active', true)->orderBy('id')->get();
$ex = app(ExpenseService::class);
$expenses = [
    [6, 0, 'إيجار المحل عن ديسمبر', 800000, 'bank'],
    [4, 1, 'فاتورة الكهرباء', 95000, 'cash'],
    [3, 2, 'مواد تنظيف ومستلزمات', 18000, 'cash'],
    [2, 3, 'إعلان على فيسبوك', 60000, 'instapay'],
    [1, 4, 'صيانة التكييف', 45000, 'cash'],
];
$made = [];
foreach ($expenses as [$daysAgo, $ci, $desc, $amount, $src]) {
    $made[] = $step("expense: $desc", function () use ($ex, $cats, $b1, $register, $bank, $daysAgo, $ci, $desc, $amount, $src) {
        return $ex->save(['branch_id' => $b1->id, 'expense_category_id' => $cats[$ci % $cats->count()]->id, 'expense_date' => now()->subDays($daysAgo)->toDateString(),
            'description' => $desc, 'amount' => $amount, 'payment_source' => $src, 'cash_register_id' => $src === 'cash' ? $register->id : null,
            'bank_account_id' => $src === 'bank' ? $bank->id : null]);
    });
}
foreach ($made as $i => $e) {
    if (! $e) { continue; }
    $step("submit #$i", fn () => $ex->submit($e));
}
auth()->login($second);
foreach ($made as $i => $e) {
    if (! $e || $i >= 3) { continue; }   // leave two awaiting approval
    $step("approve #$i", fn () => $ex->approve($e->fresh()));
}
auth()->login($admin);

// Manual journal entry (posted) + one draft.
$ledger = app(LedgerService::class);
$step('manual journal posted', function () use ($ledger, $b1, $acc) {
    $e = $ledger->createManual(['entry_date' => now()->subDays(3)->toDateString(), 'branch_id' => $b1->id, 'memo' => 'شراء أثاث للمحل'], [
        ['account' => $acc('1210'), 'debit' => 250000], ['account' => $acc('3100'), 'credit' => 250000],
    ]);
    return $ledger->postDraft($e);
});
$step('manual journal draft', fn () => $ledger->createManual(['entry_date' => now()->toDateString(), 'branch_id' => $b1->id, 'memo' => 'قيد تسوية مسودة'], [
    ['account' => $acc('6100'), 'debit' => 10000], ['account' => $acc('2130'), 'credit' => 10000],
]));

// HR / payroll
$payroll = app(PayrollService::class);
$people = [
    ['أحمد سمير', 'مدير الفرع', 1200000, $admin?->id, '2024-02-01'],
    ['نورا عبد الله', 'كاشير', 650000, $cashier?->id, '2025-03-10'],
    ['ياسر مصطفى', 'فني بصريات', 900000, null, '2023-09-15'],
    ['ريم حسام', 'مندوبة مبيعات', 600000, null, '2025-11-01'],
];
$emps = [];
foreach ($people as [$name, $job, $salary, $uid, $hired]) {
    $emps[] = $step("employee $name", fn () => $payroll->saveEmployee(['branch_id' => $b1->id, 'user_id' => $uid, 'name' => $name, 'job_title' => $job,
        'phone' => '0100'.random_int(1000000, 9999999), 'base_salary' => $salary, 'hired_on' => $hired, 'is_active' => true]));
}
$hr = app(HrService::class);
$step('salary raise', fn () => $hr->changeSalary($emps[2], 950000, now()->subDays(20)->toDateString(), 'علاوة سنوية'));
$step('advance', fn () => $payroll->giveAdvance($emps[3], 50000, 'cash', $register->id, null, 'سلفة شخصية'));

$statuses = ['present', 'present', 'present', 'late', 'present', 'present', 'absent', 'present', 'half_day', 'present'];
foreach ($emps as $ei => $emp) {
    if (! $emp) { continue; }
    $n = 0;
    for ($d = 1; $d <= 14; $d++) {
        $date = now()->subDays($d);
        if ($date->isFriday() || $date->toDateString() < $emp->hired_on?->toDateString()) { continue; }
        $st = $statuses[($d + $ei * 3) % count($statuses)];
        $in = $st === 'late' ? '09:40' : '09:00';
        $step("attendance $ei/$d", fn () => $hr->markAttendance($emp, $date->toDateString(), $st, in_array($st, ['absent']) ? null : $in, in_array($st, ['absent']) ? null : ($st === 'half_day' ? '13:00' : '17:00')));
        $n++;
    }
}
$step('leave approved', function () use ($hr, $emps) {
    $l = $hr->requestLeave($emps[2], 'sick', now()->addDays(10)->toDateString(), now()->addDays(14)->toDateString(), 'إجازة عائلية');
    return $hr->decideLeave($l, true, 'موافق');
});
$step('leave pending', fn () => $hr->requestLeave($emps[3], 'sick', now()->addDays(2)->toDateString(), now()->addDays(3)->toDateString(), 'وعكة صحية'));
$step('leave rejected', function () use ($hr, $emps) {
    $l = $hr->requestLeave($emps[1], 'unpaid', now()->addDays(20)->toDateString(), now()->addDays(27)->toDateString(), 'سفر');
    return $hr->decideLeave($l, false, 'الفترة مزدحمة');
});
foreach ([[1, 4, 'التزام ممتاز بالمواعيد وقيادة الفريق', 'التوسع في التدريب'], [2, 5, 'دقة عالية في قياس النظر', 'تحسين التوثيق'], [3, 3, 'نشاط في البيع', 'معرفة أكثر بالمنتجات']] as [$i, $rating, $s, $imp]) {
    $step("review $i", fn () => $hr->addReview($emps[$i], ['period_start' => now()->subMonths(3)->toDateString(), 'period_end' => now()->toDateString(), 'rating' => $rating, 'strengths' => $s, 'improvements' => $imp]));
}
// Payroll runs: previous month paid, current month draft.
$step('payroll november paid', function () use ($payroll, $b1, $bank) {
    $run = $payroll->createRun($b1->id, 2026, 11);
    $payroll->approve($run);
    return $payroll->pay($run->fresh(), 'bank', null, $bank->id);
});
$step('payroll december draft', fn () => $payroll->createRun($b1->id, 2026, 12));
$step('close november', fn () => app(PeriodService::class)->close(2026, 11));
echo "done\n";
