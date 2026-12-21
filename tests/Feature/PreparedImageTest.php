<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mediator\Models\Media;
use Mediator\Uploads\Upload;

beforeEach(function () {
    Storage::fake('public');

    config()->set('mediator.disk', 'public');
});

function drawnImage(string $kind, int $width, int $height, ?int $orientation = null): UploadedFile
{
    $canvas = imagecreatetruecolor($width, $height);
    imagefilledrectangle($canvas, 0, 0, $width - 1, $height - 1, imagecolorallocate($canvas, 30, 120, 200));
    imagefilledrectangle($canvas, 0, 0, intdiv($width, 2), intdiv($height, 2), imagecolorallocate($canvas, 250, 220, 20));

    ob_start();
    match ($kind) {
        'png' => imagepng($canvas),
        'webp' => imagewebp($canvas),
        default => imagejpeg($canvas, null, 92),
    };
    $bytes = (string) ob_get_clean();
    imagedestroy($canvas);

    if ($orientation !== null) {
        $tiff = "II*\x00\x08\x00\x00\x00\x01\x00\x12\x01\x03\x00\x01\x00\x00\x00".pack('v', $orientation)."\x00\x00\x00\x00\x00\x00";
        $segment = "Exif\x00\x00".$tiff;
        $bytes = substr($bytes, 0, 2)."\xFF\xE1".pack('n', strlen($segment) + 2).$segment.substr($bytes, 2);
    }

    $path = tempnam(sys_get_temp_dir(), 'fixture').'.'.($kind === 'jpeg' ? 'jpg' : $kind);
    file_put_contents($path, $bytes);

    return new UploadedFile($path, 'shot.'.$kind, 'image/'.$kind, null, true);
}

function leftovers(): array
{
    return glob(sys_get_temp_dir().'/mediator*') ?: [];
}

function bytesOnDisk(Media $media): string
{
    return (string) Storage::disk('public')->get($media->getPathRelativeToRoot());
}

it('stores a photo shot on its side standing upright, with sides read off the stored file', function () {
    $photo = drawnImage('jpeg', 1200, 800, orientation: 6);

    $media = Upload::store($photo);
    [$width, $height] = getimagesizefromstring(bytesOnDisk($media));

    expect([$width, $height])->toBe([800, 1200])
        ->and([$media->width, $media->height])->toBe([800, 1200])
        ->and(@exif_read_data('data://image/jpeg;base64,'.base64_encode(bytesOnDisk($media)))['Orientation'] ?? 1)->toBe(1);
});

it('scales an image larger than the longest side down, keeping its proportions', function () {
    config()->set('mediator.pictures.longest_side', 800);

    $media = Upload::store(drawnImage('jpeg', 1600, 1000));

    expect([$media->width, $media->height])->toBe([800, 500])
        ->and(getimagesizefromstring(bytesOnDisk($media))[0])->toBe(800);
});

it('keeps the type of an image it scales', function () {
    config()->set('mediator.pictures.longest_side', 500);

    $media = Upload::store(drawnImage('png', 1000, 600));

    expect($media->mime_type)->toBe('image/png')
        ->and($media->file_name)->toEndWith('.png')
        ->and($media->width)->toBe(500);
});

it('scales at the configured quality', function () {
    config()->set('mediator.pictures.longest_side', 800);
    $source = drawnImage('jpeg', 1600, 1200);
    $noise = imagecreatetruecolor(1600, 1200);
    foreach (range(0, 4000) as $i) {
        imagefilledellipse($noise, random_int(0, 1600), random_int(0, 1200), random_int(5, 80), random_int(5, 80), imagecolorallocate($noise, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
    }
    imagejpeg($noise, $source->getRealPath(), 95);

    config()->set('mediator.pictures.quality', 95);
    $high = Upload::store($source)->size;

    config()->set('mediator.pictures.quality', 20);
    $low = Upload::store($source)->size;

    expect($low)->toBeLessThan($high);
});

it('stores an image that is upright, small enough and of its type byte for byte as it arrived', function () {
    $photo = drawnImage('jpeg', 1200, 800);
    $arrived = (string) file_get_contents($photo->getRealPath());

    $media = Upload::store($photo);

    expect(bytesOnDisk($media))->toBe($arrived)
        ->and($media->size)->toBe(strlen($arrived));
});

it('redraws an image into the format the config names', function () {
    config()->set('mediator.pictures.redraw', 'webp');

    $media = Upload::store(drawnImage('jpeg', 600, 400));

    expect($media->mime_type)->toBe('image/webp')
        ->and($media->file_name)->toEndWith('.webp')
        ->and([$media->width, $media->height])->toBe([600, 400]);
});

it('leaves no temporary file behind after a successful upload', function () {
    config()->set('mediator.pictures.longest_side', 500);
    $before = leftovers();

    Upload::store(drawnImage('jpeg', 1000, 800, orientation: 6));

    expect(leftovers())->toBe($before);
});

it('leaves no temporary file behind when the upload fails', function () {
    config()->set('mediator.pictures.longest_side', 500);
    config()->set('mediator.disk', 'a-disk-nobody-configured');
    $before = leftovers();

    expect(fn () => Upload::store(drawnImage('jpeg', 1000, 800)))->toThrow(Throwable::class);
    expect(leftovers())->toBe($before);
});

it('prepares a replacement the same way and keeps the id', function () {
    config()->set('mediator.pictures.longest_side', 400);
    $media = Upload::store(drawnImage('jpeg', 300, 200));
    $before = leftovers();

    $replaced = Upload::replace($media->fresh(), drawnImage('jpeg', 1000, 800, orientation: 6));

    expect($replaced->id)->toBe($media->id)
        ->and([$replaced->width, $replaced->height])->toBe([320, 400])
        ->and(leftovers())->toBe($before);
});
