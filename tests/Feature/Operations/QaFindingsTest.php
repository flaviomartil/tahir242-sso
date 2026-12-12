<?php

use App\Domain\Access\Actions\DecideApprovalStep;
use App\Domain\Access\Actions\SubmitAccessRequest;
use App\Domain\Access\Enums\ApprovalStepStatus;
use App\Domain\Helpdesk\Actions\OpenTicket;
use App\Domain\Helpdesk\Actions\ReplyToTicket;
use App\Domain\Helpdesk\Enums\TicketPriority;
use App\Domain\Identity\Models\Department;
use App\Domain\Identity\Models\User;
use App\Domain\Requests\Models\NewStaffRequest;
use App\Filament\Resources\Applications\Pages\EditApplication;
use App\Filament\Resources\Tickets\Pages\ListTickets;
use App\Livewire\Account\Security;
use App\Livewire\Auth\Login;
use App\Livewire\Requests\NewStaffForm;
use App\Livewire\Support\NewTicket;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

/*
| Regression tests for the QA findings of 2026-12 (security S2–S7, business
| rules B1–B5, usability U1–U13).
*/

function qaRole(string $role): User
{
    return tap(User::factory()->create(), fn (User $user) => $user->assignRole(Role::findOrCreate($role, 'web')));
}

it('limits wrong current passwords on the password change form (S2)', function () {
    $user = User::factory()->create(['password' => 'correct-horse-battery']);
    $this->actingAs($user);

    foreach (range(1, 5) as $ignored) {
        Livewire::test(Security::class)
            ->set('current_password', 'wrong-guess')
            ->set('password', 'Brand-new-pass-2026')
            ->set('password_confirmation', 'Brand-new-pass-2026')
            ->call('changePassword')
            ->assertHasErrors(['current_password' => 'Your current password is incorrect.']);
    }

    // Even the right password is refused until the wait is over.
    Livewire::test(Security::class)
        ->set('current_password', 'correct-horse-battery')
        ->set('password', 'Brand-new-pass-2026')
        ->set('password_confirmation', 'Brand-new-pass-2026')
        ->call('changePassword')
        ->assertHasErrors('current_password');

    expect(Str::contains(collect(Livewire::test(Security::class)
        ->set('current_password', 'correct-horse-battery')
        ->set('password', 'Brand-new-pass-2026')
        ->set('password_confirmation', 'Brand-new-pass-2026')
        ->call('changePassword')
        ->errors()->get('current_password'))->first(), 'Too many wrong passwords'))->toBeTrue();
});

it('gives a disabled account the generic answer and counts the attempt (S5)', function () {
    $user = User::factory()->disabled()->create(['password' => 'correct-horse-battery']);

    foreach (range(1, 5) as $ignored) {
        $errors = Livewire::test(Login::class)
            ->set('identifier', $user->username)
            ->set('password', 'correct-horse-battery')
            ->call('authenticate')
            ->errors()->get('identifier');

        expect($errors[0])->toStartWith('These credentials do not match our records.')
            ->not->toContain('disabled.');
    }

    expect(Livewire::test(Login::class)
        ->set('identifier', $user->username)
        ->set('password', 'correct-horse-battery')
        ->call('authenticate')
        ->errors()->get('identifier')[0])->toContain('Too many sign-in attempts');
});

it('keeps files on internal notes away from the requester (S4)', function () {
    Storage::fake('media');
    Notification::fake();
    $agent = qaRole('helpdesk');
    $requester = User::factory()->create();

    $ticket = app(OpenTicket::class)->handle($requester, null, null, 'Printer prints blank', 'Every page comes out empty.', TicketPriority::Normal, [UploadedFile::fake()->image('mine.png')]);
    app(ReplyToTicket::class)->handle($ticket->fresh(), $agent, 'Vendor quote attached.', internal: true, attachments: [UploadedFile::fake()->image('vendor.png')]);
    app(ReplyToTicket::class)->handle($ticket->fresh(), $agent, 'Try this driver.', attachments: [UploadedFile::fake()->image('driver.png')]);

    $file = fn (string $name) => $ticket->fresh()->getMedia('attachments')->firstWhere('file_name', $name);

    $this->actingAs($requester);
    $this->get(route('media.show', $file('mine.png')->uuid))->assertOk();
    $this->get(route('media.show', $file('driver.png')->uuid))->assertOk();
    $this->get(route('media.show', $file('vendor.png')->uuid))->assertNotFound();

    $this->actingAs($agent)->get(route('media.show', $file('vendor.png')->uuid))->assertOk();
});

it('uses each recovery code only once (S7)', function () {
    [$user] = userWithMfa();
    $codes = app(App\Domain\Identity\Mfa\RecoveryCodes::class)->regenerate($user);
    $consume = fn () => app(App\Domain\Identity\Mfa\RecoveryCodes::class)->consume(User::find($user->id), $codes[0]);

    expect($consume())->toBeTrue()
        ->and($consume())->toBeFalse()
        ->and(count($user->fresh()->two_factor_recovery_codes))->toBe(7);
});

