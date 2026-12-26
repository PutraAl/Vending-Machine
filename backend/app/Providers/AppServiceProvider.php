<?php

namespace App\Providers;

use Illuminate\Support\Carbon;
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
        Carbon::setLocale('id');

        Carbon::macro('toLocal', function (): Carbon {
            /** @var Carbon $this */
            return $this->copy()->timezone((string) config('app.display_timezone', 'Asia/Jakarta'));
        });

        Carbon::macro('formatLocal', function (string $format = 'd M Y H:i:s'): string {
            /** @var Carbon $this */
            return $this->toLocal()->format($format);
        });
    }
}
