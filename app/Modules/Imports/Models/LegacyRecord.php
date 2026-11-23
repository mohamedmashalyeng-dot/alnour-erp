<?php

namespace App\Modules\Imports\Models;

use App\Modules\Branches\Models\Branch;
use App\Modules\Core\Support\DateOnly;
use App\Modules\Customers\Models\Customer;
use App\Modules\Suppliers\Models\Supplier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One row of the shop's old Excel history (see the create_legacy_records migration).
 * Archive data is immutable: it is written once by the legacy importer and only read afterwards.
 */
class LegacyRecord extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = ['invoice', 'delivery', 'expense', 'supplier_withdrawal', 'lens_order'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'occurred_on' => DateOnly::class,
            'amount' => 'integer',
            'paid' => 'integer',
            'remaining' => 'integer',
            'quantity' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Archive records are immutable.'));
        static::deleting(fn () => throw new LogicException('Archive records are immutable.'));
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
