<?php

namespace Mediator\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Mediator\Models\Media;
use Mediator\Models\MediaLibrary;

class MediaPolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return true;
    }

    public function view(Authenticatable $user, Media $file): bool
    {
        return $this->owns($file);
    }

    /**
     * @param  Builder<Media>  $query
     */
    public function scopeView(Authenticatable $user, Builder $query): void {}

    public function create(Authenticatable $user): bool
    {
        return true;
    }

    public function update(Authenticatable $user, Media $file): bool
    {
        return $this->owns($file);
    }

    public function delete(Authenticatable $user, Media $file): bool
    {
        return $this->owns($file);
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return true;
    }

    protected function owns(Media $file): bool
    {
        return $file->model_type === (new MediaLibrary)->getMorphClass()
            && $file->collection_name === MediaLibrary::COLLECTION;
    }
}
