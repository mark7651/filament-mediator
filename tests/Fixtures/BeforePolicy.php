<?php

namespace Mediator\Tests\Fixtures;

use Illuminate\Contracts\Auth\Authenticatable;
use Mediator\Models\Media;
use Mediator\Policies\MediaPolicy;

class BeforePolicy extends MediaPolicy
{
    public function before(Authenticatable $user, string $ability, mixed $file = null): ?bool
    {
        return $ability === 'view' && $file instanceof Media && $file->name === 'secret' ? false : null;
    }
}
