<?php

namespace Mediator\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Mediator\Models\Media;

class QueryPolicy
{
    public function viewAny(Person $user): bool
    {
        return true;
    }

    public function view(Person $user, Media $file): bool
    {
        return $file->name !== 'secret';
    }

    public function scopeView(Person $user, Builder $query): void
    {
        $query->where('name', '!=', 'secret');
    }
}
