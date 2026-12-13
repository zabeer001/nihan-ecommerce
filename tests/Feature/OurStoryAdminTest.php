<?php

use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->storyDirectory = sys_get_temp_dir().'/nihan-story-admin-'.Str::uuid();
    config(['content.our_story_path' => $this->storyDirectory.'/our-story.json']);
});

afterEach(function () {
    File::deleteDirectory($this->storyDirectory);
});

it('restricts story management to authorized storefront editors', function () {
    $this->getJson('/api/admin/content/our-story')->assertUnauthorized();
    $this->putJson('/api/admin/content/our-story')->assertUnauthorized();
    $this->actingAs(User::factory()->create(), 'api');
    $this->getJson('/api/admin/content/our-story')->assertForbidden();
    $this->putJson('/api/admin/content/our-story')->assertForbidden();
});

it('validates, saves and detects conflicts through the admin API', function () {
    Role::findOrCreate('story-editor', 'api')->givePermissionTo(Permission::findOrCreate('storefront.manage', 'api'));
    $this->actingAs(User::factory()->create(['role' => 'story-editor']), 'api');
    $original = $this->getJson('/api/admin/content/our-story')->assertOk()->json('data');
    $this->putJson('/api/admin/content/our-story', [...$original, 'title' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors('title');
    $this->putJson('/api/admin/content/our-story', [...$original, 'body' => '<script>alert(1)</script>'])
        ->assertUnprocessable()->assertJsonValidationErrors('body');
    $this->putJson('/api/admin/content/our-story', [...$original, 'title' => 'Updated story', 'is_published' => false])
        ->assertOk()->assertJsonPath('data.title', 'Updated story')->assertJsonPath('data.is_published', false);
    $this->putJson('/api/admin/content/our-story', $original)->assertConflict();
    $this->getJson('/api/admin/content/our-story')->assertOk()->assertJsonPath('data.title', 'Updated story');
    $this->getJson('/api/storefront/our-story')->assertNotFound();
});
