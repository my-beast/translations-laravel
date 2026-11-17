<?php

declare(strict_types=1);

namespace MyBeast\Translations\Laravel;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;
use MyBeast\Translations\Laravel\Console\CheckCommand;
use MyBeast\Translations\Laravel\Console\PullCommand;
use MyBeast\Translations\Laravel\Console\PushCommand;
use MyBeast\Translations\Laravel\Console\StatusCommand;

/**
 * My Beast Translations for a Laravel app: `translations:push`, `translations:pull`, `translations:check` and
 * `translations:status`, for the app's own lang/ files.
 */
class TranslationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/mybeast-translations.php', 'mybeast-translations');

        $this->app->singleton(Client::class, static fn (Application $app): Client => new Client(
            $app->make(Factory::class),
            $app['config']->get('mybeast-translations.url'),
            $app['config']->get('mybeast-translations.secret'),
            (int) $app['config']->get('mybeast-translations.timeout', 300),
        ));

        $this->app->singleton(LangFiles::class, static function (Application $app): LangFiles {
            $path = rtrim($app->langPath(), '/');
            $base = rtrim($app->basePath(), '/').'/';

            return new LangFiles(
                $app->make('translation.loader'),
                $app->make(Filesystem::class),
                $path,
                str_starts_with($path, $base) ? substr($path, strlen($base)) : 'lang',
                (bool) $app['config']->get('mybeast-translations.groups', true),
                (bool) $app['config']->get('mybeast-translations.json', true),
                array_values((array) $app['config']->get('mybeast-translations.except', [])),
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/mybeast-translations.php' => $this->app->configPath('mybeast-translations.php')], 'mybeast-translations-config');
            $this->commands([PushCommand::class, PullCommand::class, CheckCommand::class, StatusCommand::class]);
        }
    }
}
