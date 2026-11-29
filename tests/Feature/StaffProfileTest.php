<?php

use App\Enums\RoleEnum;
use App\Models\User;
use App\Support\EmployeeId;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function profileStaff(RoleEnum $role = RoleEnum::USER, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->assignRole($role->value);

    return $user;
}

function signInForStaffProfiles(RoleEnum $role = RoleEnum::ADMIN): User
{
    $user = profileStaff($role);
    Sanctum::actingAs($user);

    return $user;
}

/**
 * @return array<string, mixed>
 */
function profileForm(string $email = 'nadia@example.com', array $overrides = []): array
{
    return [
        'title' => 'Nadia Rahman',
        'subtitle' => $email,
        'owner' => 'admin',
        'password' => 'first-password-1',
        'password_confirmation' => 'first-password-1',
        'image' => 'https://api.example.com/storage/media/nadia.jpg',
        'phone' => '+880 1700-000000',
        'bio' => 'Covers domestic cricket.',
        'employee_id' => EmployeeId::next(),
        ...$overrides,
    ];
}

it('creates a staff account with a photo, contact details and the generated Employee ID', function () {
    signInForStaffProfiles();

    $this->getJson('/api/v1/admin/staff/employee-id')->assertOk()->assertExactJson(['data' => ['prefix' => 'TMN', 'next' => 'TMN-0001']]);

    $this->postJson('/api/v1/admin/staff', profileForm())
        ->assertCreated()
        ->assertJsonPath('data.employeeId', 'TMN-0001')
        ->assertJsonPath('data.phone', '+880 1700-000000')
        ->assertJsonPath('data.bio', 'Covers domestic cricket.')
        ->assertJsonPath('data.image', 'https://api.example.com/storage/media/nadia.jpg');

    $this->getJson('/api/v1/admin/staff/employee-id')->assertJsonPath('data.next', 'TMN-0002');
});

it('accepts a new account without a phone number and bio', function () {
    signInForStaffProfiles();

    $this->postJson('/api/v1/admin/staff', profileForm(overrides: ['phone' => '', 'bio' => '']))
        ->assertCreated()
        ->assertJsonPath('data.phone', null)
        ->assertJsonPath('data.bio', null);
});

it('refuses an unusable profile', function (array $overrides, string $field) {
    signInForStaffProfiles();

    $this->postJson('/api/v1/admin/staff', profileForm(overrides: $overrides))->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(User::query()->count())->toBe(1)
        ->and(EmployeeId::next())->toBe('TMN-0001');
})->with([
    'no photo' => [['image' => ''], 'image'],
    'no Employee ID' => [['employee_id' => ''], 'employee_id'],
    'an ID that is not the next one' => [['employee_id' => 'TMN-0007'], 'employee_id'],
    'an ID with another prefix' => [['employee_id' => 'ABC-0001'], 'employee_id'],
    'a phone number with letters' => [['phone' => 'call me'], 'phone'],
    'a very long bio' => [['bio' => str_repeat('a', 2001)], 'bio'],
]);

it('never gives an Employee ID twice, even after its account is deleted', function () {
    signInForStaffProfiles();
    $first = profileForm();
    $id = $this->postJson('/api/v1/admin/staff', $first)->assertCreated()->json('data.id');

    $this->postJson('/api/v1/admin/staff', [...$first, 'subtitle' => 'second@example.com'])->assertUnprocessable()->assertJsonValidationErrors('employee_id');
    $this->deleteJson("/api/v1/admin/staff/{$id}")->assertNoContent();

    $this->postJson('/api/v1/admin/staff', [...$first, 'subtitle' => 'third@example.com'])->assertUnprocessable()->assertJsonValidationErrors('employee_id');
    $this->postJson('/api/v1/admin/staff', profileForm('third@example.com'))->assertCreated()->assertJsonPath('data.employeeId', 'TMN-0002');
});

it('starts later IDs with the saved prefix and keeps the numbering going', function () {
    signInForStaffProfiles();
    $this->postJson('/api/v1/admin/staff', profileForm())->assertCreated();

    $this->putJson('/api/v1/admin/staff/employee-id-prefix', ['prefix' => 'press'])
        ->assertOk()
        ->assertExactJson(['data' => ['prefix' => 'PRESS', 'next' => 'PRESS-0002']]);

    expect(User::query()->where('email', 'nadia@example.com')->value('employee_id'))->toBe('TMN-0001');
    $this->assertDatabaseHas('settings', ['key' => 'staffIdPrefix', 'value' => 'PRESS']);
});

it('rejects an unusable prefix', function (string $prefix) {
    signInForStaffProfiles();

    $this->putJson('/api/v1/admin/staff/employee-id-prefix', ['prefix' => $prefix])->assertUnprocessable()->assertJsonValidationErrors('prefix');
})->with(['nothing' => [''], 'a dash' => ['TM-N'], 'a space' => ['T N'], 'eleven characters' => ['ABCDEFGHIJK']]);

