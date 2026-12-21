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
        preg_match_all('/<img\b[^>]*>/i', $text, $tags);

        $ids = [];

        foreach ($tags[0] as $tag) {
            if (preg_match('/\bdata-media-id\s*=\s*["\'](\d+)["\']/i', $tag, $id) !== 1) {
                continue;
            }

            if (preg_match('/\bsrc\s*=\s*["\']([^"\']*)["\']/i', $tag, $src) === 1 && self::claims($src[1], (int) $id[1])) {
                $ids[] = (int) $id[1];
            }
        }

        return array_values(array_unique($ids));
    }

    public static function claims(string $src, int $id): bool
    {
        $path = (string) parse_url(html_entity_decode($src), PHP_URL_PATH);

        return str_contains($path, '/'.$id.'/');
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
