<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\UnableToWriteFile;
use Mediator\Mediator;
use Mediator\Models\Media;
use Mediator\Models\MediaLibrary;
use Mediator\Uploads\Upload;
use Spatie\MediaLibrary\Conversions\FileManipulator;
use Spatie\MediaLibrary\MediaCollections\Exceptions\DiskCannotBeAccessed;

beforeEach(function () {
    Storage::fake('public');

    config()->set('mediator.disk', 'public');
});

function photograph(int $width = 1200, int $height = 900, string $name = 'Знімок (1).jpg'): UploadedFile
{
    $canvas = imagecreatetruecolor($width, $height);
    imagefilledrectangle($canvas, 0, 0, $width - 1, $height - 1, imagecolorallocate($canvas, 200, 60, 40));

    ob_start();
    imagejpeg($canvas, null, 90);
    $bytes = (string) ob_get_clean();
    imagedestroy($canvas);

    $path = tempnam(sys_get_temp_dir(), 'mediator').'.jpg';
    file_put_contents($path, $bytes);

    return new UploadedFile($path, $name, 'image/jpeg', null, true);
}

function markup(string $svg): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'mediator').'.svg';
    file_put_contents($path, $svg);

    return new UploadedFile($path, 'a-sign.svg', 'image/svg+xml', null, true);
}

function refusal(Closure $upload): string
{
    try {
        $upload();
    } catch (ValidationException $e) {
        return $e->validator->errors()->first('file');
    }

    return '';
}

it('stores a file as a media row of the one library, in one collection', function () {
    $file = Upload::store(photograph());
    Upload::store(photograph());

    expect($file)->toBeInstanceOf(Media::class)
        ->and($file->model_type)->toBe(MediaLibrary::class)
        ->and($file->collection_name)->toBe('files')
        ->and(MediaLibrary::query()->count())->toBe(1)
        ->and(Media::query()->count())->toBe(2)
        ->and(Storage::disk('public')->exists($file->getPathRelativeToRoot()))->toBeTrue()
        ->and($file->getPathRelativeToRoot())->toStartWith('media/'.now()->format('Y/m').'/'.$file->id.'/');
});

it('gives the url, sides and a readable name of the file it stored', function () {
    $file = Upload::store(photograph(1200, 900));

    expect($file->url)->toBe(Storage::disk('public')->url($file->getPathRelativeToRoot()))
        ->and($file->width)->toBe(1200)
        ->and($file->height)->toBe(900)
        ->and($file->prettyName)->toBe('Знімок (1)')
        ->and($file->file_name)->not->toContain('Знімок');
});

it('draws the conversions the config names and links them', function () {
    $file = Upload::store(photograph(1200, 900));

    expect($file->hasGeneratedConversion('thumbnail'))->toBeTrue()
        ->and($file->hasGeneratedConversion('large'))->toBeTrue()
        ->and($file->hasGeneratedConversion('webp'))->toBeTrue()
        ->and($file->thumbnailUrl)->toBe($file->getUrl('thumbnail'))
        ->and($file->largeUrl)->toBe($file->getUrl('large'))
        ->and($file->thumbnailUrl)->not->toBe($file->url);
});

it('links the file itself where it has no conversions', function () {
    $file = Upload::store(UploadedFile::fake()->create('dohovir.pdf', 20, 'application/pdf'));

    expect($file->thumbnailUrl)->toBe($file->url)
        ->and($file->largeUrl)->toBe($file->url)
        ->and($file->width)->toBeNull();
});

it('turns away a file of a kind the library does not hold', function () {
    config()->set('mediator.types', ['image/png' => 'png']);

    $message = refusal(fn () => Upload::store(photograph()));

    expect($message)->toBe(__('mediator::media.refused.type'))
        ->and(Media::query()->count())->toBe(0);
});

it('turns away a file heavier than its ceiling, naming the file and the limit', function () {
    config()->set('mediator.ceilings.image', 1024 * 1024);

    $big = UploadedFile::fake()->image('velyke.jpg', 4000, 4000)->size(2048);

    expect(refusal(fn () => Upload::store($big)))
        ->toBe(__('mediator::media.refused.weight', ['name' => 'velyke.jpg', 'limit' => 1]))
        ->and(Media::query()->count())->toBe(0);
});

