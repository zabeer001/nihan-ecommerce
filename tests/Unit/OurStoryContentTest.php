<?php

use App\Services\Content\OurStoryContent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class);

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/nihan-story-'.Str::uuid();
    config(['content.our_story_path' => $this->directory.'/our-story.json', 'cache.default' => 'array']);
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

it('serves the existing story without a database or creating a runtime file', function () {
    DB::shouldReceive('connection')->never();
    $this->getJson('/api/storefront/our-story')->assertOk()
        ->assertJsonPath('data.title', 'Our story')->assertJsonPath('data.is_published', true)
        ->assertJsonMissingPath('data.version');
    expect(File::exists(config('content.our_story_path')))->toBeFalse();
});

it('persists sanitized content across service instances and preserves UTF-8', function () {
    $service = new OurStoryContent;
    $original = $service->read();
    $saved = $service->save([...$original,
        'title' => 'আমাদের গল্প',
        'quote' => '<p>Drive with <em onclick="alert(1)">intent</em>.</p>',
        'body' => '<p onclick="alert(1)">Hello <strong>NIHAN</strong></p><script>alert(1)</script><a href="javascript:alert(1)">Bad</a><a href="https://example.com">Good</a><svg onload="alert(1)"></svg>',
    ], $original['version']);
    $fresh = (new OurStoryContent)->read();
    expect($fresh)->toBe($saved)
        ->and($fresh['title'])->toBe('আমাদের গল্প')
        ->and($fresh['quote'])->toBe('Drive with <em>intent</em>.')
        ->and($fresh['body'])->toContain('<strong>NIHAN</strong>', 'href="https://example.com"')
        ->not->toContain('<script', 'onclick', 'javascript:', '<svg');
    $this->getJson('/api/storefront/our-story')->assertOk()->assertJsonPath('data.title', 'আমাদের গল্প');
    expect(json_decode(File::get(config('content.our_story_path')), true, flags: JSON_THROW_ON_ERROR)['title'])->toBe('আমাদের গল্প');
});

it('does not expose an unpublished story', function () {
    $service = new OurStoryContent;
    $original = $service->read();
    $service->save([...$original, 'is_published' => false], $original['version']);
    $this->getJson('/api/storefront/our-story')->assertNotFound()->assertJsonMissingPath('data.body');
    expect($service->read()['is_published'])->toBeFalse();
});

it('rejects stale saves instead of overwriting another editors content', function () {
    $service = new OurStoryContent;
    $original = $service->read();
    $service->save([...$original, 'title' => 'First editor'], $original['version']);
    try {
        $service->save([...$original, 'title' => 'Stale editor'], $original['version']);
        $this->fail('A stale save was accepted.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(409);
    }
    expect($service->read()['title'])->toBe('First editor');
});

it('reports corrupted storage without overwriting it or serving default published content', function () {
    File::ensureDirectoryExists($this->directory);
    File::put(config('content.our_story_path'), '{broken');
    $this->getJson('/api/storefront/our-story')->assertStatus(503);
    expect(File::get(config('content.our_story_path')))->toBe('{broken');
});
