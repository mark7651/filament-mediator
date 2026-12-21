<?php

namespace Mediator\Tests\Fixtures;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Mediator\Filament\Forms\MediaField;

class ArticleForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public array $data = [];

    public Article $article;

    public function mount(?Article $article = null): void
    {
        $this->article = $article ?? Article::query()->create();

        $this->form->fill($this->article->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                MediaField::make('cover'),
                MediaField::make('icon')->takes(['image/svg+xml', 'image/png']),
                MediaField::make('gallery')->multiple(),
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
