<?php

declare(strict_types=1);

namespace Mediator\Filament\Forms;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Mediator\Concerns\HasMediatorFiles;
use Mediator\Mediator;
use Mediator\Models\Media;
use Mediator\Models\Place;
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
                ->extraModalWindowAttributes(['class' => 'media-modal'])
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
     * @param  string|array<string, mixed>  $state
     * @return list<int>
     */
    public static function inside(RichEditor $editor, string|array $state): array
    {
        $ids = [];

        if (blank($state)) {
            return $ids;
        }

        foreach (self::picturesIn($editor, $state) as $picture) {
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

        $own = rawurldecode((string) parse_url((string) $file->url, PHP_URL_PATH));
        $path = rawurldecode((string) parse_url($src, PHP_URL_PATH));
        $directory = substr($own, 0, (int) strrpos($own, '/') + 1);

        if ($directory === '/' || str_contains($path, '\\') || array_intersect(explode('/', $path), ['.', '..']) !== []) {
            return false;
        }

        return str_starts_with($path, $directory);
    }

    public static function clean(RichEditor $editor, mixed $state): mixed
    {
        if (! self::watches($editor, $state)) {
            return $state;
        }

        $document = self::document($editor, $state);
        $record = $editor->getRecord();

        $placed = $record !== null && $record->exists && method_exists($record, 'places')
            ? self::ids($record->places()->where('field', $editor->getName()))
            : [];

        $seen = array_values(array_unique(array_filter(array_column(self::imagesIn($document), 'id'))));
        $mayLook = Gate::allows('viewAny', Mediator::model());
        $allowed = $mayLook ? self::allowedIds($seen, $placed) : [];

        $document = self::rewrite($document, function (array $attrs) use ($placed, $allowed): ?array {
            if (! array_key_exists('mediaId', $attrs)) {
                return $attrs;
            }

            $id = self::identity($attrs);

            if ($id === null || ! self::claims((string) ($attrs['src'] ?? ''), self::file($id))) {
                return null;
            }

            if (in_array($id, $placed, true) || in_array($id, $allowed, true)) {
                return $attrs;
            }

            unset($attrs['mediaId']);

            return $attrs;
        });

        $tiptap = $editor->getTipTapEditor()->setContent($document);

        return is_array($state) ? $tiptap->getDocument() : $tiptap->getHTML();
    }

    public static function watches(RichEditor $editor, mixed $state): bool
    {
        return (is_array($state) || (is_string($state) && trim($state) !== ''))
            && collect($editor->getPlugins())->contains(fn (mixed $plugin): bool => $plugin instanceof self);
    }

    /**
     * @param  string|array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private static function document(RichEditor $editor, string|array $state): array
    {
        return $editor->getTipTapEditor()->setContent($state)->getDocument();
    }

    /**
     * @param  string|array<string, mixed>  $state
     * @return list<array{id: ?int, src: string}>
     */
    private static function picturesIn(RichEditor $editor, string|array $state): array
    {
        return self::imagesIn(self::document($editor, $state));
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<array{id: ?int, src: string}>
     */
    private static function imagesIn(array $node): array
    {
        $found = [];

        if (($node['type'] ?? null) === 'image') {
            $attrs = (array) ($node['attrs'] ?? []);

            $found[] = ['id' => self::identity($attrs), 'src' => is_string($attrs['src'] ?? null) ? $attrs['src'] : ''];
        }

        foreach ((array) ($node['content'] ?? []) as $child) {
            if (is_array($child)) {
                array_push($found, ...self::imagesIn($child));
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  Closure(array<string, mixed>): ?array<string, mixed>  $decide
     * @return array<string, mixed>
     */
    private static function rewrite(array $node, Closure $decide): array
    {
        if (! isset($node['content']) || ! is_array($node['content'])) {
            return $node;
        }

        $children = [];

        foreach ($node['content'] as $child) {
            if (! is_array($child)) {
                $children[] = $child;

                continue;
            }

            if (($child['type'] ?? null) === 'image') {
                $attrs = $decide((array) ($child['attrs'] ?? []));

                if ($attrs !== null) {
                    $children[] = [...$child, 'attrs' => $attrs];
                }

                continue;
            }

            $children[] = self::rewrite($child, $decide);
        }

        $node['content'] = $children;

        return $node;
    }

    /**
     * @param  array<string, mixed>  $attrs
     */
    private static function identity(array $attrs): ?int
    {
        $id = $attrs['mediaId'] ?? null;

        return (is_string($id) || is_int($id)) && preg_match('/^\d+$/', (string) $id) === 1 ? (int) $id : null;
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

        if ((! is_string($state) && ! is_array($state)) || ! Gate::allows('viewAny', Mediator::model())) {
            return;
        }

        $name = $editor->getName();
        $placed = self::ids(Place::query()->whereMorphedTo('holder', $record)->where('field', $name));
        $found = self::inside($editor, $state);
        $allowed = self::allowedIds($found, $placed);

        Place::sync($record, $name, array_values(array_filter(
            $found,
            fn (int $id): bool => in_array($id, $placed, true) || in_array($id, $allowed, true),
        )));
    }

    /**
     * @param  Builder<Place>|Relation<Place, *, *>  $places
     * @return list<int>
     */
    private static function ids(Builder|Relation $places): array
    {
        return $places->pluck('media_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * @param  list<int>  $wanted
     * @param  list<int>  $placed
     * @return list<int>
     */
    private static function allowedIds(array $wanted, array $placed): array
    {
        return array_map(fn (Media $file): int => (int) $file->getKey(), self::viewable(array_values(array_diff($wanted, $placed))));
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
