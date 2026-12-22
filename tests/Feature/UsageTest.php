<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Mediator\Livewire\MediaGrid;
use Mediator\Models\Media;
use Mediator\Tests\Fixtures\Article;
use Mediator\Tests\Fixtures\ArticleForm;
use Mediator\Tests\Fixtures\ArticlePolicy;
use Mediator\Tests\Fixtures\ArticleResource;
use Mediator\Tests\Fixtures\Note;
use Mediator\Tests\Fixtures\Person;
use Mediator\Tests\Fixtures\SelectivePolicy;
use Mediator\Uploads\Upload;

beforeEach(function () {
    Storage::fake('public');

    config()->set('mediator.disk', 'public');

    $this->actingAs(new Person);
});

function usageFile(string $name): Media
{
    $file = Upload::store(UploadedFile::fake()->image($name.'.jpg', 1200, 800));
    $file->name = $name;
    $file->save();

    return $file;
}

function placeThrough(Article $article, string $field, Media ...$files): void
{
    $form = livewire(ArticleForm::class, ['article' => $article]);

    foreach ($files as $file) {
        $form->call('callSchemaComponentMethod', 'form.'.$field, 'chosen', ['id' => $file->id]);
    }

    $form->call('save')->assertHasNoErrors();
}

it('lists in the details the places a file stands in and links the records the panel can edit', function () {
    $file = usageFile('obkladynka');
    $article = Article::query()->create(['title' => 'Pro nas']);

    placeThrough($article, 'cover', $file);
    $note = Note::query()->create();
    $note->syncFiles('photo', [$file->id]);

    livewire(MediaGrid::class)
        ->call('open', $file->id)
        ->assertSee('Pro nas')
        ->assertSeeHtml('href="'.ArticleResource::getUrl('edit', ['record' => $article]).'"')
        ->assertDontSee('Note #'.$note->id)
        ->assertSee(trans_choice('mediator::media.elsewhere', 1, ['count' => 1]));
});

it('names and links only the holders this person may view and counts the rest', function () {
    $file = usageFile('kept');
    $open = Article::query()->create(['title' => 'Pro nas']);
    $secret = Article::query()->create(['title' => 'Secret plan']);
    $gone = Article::query()->create(['title' => 'Secret plan']);

    foreach ([$open, $secret, $gone] as $article) {
        placeThrough($article, 'cover', $file);
    }

    $open->update(['title' => 'Pro nas']);
    $gone->delete();

    Gate::policy(Article::class, ArticlePolicy::class);

    livewire(MediaGrid::class)
        ->call('open', $file->id)
        ->assertSee('Pro nas')
        ->assertDontSee('Secret plan')
        ->assertDontSeeHtml(ArticleResource::getUrl('edit', ['record' => $secret]))
        ->assertSee(trans_choice('mediator::media.elsewhere', 2, ['count' => 2]))
        ->assertSee(trans_choice('mediator::media.standing', 3, ['count' => 3]))
        ->call('delete', $file->id)
        ->assertNotified(__('mediator::media.refused.in_use', ['name' => 'kept']));

    expect(Media::query()->count())->toBe(1);
});

it('shows a soft-deleted holder only to a person who may view it', function () {
    $file = usageFile('kept');
    $article = Article::query()->create(['title' => 'Pro nas']);
    placeThrough($article, 'cover', $file);
    $article->delete();

    livewire(MediaGrid::class)->call('open', $file->id)->assertSee('Pro nas');

    Gate::policy(Article::class, ArticlePolicy::class);
    $article->update(['title' => 'Secret plan']);

    livewire(MediaGrid::class)->call('open', $file->id)->assertDontSee('Secret plan');
});

it('says on every card in how many places the file stands', function () {
    $used = usageFile('kept');
    usageFile('spare');

    $article = Article::query()->create();
    placeThrough($article, 'cover', $used);
    $article->syncFiles('icon', [$used->id]);

    livewire(MediaGrid::class)->assertSee(trans_choice('mediator::media.standing', 2, ['count' => 2]));
});

it('narrows the wall to the files nothing points at', function () {
    $used = usageFile('kept');
    $free = usageFile('spare');

    placeThrough(Article::query()->create(), 'cover', $used);

    livewire(MediaGrid::class)
        ->set('unused', true)
        ->assertSee('spare')
        ->assertDontSee('kept')
        ->set('unused', false)
        ->assertSee('kept');
});

it('refuses to delete a used file and names the places', function () {
    $used = usageFile('kept');
    $article = Article::query()->create(['title' => 'Pro nas']);
    placeThrough($article, 'cover', $used);

    livewire(MediaGrid::class)
        ->call('open', $used->id)
        ->call('delete', $used->id)
        ->assertNotified(__('mediator::media.refused.in_use', ['name' => 'kept']));

    expect(Media::query()->count())->toBe(1);
});

it('deletes a file once nothing points at it', function () {
    $file = usageFile('kept');
    $article = Article::query()->create();
    placeThrough($article, 'cover', $file);
    $article->syncFiles('cover', []);

    livewire(MediaGrid::class)->call('delete', $file->id);

    expect(Media::query()->count())->toBe(0);
});

it('deletes the unused files of a bulk delete and names the used ones it skipped', function () {
    $used = usageFile('kept');
    $free = usageFile('spare');
    placeThrough(Article::query()->create(), 'cover', $used);

    livewire(MediaGrid::class)
        ->call('toggle', $used->id)
        ->call('toggle', $free->id)
        ->call('deleteChosen')
        ->assertNotified(__('mediator::media.refused.skipped', ['count' => 1]))
        ->assertSet('chosen', [$used->id]);

    expect(Media::query()->pluck('name')->all())->toBe(['kept']);
});

it('counts a soft-deleted record as a place and hides no place from the unused filter', function () {
    $file = usageFile('kept');
    $article = Article::query()->create(['title' => 'Pro nas']);
    placeThrough($article, 'cover', $file);
    $article->delete();

    livewire(MediaGrid::class)
        ->set('unused', true)
        ->assertDontSee('kept')
        ->set('unused', false)
        ->call('open', $file->id)
        ->assertSee('Pro nas')
        ->call('delete', $file->id);

    expect(Media::query()->count())->toBe(1);
});

it('keeps the visibility rule on the unused filter', function () {
    usageFile('secret');
    usageFile('plain');

    Gate::policy(Media::class, SelectivePolicy::class);

    livewire(MediaGrid::class)
        ->set('unused', true)
        ->assertSee('plain')
        ->assertDontSee('secret');
});

it('offers the delete button only for a file nothing points at', function () {
    $file = usageFile('kept');
    $article = Article::query()->create(['title' => 'Pro nas']);
    $article->syncFiles('cover', [$file->id]);

    livewire(MediaGrid::class)
        ->call('open', $file->id)
        ->assertSee(__('mediator::media.delete.heading_used'))
        ->assertDontSeeHtml('wire:click="delete('.$file->id.')"');

    $article->syncFiles('cover', []);

    livewire(MediaGrid::class)
        ->call('open', $file->id)
        ->assertSee(__('mediator::media.delete.heading'))
        ->assertSeeHtml('wire:click="delete('.$file->id.')"');
});

it('shows the tick only where several files may be taken', function () {
    usageFile('kept');

    livewire(MediaGrid::class, ['picking' => true])->assertDontSeeHtml('media-card__box"');
    livewire(MediaGrid::class, ['picking' => true, 'many' => true])->assertSeeHtml('media-card__box"');
    livewire(MediaGrid::class)->assertSeeHtml('media-card__box"');
});
