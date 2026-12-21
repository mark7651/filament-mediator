<?php

namespace Mediator\Tests\Fixtures;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Mediator\Filament\Forms\MediaImagePlugin;

class JsonArticleForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public array $data = [];

    public JsonArticle $article;

    public function mount(?JsonArticle $article = null): void
    {
        $this->article = $article ?? JsonArticle::query()->create();

        $this->form->fill($this->article->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                RichEditor::make('body')->json()->plugins([MediaImagePlugin::make()]),
            ])
            ->statePath('data')
            ->model($this->article);
    }

    public function save(): void
    {
        $this->article->update($this->form->getState());
    }

    public function render(): View
    {
        return view('article-form');
    }
}
