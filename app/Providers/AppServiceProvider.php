<?php

namespace App\Providers;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\URL;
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
        $rawProxies = config('app.trusted_proxies');
        if (is_string($rawProxies) && trim($rawProxies) !== '') {
            $proxies = array_values(array_filter(array_map('trim', explode(',', $rawProxies)), static fn(string $value): bool => $value !== ''));
            if (count($proxies) === 1 && in_array($proxies[0], ['*', '**'], true)) {
                TrustProxies::at($proxies[0]);
            } elseif ($proxies !== []) {
                TrustProxies::at($proxies);
            }
        }

        if (str_starts_with((string) config('app.url'), 'https://')) {
            $isLocalHost = !$this->app->runningInConsole()
                && in_array(request()->getHost(), ['localhost', '127.0.0.1', '::1'], true);

            if (!$isLocalHost) {
                URL::forceScheme('https');
            }
        }
    }
}
