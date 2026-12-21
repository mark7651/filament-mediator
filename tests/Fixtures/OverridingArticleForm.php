<?php

namespace Mediator\Tests\Fixtures;

use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Schema;
use Mediator\Filament\Forms\MediaImagePlugin;

class OverridingArticleForm extends ArticleForm
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                RichEditor::make('body')
                    ->plugins([MediaImagePlugin::make()])
                    ->mutateDehydratedStateUsing(fn (mixed $state): mixed => $state),
            ])
            ->statePath('data')
            ->model($this->article);
    }
}
