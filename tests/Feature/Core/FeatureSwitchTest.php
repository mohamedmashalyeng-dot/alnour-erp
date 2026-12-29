<?php

namespace Tests\Feature\Core;

use App\Modules\Branches\Models\Branch;
use App\Modules\Catalog\Models\Product;
use App\Modules\Core\Services\Settings;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\Navigation;
use App\Modules\Optical\Services\LoyaltyService;
use App\Modules\Payments\Models\Payment;
use App\Modules\Sales\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class FeatureSwitchTest extends TestCase
{
    use RefreshDatabase;

    private function disable(string ...$features): void
    {
        config(['erp.disabled_features' => $features]);
    }

    public function test_disabled_features_leave_the_menu_and_their_pages_answer_404(): void
    {
        $this->disable('finance', 'cash', 'expenses', 'hr', 'repairs', 'warranties', 'loyalty', 'offline_pos', 'ai_insights');
        Branch::factory()->create();
        $user = $this->actingAsSuperAdmin();

        $routes = collect(Navigation::for($user))->flatMap(fn ($g) => $g['items'])->pluck('route');
        foreach (['accounting.dashboard', 'cash.index', 'expenses.index', 'expenses.branches', 'payroll.index', 'hr.employees', 'optical.repairs',
            'optical.warranties', 'optical.loyalty', 'pos.offline', 'offline.review', 'reports.insights'] as $gone) {
            $this->assertNotContains($gone, $routes, $gone);
        }
        foreach (['dashboard', 'pos', 'sales.index', 'deliveries.index', 'products.index', 'optical.prescriptions', 'purchases.index',
            'reports.executive', 'archive.index', 'website.inquiries', 'users.index'] as $kept) {
            $this->assertContains($kept, $routes, $kept);
        }

        $this->get(route('hr.employees'))->assertNotFound();
        $this->get(route('accounting.dashboard'))->assertNotFound();
        $this->get(route('optical.repairs'))->assertNotFound();
        $this->get(route('pos.offline'))->assertNotFound();
        $this->get(route('expenses.branches'))->assertNotFound();

        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('expenses.create'))->assertDontSee(route('optical.repairs'));
        $this->get(route('optical.prescriptions'))->assertOk();
        $this->get(route('reports.executive', ['branch' => 0]))->assertOk()->assertDontSee(route('reports.insights'));
        $this->get(route('settings.index'))->assertOk();
    }

    public function test_cash_drawers_and_safes_work_while_the_rest_of_finance_is_switched_off(): void
    {
        $this->disable('finance');
        Branch::factory()->create();
        $user = $this->actingAsSuperAdmin();

        $routes = collect(Navigation::for($user))->flatMap(fn ($g) => $g['items'])->pluck('route');
        $this->assertContains('cash.index', $routes);
        $this->get(route('cash.index'))->assertOk();
        $this->get(route('accounting.dashboard'))->assertNotFound();
    }

    public function test_expenses_work_while_the_rest_of_finance_is_switched_off(): void
    {
        $this->disable('finance');
        $branch = Branch::factory()->create();
        $user = $this->actingAsSuperAdmin();

        $routes = collect(Navigation::for($user))->flatMap(fn ($g) => $g['items'])->pluck('route');
        $this->assertContains('expenses.index', $routes);
        $this->assertContains('expenses.branches', $routes);
        $this->assertNotContains('accounting.dashboard', $routes);

        $this->get(route('expenses.index', ['branch' => $branch->id]))->assertOk();
        $this->get(route('expenses.branches', ['branch' => $branch->id]))->assertOk();
        $this->get(route('expenses.create'))->assertOk();
        $this->get(route('accounting.dashboard'))->assertNotFound();
    }

    public function test_everything_is_on_when_nothing_is_disabled(): void
    {
        $this->disable();
        $user = $this->actingAsSuperAdmin();

        $this->assertTrue(Features::routeEnabled('hr.employees'));
        $this->assertContains('accounting.dashboard', collect(Navigation::for($user))->flatMap(fn ($g) => $g['items'])->pluck('route'));
        $this->get(route('hr.employees'))->assertOk();
    }

    public function test_cash_sales_need_no_shift_and_loyalty_is_off_while_their_features_are_disabled(): void
    {
        $this->disable('finance', 'loyalty');
        app(Settings::class)->set('cash_shift_required', true);
        app(Settings::class)->set('loyalty_enabled', true);
        $this->assertFalse(app(LoyaltyService::class)->enabled());

        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['selling_price' => 10000]);
        $this->stock($branch, $product, 5);
        $this->actingAsRole('cashier', [$branch]);

        app(SaleService::class)->complete(['uuid' => (string) Str::uuid(), 'branch_id' => $branch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 10000]]]);

        $this->assertSame(10000, (int) Payment::sole()->amount);
    }
}
