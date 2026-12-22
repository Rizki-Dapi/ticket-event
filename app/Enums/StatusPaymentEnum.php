<?php

namespace App\Enums;

enum StatusPaymentEnum: string
{
    case PENDING = 'pending';
    case REFUNDPENDING = 'refund pending';
    case REFUNDFAILED = 'refund failed';
    case EXPIRED = 'expired';
    case PAID = 'paid';
    case CANCELLED = 'cancelled';
    case REFUNDED = 'refunded';
    case SUCCESS = 'success';
    case SUCCEEDEDD = 'succeeded';
    case FAILED = 'failed';
}
