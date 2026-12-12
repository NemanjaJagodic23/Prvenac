<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubscriptionController extends Controller
{
    /**
     * The user's active subscription and the available plans.
     *
     * @param  Request  $request
     * @return JsonResponse  { subscription, plans }
     */
    public function show(Request $request): JsonResponse
    {
        $subscription = $request->user()->activeSubscription;

        return response()->json([
            'subscription' => $subscription,
            'plans'        => Subscription::PLANS,
        ]);
    }

    /**
     * Starts a subscription; if one is active, the new one starts when it expires.
     *
     * @param  Request  $request  plan (key of Subscription::PLANS)
     * @return JsonResponse  { message, subscription } with status 201
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'plan' => ['required', Rule::in(array_keys(Subscription::PLANS))],
        ]);

        $plan     = Subscription::PLANS[$request->plan];
        $startsAt = now();

        $existing = $request->user()->activeSubscription;
        if ($existing) {
            $startsAt = $existing->expires_at;
        }

        $subscription = $request->user()->subscriptions()->create([
            'plan'       => $request->plan,
            'amount'     => $plan['price'],
            'starts_at'  => $startsAt,
            'expires_at' => $startsAt->copy()->addMonths($plan['months']),
        ]);

        return response()->json([
            'message'      => __('Subscription activated successfully.'),
            'subscription' => $subscription,
        ], 201);
    }
}
