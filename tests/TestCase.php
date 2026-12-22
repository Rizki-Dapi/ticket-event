<?php

namespace Tests;

use App\Models\ActivityLog;
use App\Models\SystemLog;
use App\Repositories\Interfaces\LogRepositoryInterface;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Throwable;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(LogRepositoryInterface::class, fn () => new class implements LogRepositoryInterface
        {
            public function record(array $data): void {}
        });

        SystemLog::creating(fn () => false);
        ActivityLog::creating(fn () => false);

        $this->app->make(ExceptionHandler::class)->reportable(function (Throwable $e) {
            if ($e instanceof \DomainException || str_starts_with($e::class, 'App\\Exceptions\\')) {
                return;
            }

            fwrite(STDERR, sprintf(
                "\n[exception] %s: %s\n    at %s:%d\n",
                $e::class,
                $e->getMessage(),
                str_replace(base_path().'/', '', $e->getFile()),
                $e->getLine(),
            ));
        });
    }
}
