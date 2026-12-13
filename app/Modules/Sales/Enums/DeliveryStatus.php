<?php

namespace App\Modules\Sales\Enums;

use App\Modules\Core\Support\HasLabels;

/** Hand-over of an invoice's goods to the customer: pending (being made) → ready → delivered. */
enum DeliveryStatus: string
{
    use HasLabels;

    case Pending = 'pending';
    case Ready = 'ready';
    case Delivered = 'delivered';

    public const COLORS = ['pending' => 'amber', 'ready' => 'sky', 'delivered' => 'emerald'];

    private const LABELS = [
        'pending' => 'Awaiting delivery',
        'ready' => 'Ready for pickup',
        'delivered' => 'Delivered',
    ];

    /** Statuses of an invoice that has not been handed over yet. @return list<string> */
    public static function open(): array
    {
        return [self::Pending->value, self::Ready->value];
    }
}
