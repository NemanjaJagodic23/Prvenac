<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubscribeRequest;
use App\Http\Responses\ApiResponse;
use App\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * User subscriptions. Not registered in routes/api.php at the moment.
 */
class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionService $subscriptions)
    {
    }

    /**
     * The user's active subscription and the available plans.
     *
     * @param  Request  $request
     * @return JsonResponse  data: { subscription, plans }
     */
    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success($this->subscriptions->overview($request->user()));
    }

    /**
     * Starts a subscription; if one is active, the new one starts when it expires.
     *
     * @param  SubscribeRequest  $request  plan (key of Subscription::PLANS)
     * @return JsonResponse  message, data: the subscription; status 201
     */
    public function store(SubscribeRequest $request): JsonResponse
    {
        return ApiResponse::fromResult($this->subscriptions->subscribe($request->user(), $request->validated('plan')), null, 201);
    }
}
