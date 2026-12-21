<?php

use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Mediator\Filament\Forms\MediaImagePlugin;
use Mediator\Models\Media;
use Mediator\Tests\Fixtures\Article;
use Mediator\Tests\Fixtures\ArticleForm;
use Mediator\Tests\Fixtures\Person;
use Mediator\Tests\Fixtures\SelectivePolicy;
use Mediator\Uploads\Upload;

beforeEach(function () {
    Storage::fake('public');

    config()->set('mediator.disk', 'public');

    $this->actingAs(new Person);
});

function textPicture(string $name = 'sud', ?string $alt = null): Media
{
    $file = Upload::store(UploadedFile::fake()->image($name.'.jpg', 1200, 800));

    $file->name = $name;

    if ($alt !== null) {
        $file->setCustomProperty('alt', $alt);
    }

    $file->save();

    return $file;
}

function insertedMarkup(array $params): string
{
    $commands = $params['commands'] ?? [];

    return implode('', array_map(
        fn (array $command): string => implode('', $command['arguments'] ?? []),
        is_array($commands) ? $commands : [],
    ));
}

function pictureTag(Media $file, string $alt = ''): string
{
    return '<img src="'.$file->url.'" alt="'.$alt.'" data-media-id="'.$file->id.'" width="1200" height="800">';
}

function pressPicture(array $ids)
{
    return livewire(ArticleForm::class)
        ->mountAction(TestAction::make('image')->schemaComponent('body'))
        ->callMountedAction(['ids' => $ids]);
}

it('stands in the toolbar of the editor as a tool of its own', function () {
    livewire(ArticleForm::class)
        ->assertFormFieldExists('body', fn ($field): bool => array_key_exists('image', $field->getTools()));
});

it('opens the library for pictures alone', function () {
    expect(MediaImagePlugin::pictures())
        ->toContain('image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/svg+xml')
        ->not->toContain('application/pdf', 'video/mp4');
});

it('puts the chosen pictures into the text with their address, id, alt and size, in the order chosen', function () {
    $first = textPicture('persha', 'Зала <засідань> "суду"');
    $second = textPicture('druha');

    pressPicture([$second->id, $first->id])
        ->assertDispatched(
            'run-rich-editor-commands',
            fn (string $event, array $params): bool => insertedMarkup($params)
                === pictureTag($second).pictureTag($first, e('Зала <засідань> "суду"')),
        );
});

it('puts nothing in for a file that is not a picture or does not exist', function () {
    $paper = Upload::store(UploadedFile::fake()->create('dohovir.pdf', 10, 'application/pdf'));

    pressPicture([$paper->id, 9999])->assertNotDispatched('run-rich-editor-commands');
});

it('puts nothing in for a picture the user may not see', function () {
    $secret = textPicture('secret');
    Gate::policy(Media::class, SelectivePolicy::class);

    pressPicture([$secret->id])->assertNotDispatched('run-rich-editor-commands');
});

it('records the pictures of the text as places under the field, and lets one go when removed', function () {
    $a = textPicture('a');
    $b = textPicture('b');
    $article = Article::query()->create();

    livewire(ArticleForm::class, ['article' => $article])
        ->fillForm(['body' => '<p>Текст</p>'.pictureTag($a).pictureTag($b)])
        ->call('save')
        ->assertHasNoErrors();

    expect($article->refresh()->files('body')->pluck('id')->all())->toBe([$a->id, $b->id])
        ->and((string) $article->body)->toContain('data-media-id="'.$a->id.'"');

    livewire(ArticleForm::class, ['article' => $article])
        ->fillForm(['body' => '<p>Текст</p>'.pictureTag($b)])
        ->call('save');

    expect($article->refresh()->files('body')->pluck('id')->all())->toBe([$b->id]);
});

it('does not place a picture the user may not see', function () {
    $secret = textPicture('secret');
    $article = Article::query()->create();
    Gate::policy(Media::class, SelectivePolicy::class);

    livewire(ArticleForm::class, ['article' => $article])
        ->fillForm(['body' => pictureTag($secret)])
        ->call('save');

    expect($article->refresh()->files('body'))->toHaveCount(0);
});

it('does not place an id the text only claims', function () {
    $a = textPicture('a');
    $b = textPicture('b');
    $article = Article::query()->create();

    livewire(ArticleForm::class, ['article' => $article])
        ->fillForm(['body' => '<img src="'.$a->url.'" data-media-id="'.$b->id.'">'])
        ->call('save');

    expect($article->refresh()->files('body'))->toHaveCount(0);
});

it('renders the current address of a picture after the file was replaced', function () {
    $file = textPicture('sud');
    $html = pictureTag($file);
    $old = $file->url;

    $file->file_name = 'novyi.jpg';
    $file->save();

    $rendered = RichContentRenderer::make($html)->toHtml();

    expect($file->refresh()->url)->not->toBe($old)
        ->and($rendered)->toContain('src="'.$file->url.'"')
        ->not->toContain($old);
});

it('keeps a foreign address as it is and leaves a forged id alone', function () {
    $a = textPicture('a');
    $b = textPicture('b');

    $rendered = RichContentRenderer::make('<img src="'.$a->url.'" data-media-id="'.$b->id.'"><img src="https://x.test/p.jpg">')->toHtml();

    expect($rendered)->toContain('src="'.$a->url.'"')->toContain('src="https://x.test/p.jpg"');
});

it('hands the editor the script that keeps the id on a picture', function () {
    livewire(ArticleForm::class)
        ->assertFormFieldExists('body', fn ($field): bool => collect($field->getTipTapJsExtensions())->contains(fn (string $url): bool => str_contains($url, 'mediator-picture')));
});

it('renders a forged id with a crafted address unchanged', function () {
    $a = textPicture('a');
    $b = textPicture('b');
    $crafted = '/elsewhere/'.$b->id.'/x.jpg';

    $rendered = RichContentRenderer::make('<img src="'.$crafted.'" data-media-id="'.$b->id.'"><img src="/storage/x/'.$a->id.'/../'.$b->id.'/y.jpg" data-media-id="'.$a->id.'">')->toHtml();

    expect($rendered)->toContain('src="'.$crafted.'"')->not->toContain($b->url)->not->toContain($a->url);
});

it('does not store a forged id or its picture', function () {
    $a = textPicture('a');
    $b = textPicture('b');
    $article = Article::query()->create();

    livewire(ArticleForm::class, ['article' => $article])
        ->fillForm(['body' => '<p>x</p><img src="/elsewhere/'.$b->id.'/x.jpg" data-media-id="'.$b->id.'">'.pictureTag($a)])
        ->call('save');

    expect((string) $article->refresh()->body)->not->toContain('elsewhere')->toContain('data-media-id="'.$a->id.'"')
        ->and($article->files('body')->pluck('id')->all())->toBe([$a->id]);
});

it('strips the id of a picture the user may not see but keeps the picture', function () {
    $secret = textPicture('secret');
    $article = Article::query()->create();
    Gate::policy(Media::class, SelectivePolicy::class);

    livewire(ArticleForm::class, ['article' => $article])
        ->fillForm(['body' => pictureTag($secret)])
        ->call('save');

    expect((string) $article->refresh()->body)->not->toContain('data-media-id')->toContain($secret->url);
});