it('takes the script out of a drawing before it reaches the disk', function () {
    $file = Upload::store(markup(<<<'SVG'
        <?xml version="1.0" encoding="UTF-8"?>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">
            <script>alert(document.cookie)</script>
            <circle cx="5" cy="5" r="4" onclick="alert(1)" />
        </svg>
        SVG));

    $written = (string) Storage::disk('public')->get($file->getPathRelativeToRoot());

    expect($file->file_name)->toEndWith('.svg')
        ->and($written)->not->toContain('script')
        ->and($written)->not->toContain('onclick')
        ->and($written)->toContain('circle');
});

it('replaces the file behind a media row without changing its id', function () {
    $file = Upload::store(photograph(1200, 900));
    $was = $file->getPathRelativeToRoot();

    $again = Upload::replace($file->fresh(), photograph(300, 300));

    expect($again->id)->toBe($file->id)
        ->and($again->getPathRelativeToRoot())->not->toBe($was)
        ->and(Storage::disk('public')->exists($was))->toBeFalse()
        ->and(Storage::disk('public')->exists($again->getPathRelativeToRoot()))->toBeTrue()
        ->and($again->width)->toBe(300)
        ->and($again->prettyName)->toBe('Знімок (1)')
        ->and($again->hasGeneratedConversion('thumbnail'))->toBeTrue()
        ->and(Media::query()->count())->toBe(1);
});

it('refuses a replacement of a kind the library does not hold and keeps the old file', function () {
    $file = Upload::store(photograph());
    config()->set('mediator.types', ['image/png' => 'png']);

    refusal(fn () => Upload::replace($file->fresh(), photograph()));

    expect(Storage::disk('public')->exists($file->getPathRelativeToRoot()))->toBeTrue();
});

it('writes what the project says into the row of a new file', function () {
    Mediator::filling(fn (array $said, UploadedFile $file): array => ['order_column' => 77]);

    expect(Upload::store(photograph())->order_column)->toBe(77);
});

it('shows a project only the files of the library, narrowed as it says', function () {
    Upload::store(photograph(name: 'persha.jpg'));
    Upload::store(photograph(name: 'druha.jpg'));

    $other = MediaLibrary::query()->create(['id' => 2]);
    $other->addMedia(photograph()->getRealPath())->preservingOriginal()->toMediaCollection('elsewhere', 'public');

    expect(Mediator::query()->count())->toBe(2);

    Mediator::scope(fn ($files) => $files->where('name', 'persha'));

    expect(Mediator::query()->pluck('name')->all())->toBe(['persha'])
        ->and(Mediator::unscoped()->count())->toBe(2);
});

function undrawable(): UploadedFile
{
    $canvas = imagecreatetruecolor(60, 60);
    ob_start();
    imagepng($canvas);
    $bytes = (string) ob_get_clean();
    $at = strpos($bytes, 'IDAT') + 4;
    $path = tempnam(sys_get_temp_dir(), 'mediator').'.png';
    file_put_contents($path, substr_replace($bytes, str_repeat("\x00", 10), $at, 10));

    return new UploadedFile($path, 'bita.png', 'image/png', null, true);
}

it('leaves no row behind for a picture that cannot be drawn', function () {
    expect(fn () => Upload::store(undrawable()))->toThrow(ValidationException::class)
        ->and(Media::query()->count())->toBe(0);
});

it('keeps the old file when the new picture cannot be drawn', function () {
    $file = Upload::store(UploadedFile::fake()->image('dobra.jpg', 300, 200));
    $was = $file->getPathRelativeToRoot();

    expect(fn () => Upload::replace($file, undrawable()))->toThrow(ValidationException::class);

    expect(Storage::disk('public')->exists($was))->toBeTrue()
        ->and($file->fresh()->getPathRelativeToRoot())->toBe($was);
});

it('keeps the old file when the disk does not take the new one', function () {
    $file = Upload::store(UploadedFile::fake()->image('dobra.jpg', 300, 200));
    $was = $file->getPathRelativeToRoot();
    $disk = Storage::disk('public');
    Storage::set('public', Mockery::mock($disk)->shouldReceive('putFileAs')->andReturn(false)->getMock());

    expect(fn () => Upload::replace($file->fresh(), UploadedFile::fake()->image('dobra.jpg', 300, 200)))->toThrow(DiskCannotBeAccessed::class);

    expect($disk->exists($was))->toBeTrue()->and($file->fresh()->getPathRelativeToRoot())->toBe($was);
});

