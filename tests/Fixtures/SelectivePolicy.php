<?php

namespace Mediator\Tests\Fixtures;

use Mediator\Models\Media;

class SelectivePolicy
{
    public function viewAny(Person $user): bool
    {
        return true;
    }

    public function view(Person $user, Media $file): bool
    {
        return $file->name !== 'secret';
    }

    public function create(Person $user): bool
    {
        return true;
    }

    public function update(Person $user, Media $file): bool
    {
        return true;
    }

    public function delete(Person $user, Media $file): bool
    {
        return true;
    }

    public function deleteAny(Person $user): bool
    {
        return true;
    }
}
