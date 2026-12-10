<?php

namespace Boca\Sms;

use Boca\Sms\Console\RunAutomations;
use Boca\Sms\Console\SeedDemo;
use Boca\Sms\Console\SelfTest;
use Boca\Sms\Http\Middleware\Authenticate;
use Boca\Sms\Models\Conversation;
use Boca\Sms\Services\Automations;
use Boca\Sms\Services\BulkSender;
use Boca\Sms\Services\Messenger;
use Boca\Sms\Support\Roles;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class SmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/sms.php', 'sms');
        $this->app->singleton(Messenger::class);
        $this->app->singleton(BulkSender::class);
        $this->app->singleton(Automations::class);
    }

    public function boot(): void
    {
        $this->app->make(Router::class)->aliasMiddleware('sms.auth', Authenticate::class);

        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'sms');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->publishes([__DIR__.'/../config/sms.php' => config_path('sms.php')], 'sms-config');
        $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/sms')], 'sms-views');

        // Values every SMS page needs (menu badge, role, test mode).
        View::composer('sms::*', function ($view) {
            static $shared = null;
            $user = auth()->user();
            $shared ??= [
                'smsUnread' => $user ? (int) Conversation::sum('unread') : 0,
                'smsRole' => Roles::of($user),
                'smsCanBulk' => Roles::canBulk($user),
                'smsIsManager' => Roles::canManage($user),
                'smsTestMode' => config('sms.driver') !== 'twilio',
                'smsUserName' => $user ? Roles::displayName($user) : '',
            ];
            $view->with($shared);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RunAutomations::class, SeedDemo::class, SelfTest::class]);
        }

        if (config('sms.schedule', true)) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('sms:run-automations')->everyMinute()->withoutOverlapping();
            });
        }
    }
}
