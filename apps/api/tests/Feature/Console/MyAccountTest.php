<?php

use App\Models\AuditLog;
use App\Models\Barangay;
use Illuminate\Support\Facades\Hash;
use Tests\Support\StaffHelpers;

uses(StaffHelpers::class);

/*
 * My account: a super-admin changes their own password (UT-019, Account
 * Management). Not a manuscript figure; uses only USER.password_hash.
 */

beforeEach(function () {
    $this->valladolid = Barangay::create(['name' => 'Valladolid', 'city' => 'Carcar City', 'region' => 'Region VII']);
    $this->admin = $this->superAdmin();
    $this->actingAsStaff($this->admin);
});

/** Sign in through the real endpoint, so the test holds a real session. */
function signInForReal($test, string $email, string $password): void
{
    $test->flushHeaders()->withHeaders(['Origin' => 'http://localhost']);
    auth('web')->logout();
    $test->postJson('/api/v1/staff/login', ['email' => $email, 'password' => $password])->assertStatus(200);
}

it('changes the signed-in super-admin\'s own password, audited without the digest', function () {
    $this->putJson('/api/v1/console/me/password', [
        'currentPassword' => 'correct-horse',
        'password' => 'a-brand-new-pass-2',
    ])->assertStatus(200);

    expect($this->getJson('/api/v1/staff/me')->getContent())->not->toContain('password');

    $admin = $this->admin->fresh();
    expect(Hash::check('a-brand-new-pass-2', $admin->password_hash))->toBeTrue()
        ->and(Hash::check('correct-horse', $admin->password_hash))->toBeFalse();

    $entry = AuditLog::where('target_table', 'users')->where('target_id', $this->admin->id)
        ->where('action_type', 'updated')->latest('id')->firstOrFail();

    expect($entry->old_value)->toBe(['password_hash' => '[redacted]'])
        ->and($entry->actor_id)->toBe($this->admin->id);
});

it('refuses a wrong current password and changes nothing', function () {
    $this->putJson('/api/v1/console/me/password', [
        'currentPassword' => 'not-my-password-1',
        'password' => 'a-brand-new-pass-2',
    ])->assertStatus(422)->assertJsonValidationErrors('currentPassword');

    expect(Hash::check('correct-horse', $this->admin->fresh()->password_hash))->toBeTrue();
});

it('refuses a weak new password', function (string $password) {
    $this->putJson('/api/v1/console/me/password', [
        'currentPassword' => 'correct-horse',
        'password' => $password,
    ])->assertStatus(422)->assertJsonValidationErrors('password');

    expect(Hash::check('correct-horse', $this->admin->fresh()->password_hash))->toBeTrue();
})->with([
    'too short' => ['short1'],
    'no numbers' => ['only-letters-here'],
]);

it('refuses the current password as the new one', function () {
    // A current password that passes the strength rule, so only "different" can refuse it.
    $this->admin->update(['password_hash' => 'still-the-same-1']);

    $this->putJson('/api/v1/console/me/password', [
        'currentPassword' => 'still-the-same-1',
        'password' => 'still-the-same-1',
    ])->assertStatus(422)->assertJsonValidationErrors('password');
});

it('locks out after 5 wrong current passwords', function () {
    foreach (range(1, 5) as $_) {
        $this->putJson('/api/v1/console/me/password', [
            'currentPassword' => 'wrong-guess-123',
            'password' => 'a-brand-new-pass-2',
        ])->assertStatus(422);
    }

    // The right password does not get through either until the lockout ends.
    $this->putJson('/api/v1/console/me/password', [
        'currentPassword' => 'correct-horse',
        'password' => 'a-brand-new-pass-2',
    ])->assertStatus(429);

    expect(Hash::check('correct-horse', $this->admin->fresh()->password_hash))->toBeTrue();
});

it('is super-admin only', function () {
    $nurse = $this->subAdmin($this->valladolid);
    $this->flushHeaders()->actingAsStaff($nurse);

    $this->putJson('/api/v1/console/me/password', [
        'currentPassword' => 'correct-horse',
        'password' => 'a-brand-new-pass-2',
    ])->assertStatus(403);

    expect(Hash::check('correct-horse', $nurse->fresh()->password_hash))->toBeTrue();
});

it('keeps this browser signed in after the change', function () {
    signInForReal($this, 'super@example.test', 'correct-horse');

    $this->putJson('/api/v1/console/me/password', [
        'currentPassword' => 'correct-horse',
        'password' => 'a-brand-new-pass-2',
    ])->assertStatus(200);

    // The test harness reuses one container; a real browser request starts
    // with no user in memory, and is resolved from the session alone.
    auth('web')->forgetUser();

    $this->getJson('/api/v1/staff/me')->assertStatus(200)->assertJsonPath('user.email', 'super@example.test');
});

it('signs out any other browser that signed in with the old password', function () {
    signInForReal($this, 'super@example.test', 'correct-horse');
    $this->getJson('/api/v1/staff/me')->assertStatus(200);

    // What a second browser, signed in before the change, holds.
    $otherBrowser = session()->all();

    // Control: replaying that session works before the change, so the 401
    // below comes from the new password, not from the replay itself.
    $this->flushSession();
    $this->withSession($otherBrowser);
    auth('web')->forgetUser();
    $this->getJson('/api/v1/staff/me')->assertStatus(200);

    $this->putJson('/api/v1/console/me/password', [
        'currentPassword' => 'correct-horse',
        'password' => 'a-brand-new-pass-2',
    ])->assertStatus(200);

    // Now that second browser makes its next request.
    $this->flushSession();
    $this->withSession($otherBrowser);
    auth('web')->forgetUser();

    $this->getJson('/api/v1/staff/me')->assertStatus(401);
});
