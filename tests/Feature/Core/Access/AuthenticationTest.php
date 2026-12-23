<?php

namespace Tests\Feature\Core\Access;

use App\Core\Access\DefaultRole;
use App\Core\Access\Notifications\ResetPasswordNotification;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    public function test_an_employee_signs_in_with_any_letter_case_in_the_email(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create(['email' => 'budi@contoh.id']);

        $this->post('/masuk', ['email' => 'Budi@Contoh.id', 'password' => 'password'])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertEquals(now(), $user->fresh()->last_login_at);
    }

    public function test_a_wrong_password_and_an_unknown_email_receive_the_same_answer(): void
    {
        $user = User::factory()->create();

        $this->post('/masuk', ['email' => $user->email, 'password' => 'salah'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
        $this->post('/masuk', ['email' => 'tidakada@contoh.id', 'password' => 'salah'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->assertGuest();
    }

    public function test_a_deactivated_account_cannot_sign_in(): void
    {
        $user = User::factory()->inactive()->create();

        $this->post('/masuk', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('auth.inactive')]);
        $this->post('/masuk', ['email' => $user->email, 'password' => 'salah'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->assertGuest();
    }

    public function test_the_session_of_an_account_deactivated_while_signed_in_ends_on_the_next_page(): void
    {
        $user = $this->userWithRole(DefaultRole::ProjectManager);
        $this->actingAs($user)->get('/')->assertOk();

        $user->forceFill(['is_active' => false])->save();

        $this->get('/')->assertRedirect('/masuk');
        $this->assertGuest();
    }

    public function test_repeated_failures_are_slowed_down(): void
    {
        $user = User::factory()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/masuk', ['email' => $user->email, 'password' => 'salah']);
        }

        $this->post('/masuk', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_temporary_password_must_be_replaced_before_anything_else(): void
    {
        $user = User::factory()->withTemporaryPassword()->create();

        $this->actingAs($user)->get('/')->assertRedirect('/ganti-kata-sandi');
        $this->get('/ganti-kata-sandi')->assertOk();

        $this->put('/akun/kata-sandi', ['password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrors('password');
        $this->assertTrue($user->fresh()->must_change_password);

        $this->put('/akun/kata-sandi', [
            'password' => 'proyek-baru-27', 'password_confirmation' => 'proyek-baru-27', 'first_sign_in' => '1',
        ])->assertRedirect('/')->assertSessionHasNoErrors();

        $this->assertFalse($user->fresh()->must_change_password);
        $this->get('/')->assertOk();
    }

    public function test_changing_the_password_later_requires_the_current_one(): void
    {
        $user = User::factory()->create();
        $new = ['password' => 'proyek-baru-27', 'password_confirmation' => 'proyek-baru-27'];

        $this->actingAs($user)->put('/akun/kata-sandi', $new)->assertSessionHasErrors('current_password');
        $this->put('/akun/kata-sandi', [...$new, 'current_password' => 'salah'])->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));

        $this->put('/akun/kata-sandi', [...$new, 'current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('proyek-baru-27', $user->fresh()->password));
    }

    public function test_a_forgotten_password_is_replaced_through_the_emailed_link(): void
    {
        Notification::fake();
        $user = User::factory()->withTemporaryPassword()->create();

        $this->post('/lupa-kata-sandi', ['email' => $user->email])->assertSessionHas('status', __('passwords.sent'));

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user): bool {
            $this->assertStringContainsString('Atur ulang kata sandi', $notification->toMail($user)->subject);
            $this->get("/atur-ulang-kata-sandi/{$notification->token}?email={$user->email}")->assertOk();
            $this->post('/atur-ulang-kata-sandi', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'proyek-baru-27',
                'password_confirmation' => 'proyek-baru-27',
            ])->assertRedirect('/masuk')->assertSessionHasNoErrors();

            return true;
        });

        $this->assertTrue(Hash::check('proyek-baru-27', $user->fresh()->password));
        $this->assertFalse($user->fresh()->must_change_password);
    }

    public function test_asking_for_a_link_does_not_reveal_whether_an_email_is_registered(): void
    {
        Notification::fake();

        $this->from('/lupa-kata-sandi')->post('/lupa-kata-sandi', ['email' => 'tidakada@contoh.id'])
            ->assertRedirect('/lupa-kata-sandi')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', __('passwords.sent'));

        Notification::assertNothingSent();
    }

    public function test_an_invalid_reset_link_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->post('/atur-ulang-kata-sandi', [
            'token' => 'palsu', 'email' => $user->email,
            'password' => 'proyek-baru-27', 'password_confirmation' => 'proyek-baru-27',
        ])->assertSessionHasErrors(['email' => __('passwords.token')]);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertFalse(Password::tokenExists($user, 'palsu'));
    }

    public function test_changing_the_password_ends_sessions_on_other_devices(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/')->assertOk();

        $user->forceFill(['password' => 'diganti-dari-tempat-lain-1'])->save();
        $this->app['auth']->forgetGuards();

        $this->get('/')->assertRedirect('/masuk');
    }
}
