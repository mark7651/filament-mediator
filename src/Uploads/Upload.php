<?php

namespace Mediator\Uploads;

use Closure;
use enshrined\svgSanitize\Sanitizer;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Mediator\Mediator;
use Mediator\Models\Media;
use Mediator\Models\MediaLibrary;
use RuntimeException;
use Spatie\MediaLibrary\Conversions\FileManipulator;
use Spatie\MediaLibrary\MediaCollections\Models\Media as SpatieMedia;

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
        return ['file', self::ofAKindTaken($takes), self::withinItsCeiling()];
    }

    public static function store(UploadedFile $file): Media
    {
        self::refuseUnlessTaken($file);

        [$source, $extension] = self::prepared($file);
        [$width, $height] = self::measure($source);

        config()->set('media-library.max_file_size', self::ceiling((string) $file->getMimeType()));

        $stored = MediaLibrary::current()
            ->addMedia($source)
            ->preservingOriginal()
            ->usingName(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME))
            ->usingFileName(Str::uuid()->toString().'.'.$extension)
            ->withCustomProperties(array_filter(['width' => $width, 'height' => $height], fn (?int $side): bool => $side !== null))
            ->toMediaCollection(MediaLibrary::COLLECTION, self::disk());

        self::cleanUp($source, $file);

        return self::filled(self::ours($stored), $file);
    }

    public static function replace(Media $media, UploadedFile $new): Media
    {
        self::refuseUnlessTaken($new);

        [$source, $extension] = self::prepared($new);
        [$width, $height] = self::measure($source);

        $disk = Storage::disk($media->disk);
        $directory = dirname($media->getPathRelativeToRoot());
        $gone = $media->getPathRelativeToRoot();
        $name = Str::uuid()->toString().'.'.$extension;

        $disk->putFileAs($directory, new File($source), $name);
        $disk->delete($gone);
        $disk->deleteDirectory($directory.'/conversions');

        $properties = collect($media->custom_properties)->except(['width', 'height'])
            ->merge(array_filter(['width' => $width, 'height' => $height], fn (?int $side): bool => $side !== null))
            ->all();

        $media->forceFill([
            'file_name' => $name,
            'mime_type' => $disk->mimeType($directory.'/'.$name),
            'size' => $disk->size($directory.'/'.$name),
            'custom_properties' => $properties,
            'generated_conversions' => [],
        ])->save();

        self::cleanUp($source, $new);

        app(FileManipulator::class)->createDerivedFiles($media);

        return self::filled(self::ours($media->refresh()), $new);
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
            return [self::withoutScripts($path), $extension];
        }

        return [$path, $extension];
    }

    private static function cleanUp(string $source, UploadedFile $file): void
    {
        if ($source !== $file->getRealPath()) {
            @unlink($source);
        }
    }

    private static function withoutScripts(string $path): string
    {
        $sanitizer = new Sanitizer;
        $sanitizer->removeRemoteReferences(true);

        $clean = $sanitizer->sanitize((string) file_get_contents($path));
        $cleaned = (string) tempnam(sys_get_temp_dir(), 'mediator');

        file_put_contents($cleaned, $clean === false ? '' : $clean);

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
    private static function measure(string $path): array
    {
        $size = @getimagesize($path);

        if ($size !== false) {
            return [$size[0], $size[1]];
        }

        $drawing = (string) file_get_contents($path);

        return [self::stated($drawing, 'width'), self::stated($drawing, 'height')];
    }

    private static function stated(string $drawing, string $side): ?int
    {
        preg_match('/<svg[^>]*\s'.$side.'="(\d+)"/', $drawing, $found);

        return isset($found[1]) ? (int) $found[1] : null;
    }
}
