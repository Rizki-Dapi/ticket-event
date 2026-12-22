<?php

namespace App\Repositories\Interfaces\Catalog;

use Illuminate\Support\Collection;

interface EventReportRepositoryInterface
{
    public function getTickeyTypeSales(int $eventId): Collection;

    public function getUnmeDemand(int $eventId): Collection;
}
