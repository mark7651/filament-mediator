<?php

namespace Mediator\Models;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Mediator\Mediator;

class Place extends Model
{
    protected $table = 'mediator_places';

    protected $guarded = [];

    /**
     * @param  array<int, int|string>  $ids
     */
    public static function sync(Model $holder, string $field, array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        $existing = Mediator::model()::query()->whereKey($ids)->pluck('id')->all();

        $ids = array_values(array_intersect($ids, $existing));

        DB::transaction(function () use ($holder, $field, $ids): void {
            $places = static::query()
                ->whereMorphedTo('holder', $holder)
                ->where('field', $field);

            (clone $places)->whereNotIn('media_id', $ids)->delete();

            foreach ($ids as $position => $id) {
                static::query()->updateOrCreate(
                    [
                        'media_id' => $id,
                        'holder_type' => $holder->getMorphClass(),
                        'holder_id' => $holder->getKey(),
                        'field' => $field,
                    ],
                    ['position' => $position],
                );
            }
        });

        $holder->unsetRelation('places');
    }

    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Mediator::model(), 'media_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function holder(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    public function mayView(): bool
    {
        $holder = $this->holder;

        if (! $holder instanceof Model) {
            return false;
        }

        $resource = $this->resource($holder);

        if ($resource !== null) {
            return (bool) rescue(fn (): bool => $resource::canView($holder), false, report: false);
        }

        return Gate::getPolicyFor($holder) !== null && Gate::allows('view', $holder);
    }

    public function kind(): string
    {
        $holder = $this->holder;

        if (! $holder instanceof Model) {
            return '';
        }

        $resource = $this->resource($holder);

        return $resource === null ? class_basename($holder) : (string) $resource::getModelLabel();
    }

    public function label(): string
    {
        $holder = $this->holder;

        if (! $holder instanceof Model) {
            return '';
        }

        foreach (['title', 'name', 'heading'] as $attribute) {
            $name = rescue(fn (): mixed => $holder->getAttribute($attribute), null, report: false);

            if (is_string($name) && filled($name)) {
                return $name;
            }
        }

        return class_basename($holder).' #'.$holder->getKey();
    }

    public function url(): ?string
    {
        $holder = $this->holder;
        $resource = $holder instanceof Model ? $this->resource($holder) : null;

        if ($resource === null) {
            return null;
        }

        return rescue(
            fn (): ?string => $resource::canEdit($holder) ? $resource::getUrl('edit', ['record' => $holder]) : null,
            null,
            report: false,
        );
    }

    /**
     * @return class-string<\Filament\Resources\Resource>|null
     */
    private function resource(Model $holder): ?string
    {
        return rescue(fn (): ?string => Filament::getModelResource($holder), null, report: false);
    }
}