it('keeps the file and reports the failure when only its thumbnail cannot be written', function () {
    Exceptions::fake();
    $this->mock(FileManipulator::class)->shouldReceive('createDerivedFiles')->andThrow(UnableToWriteFile::atLocation('conversions'));

    $file = Upload::store(UploadedFile::fake()->image('dobra.jpg', 300, 200));
    $again = Upload::replace($file->fresh(), UploadedFile::fake()->image('nova.jpg', 90, 90));

    expect(Media::query()->count())->toBe(1)
        ->and($again->width)->toBe(90)
        ->and(Storage::disk('public')->exists($again->getPathRelativeToRoot()))->toBeTrue();

    Exceptions::assertReportedCount(2);
});

it('replaces on a disk that throws', function () {
    Storage::fake('public', ['throw' => true]);
    $file = Upload::store(UploadedFile::fake()->image('dobra.jpg', 300, 200));
    $again = Upload::replace($file->fresh(), UploadedFile::fake()->image('nova.jpg', 90, 90));

    expect(Storage::disk('public')->exists($again->getPathRelativeToRoot()))->toBeTrue()->and($again->width)->toBe(90);
});

it('refuses a drawing that cannot be read', function () {
    $path = tempnam(sys_get_temp_dir(), 'mediator').'.svg';
    file_put_contents($path, '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><g><circle></svg>');

    expect(fn () => Upload::store(new UploadedFile($path, 'z.svg', 'image/svg+xml', null, true)))->toThrow(ValidationException::class)
        ->and(Media::query()->count())->toBe(0);
});

it('refuses a broken gif and takes a good one as it is', function () {
    $good = UploadedFile::fake()->image('dobra.gif', 30, 20);
    $bytes = (string) file_get_contents($good->getRealPath());
    $broken = UploadedFile::fake()->createWithContent('bytyi.gif', substr($bytes, 0, 13));

    expect(refusal(fn () => Upload::store($broken)))->toBe(__('mediator::media.refused.broken', ['name' => 'bytyi.gif']))
        ->and(Media::query()->count())->toBe(0);

    $file = Upload::store($good);

    expect(Storage::disk('public')->get($file->getPathRelativeToRoot()))->toBe($bytes);
});

it('refuses a gif cut off partway', function (float $part) {
    $canvas = imagecreatetruecolor(80, 60);

    foreach (range(0, 400) as $dot) {
        imagesetpixel($canvas, $dot * 7 % 80, $dot * 11 % 60, $dot * 40_000);
    }

    ob_start();
    imagegif($canvas);
    $bytes = (string) ob_get_clean();
    $cut = UploadedFile::fake()->createWithContent('obrizanyi.gif', substr($bytes, 0, (int) (strlen($bytes) * $part)));

    expect(refusal(fn () => Upload::store($cut)))->toBe(__('mediator::media.refused.broken', ['name' => 'obrizanyi.gif']));
})->with([0.5, 0.75, 0.98]);

it('counts every frame of an animation when imagick unpacks them all', function () {
    $picture = UploadedFile::fake()->image('kadr.gif', 100, 100);
    $still = (string) file_get_contents($picture->getRealPath());
    $start = 13 + 3 * 2 ** ((ord($still[10]) & 7) + 1);
    $moving = UploadedFile::fake()->createWithContent('rukh.gif', substr($still, 0, $start).str_repeat(substr($still, $start, -1), 5).';');
    config()->set('mediator.pictures.max_pixels', 40_000);

    config()->set('media-library.image_driver', 'imagick');
    expect(refusal(fn () => Upload::store($moving)))->toBe(__('mediator::media.refused.pixels', ['name' => 'rukh.gif', 'limit' => 0.0]));

    config()->set('media-library.image_driver', 'gd');
    expect(Upload::store($moving)->width)->toBe(100);
});

it('replaces a file only by one of the same kind', function () {
    $file = Upload::store(UploadedFile::fake()->image('dobra.jpg', 300, 200));
    $was = $file->getPathRelativeToRoot();
    $document = UploadedFile::fake()->createWithContent('dohovir.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

    expect(refusal(fn () => Upload::replace($file, $document)))->toBe(__('mediator::media.refused.kind'))
        ->and(Storage::disk('public')->exists($was))->toBeTrue()
        ->and($file->fresh()->mime_type)->toBe('image/jpeg');

    expect(Upload::replace($file->fresh(), UploadedFile::fake()->image('dobra.png', 30, 20))->mime_type)->toBe('image/png');
});
