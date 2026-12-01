<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_completes_without_email_verification_and_opens_dashboard(): void
    {
        Mail::fake();

        $this->post(route('register.submit'), [
            'name' => 'Test Investor',
            'email' => 'investor@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('personal.info'));

        $this->post(route('personal.info.store'), [
            'phone' => '+1 555 123 4567',
            'address' => '123 Test Street',
            'dob' => '1990-01-01',
            'country' => 'USA',
        ])->assertRedirect(route('home'));

        $user = User::where('email', 'investor@example.com')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('approved', $user->account_status);
        $this->assertSame('123 Test Street', $user->address);
        Mail::assertNothingOutgoing();
    }
}
