<?php

namespace App\Modules\Website\Enums;

use App\Modules\Core\Support\HasLabels;

enum InquiryStatus: string
{
    use HasLabels;

    case New = 'new';
    case Contacted = 'contacted';
    case Sent = 'sent';
    case Done = 'done';
    case Spam = 'spam';

    private const LABELS = [
        'new' => 'New',
        'contacted' => 'Contacted',
        'sent' => 'Sent',
        'done' => 'Completed',
        'spam' => 'Spam',
    ];

    public const COLORS = ['new' => 'amber', 'contacted' => 'sky', 'sent' => 'indigo', 'done' => 'emerald', 'spam' => 'slate'];
}
