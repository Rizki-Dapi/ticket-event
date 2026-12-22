<?php

namespace App\Providers;

use App\Repositories\Catalog\CategoryRepository;
use App\Repositories\Catalog\EventReportRepository;
use App\Repositories\Catalog\EventRepository;
use App\Repositories\Catalog\TicketTypeRepository;
use App\Repositories\Interfaces\Catalog\CategoryRepositoryInterface;
use App\Repositories\Interfaces\Catalog\EventReportRepositoryInterface;
use App\Repositories\Interfaces\Catalog\EventRepositoryInterface;
use App\Repositories\Interfaces\Catalog\TicketTypeRepositoryInterface;
use App\Repositories\Interfaces\LogRepositoryInterface;
use App\Repositories\Interfaces\Order\OrderItemRepositoryInterface;
use App\Repositories\Interfaces\Order\OrderRepositoryInterface;
use App\Repositories\Interfaces\Order\OrderStatusHistoryRepositoryInterface;
use App\Repositories\Interfaces\Order\TicketRepositoryInterface;
use App\Repositories\Interfaces\Payment\PaymentRepositoryInterface;
use App\Repositories\Interfaces\Payment\PaymentWebhookRepositoryInterface;
use App\Repositories\Interfaces\Payment\RefundRepositoryInterface;
use App\Repositories\Interfaces\RoleRepositoryInterface;
use App\Repositories\Interfaces\Stock\StockRejectionRepositoryInterface;
use App\Repositories\Interfaces\Stock\StockRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Repositories\LogRepository;
use App\Repositories\Order\OrderItemRepository;
use App\Repositories\Order\OrderRepository;
use App\Repositories\Order\OrderStatusHistoryRepository;
use App\Repositories\Order\TicketRepository;
use App\Repositories\Payment\PaymentRepository;
use App\Repositories\Payment\PaymentWebhookRepository;
use App\Repositories\Payment\RefundRepository;
use App\Repositories\RoleRepository;
use App\Repositories\Stock\StockRejectionRepository;
use App\Repositories\Stock\StockRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
        $this->app->bind(CategoryRepositoryInterface::class, CategoryRepository::class);
        $this->app->bind(EventRepositoryInterface::class, EventRepository::class);
        $this->app->bind(LogRepositoryInterface::class, LogRepository::class);
        $this->app->bind(OrderRepositoryInterface::class, OrderRepository::class);
        $this->app->bind(OrderItemRepositoryInterface::class, OrderItemRepository::class);
        $this->app->bind(OrderStatusHistoryRepositoryInterface::class, OrderStatusHistoryRepository::class);
        $this->app->bind(PaymentRepositoryInterface::class, PaymentRepository::class);
        $this->app->bind(PaymentWebhookRepositoryInterface::class, PaymentWebhookRepository::class);
        $this->app->bind(RefundRepositoryInterface::class, RefundRepository::class);
        $this->app->bind(StockRepositoryInterface::class, StockRepository::class);
        $this->app->bind(StockRejectionRepositoryInterface::class, StockRejectionRepository::class);
        $this->app->bind(TicketRepositoryInterface::class, TicketRepository::class);
        $this->app->bind(TicketTypeRepositoryInterface::class, TicketTypeRepository::class);
        $this->app->bind(RoleRepositoryInterface::class, RoleRepository::class);
        $this->app->bind(EventReportRepositoryInterface::class, EventReportRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
