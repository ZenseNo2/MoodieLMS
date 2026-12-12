<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileAndLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_follow_the_users_language(): void
    {
        $user = User::factory()->create(['locale' => 'id']);
        $this->actingAs($user)->get('/dashboard')->assertSee('Beranda')->assertSee('Mata kuliah saya');

        $user->update(['locale' => 'en']);
        $this->actingAs($user)->get('/dashboard')->assertSee('Dashboard')->assertSee('My courses');
    }

    public function test_user_switches_language_and_it_is_saved(): void
    {
        $user = User::factory()->create(['locale' => 'id']);

        $this->actingAs($user)->from('/dashboard')->post('/locale/en')->assertRedirect('/dashboard');
        $this->assertSame('en', $user->fresh()->locale);
    }

    public function test_guest_switches_language_in_session(): void
    {
        $this->from('/login')->post('/locale/en')->assertRedirect('/login');
        $this->get('/login')->assertSee('Log in')->assertSee('Use your NRP');
    }

    public function test_unknown_language_is_rejected(): void
    {
        $this->post('/locale/fr')->assertNotFound();
    }

    public function test_user_updates_profile_and_photo(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile', [
            'name' => 'Budi Baru',
            'email' => 'budi.baru@example.com',
            'locale' => 'en',
            'avatar' => UploadedFile::fake()->image('me.png', 200, 200),
        ])->assertRedirect(route('profile.edit'));

        $user->refresh();
        $this->assertSame('Budi Baru', $user->name);
        $this->assertSame('en', $user->locale);
        Storage::disk('public')->assertExists($user->avatar_path);

        $this->actingAs($user)->delete('/profile/avatar');
        $this->assertNull($user->fresh()->avatar_path);
    }

    public function test_profile_cannot_change_role_or_nrp(): void
    {
        $user = User::factory()->create(['nrp_nip' => '5025231001']);

        $this->actingAs($user)->put('/profile', [
            'name' => 'X', 'locale' => 'id', 'role' => 'admin', 'nrp_nip' => '1',
        ]);

        $this->assertSame('student', $user->fresh()->role);
        $this->assertSame('5025231001', $user->fresh()->nrp_nip);
    }

    public function test_password_change_requires_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'wrong', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
        ])->assertSessionHasErrorsIn('password', 'current_password');

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'password', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('new-password-1', $user->fresh()->password));
    }
}
