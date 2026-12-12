<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubscriptionController extends Controller
{
    public function show(Request $request)
    {
        $subscription = $request->user()->activeSubscription;

        return response()->json([
            'subscription' => $subscription,
            'plans'        => Subscription::PLANS,
        ]);
    }

    public function store(Request $request)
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
