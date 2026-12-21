<?php

namespace Mediator\Tests\Fixtures;

class ArticlePolicy
{
    public function viewAny(Person $user): bool
    {
        return true;
    }

    public function view(Person $user, Article $article): bool
    {
        return $article->title !== 'Secret plan';
    }

    public function update(Person $user, Article $article): bool
    {
        return true;
    }
}
