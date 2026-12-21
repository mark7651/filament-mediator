<?php

namespace Mediator;

use Closure;
use Illuminate\Auth\Access\Gate as AccessGate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Mediator\Models\Media;
use Mediator\Models\MediaLibrary;
use ReflectionMethod;
use ReflectionProperty;

class Mediator
{
    /**
     * @return class-string<Media>
     */
    public static function model(): string
    {
        $model = config('mediator.model', Media::class);

        if (! is_string($model) || ($model !== Media::class && ! is_subclass_of($model, Media::class))) {
            throw new InvalidArgumentException('The model named in mediator.model has to be '.Media::class.' or a class inheriting it.');
        }

        return $model;
    }

    public static function scope(?Closure $scope): void
    {
        app()->instance('mediator.scope', $scope);
    }

    public static function filling(?Closure $filling): void
    {
        app()->instance('mediator.filling', $filling);
    }

    public static function fill(array $said, UploadedFile $file): array
    {
        $filling = app()->bound('mediator.filling') ? app('mediator.filling') : null;

        return $filling instanceof Closure ? [...$said, ...$filling($said, $file)] : $said;
    }

    public static function query(): Builder
    {
        $query = static::unscoped();
        $scope = app()->bound('mediator.scope') ? app('mediator.scope') : null;

        if ($scope instanceof Closure) {
            $scope($query);
        }

        return $query;
    }

    public static function unscoped(): Builder
    {
        return static::model()::query()
            ->where('model_type', (new MediaLibrary)->getMorphClass())
            ->where('collection_name', MediaLibrary::COLLECTION);
    }

    public static function mayView(Media $file): bool
    {
        $policy = Gate::getPolicyFor($file);

        if ($policy === null) {
            return true;
        }

        if (method_exists($policy, 'view') || method_exists($policy, '__call')) {
            return Gate::allows('view', $file);
        }

        $person = auth()->user();

        $said = $person !== null && is_object($policy) && method_exists($policy, 'before')
            ? $policy->before($person, 'view', $file)
            : null;

        return $said === null || (bool) $said;
    }

    public static function constrain(Builder $query): bool
    {
        $policy = Gate::getPolicyFor(static::model());

        if ($policy === null) {
            return true;
        }

        $person = auth()->user();

        if ($person === null || ! static::pairs($policy) || static::hooked()) {
            return false;
        }

        $policy->scopeView($person, $query);

        return true;
    }

    private static function pairs(mixed $policy): bool
    {
        if (! is_object($policy) || ! method_exists($policy, 'scopeView') || ! method_exists($policy, 'view')) {
            return false;
        }

        $declarer = fn (string $method): string => (new ReflectionMethod($policy, $method))->getDeclaringClass()->getName();
        $scope = $declarer('scopeView');

        return $declarer('view') === $scope
            && (! method_exists($policy, 'before') || $declarer('before') === $scope);
    }

    private static function hooked(): bool
    {
        $gate = Gate::getFacadeRoot();

        if (! $gate instanceof AccessGate) {
            return true;
        }

        foreach (['beforeCallbacks', 'afterCallbacks'] as $name) {
            if ((new ReflectionProperty(AccessGate::class, $name))->getValue($gate) !== []) {
                return true;
            }
        }

        return false;
    }
}
