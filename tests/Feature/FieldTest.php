<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Mediator\Filament\Forms\MediaField;
use Mediator\Models\Media;
use Mediator\Models\Place;
use Mediator\Tests\Fixtures\Article;
use Mediator\Tests\Fixtures\ArticleForm;
use Mediator\Tests\Fixtures\Person;
use Mediator\Tests\Fixtures\SelectivePolicy;
use Mediator\Tests\Fixtures\ShutPolicy;
use Mediator\Uploads\Upload;

beforeEach(function () {
    Storage::fake('public');

    config()->set('mediator.disk', 'public');

    $this->actingAs(new Person);
});

function fieldFile(string $name = 'obkladynka', string $type = 'image/jpeg'): Media
{
    $file = Upload::store(match ($type) {
        'image/jpeg' => UploadedFile::fake()->image($name.'.jpg', 1200, 800),
        default => UploadedFile::fake()->create($name.'.pdf', 10, $type),
    });

    $file->name = $name;
    $file->save();

    return $file;
}

it('takes every kind the library holds where the field was not narrowed', function () {
    livewire(ArticleForm::class)
        ->assertFormFieldExists('cover', fn (MediaField $field): bool => $field->getTakes() === Upload::takes())
        ->assertFormFieldExists('icon', fn (MediaField $field): bool => $field->getTakes() === ['image/svg+xml', 'image/png']);
});

it('places the file the library handed over and writes nothing into a column', function () {
    $article = Article::query()->create();
    $cover = fieldFile();

    livewire(ArticleForm::class, ['article' => $article])
        ->call('callSchemaComponentMethod', 'form.cover', 'chosen', ['id' => $cover->id])
        ->call('save')
        ->assertHasNoErrors();

    expect($article->refresh()->file('cover')->is($cover))->toBeTrue()
        ->and(array_keys($article->getAttributes()))->toBe(['id', 'title', 'body', 'deleted_at']);
});

it('keeps the order of several files and lets one be taken off', function () {
    $article = Article::query()->create();
    [$a, $b, $c] = [fieldFile('a'), fieldFile('b'), fieldFile('c')];

    livewire(ArticleForm::class, ['article' => $article])
        ->call('callSchemaComponentMethod', 'form.gallery', 'chosen', ['ids' => [$c->id, $a->id]])
        ->call('callSchemaComponentMethod', 'form.gallery', 'chosen', ['ids' => [$b->id]])
        ->call('callSchemaComponentMethod', 'form.gallery', 'remove', ['id' => $a->id])
        ->call('save');

    expect($article->files('gallery')->pluck('id')->all())->toBe([$c->id, $b->id]);
});

it('shows the files already placed on a record and writes them back unchanged', function () {
    $article = Article::query()->create();
    $one = fieldFile('persha');
    $two = fieldFile('druha');
    $article->syncFiles('gallery', [$two->id, $one->id]);

    livewire(ArticleForm::class, ['article' => $article])
        ->assertSeeInOrder(['druha', 'persha'])
        ->call('save');

    expect($article->files('gallery')->pluck('id')->all())->toBe([$two->id, $one->id]);
});

it('refuses a file of a kind it does not take, whoever asks for it', function () {
    $article = Article::query()->create();
    $photograph = fieldFile('foto');

    livewire(ArticleForm::class, ['article' => $article])
        ->call('callSchemaComponentMethod', 'form.icon', 'chosen', ['id' => $photograph->id])
        ->call('save');

    expect($article->file('icon'))->toBeNull();
});

it('takes the file off when the editor clears the field', function () {
    $article = Article::query()->create();
    $cover = fieldFile();
    $article->syncFiles('cover', [$cover->id]);

    livewire(ArticleForm::class, ['article' => $article])
        ->callAction(TestAction::make('clear')->schemaComponent('cover'))
        ->call('save');

    expect($article->file('cover'))->toBeNull();
});

it('writes no place for an id slipped into the state of the field', function () {
    $article = Article::query()->create();
    $secret = fieldFile('secret');
    $icon = fieldFile('znak', 'application/pdf');

    Gate::policy(Media::class, SelectivePolicy::class);

    livewire(ArticleForm::class, ['article' => $article])
        ->set('data.cover', $secret->id)
        ->set('data.icon', $icon->id)
        ->set('data.gallery', [$secret->id, 999])
        ->call('save');

    expect(Place::query()->count())->toBe(0);
});

it('opens the library in a modal from the field', function () {
    $form = livewire(ArticleForm::class)
        ->mountAction(TestAction::make('choose')->schemaComponent('cover'));

    expect($form->instance()->getMountedAction()?->getName())->toBe('choose');
});

it('gives nothing to a person the policy keeps out of the library', function () {
    $article = Article::query()->create();
    $cover = fieldFile('obkladynka');
    $article->syncFiles('cover', [$cover->id]);

    Gate::policy(Media::class, ShutPolicy::class);

    livewire(ArticleForm::class, ['article' => $article])
        ->assertDontSee('obkladynka')
        ->assertActionHidden(TestAction::make('choose')->schemaComponent('cover'))
        ->call('callSchemaComponentMethod', 'form.gallery', 'chosen', ['id' => $cover->id])
        ->assertSet('data.gallery', [])
        ->call('save');

    expect($article->file('cover')->is($cover))->toBeTrue()
        ->and($article->files('gallery'))->toHaveCount(0);
});
