<?php

declare(strict_types=1);

namespace Mediator\Filament\Forms;

use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Mediator\Concerns\HasMediatorFiles;
use Mediator\Mediator;
use Mediator\Models\Media;
use Mediator\Uploads\Upload;
use Tiptap\Core\Extension;

class MediaImagePlugin implements RichContentPlugin
{
    public const ASSET = 'mediator-picture';

    public static function make(): static
    {
        return app(static::class);
    }

    /**
     * @return array<Extension>
     */
    public function getTipTapPhpExtensions(): array
    {
        return [];
    }

    /**
     * @return array<string>
     */
    public function getTipTapJsExtensions(): array
    {
        return [FilamentAsset::getScriptSrc(self::ASSET, 'mark7651/filament-mediator')];
    }

    /**
     * @return array<RichEditorTool>
     */
    public function getEditorTools(): array
    {
        return [
            RichEditorTool::make('image')
                ->label(__('mediator::media.actions.image'))
                ->icon(Heroicon::Photo)
                ->activeStyling(false)
                ->action(),
        ];
    }

    /**
     * @return array<Action>
     */
    public function getEditorActions(): array
    {
        return [
            Action::make('image')
                ->label(__('mediator::media.actions.image'))
                ->modalHeading(__('mediator::media.plural_title'))
                ->modalSubmitAction(false)
                ->modalCancelAction(false)
                ->modalWidth(Width::SevenExtraLarge)
                ->authorize(fn (): bool => Gate::allows('viewAny', Mediator::model()))
                ->modalContent(fn (RichEditor $component): View => view('mediator::editor-library', [
                    'key' => $component->getKey(),
                    'takes' => self::pictures(),
                ]))
                ->action(function (array $arguments, RichEditor $component): void {
                    $tags = self::tags(self::numbers($arguments['ids'] ?? []));

                    if ($tags === '') {
                        return;
                    }

                    $component->runCommands(
                        [EditorCommand::make('insertContent', arguments: [$tags])],
                        editorSelection: $arguments['editorSelection'] ?? null,
                    );
                }),
        ];
    }

    /**
     * @return list<string>
     */
    public static function pictures(): array
    {
        return array_values(array_filter(
            Upload::takes(),
            fn (string $type): bool => str_starts_with($type, 'image/'),
        ));
    }

    /**
     * @param  list<int>  $ids
     */
    public static function tags(array $ids): string
    {
        $files = self::viewable($ids);

        return implode('', array_map(fn (Media $file): string => self::tag($file), $files));
    }

    /**
     * @return list<int>
     */
    public static function inside(string $text): array
    {
        $ids = [];

        foreach (self::picturesIn($text) as $picture) {
            if ($picture['id'] !== null && self::claims($picture['src'], self::file($picture['id']))) {
                $ids[] = $picture['id'];
            }
        }

        return array_values(array_unique($ids));
    }

    public static function file(int $id): ?Media
    {
        $file = Mediator::unscoped()->whereKey($id)->whereIn('mime_type', self::pictures())->first();

        return $file instanceof Media ? $file : null;
    }

    public static function claims(string $src, ?Media $file): bool
    {
        if ($file === null) {
            return false;
        }

        $own = (string) parse_url((string) $file->url, PHP_URL_PATH);
        $path = (string) parse_url(html_entity_decode($src), PHP_URL_PATH);
        $directory = substr($own, 0, (int) strrpos($own, '/') + 1);

        return $directory !== '/' && str_starts_with($path, $directory);
    }

    public static function clean(RichEditor $editor, mixed $state): mixed
    {
        $record = $editor->getRecord();

        if (! is_string($state) || ! collect($editor->getPlugins())->contains(fn (mixed $plugin): bool => $plugin instanceof self)) {
            return $state;
        }

        $placed = $record !== null && $record->exists && method_exists($record, 'places')
            ? $record->places()->where('field', $editor->getName())->pluck('media_id')->map(fn (mixed $id): int => (int) $id)->all()
            : [];

        $seen = array_values(array_unique(array_filter(array_column(self::picturesIn($state), 'id'))));
        $mayLook = Gate::allows('viewAny', Mediator::model());
        $allowed = $mayLook ? array_map(fn (Media $file): int => (int) $file->getKey(), self::viewable(array_values(array_diff($seen, $placed)))) : [];

        return (string) preg_replace_callback('/<img\b[^>]*>/i', function (array $match) use ($placed, $allowed): string {
            $picture = self::picture($match[0]);

            if ($picture['id'] === null) {
                return $match[0];
            }

            if (! self::claims($picture['src'], self::file($picture['id']))) {
                return '';
            }

            if (in_array($picture['id'], $placed, true) || in_array($picture['id'], $allowed, true)) {
                return $match[0];
            }

            return (string) preg_replace('/\sdata-media-id\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', '', $match[0]);
        }, $state);
    }

    /**
     * @return list<array{id: ?int, src: string}>
     */
    private static function picturesIn(string $text): array
    {
        preg_match_all('/<img\b[^>]*>/i', $text, $tags);

        return array_map(self::picture(...), $tags[0]);
    }

    /**
     * @return array{id: ?int, src: string}
     */
    private static function picture(string $tag): array
    {
        return [
            'id' => preg_match('/\bdata-media-id\s*=\s*["\'](\d+)["\']/i', $tag, $id) === 1 ? (int) $id[1] : null,
            'src' => preg_match('/\bsrc\s*=\s*["\']([^"\']*)["\']/i', $tag, $src) === 1 ? $src[1] : '',
        ];
    }

    public static function sync(RichEditor $editor, Model $record): void
    {
        if (! in_array(HasMediatorFiles::class, class_uses_recursive($record), true)) {
            return;
        }

        if (! collect($editor->getPlugins())->contains(fn (mixed $plugin): bool => $plugin instanceof self)) {
            return;
        }

        $state = $editor->getState();

        if (! is_string($state) || ! Gate::allows('viewAny', Mediator::model())) {
            return;
        }

        $name = $editor->getName();
        $placed = $record->places()->where('field', $name)->pluck('media_id')->map(fn (mixed $id): int => (int) $id)->all();
        $found = self::inside($state);
        $allowed = array_map(fn (Media $file): int => (int) $file->getKey(), self::viewable(array_values(array_diff($found, $placed))));

        $record->syncFiles($name, array_values(array_filter(
            $found,
            fn (int $id): bool => in_array($id, $placed, true) || in_array($id, $allowed, true),
        )));
    }

    /**
     * @param  list<int>  $ids
     * @return list<Media>
     */
    private static function viewable(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $files = Mediator::query()
            ->whereKey($ids)
            ->whereIn('mime_type', self::pictures())
            ->get()
            ->filter(fn (Media $file): bool => Mediator::mayView($file))
            ->keyBy(fn (Media $file): int => (int) $file->getKey());

        return array_values(array_filter(array_map(fn (int $id): ?Media => $files->get($id), $ids)));
    }

    private static function tag(Media $file): string
    {
        $size = $file->width && $file->height
            ? ' width="'.(int) $file->width.'" height="'.(int) $file->height.'"'
            : '';

        return '<img src="'.e((string) $file->url).'" alt="'.e((string) $file->alt).'" data-media-id="'.(int) $file->getKey().'"'.$size.'>';
    }

    /**
     * @return list<int>
     */
    private static function numbers(mixed $ids): array
    {
        return array_values(array_map(
            intval(...),
            array_filter(is_array($ids) ? $ids : [], is_numeric(...)),
        ));
    }
}
