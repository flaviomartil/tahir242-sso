<?php

use App\Domain\Identity\Models\User;
use App\Filament\Resources\Applications\Pages\CreateApplication;
use App\Filament\Resources\Applications\Pages\EditApplication;
use App\Filament\Resources\Users\Pages\EditUser;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/*
| Filament authorizes create and edit pages through model policies, not a
| resource's canCreate()/canEdit(). These tests open each page as each console
| role, so a rule kept only on a resource (a hidden button, an open page) fails.
| 403 and 404 both mean refused: 404 when the record is outside what the role
| may list at all.
*/

function consoleUser(string $role): User
{
    return tap(User::factory()->create(), fn (User $user) => $user->assignRole(Role::findOrCreate($role, 'web')));
}

it('opens create and edit pages only for the roles allowed to use them', function (string $role, array $expected) {
    $owner = consoleUser('app-owner');
    $ownApp = makeApp('Owned App', $owner);
    $otherApp = makeApp('Other App');
    $person = User::factory()->create();
    $actor = $role === 'owner' ? $owner : consoleUser($role);

    $urls = [
        'user create' => '/admin/users/create',
        'user edit' => "/admin/users/{$person->ulid}/edit",
        'own user edit' => "/admin/users/{$actor->ulid}/edit",
        'app create' => '/admin/applications/create',
        'own app edit' => "/admin/applications/{$ownApp->id}/edit",
        'other app edit' => "/admin/applications/{$otherApp->id}/edit",
        'review create' => '/admin/audit/access-reviews/create',
    ];

    $this->actingAs($actor);

    $actual = collect($urls)->map(fn (string $url) => $this->get($url)->status())->all();

    expect($actual)->toBe($expected);
})->with([
    'super-admin' => ['super-admin', ['user create' => 200, 'user edit' => 200, 'own user edit' => 200, 'app create' => 200, 'own app edit' => 200, 'other app edit' => 200, 'review create' => 200]],
    'helpdesk' => ['helpdesk', ['user create' => 403, 'user edit' => 403, 'own user edit' => 403, 'app create' => 403, 'own app edit' => 404, 'other app edit' => 404, 'review create' => 403]],
    'app owner' => ['owner', ['user create' => 403, 'user edit' => 403, 'own user edit' => 403, 'app create' => 403, 'own app edit' => 200, 'other app edit' => 404, 'review create' => 403]],
    'auditor' => ['auditor', ['user create' => 403, 'user edit' => 403, 'own user edit' => 403, 'app create' => 403, 'own app edit' => 404, 'other app edit' => 404, 'review create' => 403]],
]);

it('stops a helpdesk agent from giving themselves the super-admin role', function () {
    $helpdesk = consoleUser('helpdesk');
    Role::findOrCreate('super-admin', 'web');
    $this->actingAs($helpdesk);

    Livewire::test(EditUser::class, ['record' => $helpdesk->ulid])->assertForbidden();

    expect($helpdesk->fresh()->hasRole('super-admin'))->toBeFalse();
});

it('stops an application owner from registering applications', function () {
    $this->actingAs(consoleUser('app-owner'));

    Livewire::test(CreateApplication::class)->assertForbidden();
});

it('still lets an application owner save their own application', function () {
    $owner = consoleUser('app-owner');
    $app = makeApp('Owned App', $owner);
    $this->actingAs($owner);

    Livewire::test(EditApplication::class, ['record' => $app->id])
        ->set('data.description', 'Updated by the owner')
        ->call('save')
        ->assertHasNoErrors();

    expect($app->fresh()->description)->toBe('Updated by the owner');
});
