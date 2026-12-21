<?php

namespace Mediator\Tests\Fixtures;

use Mediator\Models\Media;

class HidingPolicy
{
    public function viewAny(Person $user): bool
    {
        return true;
    }

    public function view(Person $user, Media $file): bool
    {
        return false;
    }
}
