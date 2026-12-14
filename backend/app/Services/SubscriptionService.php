<?php

namespace App\Services;

use App\Models\Subscription;
use App\Models\User;
use App\Repositories\SubscriptionRepository;
use App\Support\ServiceResult;

/**
 * User subscriptions (not used by the current API routes).
 */
class SubscriptionService
{
    public function __construct(private readonly SubscriptionRepository $subscriptions)
    {
    }

    /**
     * The user's active subscription, if any, and the available plans.
     *
     * @param  User  $user
     * @return array{subscription: Subscription|null, plans: array<string, array<string, mixed>>}
     */
    public function overview(User $user): array
    {
        return [
            'subscription' => $this->subscriptions->activeFor($user),
            'plans'        => Subscription::PLANS,
        ];
    }

    /**
     * Starts a subscription; if one is active, the new one starts when it expires.
     *
     * @param  User  $user
     * @param  string  $planKey  key of Subscription::PLANS
     * @return ServiceResult  data: the new subscription
     */
    public function subscribe(User $user, string $planKey): ServiceResult
    {
        $plan     = Subscription::PLANS[$planKey];
        $startsAt = $this->subscriptions->activeFor($user)?->expires_at ?? now();

        $subscription = $this->subscriptions->createFor($user, [
            'plan'       => $planKey,
            'amount'     => $plan['price'],
            'starts_at'  => $startsAt,
            'expires_at' => $startsAt->copy()->addMonths($plan['months']),
        ]);

        return new ServiceResult($subscription, __('Subscription activated successfully.'));
    }
}
