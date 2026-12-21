<?php

namespace Mediator\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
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
        return $this->morphTo();
    }
}
