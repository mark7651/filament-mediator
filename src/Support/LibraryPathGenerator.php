<?php

namespace Mediator\Support;

use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGenerator;

class LibraryPathGenerator implements PathGenerator
{
    public function getPath(Media $media): string
    {
        return trim((string) config('mediator.directory'), '/').'/'.$media->created_at->format('Y/m').'/'.$media->getKey().'/';
    }

    public function getPathForConversions(Media $media): string
    {
        return $this->getPath($media).'conversions/';
    }

    public function getPathForResponsiveImages(Media $media): string
    {
        return $this->getPath($media).'responsive-images/';
    }
}
