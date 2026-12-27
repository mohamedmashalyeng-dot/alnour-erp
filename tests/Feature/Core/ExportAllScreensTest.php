<?php

namespace Tests\Feature\Core;

use App\Modules\Accounting\Livewire\AgingReport;
use App\Modules\Accounting\Livewire\BalanceSheet;
use App\Modules\Accounting\Livewire\CashFlow;
use App\Modules\Accounting\Livewire\ChartOfAccounts;
use App\Modules\Accounting\Livewire\GeneralLedger;
use App\Modules\Accounting\Livewire\IncomeStatement;
use App\Modules\Accounting\Livewire\JournalIndex;
use App\Modules\Accounting\Livewire\RevenueReport;
use App\Modules\Accounting\Livewire\TrialBalance;
use App\Modules\Accounting\Livewire\VatReport;
use App\Modules\Accounting\Models\Account;
use App\Modules\Branches\Livewire\BranchIndex;
use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Livewire\BrandIndex;
use App\Modules\Catalog\Livewire\CategoryIndex;
use App\Modules\Catalog\Livewire\ProductIndex;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Core\Concerns\ExportsTable;
use App\Modules\Core\Livewire\AuditLogIndex;
use App\Modules\Customers\Livewire\CustomerIndex;
use App\Modules\Customers\Livewire\CustomerShow;
use App\Modules\Customers\Models\Customer;
use App\Modules\Expenses\Livewire\BranchExpenses;
use App\Modules\Expenses\Livewire\ExpenseIndex;
use App\Modules\HR\Livewire\EmployeeDirectory;
use App\Modules\HR\Livewire\LeaveIndex;
use App\Modules\HR\Livewire\PerformanceReport;
use App\Modules\Inventory\Livewire\MovementIndex;
use App\Modules\Inventory\Livewire\StockIndex;
use App\Modules\Inventory\Livewire\TransferIndex;
use App\Modules\Optical\Livewire\LoyaltyIndex;
use App\Modules\Optical\Livewire\PrescriptionIndex;
use App\Modules\Optical\Livewire\RepairIndex;
use App\Modules\Optical\Livewire\WarrantyIndex;
use App\Modules\Payments\Livewire\PaymentIndex;
use App\Modules\Payroll\Livewire\EmployeeIndex;
use App\Modules\Payroll\Livewire\PayrollIndex;
use App\Modules\Payroll\Livewire\PayrollShow;
use App\Modules\Payroll\Services\PayrollService;
use App\Modules\Imports\Livewire\LegacyArchive;
use App\Modules\Purchasing\Livewire\PurchaseIndex;
use App\Modules\Purchasing\Services\PurchaseService;
use App\Modules\Sales\Livewire\DeliveryIndex;
use App\Modules\Sales\Livewire\ReturnIndex;
use App\Modules\Sales\Livewire\SaleIndex;
use App\Modules\Sales\Services\SaleService;
use App\Modules\Suppliers\Livewire\SupplierIndex;
use App\Modules\Suppliers\Livewire\SupplierShow;
use App\Modules\Suppliers\Models\Supplier;
use App\Modules\Treasury\Livewire\BankIndex;
use App\Modules\Treasury\Livewire\CashIndex;
use App\Modules\Users\Livewire\UserIndex;
use App\Modules\Website\Livewire\InquiryIndex;
use App\Modules\Website\Livewire\WebsiteProducts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Livewire;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Every screen that has an export button must really produce Excel, CSV and PDF files from real data:
 * this catches a wrong column mapping or a missing relation before a user does.
 */
class ExportAllScreensTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Customer $customer;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::factory()->create(['code' => 'EX1']);
        $this->actingAsSuperAdmin();
        $brand = Brand::factory()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create(['selling_price' => 25000, 'brand_id' => $brand->id, 'category_id' => $category->id]);
        $product->forceFill(['cost_price' => 10000])->save();
        $this->customer = Customer::factory()->create();
        $this->supplier = Supplier::factory()->create();
        $this->stock($this->branch, $product, 20);

        app(SaleService::class)->complete(['uuid' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer_id' => $this->customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => 20000]]]);

        $purchases = app(PurchaseService::class);
        $po = $purchases->saveDraft(['supplier_id' => $this->supplier->id, 'branch_id' => $this->branch->id, 'order_date' => today()->toDateString(),
            'supplier_invoice_number' => 'SUP-1', 'lines' => [['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 10000, 'discount' => 0]]]);
        $purchases->receive($purchases->confirm($po));
    }

    /** @return array<string, array{0: class-string<Component>, 1?: array}> */
    public static function screens(): array
    {
        $all = [
            SaleIndex::class, ProductIndex::class, PaymentIndex::class, CustomerIndex::class, SupplierIndex::class, PurchaseIndex::class,
            StockIndex::class, MovementIndex::class, TransferIndex::class, ReturnIndex::class, DeliveryIndex::class, ExpenseIndex::class,
            BranchExpenses::class, PrescriptionIndex::class, WarrantyIndex::class, RepairIndex::class, LoyaltyIndex::class,
            EmployeeDirectory::class, LeaveIndex::class, PerformanceReport::class, EmployeeIndex::class, PayrollIndex::class,
            UserIndex::class, AuditLogIndex::class, BranchIndex::class, BrandIndex::class, CategoryIndex::class,
            TrialBalance::class, BalanceSheet::class, IncomeStatement::class, CashFlow::class, VatReport::class, AgingReport::class,
            RevenueReport::class, JournalIndex::class, ChartOfAccounts::class, BankIndex::class, CashIndex::class,
            InquiryIndex::class, WebsiteProducts::class, LegacyArchive::class,
        ];
        $out = [];
        foreach ($all as $class) {
            $out[class_basename($class)] = [$class];
        }

        return $out;
    }

    /** @param class-string<Component> $class */
    #[\PHPUnit\Framework\Attributes\DataProvider('screens')]
    public function test_screen_exports_all_formats(string $class): void
    {
        foreach (['xlsx', 'csv', 'pdf'] as $format) {
            Livewire::test($class)->call('export', $format)->assertFileDownloaded();
        }
    }

    public function test_statements_and_detail_pages_export(): void
    {
        foreach (['invoices', 'statement'] as $tab) {
            foreach (['xlsx', 'csv', 'pdf'] as $format) {
                Livewire::test(CustomerShow::class, ['customer' => $this->customer])->set('tab', $tab)->call('export', $format)->assertFileDownloaded();
            }
        }
        foreach (['orders', 'statement'] as $tab) {
            foreach (['xlsx', 'csv', 'pdf'] as $format) {
                Livewire::test(SupplierShow::class, ['supplier' => $this->supplier])->set('tab', $tab)->call('export', $format)->assertFileDownloaded();
            }
        }
        $account = Account::query()->where('is_postable', true)->orderBy('code')->first();
        foreach (['xlsx', 'csv', 'pdf'] as $format) {
            Livewire::test(GeneralLedger::class)->set('account', $account->id)->call('export', $format)->assertFileDownloaded();
        }
        foreach (['monthly', 'annual'] as $mode) {
            Livewire::test(IncomeStatement::class)->set('mode', $mode)->call('export', 'xlsx')->assertFileDownloaded();
        }
        Livewire::test(AgingReport::class)->set('type', 'payables')->call('export', 'csv')->assertFileDownloaded();
        Livewire::test(WarrantyIndex::class)->set('tab', 'claims')->call('export', 'csv')->assertFileDownloaded();
    }

    public function test_a_payroll_run_exports(): void
    {
        $payroll = app(PayrollService::class);
        $payroll->saveEmployee(['branch_id' => $this->branch->id, 'name' => 'Salma', 'base_salary' => 100000, 'is_active' => true]);
        $run = $payroll->createRun($this->branch->id, (int) now()->format('Y'), (int) now()->format('n'));

        foreach (['xlsx', 'csv', 'pdf'] as $format) {
            Livewire::test(PayrollShow::class, ['run' => $run])->call('export', $format)->assertFileDownloaded();
        }
        $csv = base64_decode(Livewire::test(PayrollShow::class, ['run' => $run])->call('export', 'csv')->effects['download']['content']);
        $this->assertStringContainsString('Salma', $csv);
    }

    public function test_the_invoice_export_really_contains_the_sale(): void
    {
        $c = Livewire::test(SaleIndex::class)->call('export', 'csv');
        $csv = base64_decode($c->effects['download']['content']);

        $this->assertStringContainsString('EX1', $csv);
        $this->assertStringContainsString('500.00', $csv, 'invoice total in plain decimals');
    }

    public function test_every_export_screen_is_covered_by_this_test(): void
    {
        $covered = array_map(fn ($c) => $c[0], self::screens());
        $covered = array_merge($covered, [CustomerShow::class, SupplierShow::class, GeneralLedger::class, PayrollShow::class]);

        $found = [];
        $root = dirname(__DIR__, 3).'/app';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if (! str_ends_with((string) $file, '.php') || ! str_contains((string) $file, 'Livewire')) {
                continue;
            }
            if (preg_match('/use\s+[^;]*\bExportsTable\b/', file_get_contents((string) $file)) && preg_match('/^namespace (.+);/m', file_get_contents((string) $file), $ns)) {
                $found[] = $ns[1].'\\'.basename((string) $file, '.php');
            }
        }
        // ReportCenter has its own exporter; Concerns\ExportsTable itself is the trait.
        $found = array_values(array_diff($found, [ExportsTable::class]));
        $this->assertEqualsCanonicalizing([], array_values(array_diff($found, $covered)), 'A screen got an export button but is not in the sweep test');
    }
}
