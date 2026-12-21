<?php

namespace Mediator\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Mediator\Concerns\HasMediatorFiles;

class Note extends Model
{
    use HasMediatorFiles;

    protected $guarded = [];

    public $timestamps = false;
}
