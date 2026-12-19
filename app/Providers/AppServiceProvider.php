<?php

namespace App\Providers;

use App\Models\ContactMessage;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // Windows: `artisan serve` only passes through "SYSTEMROOT" (case-sensitive),
        // but Windows names it "SystemRoot". Without it PHP's curl extension fails
        // to start in the server process ("Unable to start curl module").
        ServeCommand::$passthroughVariables[] = 'SystemRoot';

        // Unread badge in the admin sidebar.
        View::composer('layouts.admin', function ($view) {
            $view->with('unreadMessages', ContactMessage::whereNull('read_at')->count());
        });
    }
}
