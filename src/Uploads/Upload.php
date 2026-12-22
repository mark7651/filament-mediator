<?php

namespace Mediator\Uploads;

use Closure;
use enshrined\svgSanitize\Sanitizer;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Mediator\Mediator;
use Mediator\Models\Media;
use Mediator\Models\MediaLibrary;
use RuntimeException;
use Spatie\Image\Drivers\ImageDriver;
use Spatie\Image\Enums\Fit;
use Spatie\Image\Image;
use Spatie\MediaLibrary\Conversions\FileManipulator;
use Spatie\MediaLibrary\MediaCollections\Exceptions\DiskCannotBeAccessed;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;
use Throwable;

class Upload
{
    /**
     * @return array<string, string>
     */
    public static function types(): array
    {
        return config()->array('mediator.types');
    }

    /**
     * @return list<string>
     */
    public static function takes(): array
    {
        return array_keys(self::types());
    }

    public static function ceiling(string $type): int
    {
        return config()->integer(str_starts_with($type, 'image/')
            ? 'mediator.ceilings.image'
            : 'mediator.ceilings.default');
    }

    /**
     * @param  list<string>  $takes
     * @return array<int, mixed>
     */
    public static function rules(array $takes = []): array
    {
        return ['file', self::ofAKindTaken($takes), self::withinItsCeiling(), self::withinItsPixels()];
    }

    public static function store(UploadedFile $file): Media
    {
        self::refuseUnlessTaken($file);

        [$source, $extension] = self::prepared($file);
        [$width, $height] = self::measure($source, (string) $file->getMimeType());

        $name = Str::uuid()->toString().'.'.$extension;

        config()->set('media-library.max_file_size', self::ceiling((string) $file->getMimeType()));

        try {
            $stored = MediaLibrary::current()
                ->addMedia($source)
                ->preservingOriginal()
                ->usingName(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME))
                ->usingFileName($name)
                ->withCustomProperties(array_filter(['width' => $width, 'height' => $height], fn (?int $side): bool => $side !== null))
                ->toMediaCollection(MediaLibrary::COLLECTION, self::disk());
        } catch (DiskCannotBeAccessed|FilesystemException $e) {
            $stored = Mediator::model()::query()->where('file_name', $name)->first() ?? throw $e;

            report($e);
        } finally {
            self::cleanUp($source, $file);
        }

