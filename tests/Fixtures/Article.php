<?php

namespace Mediator\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Mediator\Concerns\HasMediatorFiles;

class Article extends Model
{
    use HasMediatorFiles;
    use SoftDeletes;

    protected $guarded = [];

    public $timestamps = false;
}
