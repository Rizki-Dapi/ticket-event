<?php

namespace App\Enums;

enum StatusEventEnum: string
{
    case DRAFT = 'draft';
    case PENDING_REVIEW = 'pending_review';
    case REJECTED = 'rejected';
    case PUBLISHED = 'published';
    case MAINTENANCE = 'maintenance';
    case CANCELLED = 'cancelled';

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::DRAFT => [self::PENDING_REVIEW, self::CANCELLED],
            self::PENDING_REVIEW => [self::PUBLISHED, self::REJECTED, self::DRAFT],
            self::REJECTED => [self::PENDING_REVIEW, self::CANCELLED],
            self::PUBLISHED => [self::MAINTENANCE, self::CANCELLED],
            self::MAINTENANCE => [self::PUBLISHED, self::CANCELLED],
            self::CANCELLED => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
