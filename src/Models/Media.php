<?php

namespace Mediator\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;

class Media extends SpatieMedia
{
    /**
     * @return HasMany<Place, $this>
     */
    public function places(): HasMany
    {
        return $this->hasMany(Place::class, 'media_id');
    }

    protected function url(): Attribute
    {
        return Attribute::get(fn (): string => $this->getUrl())->shouldCache();
    }

    protected function thumbnailUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->drawn('thumbnail'))->shouldCache();
    }

    protected function largeUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->drawn('large'))->shouldCache();
    }

    protected function width(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->side('width'));
    }

    protected function height(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->side('height'));
    }

    protected function alt(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->getCustomProperty('alt'));
    }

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
