<?php

namespace Modules\WebdadosMcpConnector\Providers;

use Illuminate\Support\ServiceProvider;

class WebdadosMcpConnectorServiceProvider extends ServiceProvider
{
    protected $defer = false;

    public function boot()
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'webdadosmcpconnector');

        \Modules\WebdadosMcpConnector\Support\SettingsHooks::register();

        // Official modules we integrate with; each checks at use whether its module is active.
        \Modules\WebdadosMcpConnector\Integrations\SendLater::register();
        \Modules\WebdadosMcpConnector\Integrations\WooCommerce::register();
        \Modules\WebdadosMcpConnector\Integrations\SavedReplies::register();

        \Eventy::addFilter('schedule', function ($schedule) {
            $schedule->command('webdadosmcpconnector:cleanup')->dailyAt('04:23');

            return $schedule;
        });

        if ($this->app->runningInConsole()) {
            $this->commands([
                \Modules\WebdadosMcpConnector\Console\Commands\CreateToken::class,
                \Modules\WebdadosMcpConnector\Console\Commands\DiscoveryFiles::class,
                \Modules\WebdadosMcpConnector\Console\Commands\SettingsCommand::class,
                \Modules\WebdadosMcpConnector\Console\Commands\Cleanup::class,
            ]);
        }
    }

    public function register()
    {
    }
}