it('does not let an application owner change the approval steps (B1)', function () {
    $owner = qaRole('app-owner');
    $app = makeApp('Payroll', $owner);
    $app->update(['approval_policy' => ['skip_hod' => false, 'require_it_security' => true]]);
    $this->actingAs($owner);

    Livewire::test(EditApplication::class, ['record' => $app->id])
        ->assertFormFieldIsDisabled('approval_policy.require_it_security')
        ->assertFormFieldIsDisabled('approval_policy.skip_hod')
        ->set('data.approval_policy.require_it_security', false)
        ->set('data.approval_policy.skip_hod', true)
        ->call('save');

    expect($app->fresh()->approval_policy)->toMatchArray(['skip_hod' => false, 'require_it_security' => true]);
});

it('refuses a second decision on a step that was decided meanwhile (B2)', function () {
    Notification::fake();
    Role::findOrCreate('super-admin', 'web');
    $hod = User::factory()->create();
    $department = Department::create(['code' => 'LAB', 'name' => 'Laboratory', 'hod_user_id' => $hod->id]);
    $employee = User::factory()->create(['department_id' => $department->id]);
    $app = makeApp('Lab Reports', User::factory()->create());

    $request = app(SubmitAccessRequest::class)->handle($employee, $app, $employee, [], 'I sign off lab reports.');
    $staleStep = $request->fresh()->currentStep();
    $sameStepAgain = $request->fresh()->currentStep();

    app(DecideApprovalStep::class)->handle($staleStep, $hod, true);

    expect(fn () => app(DecideApprovalStep::class)->handle($sameStepAgain, superAdmin(), true))
        ->toThrow(ValidationException::class, 'Someone else has already decided this step.');

    expect($request->steps()->where('status', ApprovalStepStatus::Approved)->count())->toBe(1);
});

it('refuses a duplicate new-staff request or an email that has an account (B5)', function () {
    Notification::fake();
    $department = Department::create(['code' => 'NUR', 'name' => 'Nursing', 'active' => true]);
    $staff = User::factory()->create(['department_id' => $department->id]);
    $existing = User::factory()->create(['email' => 'already.here@example.test']);
    $this->actingAs($staff);

    $form = fn (string $email) => Livewire::test(NewStaffForm::class)
        ->set('full_name', 'Sara Ahmed')
        ->set('email', $email)
        ->set('department_id', $department->id)
        ->set('designation', 'Staff nurse')
        ->call('submit');

    $form('sara.ahmed@example.test')->assertHasNoErrors();
    $form('Sara.Ahmed@example.test')->assertHasErrors('email');
    $form(strtoupper($existing->email))->assertHasErrors('email');

    expect(NewStaffRequest::count())->toBe(1);
});

it('drops a wrong file as soon as it is picked and lets people remove files (U1)', function () {
    Storage::fake('media');
    $this->actingAs(User::factory()->create());

    Livewire::test(NewTicket::class)
        ->set('attachments', [UploadedFile::fake()->create('notes.txt', 1, 'text/plain'), UploadedFile::fake()->image('screen.png')])
        ->assertHasErrors('attachments.*')
        ->assertCount('attachments', 1)
        ->assertSee('screen.png')
        ->call('removeAttachment', 0)
        ->assertCount('attachments', 0)
        ->set('subject', 'Printer prints blank')
        ->set('description', 'Every page comes out empty.')
        ->call('submit')
        ->assertHasNoErrors();
});

it('names fields the way the form labels them (U5)', function () {
    $this->actingAs(User::factory()->create());

    $errors = Livewire::test(NewTicket::class)->set('priority', 'bogus')->call('submit')->errors();

    expect($errors->first('subject'))->toContain('short summary')
        ->and($errors->first('description'))->toContain('details')
        ->and($errors->first('priority'))->toContain('urgency');
});

it('shows a page people can act on for a broken application link (U3)', function () {
    $this->actingAs(User::factory()->create())
        ->get('/oauth/authorize?'.http_build_query([
            'client_id' => (string) Str::uuid(),
            'redirect_uri' => 'https://unknown.example.test/callback',
            'response_type' => 'code',
            'scope' => 'openid',
            'code_challenge' => str_repeat('a', 43),
            'code_challenge_method' => 'S256',
        ]))
        ->assertStatus(401)
        ->assertSee('This application link is out of date')
        ->assertSee('Get IT help')
        ->assertDontSee('"error"', false);
});

it('shows branded error pages (U4)', function () {
    $this->get('/no-such-page')->assertNotFound()->assertSee('Page not found')->assertSee('Go to my applications');
    $this->actingAs(User::factory()->create())->get('/admin/users')->assertForbidden()->assertSee('You can’t open this page');
});

it('opens the admin ticket list on all open tickets (U10)', function () {
    $this->actingAs(qaRole('helpdesk'));

    Livewire::test(ListTickets::class)->assertSet('activeTab', 'active');
});
