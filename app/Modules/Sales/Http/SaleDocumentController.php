<?php

namespace App\Modules\Sales\Http;

use App\Http\Controllers\Controller;
use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Catalog\Services\CodeGenerator;
use App\Modules\Core\Services\PdfRenderer;
use App\Modules\Core\Services\Settings;
use App\Modules\Optical\Models\Prescription;
use App\Modules\Payments\Models\Payment;
use App\Modules\Sales\Enums\SaleStatus;
use App\Modules\Sales\Models\Sale;
use Illuminate\Support\Facades\Gate;

class SaleDocumentController extends Controller
{
    public function __construct(private BranchAccess $branches, private Settings $settings) {}

    /** 80mm thermal receipt (browser print). */
    public function receipt(Sale $sale)
    {
        return view('documents.sale-receipt', $this->data($sale));
    }

    /** A4 invoice (browser print). */
    public function invoice(Sale $sale)
    {
        return view('documents.sale-invoice', $this->data($sale) + ['pdf' => false]);
    }

    public function pdf(Sale $sale, PdfRenderer $pdf)
    {
        $html = view('documents.sale-invoice', $this->data($sale) + ['pdf' => true])->render();

        return $pdf->download($html, $sale->invoice_number.'.pdf');
    }

    /**
     * The customer's measurements to print on the invoice: the prescription linked to the sale, otherwise the
     * customer's latest usable one. Only for users who may see prescriptions; medical notes are never printed.
     */
    private function prescriptionFor(Sale $sale): ?Prescription
    {
        if (! auth()->user()->can('prescriptions.view') || ! $sale->customer_id) {
            return null;
        }

        return ($sale->prescription_id ? Prescription::query()->whereKey($sale->prescription_id)->where('customer_id', $sale->customer_id)->first() : null)
            ?? Prescription::query()->where('customer_id', $sale->customer_id)->where('status', 'active')
                ->whereDate('expires_on', '>=', today())->orderByDesc('examined_on')->orderByDesc('id')->first();
    }

    private function data(Sale $sale): array
    {
        Gate::authorize('sales.view');
        $this->branches->authorize($sale->branch_id);
        abort_if($sale->status === SaleStatus::Draft, 404);

        $sale->load(['items', 'branch', 'customer', 'cashier:id,name']);
        $payments = Payment::query()
            ->whereHas('allocations', fn ($q) => $q->where('allocatable_type', 'sale')->where('allocatable_id', $sale->id))
            ->with(['allocations' => fn ($q) => $q->where('allocatable_type', 'sale')->where('allocatable_id', $sale->id)])
            ->orderBy('paid_at')->get()
            // Show only the portion of each payment applied to this invoice.
            ->each(fn (Payment $p) => $p->setAttribute('applied', (int) $p->allocations->sum('amount')));

        return [
            'sale' => $sale,
            'rx' => $this->prescriptionFor($sale),
            'payments' => $payments,
            'company' => $this->settings->get('company_name'),
            'companyTax' => $this->settings->get('company_tax_number'),
            'footer' => $this->settings->get('invoice_footer'),
            'qr' => app(CodeGenerator::class)->qrSvg($sale->invoice_number, 3),
        ];
    }
}
