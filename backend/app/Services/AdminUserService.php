<?php

namespace App\Services;

use App\Exceptions\ServiceException;
use App\Models\User;
use App\Repositories\UserRepository;
use App\Support\ServiceResult;

/**
 * Blocking and unblocking users.
 */
class AdminUserService
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    /**
     * A blocked user cannot log in, their existing tokens are deleted (logged out immediately)
     * and their ads are not public.
     *
     * @param  User  $user
     * @param  User  $admin  the administrator doing it
     * @return ServiceResult  data: { blocked_at }
     *
     * @throws ServiceException  422 for your own account or another administrator
     */
    public function block(User $user, User $admin): ServiceResult
    {
        if ($user->id === $admin->id) {
            throw new ServiceException(__('You cannot block your own account.'), 422);
        }
        if ($user->is_admin) {
            throw new ServiceException(__('An administrator cannot be blocked.'), 422);
        }

        if (!$user->isBlocked()) {
            $this->users->forceUpdate($user, ['blocked_at' => now()]);
        }
        $this->users->deleteAllTokens($user);

        return new ServiceResult(['blocked_at' => $user->blocked_at], __('The user has been blocked.'));
    }

    /**
     * Lifts the block; the user can log in again.
     *
     * @param  User  $user
     * @return ServiceResult  data: { blocked_at: null }
     */
    public function unblock(User $user): ServiceResult
    {
        $this->users->forceUpdate($user, ['blocked_at' => null]);

        return new ServiceResult(['blocked_at' => null], __('The user has been unblocked.'));
    }
}
