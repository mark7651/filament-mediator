<?php

namespace Mediator\Livewire;

use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Mediator\Mediator;
use Mediator\Models\Media;
use Mediator\Policies\MediaPolicy;
use Mediator\Uploads\Upload;
use ReflectionMethod;
use Spatie\Image\Exceptions\CouldNotLoadImage;

class MediaGrid extends Component
{
    use WithFileUploads;

    private const STEP = 24;

    private const WALL = 240;

    public string $search = '';

    public ?string $type = null;

    #[Locked]
    public int $shown = 0;

    #[Locked]
    public int $from = 0;

    #[Locked]
    public ?int $openId = null;

    #[Locked]
    public array $chosen = [];

    public array $files = [];

    public ?TemporaryUploadedFile $replacement = null;

    #[Locked]
    public bool $picking = false;

    #[Locked]
    public bool $many = false;

    #[Locked]
    public bool $intoText = false;

    #[Locked]
    public array $takes = [];

    public ?string $title = null;

    public ?string $alt = null;

    private function step(): int
    {
        $step = (int) config('mediator.step', self::STEP);

        return $step > 0 ? $step : self::STEP;
    }

    private function ceiling(): int
    {
        return max((int) config('mediator.wall', self::WALL), $this->step());
    }

    public function boot(): void
    {
        if ($this->shown < 1) {
            $this->shown = $this->step();
        }
    }

    public function booted(): void
    {
        Gate::authorize('viewAny', Mediator::model());
    }

    public function updatedSearch(): void
    {
        $this->reopen();
    }

    public function updatedType(): void
    {
        $this->reopen();
    }

    public function loadMore(): void
    {
        $this->shown = min($this->shown + $this->step(), $this->ceiling());
    }

    public function further(): void
    {
        $this->page($this->from + $this->shown);
    }

    public function back(): void
    {
        $this->page(max($this->from - $this->ceiling(), 0));
    }

    private function page(int $from): void
    {
        $this->reopen();
        $this->from = $from;

        $this->dispatch('media-paged');
    }

    public function open(int $id): void
    {
        $file = $this->file($id);

        if ($file === null) {
            return;
        }

        $this->openId = (int) $file->id;
        $this->title = $file->name;
        $this->alt = $file->alt;
    }

    public function close(): void
    {
        $this->openId = null;
        $this->title = null;
        $this->alt = null;
    }

    public function next(): void
    {
        $this->walk('<');
    }

    public function previous(): void
    {
        $this->walk('>');
    }

    public function saveDetails(): void
    {
        $file = $this->file($this->openId);

        if ($file === null) {
            return;
        }

        Gate::authorize('update', $file);

        $file->name = blank($this->title) ? '' : $this->title;

        if (blank($this->alt)) {
            $file->forgetCustomProperty('alt');
        } else {
            $file->setCustomProperty('alt', $this->alt);
        }

        $file->save();

        Notification::make()->success()->title(__('mediator::media.renamed'))->send();
    }

    public function delete(int $id): void
    {
        $file = $this->file($id);

        if ($file === null) {
            return;
        }

        Gate::authorize('delete', $file);

        $file->delete();

        $this->forget($id);

        Notification::make()->success()->title(__('mediator::media.deleted', ['count' => 1]))->send();
    }

    public function deleteChosen(): void
    {
        $files = $this->seen(Mediator::query()->whereKey($this->chosen));

        if ($files->isEmpty()) {
            return;
        }

        Gate::authorize('deleteAny', Mediator::model());

        $files->each(fn (Media $file) => Gate::authorize('delete', $file));

        $files->each(function (Media $file): void {
            $file->delete();
            $this->forget((int) $file->id);
        });

        Notification::make()->success()->title(__('mediator::media.deleted', ['count' => $files->count()]))->send();
    }

    public function toggle(int $id): void
    {
        if (! in_array($id, $this->chosen, strict: true) && $this->pickable([$id]) === []) {
            return;
        }

        $this->chosen = in_array($id, $this->chosen, strict: true)
            ? array_values(array_diff($this->chosen, [$id]))
            : [...$this->chosen, $id];
    }

    public function updatedFiles(): void
    {
        Gate::authorize('create', Mediator::model());

        $taken = [];

        foreach ($this->files as $file) {
            $one = $this->take($file);

            if ($one !== null) {
                $taken[] = (int) $one->id;
            }
        }

        $this->files = [];

        if (! $this->picking || $taken === []) {
            return;
        }

        if ($this->many) {
            $this->chosen = [...$this->chosen, ...$taken];

            return;
        }

        $this->choose((int) end($taken));
    }

    public function updatedReplacement(): void
    {
        $file = $this->file($this->openId);

        if ($file === null || $this->replacement === null) {
            return;
        }

        Gate::authorize('update', $file);

        if ($this->take($this->replacement, $file) !== null) {
            Notification::make()->success()->title(__('mediator::media.replaced'))->send();
        }

        $this->replacement = null;
    }

    public function choose(int $id): void
    {
        if ($this->pickable([$id]) === []) {
            return;
        }

        $this->dispatch('media-chosen', id: $id);
    }

