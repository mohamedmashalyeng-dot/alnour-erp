<?php

namespace App\Modules\Sales\Livewire\Concerns;

use App\Modules\Customers\Models\Customer;
use App\Modules\Optical\Models\Prescription;
use App\Modules\Optical\Services\PrescriptionService;
use Illuminate\Validation\ValidationException;

/**
 * Customer file shown next to the cart (data, balance, last invoices, every prescription) and the inline
 * eye-exam form, so the cashier never has to leave the sale screen. Read access is gated by the same
 * permissions as the customer and prescription pages; the exam is saved through PrescriptionService.
 *
 * The host component provides: ?int $customerId, ?int $branchId, ?int $prescriptionId, bool $deliverLater.
 */
trait WithCustomerPanel
{
    use LoadsCustomerPanel;

    public bool $showExam = false;

    /** @var array<string, string> */
    public array $exam = [];

    protected function blankExam(): array
    {
        return ['type' => 'spectacles', 'examined_on' => today()->toDateString(), 'expires_on' => today()->addYear()->toDateString(),
            'examiner_name' => (string) auth()->user()->name,
            'od_sph' => '', 'od_cyl' => '', 'od_axis' => '', 'od_add' => '', 'os_sph' => '', 'os_cyl' => '', 'os_axis' => '', 'os_add' => '',
            'pd' => '', 'pd_right' => '', 'pd_left' => '', 'medical_notes' => ''];
    }

    public function openExam(): void
    {
        $this->authorize('prescriptions.manage');
        $this->exam = $this->blankExam();
        $this->resetValidation();
        $this->showExam = true;
    }

    public function closeExam(): void
    {
        $this->showExam = false;
        $this->resetValidation();
    }

    /** Record a new eye exam for the selected customer and link it to this invoice. */
    public function saveExam(PrescriptionService $prescriptions): void
    {
        $this->authorize('prescriptions.manage');
        $customer = $this->customerId ? Customer::find($this->customerId) : null;
        if (! $customer) {
            $this->addError('exam.customer', __('Choose a customer.'));

            return;
        }
        $input = ['branch_id' => $this->branchId] + array_intersect_key($this->exam, $this->blankExam());
        try {
            $input['expires_on'] = \Illuminate\Support\Carbon::parse($input['examined_on'])->addYear()->toDateString();
        } catch (\Throwable) {
            // an unreadable date is reported by PrescriptionService
        }
        try {
            $rx = $prescriptions->create($customer, $input);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ['exam.'.$k => $m])->all());
        }
        $this->prescriptionId = $rx->id;
        $this->deliverLater = true;
        $this->showExam = false;
        $this->dispatch('toast', message: __('Prescription :number saved.', ['number' => $rx->number]));
    }
}
