<?php

namespace Mediator\Tests\Fixtures;

class NewArticleForm extends ArticleForm
{
    public function mount(?Article $article = null): void
    {
        $this->article = new Article;

        $this->form->fill();
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $this->article = Article::query()->create($data);

        $this->form->model($this->article)->saveRelationships();
    }
}
