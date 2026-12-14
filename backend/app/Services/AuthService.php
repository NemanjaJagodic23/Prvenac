<?php

namespace App\Services;

use App\Exceptions\ServiceException;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Support\ServiceResult;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Registration, login and logout.
 */
class AuthService
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    /**
     * Creates an account and sends the verification email.
     * Stores when the terms were accepted and the language the user signed up in.
     *
     * @param  array{name: string, email: string, password: string}  $data  validated, password in plain text
     * @return ServiceResult  data: the new user
     */
    public function register(array $data): ServiceResult
    {
        $user = $this->users->create([
            'name'     => $data['name'],
            'email'    => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        // When the Terms of Service and Privacy Policy were accepted, and the language the user signed up in
        $this->users->forceUpdate($user, ['terms_accepted_at' => now(), 'locale' => app()->getLocale()]);

        event(new Registered($user));

        return new ServiceResult($user, __('Registration successful. Please verify your email address.'));
    }

    /**
     * Checks the credentials and issues an API token.
     * Saves the request language as the user's language for emails.
     *
     * @param  array{email: string, password: string}  $credentials  validated request data
     * @return ServiceResult  data: { user, token }
     *
     * @throws ServiceException  401 wrong credentials, 403 blocked or email not verified
     */
    public function login(array $credentials): ServiceResult
    {
        if (!Auth::attempt(['email' => $credentials['email'], 'password' => $credentials['password']])) {
            throw new ServiceException(__('The credentials you entered are incorrect.'), 401);
        }

        /** @var User $user */
        $user = Auth::user();

        if ($user->isBlocked()) {
            Auth::logout();
            throw new ServiceException(__('Your account has been blocked. Please contact support for more information.'), 403);
        }

        if (!$user->hasVerifiedEmail()) {
            Auth::logout();
            throw new ServiceException(__('Your email address is not verified. Please check your inbox.'), 403);
        }

        // Language of the user's last login — their emails are sent in it
        if ($user->locale !== app()->getLocale()) {
            $this->users->forceUpdate($user, ['locale' => app()->getLocale()]);
        }

        $token = $this->users->createToken($user, now()->addMinutes(config('sanctum.expiration')));

        return new ServiceResult(['user' => $user, 'token' => $token], __('Logged in successfully.'));
    }

    /**
     * Deletes the token the current request was made with.
     *
     * @param  User  $user
     * @return ServiceResult  message only
     */
    public function logout(User $user): ServiceResult
    {
        $this->users->deleteCurrentToken($user);

        return new ServiceResult(message: __('You have been logged out.'));
    }
}
