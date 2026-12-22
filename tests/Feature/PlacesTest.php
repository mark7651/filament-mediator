<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mediator\Models\Media;
use Mediator\Models\Place;
use Mediator\Tests\Fixtures\Article;
use Mediator\Tests\Fixtures\Note;
use Mediator\Uploads\Upload;

beforeEach(function () {
    Storage::fake('public');

    config()->set('mediator.disk', 'public');
});

function placedFile(string $name = 'kartynka.pdf'): Media
{
    return Upload::store(UploadedFile::fake()->create($name, 10, 'application/pdf'));
}

it('hands back one file of a field, or nothing', function () {
    $article = Article::query()->create();
    $file = placedFile();

    expect($article->file('cover'))->toBeNull();

    $article->syncFiles('cover', [$file->id]);

    expect($article->file('cover')->is($file))->toBeTrue()
        ->and($article->file('icon'))->toBeNull();
});

it('hands back the files of a field in the order they were placed', function () {
    $article = Article::query()->create();
    [$a, $b, $c] = [placedFile('a.pdf'), placedFile('b.pdf'), placedFile('c.pdf')];

    $article->syncFiles('gallery', [$c->id, $a->id, $b->id]);

    expect($article->files('gallery')->pluck('id')->all())->toBe([$c->id, $a->id, $b->id]);

    $article->syncFiles('gallery', [$b->id, $c->id]);

    expect($article->files('gallery')->pluck('id')->all())->toBe([$b->id, $c->id])
        ->and(Place::query()->count())->toBe(2);
});

it('keeps the fields of a record apart from each other and from other records', function () {
    $article = Article::query()->create();
    $other = Article::query()->create();
    $file = placedFile();

    $article->syncFiles('cover', [$file->id]);
    $article->syncFiles('gallery', [$file->id]);
    $other->syncFiles('cover', [$file->id]);
    $article->syncFiles('cover', []);

    expect($article->file('cover'))->toBeNull()
        ->and($article->files('gallery'))->toHaveCount(1)
        ->and($other->file('cover')->is($file))->toBeTrue();
});

it('places a file once in a field however often it is named', function () {
    $article = Article::query()->create();
    $file = placedFile();

    $article->syncFiles('gallery', [$file->id, $file->id]);

    expect(Place::query()->count())->toBe(1);
});

it('leaves no row behind for a file deleted straight in the database', function () {
    $article = Article::query()->create();
    $file = placedFile();

    $article->syncFiles('cover', [$file->id]);

    DB::table('media')->where('id', $file->id)->delete();

    expect(Place::query()->count())->toBe(0);
});

it('takes the places of a record down with it', function () {
    $note = Note::query()->create();
    $file = placedFile();

    $note->syncFiles('cover', [$file->id]);
    $note->delete();

    expect(Place::query()->count())->toBe(0)
        ->and(Media::query()->count())->toBe(1);
});

it('keeps the places of a soft deleted record until it is deleted for good', function () {
    $article = Article::query()->create();
    $file = placedFile();

    $article->syncFiles('cover', [$file->id]);
    $article->delete();

    expect(Place::query()->count())->toBe(1);

    $article->restore();

    expect($article->file('cover')->is($file))->toBeTrue();

    $article->forceDelete();

    expect(Place::query()->count())->toBe(0);
});

it('asks nothing more of the database where the places were loaded before', function () {
    [$a, $b] = [placedFile('a.pdf'), placedFile('b.pdf')];
    Article::query()->create()->syncFiles('gallery', [$b->id, $a->id]);
    Article::query()->create()->syncFiles('gallery', [$a->id]);

    $articles = Article::query()->with('places.media')->get();
    DB::enableQueryLog();

    expect($articles->map(fn (Article $article): array => $article->files('gallery')->pluck('id')->all())->all())
        ->toBe([[$b->id, $a->id], [$a->id]])
        ->and(DB::getQueryLog())->toBe([]);
});

it('forgets the loaded places once the files are placed anew', function () {
    [$a, $b] = [placedFile('a.pdf'), placedFile('b.pdf')];
    $article = Article::query()->create();
    $article->syncFiles('cover', [$a->id]);
    $article->load('places');

    $article->syncFiles('cover', [$b->id]);

    expect($article->file('cover')->is($b))->toBeTrue();
});
