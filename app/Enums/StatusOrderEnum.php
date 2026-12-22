<?php

namespace App\Enums;

enum StatusOrderEnum: string
{
    case PENDING = 'pending';
    case EXPIRED = 'expired';
    case PAID = 'paid';
    case CANCELLED = 'cancelled';
    case REFUNDED = 'refunded';
    case SUCCESS = 'success';
    case FAILED = 'failed';
    case ISSUED = 'issued';
    case USED = 'used';
    case CHECKED_IN = 'checked_in';
    case REFUNDPENDING = 'refund_pending';
}
