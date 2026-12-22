<?php

namespace Mediator\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;

/**
 * @property-read string $url
 * @property-read string $thumbnail_url
 * @property-read string $large_url
 * @property-read int|null $width
 * @property-read int|null $height
 * @property-read string|null $alt
 * @property-read string $pretty_name
 */
class Media extends SpatieMedia
{
    /**
     * @return HasMany<Place, $this>
     */
    public function places(): HasMany
    {
        return $this->hasMany(Place::class, 'media_id');
    }

    /**
     * @return Attribute<string, never>
     */
    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => $this->getUrl())->shouldCache();
    }

    /**
     * @return Attribute<string, never>
     */
    protected function thumbnailUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->drawn('thumbnail'))->shouldCache();
    }

    /**
     * @return Attribute<string, never>
     */
    protected function largeUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->drawn('large'))->shouldCache();
    }

    /**
     * @return Attribute<int|null, never>
     */
    protected function width(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->side('width'));
    }

    /**
     * @return Attribute<int|null, never>
     */
    protected function height(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->side('height'));
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function alt(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->getCustomProperty('alt'));
    }

    /**
     * @return Attribute<string, never>
     */
    protected function prettyName(): Attribute
    {
        return Attribute::get(fn (): string => filled($this->name) ? (string) $this->name : (string) $this->file_name);
    }

    private function drawn(string $conversion): string
    {
        return $this->hasGeneratedConversion($conversion) ? $this->getUrl($conversion) : $this->getUrl();
    }

    private function side(string $side): ?int
    {
        $value = $this->getCustomProperty($side);

        return $value === null ? null : (int) $value;
    }
}
