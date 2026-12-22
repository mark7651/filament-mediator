<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mediator\Models\Media;
use Mediator\Uploads\ImageMetadata;
use Mediator\Uploads\Upload;

beforeEach(function () {
    Storage::fake('public');

    $this->scratch = sys_get_temp_dir().'/mediator-test-'.bin2hex(random_bytes(6));
    mkdir($this->scratch);

    config()->set('mediator.disk', 'public');
    config()->set('mediator.temporary_directory', $this->scratch);
});

afterEach(function () {
    array_map(unlink(...), glob($this->scratch.'/*') ?: []);
    rmdir($this->scratch);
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

    $bytes = preg_replace('/\xFF\xFE\x00;CREATOR.{50}/s', '', $bytes, 1);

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
    return glob(config()->string('mediator.temporary_directory').'/*') ?: [];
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

function withGps(UploadedFile $photo): UploadedFile
{
    $bytes = (string) file_get_contents($photo->getRealPath());
    $payload = "Exif\x00\x00II*\x00\x08\x00\x00\x00\x00\x00GPS-LAT-48.8584-LON-2.2945";
    $xmp = "http://ns.adobe.com/xap/1.0/\x00<x:xmpmeta>GPS-XMP-MARK</x:xmpmeta>";
    $bytes = substr($bytes, 0, 2)
        ."\xFF\xE1".pack('n', strlen($payload) + 2).$payload
        ."\xFF\xE1".pack('n', strlen($xmp) + 2).$xmp
        .substr($bytes, 2);
    file_put_contents($photo->getRealPath(), $bytes);

    return $photo;
}

it('strips location and other metadata from an image it keeps as it is, without touching the pixels', function () {
    $plain = drawnImage('jpeg', 800, 600);
    $pixels = (string) file_get_contents($plain->getRealPath());
    $tagged = withGps($plain);

    $media = Upload::store($tagged);
    $stored = bytesOnDisk($media);

    expect($stored)->not->toContain('GPS-LAT')
        ->and($stored)->not->toContain('GPS-XMP-MARK')
        ->and($stored)->toBe($pixels);
});

it('strips metadata from a png and a webp as well', function () {
    foreach (['png' => "eXIf\x00\x00GPS-LAT", 'webp' => 'EXIF'] as $kind => $mark) {
        $image = drawnImage($kind, 400, 300);
        $bytes = (string) file_get_contents($image->getRealPath());

        if ($kind === 'png') {
            $chunk = 'GPS-LAT-48.8584';
            $extra = pack('N', strlen($chunk)).'tEXt'.$chunk.pack('N', crc32('tEXt'.$chunk));
            $bytes = substr($bytes, 0, 33).$extra.substr($bytes, 33);
        } else {
            $chunk = 'GPS-LAT-48.8584';
            $extra = 'EXIF'.pack('V', strlen($chunk) + 1).$chunk."\x00";
            $bytes = substr($bytes, 0, 4).pack('V', strlen($bytes) - 8 + strlen($extra)).substr($bytes, 8).$extra;
        }

        file_put_contents($image->getRealPath(), $bytes);

        $stored = bytesOnDisk(Upload::store($image));

        expect($stored)->not->toContain('GPS-LAT-48.8584')
            ->and(getimagesizefromstring($stored))->not->toBeFalse();
    }
});

it('strips metadata from an image it redraws', function () {
    config()->set('mediator.pictures.longest_side', 300);

    $stored = bytesOnDisk(Upload::store(withGps(drawnImage('jpeg', 900, 600))));

    expect($stored)->not->toContain('GPS-LAT')
        ->and(getimagesizefromstring($stored)[0])->toBe(300);
});

it('reads no sides out of a file that is not an image, whatever it says', function () {
    $path = tempnam(sys_get_temp_dir(), 'fixture').'.pdf';
    file_put_contents($path, "%PDF-1.4\n".'<svg width="640" height="480">'.str_repeat('x', 300 * 1024));

    $media = Upload::store(new UploadedFile($path, 'sheet.pdf', 'application/pdf', null, true));

    expect($media->custom_properties)->not->toHaveKey('width')
        ->and($media->custom_properties)->not->toHaveKey('height');
});

it('reads the sides of a drawing from its start only', function () {
    $path = tempnam(sys_get_temp_dir(), 'fixture').'.svg';
    file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="480"><rect width="1" height="1"/>'.str_repeat('<!-- x -->', 20000).'</svg>');

    $media = Upload::store(new UploadedFile($path, 'sign.svg', 'image/svg+xml', null, true));

    expect([$media->width, $media->height])->toBe([640, 480]);
});

function refusedWith(Closure $upload): string
{
    try {
        $upload();
    } catch (ValidationException $e) {
        return $e->validator->errors()->first('file');
    }

    return '';
}

it('refuses an image with more pixels than the limit before decoding it', function () {
    config()->set('mediator.pictures.max_pixels', 100_000);
    $before = leftovers();

    $message = refusedWith(fn () => Upload::store(drawnImage('jpeg', 400, 300)));

    expect($message)->toBe(__('mediator::media.refused.pixels', ['name' => 'shot.jpeg', 'limit' => 0.1]))
        ->and(Media::query()->count())->toBe(0)
        ->and(leftovers())->toBe($before);
});

it('takes an image at the pixel limit', function () {
    config()->set('mediator.pictures.max_pixels', 120_000);

    expect(Upload::store(drawnImage('jpeg', 400, 300)))->toBeInstanceOf(Media::class);
});

it('has a default pixel limit of fifty megapixels', function () {
    expect(config('mediator.pictures.max_pixels'))->toBe(50_000_000);
});

it('refuses a raster image whose header gives no sides', function () {
    $image = drawnImage('png', 40, 30);
    $bytes = (string) file_get_contents($image->getRealPath());
    $path = $image->getRealPath();
    file_put_contents($path, substr($bytes, 0, 16)."\x00\x00\x00\x00".substr($bytes, 20));

    $message = refusedWith(fn () => Upload::store(new UploadedFile($path, 'flat.png', 'image/png', null, true)));

    expect($message)->toBe(__('mediator::media.refused.broken', ['name' => 'flat.png']));
});

it('stores a jpeg with fill bytes and data after its end with no metadata and no trailing data', function () {
    $plain = drawnImage('jpeg', 800, 600);
    $pixels = (string) file_get_contents($plain->getRealPath());
    $payload = "Exif\x00\x00GPS-LAT-48.8584";
    $bytes = substr($pixels, 0, 2)."\xFF\xFF\xFF\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($pixels, 2).'TRAILING-GPS-LAT';
    file_put_contents($plain->getRealPath(), $bytes);

    $stored = bytesOnDisk(Upload::store($plain));

    expect($stored)->toBe($pixels);
});

it('stores a png with data after its end chunk with no metadata and no trailing data', function () {
    $plain = drawnImage('png', 300, 200);
    $pixels = (string) file_get_contents($plain->getRealPath());
    file_put_contents($plain->getRealPath(), $pixels.'TRAILING-GPS-LAT-48.8584');

    $stored = bytesOnDisk(Upload::store($plain));

    expect($stored)->toBe($pixels);
});

it('never stores metadata it could not walk past: it redraws the image or refuses it', function () {
    $plain = drawnImage('png', 300, 200);
    $pixels = (string) file_get_contents($plain->getRealPath());
    $chunk = 'GPS-LAT-48.8584';
    $text = pack('N', strlen($chunk)).'tEXt'.$chunk.pack('N', crc32('tEXt'.$chunk));
    $withoutEnd = substr($pixels, 0, -12);
    file_put_contents($plain->getRealPath(), substr($withoutEnd, 0, 33).$text.substr($withoutEnd, 33));
    $before = leftovers();

    try {
        $stored = bytesOnDisk(Upload::store($plain));
    } catch (ValidationException) {
        $stored = '';
    }

    expect($stored)->not->toContain('GPS-LAT')
        ->and(leftovers())->toBe($before);
});

function segment(int $marker, string $payload): string
{
    return "\xFF".chr($marker).pack('n', strlen($payload) + 2).$payload;
}

function twoScanJpeg(string $between = '', string $afterFirstScan = ''): string
{
    $head = "\xFF\xD8".segment(0xE0, "JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00")
        .segment(0xC2, "\x08\x00\x08\x00\x08\x01\x01\x11\x00");
    $scan = segment(0xDA, "\x01\x01\x00\x00\x3F\x00")."\x12\xFF\x00\x34\xFF\xD3\x56";

    return $head.$scan.$between.segment(0xDA, "\x01\x01\x00\x01\x3F\x00")."\x78\xFF\x00\x9A"."\xFF\xD9".$afterFirstScan;
}

it('strips an APPn segment sitting between the scans of a progressive jpeg and keeps the entropy data', function () {
    $mark = segment(0xE1, "Exif\x00\x00GPS-LAT-48.8584");
    $walked = ImageMetadata::stripped(twoScanJpeg($mark), 'image/jpeg');

    expect($walked)->toBe(twoScanJpeg());
});

it('strips an MPF segment and the embedded image after the end of a jpeg', function () {
    $plain = drawnImage('jpeg', 800, 600);
    $pixels = (string) file_get_contents($plain->getRealPath());
    $embedded = "\xFF\xD8".segment(0xE1, "Exif\x00\x00GPS-LAT-48.8584")."\xFF\xD9";
    $mpf = segment(0xE2, "MPF\x00GPS-LAT-MPF");
    file_put_contents($plain->getRealPath(), substr($pixels, 0, 2).$mpf.substr($pixels, 2).$embedded);

    $stored = bytesOnDisk(Upload::store($plain));

    expect($stored)->toBe($pixels);
});

it('keeps an ICC profile segment of a jpeg', function () {
    $icc = segment(0xE2, "ICC_PROFILE\x00\x01\x01profile");
    $bytes = twoScanJpeg($icc);

    expect(ImageMetadata::stripped($bytes, 'image/jpeg'))->toBe($bytes);
});

it('names the file the client sent when the image cannot be redrawn', function () {
    config()->set('mediator.pictures.longest_side', 10);

    $image = drawnImage('png', 40, 30);
    $bytes = (string) file_get_contents($image->getRealPath());
    file_put_contents($image->getRealPath(), substr($bytes, 0, 33).str_repeat("\x07", 60));

    $message = refusedWith(fn () => Upload::store(new UploadedFile($image->getRealPath(), 'client-name.png', 'image/png', null, true)));

    expect($message)->toBe(__('mediator::media.refused.broken', ['name' => 'client-name.png']))
        ->and(leftovers())->toBe([]);
});
