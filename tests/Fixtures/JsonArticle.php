<?php

namespace Mediator\Tests\Fixtures;

class JsonArticle extends Article
{
    protected $table = 'articles';

    protected $casts = ['body' => 'array'];
}
