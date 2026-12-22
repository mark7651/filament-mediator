<?php

namespace Mediator\Concerns;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Mediator\Mediator;
use Mediator\Models\Media;
use Mediator\Models\Place;
use Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection;

trait HasMediatorFiles
{
    public static function bootHasMediatorFiles(): void
    {
        static::deleted(function ($holder): void {
            if (! method_exists($holder, 'isForceDeleting') || $holder->isForceDeleting()) {
                $holder->places()->delete();
            }
        });
    }

    /**
     * @return MorphMany<Place, $this>
     */
    public function places(): MorphMany
    {
        return $this->morphMany(Place::class, 'holder');
    }

    public function file(string $field): ?Media
    {
        return $this->files($field)->first();
    }

    /**
     * @return MediaCollection<int, Media>
     */
    public function files(string $field): MediaCollection
    {
        $places = $this->relationLoaded('places')
            ? $this->places->where('field', $field)->sortBy([['position', 'asc'], ['id', 'asc']])->loadMissing('media')
            : $this->places()->where('field', $field)->orderBy('position')->orderBy('id')->with('media')->get();

        return (new (Mediator::model()))->newCollection(
            $places->pluck('media')->filter()->values()->all(),
        );
    }

    /**
     * @param  array<int, int|string>  $ids
     */
    public function syncFiles(string $field, array $ids): void
    {
        Place::sync($this, $field, $ids);
    }
}
