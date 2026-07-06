<?php

namespace Modules\UserManagement\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $otp,
        public string $usage,
        public int $expiresInMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: match ($this->usage) {
                'password_reset' => 'Your password reset code',
                'email_verification' => 'Verify your email',
                'login_verification' => 'Your login verification code',
            },
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'usermanagement::emails.otp',
            with: [
                'otp' => $this->otp,
                'usage' => $this->usage,
                'expiresInMinutes' => $this->expiresInMinutes,
            ],
        );
    }
}
