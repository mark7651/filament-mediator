<?php

namespace Mediator\Tests\Fixtures;

use Illuminate\Contracts\Auth\Authenticatable;
use Mediator\Models\Media;
use Mediator\Policies\MediaPolicy;

class ViewOnlyPolicy extends MediaPolicy
{
    public function view(Authenticatable $user, Media $file): bool
    {
        return $file->name !== 'secret';
    }
}
