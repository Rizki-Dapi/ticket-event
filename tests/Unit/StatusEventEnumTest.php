<?php

use App\Enums\StatusEventEnum;

it('allows exactly the documented event transitions', function (StatusEventEnum $from, StatusEventEnum $to, bool $allowed) {
    expect($from->canTransitionTo($to))->toBe($allowed);
})->with([
    'draft -> pending review' => [StatusEventEnum::DRAFT, StatusEventEnum::PENDING_REVIEW, true],
    'draft -> published' => [StatusEventEnum::DRAFT, StatusEventEnum::PUBLISHED, false],
    'pending -> published' => [StatusEventEnum::PENDING_REVIEW, StatusEventEnum::PUBLISHED, true],
    'pending -> rejected' => [StatusEventEnum::PENDING_REVIEW, StatusEventEnum::REJECTED, true],
    'pending -> draft (withdraw)' => [StatusEventEnum::PENDING_REVIEW, StatusEventEnum::DRAFT, true],
    'rejected -> pending review' => [StatusEventEnum::REJECTED, StatusEventEnum::PENDING_REVIEW, true],
    'rejected -> published' => [StatusEventEnum::REJECTED, StatusEventEnum::PUBLISHED, false],
    'published -> maintenance' => [StatusEventEnum::PUBLISHED, StatusEventEnum::MAINTENANCE, true],
    'published -> draft' => [StatusEventEnum::PUBLISHED, StatusEventEnum::DRAFT, false],
    'maintenance -> published' => [StatusEventEnum::MAINTENANCE, StatusEventEnum::PUBLISHED, true],
    'cancelled -> published' => [StatusEventEnum::CANCELLED, StatusEventEnum::PUBLISHED, false],
]);

it('treats a cancelled event as final', function () {
    foreach (StatusEventEnum::cases() as $target) {
        expect(StatusEventEnum::CANCELLED->canTransitionTo($target))->toBeFalse();
    }
});