it('gives an older account an Employee ID once and then keeps it', function () {
    signInForStaffProfiles();
    $member = profileStaff();
    $edit = ['title' => $member->name, 'subtitle' => $member->email, 'owner' => 'user'];

    $this->putJson("/api/v1/admin/staff/{$member->id}", $edit)->assertOk()->assertJsonPath('data.employeeId', null);
    $this->putJson("/api/v1/admin/staff/{$member->id}", [...$edit, 'employee_id' => 'TMN-0001'])->assertOk()->assertJsonPath('data.employeeId', 'TMN-0001');
    $this->putJson("/api/v1/admin/staff/{$member->id}", [...$edit, 'employee_id' => 'TMN-0001'])->assertOk();
    $this->putJson("/api/v1/admin/staff/{$member->id}", [...$edit, 'employee_id' => 'TMN-0002'])->assertUnprocessable()->assertJsonValidationErrors('employee_id');
});

it('keeps the profile fields an edit leaves out and clears those sent empty', function () {
    signInForStaffProfiles();
    $member = profileStaff(attributes: ['avatar' => 'https://api.example.com/storage/media/old.jpg', 'phone' => '01700000000', 'bio' => 'Old bio']);
    $edit = ['title' => $member->name, 'subtitle' => $member->email, 'owner' => 'user'];

    $this->putJson("/api/v1/admin/staff/{$member->id}", $edit)->assertOk()->assertJsonPath('data.bio', 'Old bio');
    $this->putJson("/api/v1/admin/staff/{$member->id}", [...$edit, 'bio' => '', 'phone' => '01800000000'])
        ->assertOk()
        ->assertJsonPath('data.bio', null)
        ->assertJsonPath('data.phone', '01800000000')
        ->assertJsonPath('data.image', 'https://api.example.com/storage/media/old.jpg');
});

it('finds staff by Employee ID and phone number', function (string $search) {
    signInForStaffProfiles();
    profileStaff(attributes: ['name' => 'Wanted', 'employee_id' => 'TMN-0042', 'phone' => '01712345678']);
    profileStaff(attributes: ['name' => 'Other']);

    expect($this->getJson("/api/v1/admin/staff?q={$search}")->assertOk()->json('data.*.title'))->toBe(['Wanted']);
})->with(['TMN-0042', '1234567']);

it('shows anyone with the QR address the public details and nothing private', function () {
    signInForStaffProfiles();
    $member = profileStaff(attributes: ['name' => 'Omar', 'email' => 'omar@example.com', 'phone' => '01700000000', 'bio' => 'Editor', 'employee_id' => 'TMN-0009', 'avatar' => '/omar.jpg']);

    $token = $this->postJson("/api/v1/admin/staff/{$member->id}/qr")->assertOk()->assertJsonPath('data.name', 'Omar')->json('data.token');

    expect(strlen($token))->toBe(40)
        ->and($this->postJson("/api/v1/admin/staff/{$member->id}/qr")->json('data.token'))->toBe($token);

    app('auth')->forgetGuards();

    $this->getJson("/api/v1/staff-profiles/{$token}")
        ->assertOk()
        ->assertExactJson(['data' => ['name' => 'Omar', 'employeeId' => 'TMN-0009', 'email' => 'omar@example.com', 'phone' => '0170xxxxxxx', 'image' => '/omar.jpg', 'bio' => 'Editor']])
        ->assertDontSee('01700000000');
});

it('shows only the start of a phone number on the public profile', function (?string $phone, ?string $shown) {
    $member = profileStaff(attributes: ['phone' => $phone]);
    $member->forceFill(['public_token' => str_repeat('a', 40)])->save();

    $this->getJson('/api/v1/staff-profiles/'.str_repeat('a', 40))->assertOk()->assertJsonPath('data.phone', $shown);
})->with([
    'a local number' => ['01712345678', '0171xxxxxxx'],
    'with a country code, spaces and a dash' => ['+880 1712-345678', '+880 171x-xxxxxx'],
    'with brackets' => ['(017) 1234 5678', '(017) 1xxx xxxx'],
    'nine digits' => ['171234567', '17xxxxxxx'],
    'a short number' => ['12345', '12xxx'],
    'none' => [null, null],
]);

it('has no public profile for an unknown address or a deleted account', function () {
    signInForStaffProfiles();
    $member = profileStaff();
    $token = $this->postJson("/api/v1/admin/staff/{$member->id}/qr")->json('data.token');

    $this->getJson('/api/v1/staff-profiles/'.str_repeat('x', 40))->assertNotFound();
    $this->getJson("/api/v1/staff-profiles/{$member->id}")->assertNotFound();
    $this->deleteJson("/api/v1/admin/staff/{$member->id}")->assertNoContent();
    $this->getJson("/api/v1/staff-profiles/{$token}")->assertNotFound();
});

it('needs a staff permission for Employee IDs and QR codes', function () {
    $member = signInForStaffProfiles(RoleEnum::USER);

    $this->getJson('/api/v1/admin/staff/employee-id')->assertForbidden();
    $this->putJson('/api/v1/admin/staff/employee-id-prefix', ['prefix' => 'ABC'])->assertForbidden();
    $this->postJson("/api/v1/admin/staff/{$member->id}/qr")->assertForbidden();
});
