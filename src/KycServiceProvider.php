<?php
declare(strict_types=1);

namespace KycIran;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use KycIran\Console\PurgeCommand;
use KycIran\Contracts\Provider;
use KycIran\Contracts\SmsSender;
use KycIran\Http\Middleware\RequireKycLevel;
use KycIran\Listeners\Notifier;
use KycIran\Services\Audit;
use KycIran\Services\FileVault;
use KycIran\Services\Kyc;
use KycIran\Services\OtpService;

final class KycServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/kyc.php', 'kyc');
        $this->app->bind(Provider::class, fn ($app) => $app->make(config('kyc.provider')));
        $this->app->bind(SmsSender::class, fn ($app) => $app->make(config('kyc.sms')));
        $this->app->singleton(Audit::class);
        $this->app->singleton(FileVault::class);
        $this->app->singleton(OtpService::class);
        $this->app->singleton(Kyc::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'kyc');
        $this->publishes([__DIR__ . '/../config/kyc.php' => config_path('kyc.php')], 'kyc-config');
        $this->publishes([__DIR__ . '/../database/migrations' => database_path('migrations')], 'kyc-migrations');

        $this->app->make(Router::class)->aliasMiddleware('kyc.level', RequireKycLevel::class);
        $this->commands([PurgeCommand::class]);
        Event::subscribe(Notifier::class);

        if (config('kyc.routes.enabled')) {
            Route::prefix(config('kyc.routes.prefix', 'api/kyc'))
                ->middleware(config('kyc.routes.middleware', ['api', 'auth']))
                ->group(__DIR__ . '/../routes/api.php');
        }
    }
}
