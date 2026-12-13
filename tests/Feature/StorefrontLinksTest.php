<?php

use App\Models\Link;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function linksEditor(): User
{
    Role::findOrCreate('links-editor', 'api')->givePermissionTo(Permission::findOrCreate('storefront.manage', 'api'));

    return User::factory()->create(['role' => 'links-editor']);
}

it('manages editable links and publishes only checked links', function () {
    $this->actingAs(linksEditor(), 'api');
    $instagram = $this->postJson('/api/admin/links', [
        'label' => 'Instagram', 'url' => 'https://www.instagram.com/nihan/', 'show' => true,
    ])->assertCreated()->assertJsonPath('data.show', true)->json('data');
    $youtube = $this->postJson('/api/admin/links', [
        'label' => 'YouTube', 'url' => 'https://www.youtube.com/@nihan', 'show' => false,
    ])->assertCreated()->assertJsonPath('data.show', false)->json('data');

    $this->getJson('/api/admin/links')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/storefront/links')->assertOk()->assertExactJson([
        'status' => 'success', 'message' => 'Success.', 'data' => [
            ['id' => $instagram['id'], 'label' => 'Instagram', 'url' => 'https://www.instagram.com/nihan/'],
        ],
    ]);

    $this->putJson('/api/admin/links/'.$instagram['id'], [
        'label' => 'Follow us', 'url' => 'https://www.facebook.com/nihan', 'show' => false,
    ])->assertOk()->assertJsonPath('data.label', 'Follow us');
    $this->getJson('/api/storefront/links')->assertOk()->assertJsonCount(0, 'data');
    $this->putJson('/api/admin/links/'.$youtube['id'], [
        'label' => 'Watch NIHAN', 'url' => $youtube['url'], 'show' => true,
    ])->assertOk();
    $this->getJson('/api/storefront/links')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.label', 'Watch NIHAN');
    $this->deleteJson('/api/admin/links/'.$youtube['id'])->assertOk();
    $this->getJson('/api/storefront/links')->assertOk()->assertJsonCount(0, 'data');
    $this->assertDatabaseMissing('links', ['id' => $youtube['id']]);
});

it('protects link management while allowing public read access', function () {
    $link = Link::create(['label' => 'Instagram', 'url' => 'https://instagram.com', 'show' => true]);
    $this->getJson('/api/storefront/links')->assertOk();
    $this->getJson('/api/admin/links')->assertUnauthorized();
    $this->postJson('/api/admin/links')->assertUnauthorized();
    $this->putJson('/api/admin/links/'.$link->id)->assertUnauthorized();
    $this->deleteJson('/api/admin/links/'.$link->id)->assertUnauthorized();

    $this->actingAs(User::factory()->create(), 'api');
    $this->getJson('/api/admin/links')->assertForbidden();
    $this->postJson('/api/admin/links')->assertForbidden();
    $this->putJson('/api/admin/links/'.$link->id)->assertForbidden();
    $this->deleteJson('/api/admin/links/'.$link->id)->assertForbidden();
});

it('rejects unsafe URLs and invalid link fields', function (array $data, string $field) {
    $this->actingAs(linksEditor(), 'api')->postJson('/api/admin/links', $data)
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('links', 0);
})->with([
    [['label' => 'Bad', 'url' => 'javascript:alert(1)', 'show' => true], 'url'],
    [['label' => 'Bad', 'url' => 'data:text/html,hello', 'show' => true], 'url'],
    [['label' => 'Bad', 'url' => 'ftp://example.com', 'show' => true], 'url'],
    [['label' => '', 'url' => 'https://example.com', 'show' => true], 'label'],
    [['label' => str_repeat('a', 101), 'url' => 'https://example.com', 'show' => true], 'label'],
    [['label' => 'Example', 'url' => 'https://example.com', 'show' => 'yes'], 'show'],
    [['label' => 'Example', 'url' => 'https://example.com'], 'show'],
]);
