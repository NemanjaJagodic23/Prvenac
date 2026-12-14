<?php

namespace App\Repositories;

use App\Models\Subscription;
use App\Models\User;

/**
 * Database access for subscriptions.
 */
class SubscriptionRepository
{
    /**
     * The user's subscription that has not expired yet; the one that runs longest if there are several.
     *
     * @param  User  $user
     * @return Subscription|null
     */
    public function activeFor(User $user): ?Subscription
    {
        return Subscription::where('user_id', $user->id)
            ->where('expires_at', '>', now())
            ->latest('expires_at')
            ->first();
    }

    /**
     * Creates a subscription for the user.
     *
     * @param  User  $user
     * @param  array{plan: string, amount: int|float, starts_at: \Carbon\CarbonInterface, expires_at: \Carbon\CarbonInterface}  $data
     * @return Subscription
     */
    public function createFor(User $user, array $data): Subscription
    {
        return Subscription::create(['user_id' => $user->id, ...$data]);
    }
}
