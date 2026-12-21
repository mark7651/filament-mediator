<?php

namespace Mediator\Tests\Fixtures;

class ShutPolicy
{
    public function viewAny(Person $user): bool
    {
        return false;
    }
}
