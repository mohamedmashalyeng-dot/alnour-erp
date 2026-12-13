<?php

namespace App\Modules\Sales\Services;

use App\Modules\Branches\Services\BranchAccess;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Sales\Enums\DeliveryStatus;
use App\Modules\Sales\Enums\SaleStatus;
use App\Modules\Sales\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Hand-over of invoiced goods made to order (glasses from the lab): pending → ready → delivered.
 *
 * Delivery is where the customer usually pays the rest. That payment goes through SaleService::addPayment
 * (→ PaymentService: idempotent UUID, checked against the live balance) in the same transaction as the
 * hand-over, so either both happen or neither does. Stock and accounting are untouched: they moved when
 * the invoice was completed.
 */
class DeliveryService
{
    public function __construct(
        private SaleService $sales,
        private BranchAccess $branches,
        private AuditLogger $audit,
    ) {}

    /** The goods arrived from the lab: the customer can come and collect them. */
    public function markReady(Sale $sale): Sale
    {
        return $this->transition($sale, [DeliveryStatus::Pending], function (Sale $s) {
            $s->delivery_status = DeliveryStatus::Ready;
            $s->ready_at = now();
            $this->audit->log('sale.delivery_ready', $s, ['delivery_status' => 'pending'], ['delivery_status' => 'ready'], $s->branch_id);
        });
    }

    /** Change the date promised to the customer (null = no date). */
    public function reschedule(Sale $sale, ?string $dueOn): Sale
    {
        Validator::make(['delivery_due_on' => $dueOn], ['delivery_due_on' => ['nullable', 'date_format:Y-m-d']])->validate();

        return $this->transition($sale, [DeliveryStatus::Pending, DeliveryStatus::Ready], function (Sale $s) use ($dueOn) {
            $old = $s->delivery_due_on?->toDateString();
            $s->delivery_due_on = $dueOn ?: null;
            $this->audit->log('sale.delivery_rescheduled', $s, ['delivery_due_on' => $old], ['delivery_due_on' => $dueOn ?: null], $s->branch_id);
        });
    }

    /**
     * Hand the goods over, optionally collecting a payment first.
     *
     * @param  array{uuid?:string, method?:string, amount?:int, reference?:string|null}  $payment  amount 0 / missing = nothing collected
     * @param  bool  $allowBalance  hand over although part of the invoice stays unpaid (the customer owes it)
     */
    public function deliver(Sale $sale, array $payment = [], bool $allowBalance = false): Sale
    {
        Gate::authorize('sales.deliver');
        $this->branches->authorizeOperational($sale->branch_id);
        $amount = (int) ($payment['amount'] ?? 0);
        if ($amount > 0) {
            Gate::authorize('payments.record');
            Validator::make($payment, [
                'uuid' => ['required', 'uuid'],
                'method' => ['required', Rule::in(PaymentMethod::valuesOf(PaymentMethod::tender()))],
                'reference' => ['nullable', 'string', 'max:100'],
            ])->validate();
        }

        return DB::transaction(function () use ($sale, $payment, $amount, $allowBalance) {
            $locked = $this->lockOpen($sale, [DeliveryStatus::Pending, DeliveryStatus::Ready]);
            $from = $locked->delivery_status->value;

            $collected = 0;
            if ($amount > 0) {
                $this->sales->addPayment($locked, [
                    'uuid' => $payment['uuid'], 'method' => $payment['method'], 'amount' => $amount,
                    'reference' => $payment['reference'] ?? null,
                    'notes' => __('Collected on delivery of :number', ['number' => $locked->invoice_number]),
                ]);
                $locked->refresh();
                $collected = $amount;
            }

            $due = $locked->balanceDue();
            if ($due > 0 && ! $allowBalance) {
                throw ValidationException::withMessages(['balance' => __('This invoice still has :amount unpaid. Collect it, or confirm delivering with an unpaid balance.', ['amount' => money($due)])]);
            }

            $locked->delivery_status = DeliveryStatus::Delivered;
            $locked->delivered_at = now();
            $locked->delivered_by = auth()->id();
            $locked->save();
            $this->audit->log('sale.delivered', $locked, ['delivery_status' => $from], [
                'delivery_status' => 'delivered', 'collected' => $collected, 'unpaid' => max(0, $due),
            ], $locked->branch_id);

            return $locked;
        });
    }

    private function transition(Sale $sale, array $from, \Closure $apply): Sale
    {
        Gate::authorize('sales.deliver');
        $this->branches->authorizeOperational($sale->branch_id);

        return DB::transaction(function () use ($sale, $from, $apply) {
            $locked = $this->lockOpen($sale, $from);
            $apply($locked);
            $locked->save();

            return $locked;
        });
    }

    /** Lock the invoice and check it is a live sale in one of the expected delivery statuses. */
    private function lockOpen(Sale $sale, array $from): Sale
    {
        /** @var Sale $locked */
        $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);
        if (! in_array($locked->status, [SaleStatus::Completed, SaleStatus::PartiallyPaid], true)) {
            throw ValidationException::withMessages(['status' => __('This invoice is cancelled or refunded: nothing to deliver.')]);
        }
        if (! in_array($locked->delivery_status, $from, true)) {
            throw ValidationException::withMessages(['status' => __('This invoice is :status.', ['status' => $locked->delivery_status->label()])]);
        }

        return $locked;
    }
}
