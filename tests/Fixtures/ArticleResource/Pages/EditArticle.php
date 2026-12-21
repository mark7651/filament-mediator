<?php

namespace Mediator\Tests\Fixtures\ArticleResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Mediator\Tests\Fixtures\ArticleResource;

class EditArticle extends EditRecord
{
    protected static string $resource = ArticleResource::class;
}
