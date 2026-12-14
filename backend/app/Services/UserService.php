<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\UserRepository;

/**
 * The logged-in user's own settings.
 */
class UserService
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    /**
     * Saves the site language the user chose; their emails are sent in it from now on.
     *
     * @param  User  $user
     * @param  string  $locale  one of SetLocale::LOCALES
     * @return array{locale: string}
     */
    public function updateLocale(User $user, string $locale): array
    {
        $this->users->forceUpdate($user, ['locale' => $locale]);

        return ['locale' => $locale];
    }
}
