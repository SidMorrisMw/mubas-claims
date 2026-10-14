<?php

namespace Tests\Feature;

use App\Mail\LecturerInviteMail;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_invite_email_uses_the_shared_layout_and_has_a_text_version(): void
    {
        $lecturer = User::factory()->create();
        $mail = new LecturerInviteMail($lecturer, 'https://example.test/invite/accept?token=abc');

        $mail->assertSeeInHtml('MUBAS Claims');
        $mail->assertSeeInHtml('Payment Claims System');
        $mail->assertSeeInHtml('https://example.test/invite/accept?token=abc');
        $mail->assertSeeInText('https://example.test/invite/accept?token=abc');
    }

    public function test_the_password_reset_email_uses_the_shared_layout_and_subject(): void
    {
        $user = User::factory()->create();

        $message = (new ResetPassword('token-123'))->toMail($user);

        $this->assertSame('Reset your MUBAS Claims password', $message->subject);

        $html = view($message->view['html'], $message->viewData)->render();
        $text = view($message->view['text'], $message->viewData)->render();

        $this->assertStringContainsString('MUBAS Claims', $html);
        $this->assertStringContainsString('Payment Claims System', $html);
        $this->assertStringContainsString('token-123', $html);
        $this->assertStringContainsString('token-123', $text);
    }
}
