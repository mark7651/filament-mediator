<?php

use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Mediator\MediatorServiceProvider;
use Mediator\Models\Media;
use Mediator\Models\MediaLibrary;
use Mediator\Policies\MediaPolicy;
use Mediator\Tests\Fixtures\Article;
use Mediator\Tests\Fixtures\ClosedPolicy;
use Mediator\Tests\Fixtures\Person;

it('lets everyone who reached the panel into a library the project said nothing about', function () {
    $person = new Person;

    expect(Gate::getPolicyFor(Media::class))->toBeInstanceOf(MediaPolicy::class)
        ->and(Gate::forUser($person)->allows('viewAny', Media::class))->toBeTrue()
        ->and(Gate::forUser($person)->allows('create', Media::class))->toBeTrue()
        ->and(Gate::forUser($person)->allows('deleteAny', Media::class))->toBeTrue();
});

it('leaves the policy of the project where the project has one', function () {
    Gate::policy(Media::class, ClosedPolicy::class);

    (new MediatorServiceProvider(app()))->defaultPolicy();

    $file = new Media;

    expect(Gate::getPolicyFor(Media::class))->toBeInstanceOf(ClosedPolicy::class)
        ->and(Gate::forUser(new Person)->allows('viewAny', Media::class))->toBeTrue()
        ->and(Gate::forUser(new Person)->allows('delete', $file))->toBeFalse();
});

it('puts in place the policy the config names', function () {
    app()->forgetInstance(GateContract::class);
    Gate::clearResolvedInstances();
    config()->set('mediator.policy', ClosedPolicy::class);

    (new MediatorServiceProvider(app()))->defaultPolicy();

    expect(Gate::forUser(new Person)->allows('deleteAny', Media::class))->toBeFalse();
});

it('denies every ability on media the library does not own', function () {
    $article = Article::query()->create(['title' => 'Piece']);

    $foreign = Media::query()->create([
        'model_type' => $article->getMorphClass(),
        'model_id' => $article->getKey(),
        'uuid' => (string) Str::uuid(),
        'collection_name' => 'gallery',
        'name' => 'host',
        'file_name' => 'host.jpg',
        'mime_type' => 'image/jpeg',
        'disk' => 'public',
        'size' => 1,
        'manipulations' => [],
        'custom_properties' => [],
        'generated_conversions' => [],
        'responsive_images' => [],
    ]);

    $other = Media::query()->create([
        ...$foreign->only(['name', 'file_name', 'mime_type', 'disk', 'size', 'manipulations', 'custom_properties', 'generated_conversions', 'responsive_images']),
        'uuid' => (string) Str::uuid(),
        'model_type' => (new MediaLibrary)->getMorphClass(),
        'model_id' => 1,
        'collection_name' => 'other',
    ]);

    foreach ([$foreign, $other] as $file) {
        foreach (['view', 'update', 'delete'] as $ability) {
            expect(Gate::forUser(new Person)->allows($ability, $file))->toBeFalse();
        }
    }
});
