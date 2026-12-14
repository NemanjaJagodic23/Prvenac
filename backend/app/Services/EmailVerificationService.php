<?php

namespace App\Services;

use App\Repositories\UserRepository;
use App\Support\ServiceResult;
use Illuminate\Auth\Events\Verified;

/**
 * Email address verification.
 */
class EmailVerificationService
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    /**
     * Verifies the email from the link in the verification email and returns where to send the browser:
     * the frontend login page with the result in ?verified=1|invalid|expired.
     *
     * @param  string  $id  user id
     * @param  string  $hash  sha1 of the user's email
     * @param  callable(): bool  $hasValidSignature  checks the link's signature and expiry; called only when the hash matches
     * @return string  URL of the frontend login page
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException  unknown user
     */
    public function verify(string $id, string $hash, callable $hasValidSignature): string
    {
        return config('frontend.url') . '/login?verified=' . $this->verificationResult($id, $hash, $hasValidSignature);
    }

    /**
     * @param  string  $id
     * @param  string  $hash
     * @param  callable(): bool  $hasValidSignature
     * @return string  "1" on success, "invalid" for a wrong hash, "expired" for a bad signature
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException  unknown user
     */
    private function verificationResult(string $id, string $hash, callable $hasValidSignature): string
    {
        $user = $this->users->findOrFail($id);

        if (!hash_equals($hash, sha1($user->getEmailForVerification()))) {
            return 'invalid';
        }

        if (!$hasValidSignature()) {
            return 'expired';
        }

        if (!$user->hasVerifiedEmail()) {
            $this->users->markEmailVerified($user);
            event(new Verified($user));
        }

        return '1';
    }

    /**
     * Sends the verification email again, if the account exists and is not verified yet.
     *
     * The message does not reveal whether the account exists.
     *
     * @param  string  $email
     * @return ServiceResult  message only
     */
    public function resend(string $email): ServiceResult
    {
        $user = $this->users->findByEmail($email);

        if (!$user || $user->hasVerifiedEmail()) {
            return new ServiceResult(message: __('A verification link has been sent if the account exists and is not yet verified.'));
        }

        $user->sendEmailVerificationNotification();

        return new ServiceResult(message: __('A verification link has been sent to your email address.'));
    }
}
