<?php

use Mediator\Models\Media;
use Mediator\Policies\MediaPolicy;

return [

    'model' => Media::class,

    'policy' => MediaPolicy::class,

    'types' => [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/svg+xml' => 'svg',
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/webm' => 'webm',
        'audio/mpeg' => 'mp3',
        'audio/mp4' => 'm4a',
        'audio/wav' => 'wav',
        'audio/ogg' => 'ogg',
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    ],

    'step' => 24,

    'wall' => 240,

    'search' => 'like',

    'disk' => env('MEDIATOR_DISK', env('FILESYSTEM_DISK', 'public')),

    'directory' => 'media',

    'temporary_directory' => null,

    'ceilings' => [
        'image' => 10 * 1024 * 1024,
        'default' => 100 * 1024 * 1024,
    ],

    'pictures' => [
        'longest_side' => 2560,
        'quality' => 82,
        'redraw' => null,
        'max_pixels' => 50_000_000,
    ],

    'conversions' => [
        'thumbnail' => ['width' => 200, 'height' => 200, 'fit' => 'crop'],
        'large' => ['width' => 1024, 'height' => 1024, 'fit' => 'max'],
        'webp' => ['width' => 2560, 'height' => 2560, 'fit' => 'max'],
    ],

];
