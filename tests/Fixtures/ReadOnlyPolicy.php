<?php

namespace Mediator\Tests\Fixtures;

use Mediator\Models\Media;

class ReadOnlyPolicy
{
    public function viewAny(Person $user): bool
    {
        return true;
    }

    public function view(Person $user, Media $file): bool
    {
        return true;
    }

    public function create(Person $user): bool
    {
        return false;
    }

    public function update(Person $user, Media $file): bool
    {
        return false;
    }

    public function delete(Person $user, Media $file): bool
    {
        return false;
    }

    public function deleteAny(Person $user): bool
    {
        return false;
    }
}
