<?php

namespace Mediator\Filament\Forms;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Support\Components\Attributes\ExposedLivewireMethod;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;
use Mediator\Concerns\HasMediatorFiles;
use Mediator\Mediator;
use Mediator\Models\Media;
use Mediator\Models\Place;
use Mediator\Uploads\Upload;

class MediaField extends Field
{
    protected string $view = 'mediator::field';

    /**
     * @var list<string>
     */
    protected array $takes = [];

    protected bool|Closure $multiple = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dehydrated(false);

        $this->registerActions([
            fn (MediaField $field): Action => $field->getChooseAction(),
            fn (MediaField $field): Action => $field->getClearAction(),
        ]);

        $this->loadStateFromRelationshipsUsing(static function (MediaField $field, ?Model $record): void {
            if ($record === null || ! in_array(HasMediatorFiles::class, class_uses_recursive($record), true)) {
                return;
            }

            $ids = Place::query()->whereMorphedTo('holder', $record)->where('field', $field->getName())->orderBy('position')->orderBy('id')->pluck('media_id')->map(fn (mixed $id): int => (int) $id)->all();

            $field->state($field->isMultiple() ? $ids : ($ids[0] ?? null));
        });

        $this->afterStateHydrated(static function (MediaField $field, mixed $state): void {
            $model = $field->getModel();

            if ($model !== null && ! in_array(HasMediatorFiles::class, class_uses_recursive($model), true) && $field->isVisible() && ! $field->isDehydrated()) {
                throw new LogicException('The field '.$field->getName().' keeps its files on '.$model.'. Add the trait '.HasMediatorFiles::class.' to that model.');
            }

            $field->state($field->isMultiple() ? $field->standing($state) : (blank($state) || is_array($state) ? null : $state));
        });

        $this->rule(static fn (MediaField $field): Closure => function (string $attribute, mixed $value, Closure $fail) use ($field): void {
            if (! $field->mayLook()) {
                return;
            }

            $ids = array_map('intval', $field->standing($value));
            $existing = $field->existing($ids);

            if ($ids !== [] && $existing === [] && $field->isRequired()) {
                $fail(__('validation.required', ['attribute' => $field->getValidationAttribute()]));
            }

            if (array_diff($existing, $field->taken($ids, $field->getRecord())) !== []) {
                $fail(__('mediator::media.field.refused'));
            }
        });

