<?php

namespace Mediator\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Mediator\Models\Media;

class MediaPolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return true;
    }

    public function view(Authenticatable $user, Media $file): bool
    {
        return true;
    }

    public function create(Authenticatable $user): bool
    {
        return true;
    }

    public function update(Authenticatable $user, Media $file): bool
    {
        return true;
    }

    public function delete(Authenticatable $user, Media $file): bool
    {
        return true;
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return true;
    }
}
