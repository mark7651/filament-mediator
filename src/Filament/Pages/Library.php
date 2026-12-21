<?php

namespace Mediator\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Mediator\Filament\MediatorPlugin;
use Mediator\Mediator;
use UnitEnum;

class Library extends Page
{
    protected string $view = 'mediator::page';

    protected static ?string $slug = 'media';

    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return MediatorPlugin::get()->getNavigationIcon();
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return MediatorPlugin::get()->getNavigationGroup();
    }

    public static function getNavigationSort(): ?int
    {
        return MediatorPlugin::get()->getNavigationSort();
    }

    public static function getNavigationLabel(): string
    {
        return __('mediator::media.plural_title');
    }

    public function getTitle(): string|Htmlable
    {
        return __('mediator::media.plural_title');
    }

    public static function canAccess(): bool
    {
        return Gate::allows('viewAny', Mediator::model());
    }
}
