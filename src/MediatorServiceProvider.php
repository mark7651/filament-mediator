<?php

namespace Mediator;

use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\TipTapExtensions\ImageExtension;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Mediator\Console\Install;
use Mediator\Filament\Forms\MediaImagePlugin;
use Mediator\Filament\Forms\PictureExtension;
use Mediator\Filament\Forms\PictureStateCast;
use Mediator\Models\MediaLibrary;
use Mediator\Policies\MediaPolicy;
use Mediator\Support\LibraryPathGenerator;
use Spatie\MediaLibrary\Support\PathGenerator\PathGeneratorFactory;

class MediatorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/mediator.php', 'mediator');

        $this->app->bind(ImageExtension::class, PictureExtension::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'mediator');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'mediator');

        FilamentAsset::register([
            Js::make(MediaImagePlugin::ASSET, __DIR__.'/../resources/js/picture.js')->loadedOnRequest(),
        ], 'mark7651/filament-mediator');

        RichEditor::configureUsing(fn (RichEditor $editor): RichEditor => $editor
            ->stateCast(fn (RichEditor $component): PictureStateCast => new PictureStateCast($component))
            ->saveRelationshipsBeforeChildrenUsing(
                fn (RichEditor $component, mixed $record) => MediaImagePlugin::sync($component, $record),
            ));

        PathGeneratorFactory::setCustomPathGenerators(MediaLibrary::class, LibraryPathGenerator::class);

        $this->app->booted(fn () => $this->defaultPolicy());

        if ($this->app->runningInConsole()) {
            $this->commands([Install::class]);

            $this->publishes([
                __DIR__.'/../config/mediator.php' => config_path('mediator.php'),
            ], 'mediator-config');

            $this->publishes([
                __DIR__.'/../database/migrations/create_mediator_libraries_table.php' => database_path('migrations/'.date('Y_m_d_His').'_create_mediator_libraries_table.php'),
                __DIR__.'/../database/migrations/create_mediator_places_table.php' => database_path('migrations/'.date('Y_m_d_His', time() + 1).'_create_mediator_places_table.php'),
            ], 'mediator-migrations');

            $this->publishes([
                __DIR__.'/../lang' => $this->app->langPath('vendor/mediator'),
            ], 'mediator-translations');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/mediator'),
            ], 'mediator-views');
        }
    }

    public function defaultPolicy(): void
    {
        $model = Mediator::model();

        $existing = Gate::getPolicyFor($model);

        if ($existing !== null && ! $existing instanceof MediaPolicy) {
            return;
        }

        $policy = config('mediator.policy');

        Gate::policy($model, is_string($policy) ? $policy : MediaPolicy::class);
    }
}
