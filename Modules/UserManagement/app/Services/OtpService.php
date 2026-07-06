<?php

namespace Modules\UserManagement\Services;

use App\Services\MailService;
use Illuminate\Support\Carbon;
use Modules\UserManagement\Exceptions\OtpException;
use Modules\UserManagement\Mail\OtpMail;
use Modules\UserManagement\Models\Otp;
use Modules\UserManagement\Repositories\OtpRepository;

class OtpService
{
    public function __construct(
        private OtpRepository $otpRepository,
        private MailService $mailService,
    ) {}

    public function sendOtp(string $email, string $usage): Otp
    {
        $this->otpRepository->deleteUnverifiedFor($email, $usage);

        $code = random_int(100000, 999999);
        $expiresInMinutes = config('usermanagement.otp.expire_minutes');

        $otp = $this->otpRepository->create([
            'email' => $email,
            'otp' => $code,
            'usage' => $usage,
            'expires_at' => Carbon::now()->addMinutes($expiresInMinutes),
        ]);

        $this->mailService->send($email, new OtpMail($code, $usage, $expiresInMinutes));

        return $otp;
    }

    /**
     * Verify an OTP code. Marks it verified on success.
     *
     * @throws OtpException
     */
    public function verify(string $email, string $code, string $usage): Otp
    {
        $otp = $this->otpRepository->latestUnverifiedFor($email, $usage);

        if (! $otp) {
            throw new OtpException('No active verification code for this email.');
        }

        if ($otp->isExpired()) {
            throw new OtpException('Verification code has expired.');
        }

        if ($otp->attempts >= config('usermanagement.otp.max_attempts')) {
            throw new OtpException('Too many attempts. Request a new code.');
        }

        if (! hash_equals($otp->otp, $code)) {
            $this->otpRepository->incrementAttempts($otp);
            throw new OtpException('Invalid verification code.');
        }

        $this->otpRepository->markVerified($otp);

        return $otp->refresh();
    }

    /**
     * Confirm the given code matches a previously-verified OTP within the reset window.
     *
     * @throws OtpException
     */
    public function ensureVerifiedWithinWindow(string $email, string $code, string $usage): Otp
    {
        $otp = $this->otpRepository->findVerifiedFor($email, $usage);

        if (! $otp || ! hash_equals($otp->otp, $code)) {
            throw new OtpException('Verification required before this action.');
        }

        if ($otp->verified_at->lt(Carbon::now()->subMinutes(config('usermanagement.otp.expire_minutes')))) {
            throw new OtpException('Verification expired. Start the flow again.');
        }

        return $otp;
    }

    public function consume(string $email, string $usage): void
    {
        $this->otpRepository->deleteFor($email, $usage);
    }
}