    public function chooseMany(): void
    {
        $ids = $this->pickable($this->chosen);

        if ($ids === []) {
            return;
        }

        $this->dispatch('media-chosen', ids: $ids);
    }

    /**
     * @param  array<int, int>  $ids
     * @return list<int>
     */
    private function pickable(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $files = $this->seen(Mediator::query()
            ->whereKey($ids)
            ->when($this->takes !== [], fn (Builder $query): Builder => $query->whereIn('mime_type', $this->takes)))
            ->keyBy(fn (Media $file): int => (int) $file->getKey());

        return array_values(array_filter(
            $ids,
            fn (int $id): bool => $files->has($id),
        ));
    }

    /**
     * @return Collection<int, Media>
     */
    private function seen(Builder $query): Collection
    {
        return $this->restricted()
            ? $query->get()->filter(fn (Media $file): bool => $this->mayBeSeen($file))->values()
            : $query->get();
    }

    private function restricted(): bool
    {
        $policy = Gate::getPolicyFor(Mediator::model());

        if ($policy === null) {
            return false;
        }

        if (! method_exists($policy, 'view')) {
            return true;
        }

        return (new ReflectionMethod($policy, 'view'))->getDeclaringClass()->getName() !== MediaPolicy::class;
    }

    private function take(TemporaryUploadedFile $file, ?Media $standingIn = null): ?Media
    {
        $name = $file->getClientOriginalName();

        $validator = Validator::make(['file' => $file], ['file' => Upload::rules($this->takes)]);

        if ($validator->fails()) {
            return $this->refuse($validator->errors()->first('file'), $name);
        }

        try {
            return $standingIn === null ? Upload::store($file) : Upload::replace($standingIn, $file);
        } catch (ValidationException $e) {
            return $this->refuse($e->validator->errors()->first('file'), $name);
        } catch (CouldNotLoadImage) {
            return $this->refuse(__('mediator::media.refused.broken', ['name' => $name]), $name);
        }
    }

    private function refuse(string $message, string $name): null
    {
        Notification::make()->danger()->title($message)->body($name)->send();

        return null;
    }

    public function render(): View
    {
        if ($this->restricted()) {
            $all = $this->seen($this->query());
            $wall = $all->slice($this->from, $this->shown)->values();
            $total = $all->count();
        } else {
            $wall = $this->query()->skip($this->from)->take($this->shown)->get();
            $total = $wall->count() < $this->shown ? 0 : $this->query()->count();
        }

        $left = $wall->count() < $this->shown
            ? 0
            : max($total - $this->from - $wall->count(), 0);
        $growing = $this->shown < $this->ceiling();

        return view('mediator::library', [
            'wall' => $wall,
            'left' => $left,
            'growing' => $growing,
            'coming' => $growing ? min($this->step(), $left) : 0,
            'open' => $this->openId === null ? null : $this->file($this->openId),
            'canDelete' => Gate::allows('deleteAny', Mediator::model()),
            'narrowed' => $this->search !== '' || filled($this->type) || $this->from > 0,
        ]);
    }

    private function query(): Builder
    {
        return Mediator::query()
            ->when($this->search !== '', function (Builder $query): void {
                $like = '%'.$this->search.'%';

                $query->where(fn (Builder $query): Builder => $query
                    ->where('name', 'like', $like)
                    ->orWhere('file_name', 'like', $like)
                    ->orWhere('custom_properties->alt', 'like', $like));
            })
            ->when($this->takes !== [], fn (Builder $query): Builder => $query->whereIn('mime_type', $this->takes))
            ->when(filled($this->type), fn (Builder $query): Builder => $this->ofType($query))
            ->orderByDesc('id');
    }

    private function ofType(Builder $query): Builder
    {
        return match ($this->type) {
            'image', 'video', 'audio' => $query->where('mime_type', 'like', $this->type.'/%'),
            default => $query
                ->where('mime_type', 'not like', 'image/%')
                ->where('mime_type', 'not like', 'video/%')
                ->where('mime_type', 'not like', 'audio/%'),
        };
    }

    private function file(?int $id): ?Media
    {
        if ($id === null) {
            return null;
        }

        $file = Mediator::query()->find($id);

        return $file instanceof Media && $this->mayBeSeen($file) ? $file : null;
    }

    private function mayBeSeen(Media $file): bool
    {
        return Mediator::mayView($file);
    }

    private function walk(string $side): void
    {
        if ($this->openId === null) {
            return;
        }

        $files = $this->query();
        $key = $files->getModel()->getQualifiedKeyName();

        $beside = $this->seen($files
            ->where($key, $side, $this->openId)
            ->reorder($key, $side === '<' ? 'desc' : 'asc'))
            ->first();

        if ($beside !== null) {
            $this->open((int) $beside->getKey());
        }
    }

    private function reopen(): void
    {
        $this->shown = $this->step();
        $this->from = 0;
        $this->close();

        if (! $this->many) {
            $this->chosen = [];
        }
    }

    private function forget(int $id): void
    {
        $this->chosen = array_values(array_diff($this->chosen, [$id]));

        if ($this->openId === $id) {
            $this->close();
        }
    }
}