        $this->saveRelationshipsUsing(static function (MediaField $field, Model $record): void {
            if (! $field->mayLook()) {
                return;
            }

            $ids = array_map('intval', $field->standing($field->getState()));
            $taken = $field->taken($ids, $record);

            if (array_diff($field->existing($ids), $taken) !== []) {
                throw ValidationException::withMessages([$field->getStatePath() => __('mediator::media.field.refused')]);
            }

            $ids = array_values(array_intersect($ids, $taken));

            Place::sync($record, $field->getName(), $field->isMultiple() ? $ids : array_slice($ids, 0, 1));
        });
    }

    /**
     * @param  list<string>  $kinds
     */
    public function takes(array $kinds): static
    {
        $this->takes = $kinds;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getTakes(): array
    {
        return $this->takes === [] ? Upload::takes() : $this->takes;
    }

    public function multiple(bool|Closure $condition = true): static
    {
        $this->multiple = $condition;

        return $this;
    }

    public function isMultiple(): bool
    {
        return (bool) $this->evaluate($this->multiple);
    }

    public function mayLook(): bool
    {
        return Gate::allows('viewAny', Mediator::model());
    }

    /**
     * @return list<int|string>
     */
    public function standing(mixed $state): array
    {
        return array_values(array_filter(
            is_array($state) ? $state : [$state],
            fn (mixed $id): bool => (is_int($id) || is_string($id)) && filled($id),
        ));
    }

    public function getChosen(): ?Media
    {
        return $this->getChosenMany()[0] ?? null;
    }

    /**
     * @return list<Media>
     */
    public function getChosenMany(): array
    {
        if (! $this->mayLook()) {
            return [];
        }

        $ids = $this->standing($this->getState());

        if ($ids === []) {
            return [];
        }

        $files = Mediator::query()->whereKey($ids)->get()
            ->filter(fn (Media $file): bool => Mediator::mayView($file))
            ->keyBy(fn (Media $file): string => (string) $file->getKey());

        return array_values(array_filter(array_map(
            fn (int|string $id): ?Media => $files->get((string) $id),
            $ids,
        )));
    }

    /**
     * @param  array<int, int|string>|null  $ids
     */
    #[ExposedLivewireMethod]
    public function chosen(int|string|null $id = null, ?array $ids = null): void
    {
        if (! $this->mayLook() || $this->isDisabled()) {
            return;
        }

        $files = $this->allowed($ids ?? ($id === null ? [] : [$id]));

        if ($files === []) {
            return;
        }

        if (! $this->isMultiple()) {
            $this->state($files[0]->getKey());

            return;
        }

        $chosen = array_map(fn (Media $file): int|string => $file->getKey(), $files);

        $this->state(array_values(array_unique([...$this->standing($this->getState()), ...$chosen])));
    }

    #[ExposedLivewireMethod]
    public function remove(int|string $id): void
    {
        if (! $this->mayLook() || $this->isDisabled()) {
            return;
        }

        $this->state(array_values(array_filter(
            $this->standing($this->getState()),
            fn (int|string $one): bool => (string) $one !== (string) $id,
        )));
    }

    /**
     * @param  array<int, mixed>  $said
     * @return list<Media>
     */
    public function allowed(array $said): array
    {
        $ids = $this->standing($said);

        if ($ids === [] || ! $this->mayLook()) {
            return [];
        }

        $files = Mediator::query()
            ->whereKey($ids)
            ->whereIn('mime_type', $this->getTakes())
            ->get()
            ->filter(fn (Media $file): bool => Mediator::mayView($file))
            ->keyBy(fn (Media $file): string => (string) $file->getKey());

        return array_values(array_filter(array_map(
            fn (int|string $id): ?Media => $files->get((string) $id),
            $ids,
        )));
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private function existing(array $ids): array
    {
        return Mediator::model()::query()->whereKey($ids)->pluck('id')->all();
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private function taken(array $ids, mixed $record): array
    {
        $allowed = array_map(fn (Media $file): int => (int) $file->getKey(), $this->allowed($ids));

        if (! $record instanceof Model || ! $record->exists) {
            return $allowed;
        }

        $placed = Place::query()->whereMorphedTo('holder', $record)->where('field', $this->getName())->pluck('media_id');

        return [...$allowed, ...$placed->map(fn (mixed $id): int => (int) $id)->all()];
    }

    public function getChooseAction(): Action
    {
        return Action::make('choose')
            ->label(fn (MediaField $component): string => match (true) {
                $component->isMultiple() => __('mediator::media.field.add'),
                $component->getChosen() === null => __('mediator::media.field.choose'),
                default => __('mediator::media.field.change'),
            })
            ->icon(Heroicon::Photo)
            ->button()
            ->color('gray')
            ->authorize(fn (MediaField $component): bool => $component->mayLook())
            ->hidden(fn (MediaField $component): bool => $component->isDisabled())
            ->modalHeading(__('mediator::media.plural_title'))
            ->modalSubmitAction(false)
            ->modalCancelAction(false)
            ->modalWidth(Width::SevenExtraLarge)
            ->extraModalWindowAttributes(['class' => 'media-modal'])
            ->modalContent(fn (MediaField $component): View => view('mediator::field-library', [
                'key' => $component->getKey(),
                'takes' => $component->getTakes(),
                'many' => $component->isMultiple(),
                'standing' => array_map('intval', $component->standing($component->getState())),
            ]));
    }

    public function getClearAction(): Action
    {
        return Action::make('clear')
            ->label(fn (MediaField $component): string => $component->isMultiple()
                ? __('mediator::media.field.clear_many')
                : __('mediator::media.field.clear'))
            ->icon(Heroicon::XMark)
            ->color('gray')
            ->iconButton()
            ->tooltip(fn (MediaField $component): string => $component->isMultiple()
                ? __('mediator::media.field.clear_many')
                : __('mediator::media.field.clear'))
            ->authorize(fn (MediaField $component): bool => $component->mayLook())
            ->hidden(fn (MediaField $component): bool => $component->isDisabled())
            ->action(function (MediaField $component): void {
                $component->state($component->isMultiple() ? [] : null);
            });
    }
}
