<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/')->assertRedirect('/login');
    }

    public function test_login_page_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee('NRP / NIP');
    }

    public function test_student_logs_in_with_nrp(): void
    {
        $user = User::factory()->create(['nrp_nip' => '5025231001']);

        $this->post('/login', ['nrp_nip' => '5025231001', 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.login', 'user_id' => $user->id]);
    }

    public function test_lecturer_logs_in_with_nip(): void
    {
        $user = User::factory()->lecturer()->create(['nrp_nip' => '198503152010121002']);

        $this->post('/login', ['nrp_nip' => '198503152010121002', 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create(['nrp_nip' => '5025231001']);

        $this->from('/login')->post('/login', ['nrp_nip' => '5025231001', 'password' => 'nope'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('nrp_nip');
        $this->assertGuest();
    }

    public function test_deactivated_user_cannot_log_in(): void
    {
        User::factory()->inactive()->create(['nrp_nip' => '5025231001']);

        $this->post('/login', ['nrp_nip' => '5025231001', 'password' => 'password'])->assertSessionHasErrors('nrp_nip');
        $this->assertGuest();
    }

    public function test_user_deactivated_mid_session_is_signed_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $user->update(['is_active' => false]);

        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_login_is_throttled_after_five_failures(): void
    {
        User::factory()->create(['nrp_nip' => '5025231001']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['nrp_nip' => '5025231001', 'password' => 'wrong']);
        }

        $response = $this->post('/login', ['nrp_nip' => '5025231001', 'password' => 'password']);
        $response->assertSessionHasErrors('nrp_nip');
        $this->assertGuest();
    }

    public function test_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(1, ActivityLog::where('action', 'auth.logout')->count());
    }

    public function test_reset_link_is_sent_to_users_with_email(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'budi@example.com']);

        $this->post('/forgot-password', ['email' => 'budi@example.com'])->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_unknown_email_gets_the_same_answer(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHas('status')->assertSessionHasNoErrors();
        Notification::assertNothingSent();
    }

    public function test_password_can_be_reset_with_token(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.com', 'nrp_nip' => '5025231001']);
        $token = Password::createToken($user);

        $this->get('/reset-password/'.$token.'?email=budi@example.com')->assertOk();

        $this->post('/reset-password', [
            'token' => $token, 'email' => 'budi@example.com',
            'password' => 'new-password-1', 'password_confirmation' => 'new-password-1',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('new-password-1', $user->fresh()->password));
    }
}
