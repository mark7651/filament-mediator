<?php

namespace Mediator\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;

class MediaLibrary extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const COLLECTION = 'files';

    protected $table = 'mediator_libraries';

    protected $guarded = [];

    private const DRAWN = ['image/jpeg', 'image/png', 'image/webp'];

    public static function current(): self
    {
        return static::query()->firstOrCreate(['id' => 1]);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COLLECTION);
    }

    public function registerMediaConversions(?SpatieMedia $media = null): void
    {
        if (! in_array($media?->mime_type, self::DRAWN, strict: true)) {
            return;
        }

        $quality = config()->integer('mediator.pictures.quality');

        foreach (config()->array('mediator.conversions') as $name => $size) {
            $this->addMediaConversion($name)
                ->nonQueued()
                ->fit(Fit::from($size['fit']), $size['width'], $size['height'])
                ->format('webp')
                ->quality($quality);
        }
    }
}