        return self::filled(self::ours($stored), $file);
    }

    public static function replace(Media $media, UploadedFile $new): Media
    {
        self::refuseUnlessTaken($new);

        if (self::kind((string) $new->getMimeType()) !== self::kind((string) $media->mime_type)) {
            throw ValidationException::withMessages(['file' => __('mediator::media.refused.kind')]);
        }

        [$source, $extension] = self::prepared($new);
        [$width, $height] = self::measure($source, (string) $new->getMimeType());

        $disk = Storage::disk($media->disk);
        $directory = dirname($media->getPathRelativeToRoot());
        $gone = $media->getPathRelativeToRoot();
        $name = Str::uuid()->toString().'.'.$extension;

        try {
            if ($disk->putFileAs($directory, new File($source), $name) === false) {
                throw DiskCannotBeAccessed::create($media->disk);
            }
        } finally {
            self::cleanUp($source, $new);
        }

        $properties = collect($media->custom_properties)->except(['width', 'height'])
            ->merge(array_filter(['width' => $width, 'height' => $height], fn (?int $side): bool => $side !== null))
            ->all();

        $facts = [
            'mime_type' => $disk->mimeType($directory.'/'.$name),
            'size' => $disk->size($directory.'/'.$name),
            'custom_properties' => $properties,
            'generated_conversions' => [],
        ];

        $media->forceFill(['file_name' => $name])->saveQuietly();
        $media->forceFill($facts)->save();

        try {
            $disk->delete($gone);
            $disk->deleteDirectory($directory.'/conversions');

            app(FileManipulator::class)->createDerivedFiles($media);
        } catch (DiskCannotBeAccessed|FilesystemException $e) {
            report($e);
        }

        return self::filled(self::ours($media->refresh()), $new);
    }

    private static function kind(string $type): string
    {
        $kind = Str::before($type, '/');

        return in_array($kind, ['image', 'video', 'audio'], strict: true) ? $kind : 'document';
    }

    private static function scratch(): string
    {
        $directory = config('mediator.temporary_directory');

        return is_string($directory) && is_dir($directory) ? $directory : sys_get_temp_dir();
    }

    private static function disk(): string
    {
        return config()->string('mediator.disk');
    }

    private static function refuseUnlessTaken(UploadedFile $file): void
    {
        Validator::make(['file' => $file], ['file' => self::rules()])->validate();
    }

    private static function filled(Media $media, UploadedFile $file): Media
    {
        $said = Mediator::fill([], $file);

        if ($said !== []) {
            $media->forceFill($said)->save();
        }

        return $media;
    }

    private static function ours(SpatieMedia $media): Media
    {
        $model = Mediator::model();

        if (! $media instanceof $model) {
            throw new RuntimeException('Spatie writes files as '.$media::class.' while the library reads them as '.$model.'. Set media-library.media_model to '.$model.'.');
        }

        /** @var Media $media */
        return $media;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function prepared(UploadedFile $file): array
    {
        $type = (string) $file->getMimeType();
        $path = (string) $file->getRealPath();
        $extension = self::types()[$type];

        if ($type === 'image/svg+xml') {
            return [self::withoutScripts($path, $file->getClientOriginalName()), $extension];
        }

        if (in_array($type, self::redrawable(), strict: true)) {
            return self::withoutMetadata($path, $type, $extension, $file->getClientOriginalName());
        }

        if ($type === 'image/gif') {
            try {
                self::opened($path);
            } catch (Throwable) {
                throw self::broken($file->getClientOriginalName());
            }
        }

        return [$path, $extension];
    }

    /**
     * @return list<string>
     */
    private static function redrawable(): array
    {
        return ['image/jpeg', 'image/png', 'image/webp'];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function redrawn(string $path, string $type, string $extension, bool $force = false): array
    {
        $target = config()->get('mediator.pictures.redraw');
        $target = is_string($target) && $target !== '' ? $target : $extension;
        $longest = config()->integer('mediator.pictures.longest_side');
        [$width, $height] = self::measure($path, $type);

        $asItIs = ! $force
            && $target === $extension
            && max($width ?? 0, $height ?? 0) <= $longest
            && ! self::liesOnItsSide($path);

        if ($asItIs) {
            self::opened($path);

            return [$path, $extension];
        }

        $drawn = (string) tempnam(self::scratch(), 'mediator');
        @unlink($drawn);
        $drawn .= '.'.$target;

        try {
            self::opened($path)
                ->fit(Fit::Max, $longest, $longest)
                ->quality(config()->integer('mediator.pictures.quality'))
                ->save($drawn);
        } catch (Throwable $e) {
            @unlink($drawn);

            throw $e;
        }

        return [$drawn, $target];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function withoutMetadata(string $original, string $type, string $extension, string $name): array
    {
        try {
            [$path, $extension] = self::redrawn($original, $type, $extension);
        } catch (Throwable) {
            throw self::broken($name);
        }

        $clean = ImageMetadata::stripped((string) file_get_contents($path), self::mimeOf($extension));

        if ($clean === null && $path === $original) {
            try {
                [$path, $extension] = self::redrawn($original, $type, $extension, force: true);
            } catch (Throwable) {
                throw self::broken($name);
            }

            $clean = ImageMetadata::stripped((string) file_get_contents($path), self::mimeOf($extension));
        }

        if ($clean === null) {
            if ($path !== $original) {
                @unlink($path);
            }

            throw self::broken($name);
        }

        if ($clean === file_get_contents($path)) {
            return [$path, $extension];
        }

        $cleaned = (string) tempnam(self::scratch(), 'mediator');
        file_put_contents($cleaned, $clean);

        if ($path !== $original) {
            @unlink($path);
        }

        return [$cleaned, $extension];
    }

    private static function broken(string $name): ValidationException
    {
        return ValidationException::withMessages(['file' => __('mediator::media.refused.broken', ['name' => $name])]);
    }

    private static function mimeOf(string $extension): string
    {
        return (string) array_search($extension, self::types(), strict: true);
    }

    private static function opened(string $path): ImageDriver
    {
        return Image::useImageDriver(config()->string('media-library.image_driver'))->loadFile($path);
    }

    private static function liesOnItsSide(string $path): bool
    {
        if (! function_exists('exif_read_data')) {
            return false;
        }

        $exif = @exif_read_data($path);

        return is_array($exif) && (int) ($exif['Orientation'] ?? 1) > 1;
    }

    private static function cleanUp(string $source, UploadedFile $file): void
    {
        if ($source !== $file->getRealPath()) {
            @unlink($source);
        }
    }

    private static function withoutScripts(string $path, string $name): string
    {
        $sanitizer = new Sanitizer;
        $sanitizer->removeRemoteReferences(true);

        $clean = $sanitizer->sanitize((string) file_get_contents($path));

        if ($clean === false || $clean === '') {
            throw self::broken($name);
        }

        $cleaned = (string) tempnam(self::scratch(), 'mediator');

        file_put_contents($cleaned, $clean);

        return $cleaned;
    }

    /**
     * @param  list<string>  $takes
     */
    private static function ofAKindTaken(array $takes): Closure
    {
        return function (string $attribute, mixed $file, Closure $fail) use ($takes): void {
            if (! $file instanceof UploadedFile) {
                return;
            }

            $kinds = $takes === [] ? self::takes() : $takes;

            if (! in_array((string) $file->getMimeType(), $kinds, strict: true)) {
                $fail(__('mediator::media.refused.type'));
            }
        };
    }

    private static function withinItsPixels(): Closure
    {
        return function (string $attribute, mixed $file, Closure $fail): void {
            if (! $file instanceof UploadedFile || ! in_array((string) $file->getMimeType(), [...self::redrawable(), 'image/gif'], strict: true)) {
                return;
            }

            $size = @getimagesize((string) $file->getRealPath());
            $name = $file->getClientOriginalName();

            if ($size === false || $size[0] < 1 || $size[1] < 1) {
                $fail(__('mediator::media.refused.broken', ['name' => $name]));

                return;
            }

            $limit = config()->integer('mediator.pictures.max_pixels');
            $canvas = $size[0] * $size[1];
            $pixels = $canvas;

            if ($file->getMimeType() === 'image/gif') {
                $areas = ImageMetadata::gifFrameAreas((string) file_get_contents((string) $file->getRealPath()));

                if ($areas === null) {
                    $fail(__('mediator::media.refused.broken', ['name' => $name]));

                    return;
                }

                if (config()->string('media-library.image_driver') === 'imagick') {
                    $pixels = array_sum(array_map(fn (int $area): int => max($area, $canvas), $areas));
                }
            }

            if ($limit < $pixels) {
                $fail(__('mediator::media.refused.pixels', ['name' => $name, 'limit' => round($limit / 1_000_000, 1)]));
            }
        };
    }

    private static function withinItsCeiling(): Closure
    {
        return function (string $attribute, mixed $file, Closure $fail): void {
            if (! $file instanceof UploadedFile) {
                return;
            }

            $ceiling = self::ceiling((string) $file->getMimeType());

            if ($file->getSize() > $ceiling) {
                $fail(__('mediator::media.refused.weight', [
                    'name' => $file->getClientOriginalName(),
                    'limit' => intdiv($ceiling, 1024 * 1024),
                ]));
            }
        };
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private static function measure(string $path, string $type): array
    {
        $size = @getimagesize($path);

        if ($size !== false) {
            return [$size[0], $size[1]];
        }

        if ($type !== 'image/svg+xml') {
            return [null, null];
        }

        $drawing = (string) file_get_contents($path, length: 64 * 1024);

        return [self::stated($drawing, 'width'), self::stated($drawing, 'height')];
    }

    private static function stated(string $drawing, string $side): ?int
    {
        preg_match('/<svg[^>]*\s'.$side.'="(\d+)"/', $drawing, $found);

        return isset($found[1]) ? (int) $found[1] : null;
    }
}
