<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Job;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthAndProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_login_and_register_pages_render(): void
    {
        $this->get('/')->assertOk()->assertSee('KerjaBebas');
        $this->get('/login')->assertOk()->assertSee('[Login]');
        $this->get('/register')->assertOk()->assertSee('[Daftar]');
    }

    public function test_user_can_register_and_verify_email(): void
    {
        Notification::fake();

        $response = $this->post('/register', [
            'name' => 'Rizky Hidayat',
            'username' => 'rizky_dev',
            'email' => 'rizky@example.com',
            'role' => 'freelancer',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect('/email/verify');
        $this->assertAuthenticated();

        $user = User::where('username', 'rizky_dev')->firstOrFail();
        $this->assertSame('freelancer', $user->role);
        $this->assertSame(0, $user->karma_score);
        $this->assertSame(5, $user->daily_quota_remaining);
        $this->assertFalse($user->hasVerifiedEmail());

        Notification::assertSentTo($user, VerifyEmail::class);

        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]
        );

        $this->actingAs($user)
            ->get($verifyUrl)
            ->assertRedirect('/u/rizky_dev');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_user_can_login_and_logout(): void
    {
        $user = User::factory()->create([
            'username' => 'tester_login',
            'email' => 'tester@example.com',
            'password' => 'secret123',
        ]);

        $this->post('/login', [
            'email' => 'tester@example.com',
            'password' => 'secret123',
        ])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_profile_page_displays_bio_karma_links_and_completed_contracts(): void
    {
        $client = User::factory()->create([
            'username' => 'client_a',
            'role' => 'client',
        ]);

        $freelancer = User::factory()->create([
            'username' => 'freelancer_a',
            'role' => 'freelancer',
            'karma_score' => 42,
            'bio' => 'Backend specialist',
            'portfolio_links' => ['github' => 'https://github.com/freelancer-a'],
        ]);

        $job = Job::create([
            'client_id' => $client->id,
            'title' => 'Build REST API',
            'slug' => 'build-rest-api',
            'description' => 'Simple API',
            'budget_type' => 'fixed',
            'budget_min' => 1000000,
            'budget_max' => 2000000,
            'status' => 'closed',
        ]);

        Contract::create([
            'job_id' => $job->id,
            'client_id' => $client->id,
            'freelancer_id' => $freelancer->id,
            'agreed_amount' => 1500000,
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        $this->get('/u/freelancer_a')
            ->assertOk()
            ->assertSee('u/freelancer_a')
            ->assertSee('42')
            ->assertSee('Backend specialist')
            ->assertSee('https://github.com/freelancer-a')
            ->assertSee('Build REST API')
            ->assertSee('u/client_a');
    }

    public function test_verified_user_can_update_profile(): void
    {
        $unverified = User::factory()->unverified()->create(['username' => 'unverif']);
        $this->actingAs($unverified)
            ->get('/profile/edit')
            ->assertRedirect('/email/verify');

        $verified = User::factory()->create(['username' => 'verif_user']);
        $this->actingAs($verified)
            ->put('/profile', [
                'name' => 'Updated Name',
                'bio' => 'Updated retro bio',
                'portfolio_links' => [
                    'github' => 'https://github.com/updated',
                    'linkedin' => '',
                    'website' => 'https://updated.dev',
                ],
            ])
            ->assertRedirect('/u/verif_user');

        $verified->refresh();
        $this->assertSame('Updated Name', $verified->name);
        $this->assertSame('Updated retro bio', $verified->bio);
        $this->assertSame([
            'github' => 'https://github.com/updated',
            'website' => 'https://updated.dev',
        ], $verified->portfolio_links);
    }
}
