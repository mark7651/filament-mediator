<?php

namespace Mediator\Tests\Fixtures;

use Filament\Resources\Resource;
use Mediator\Tests\Fixtures\ArticleResource\Pages\EditArticle;

class ArticleResource extends Resource
{
    protected static ?string $model = Article::class;

    public static function getPages(): array
    {
        return ['edit' => EditArticle::route('/{record}/edit')];
    }
}
