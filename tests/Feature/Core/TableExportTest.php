<?php

namespace Tests\Feature\Core;

use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Services\TableExporter;
use App\Modules\Sales\Livewire\SaleIndex;
use App\Modules\Sales\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class TableExportTest extends TestCase
{
    use RefreshDatabase;

    private function body(StreamedResponse $r): string
    {
        ob_start();
        $r->sendContent();

        return (string) ob_get_clean();
    }

    private function spec(): array
    {
        return [
            'title' => 'Invoices',
            'meta' => ['Branch: A1'],
            'columns' => [['Invoice'], ['Name'], ['Total', 'money'], ['Qty', 'int'], ['Rate', 'percent']],
            'rows' => fn () => (function () {
                yield ['INV-1', '=HYPERLINK("http://evil")', 125050, 3, 1500];
                yield ['INV-2', '+201000000000', -5000, 0, null];
            })(),
            'totals' => ['Total', '', 120050, 3, null],
        ];
    }

    public function test_xlsx_has_numeric_money_and_never_formulas(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($file, $this->body(app(TableExporter::class)->xlsx($this->spec())));

        $reader = new XlsxReader;
        $reader->open($file);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->cells;
            }
        }
        $reader->close();

        $this->assertCount(4, $rows); // header + 2 rows + totals
        $this->assertSame(__('Invoice'), $rows[0][0]->getValue());
        $this->assertSame('INV-1', $rows[1][0]->getValue());
        $zip = new \ZipArchive;
        $zip->open($file);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringNotContainsString('<f>', $sheetXml, 'text starting with = must never become a formula');
        $this->assertStringContainsString('HYPERLINK', $sheetXml);
        $this->assertSame('+201000000000', $rows[2][1]->getValue(), 'phone numbers are not mangled in xlsx');
        $this->assertInstanceOf(NumericCell::class, $rows[1][2]);
        $this->assertEquals(1250.5, $rows[1][2]->getValue());
        $this->assertEquals(-50, $rows[2][2]->getValue());
        $this->assertEquals(15, $rows[1][4]->getValue());
        $this->assertEquals(1200.5, $rows[3][2]->getValue());
        @unlink($file);
    }

    public function test_csv_is_utf8_with_bom_machine_readable_money_and_formula_safe(): void
    {
        $out = $this->body(app(TableExporter::class)->csv($this->spec()));

        $this->assertStringStartsWith("\xEF\xBB\xBF", $out);
        $this->assertStringContainsString('INV-1,"\'=HYPERLINK(""http://evil"")",1250.50,3,15', $out);
        $this->assertStringContainsString("INV-2,'+201000000000,-50.00,0,\n", $out);
    }

    public function test_pdf_renders_arabic_titles(): void
    {
        app()->setLocale('ar');
        $spec = $this->spec();
        $spec['title'] = 'الفواتير';
        $out = $this->body(app(TableExporter::class)->pdf($spec));

        $this->assertStringStartsWith('%PDF', $out);
    }

    private function sellOne(Branch $branch): void
    {
        $p = Product::factory()->create(['selling_price' => 10000]);
        $this->stock($branch, $p, 10);
        app(SaleService::class)->complete(['uuid' => (string) Str::uuid(), 'branch_id' => $branch->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 10000]]]);
    }

    public function test_invoice_screen_exports_the_filtered_list_and_audits_it(): void
    {
        $a = Branch::factory()->create(['code' => 'AA']);
        $b = Branch::factory()->create(['code' => 'BB']);
        $this->actingAsRole('admin', [$a, $b]);
        $this->sellOne($a);
        $this->sellOne($b);

        Livewire::test(SaleIndex::class)->assertSeeHtml("export('xlsx')")->assertSeeHtml("export('csv')")->assertSeeHtml("export('pdf')");
        Livewire::test(SaleIndex::class)->set('branch', $a->id)->call('export', 'xlsx')->assertFileDownloaded();
        Livewire::test(SaleIndex::class)->call('export', 'csv')->assertFileDownloaded();
        Livewire::test(SaleIndex::class)->call('export', 'pdf')->assertFileDownloaded();
        $this->assertSame(3, AuditLog::query()->where('event', 'export.downloaded')->count());

        $c = Livewire::test(SaleIndex::class)->set('branch', $a->id)->call('export', 'csv');
        $csv = base64_decode($c->effects['download']['content']);
        $this->assertStringContainsString('AA', $csv);
        $this->assertStringNotContainsString('BB', $csv, 'only the selected branch is exported');
    }

    public function test_export_needs_the_screen_permission_and_branch_access(): void
    {
        $a = Branch::factory()->create();
        $b = Branch::factory()->create();
        $user = $this->actingAsRole('cashier', [$a]);

        // Another branch's invoices cannot be reached by tampering with the filter: not through the screen...
        Livewire::test(SaleIndex::class)->set('branch', $b->id)->assertForbidden();

        // ...and not through the export query either (export runs as its own request, so it re-checks).
        $screen = new SaleIndex;
        $screen->branch = $b->id;
        $spec = new \ReflectionMethod($screen, 'exportSpec');
        try {
            $spec->invoke($screen);
            $this->fail('exporting another branch must be refused');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        // Losing the permission after the page was opened blocks the download too.
        $component = Livewire::test(SaleIndex::class);
        $user->syncRoles([]);
        $user->syncPermissions([]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $component->call('export', 'csv')->assertForbidden();
    }

    public function test_unknown_format_is_rejected(): void
    {
        $a = Branch::factory()->create();
        $this->actingAsRole('admin', [$a]);

        Livewire::test(SaleIndex::class)->call('export', 'exe')->assertNotFound();
    }
}
