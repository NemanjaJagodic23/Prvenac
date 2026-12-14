<?php

namespace App\Services;

use App\Exceptions\ServiceException;
use App\Models\Ad;
use App\Repositories\AdRepository;
use App\Repositories\PaymentRepository;
use App\Support\ServiceResult;

/**
 * Plans, payment and free activation of ads.
 */
class AdPaymentService
{
    public function __construct(
        private readonly AdRepository $ads,
        private readonly PaymentRepository $payments,
    ) {
    }

    /**
     * Listing plans with current prices, promo status and the free launch period.
     *
     * @return array{plans: list<array<string, mixed>>, promo: array<string, mixed>, free_launch: array<string, mixed>, currency: string}
     */
    public function plans(): array
    {
        $isPromo      = Ad::isPromoActive();
        $isFreeLaunch = Ad::isFreeLaunchActive();

        $plans = [];
        foreach (Ad::PLANS as $key => $plan) {
            $plans[] = [
                'key'             => $key,
                'label'           => __($plan['label']),
                'months'          => $plan['months'],
                'base_price'      => $plan['price'],
                'price'           => Ad::effectivePrice($key),
                'sponsored_price' => Ad::effectivePrice($key, true),
            ];
        }

        return [
            'plans' => $plans,
            'promo' => [
                'active'   => $isPromo,
                'ends_at'  => $isPromo ? Ad::promoEndsAt()->toIso8601String() : null,
                'last_day' => $isPromo ? Ad::promoEndsAt()->subDay()->toDateString() : null,
            ],
            'free_launch' => [
                'active'   => $isFreeLaunch,
                'months'   => Ad::FREE_LAUNCH_MONTHS,
                'ends_at'  => $isFreeLaunch ? Ad::freeLaunchEndsAt()->toIso8601String() : null,
                'last_day' => $isFreeLaunch ? Ad::freeLaunchEndsAt()->subDay()->toDateString() : null,
            ],
            'currency' => 'RSD',
        ];
    }

    /**
     * Stops the request if payments are not available.
     * A real payment system is not connected yet — without simulation the ad must not be activated for free.
     *
     * @return void
     *
     * @throws ServiceException  503
     */
    private function ensureAvailable(): void
    {
        if (!config('payments.simulate')) {
            throw new ServiceException(__('Online payment is currently unavailable.'), 503);
        }
    }

    /**
     * Activates (or extends) an approved ad for the plan and records the payment.
     *
     * Activation and the payment record are one unit: either both are saved or neither.
     * The ad row is locked (SELECT ... FOR UPDATE) so that two concurrent payments
     * are applied one after the other: the second one waits and extends from the
     * paid_until the first one saved, instead of both starting from the same old value.
     *
     * @param  Ad  $ad
     * @param  array{plan: string, sponsored?: bool|null}  $data  validated request data
     * @return ServiceResult  data: the updated ad
     *
     * @throws ServiceException  503 if payments are unavailable, 422 if the ad is not approved
     */
    public function pay(Ad $ad, array $data): ServiceResult
    {
        $this->ensureAvailable();

        $planKey   = $data['plan'];
        $sponsored = (bool) ($data['sponsored'] ?? false);
        $months = Ad::PLANS[$planKey]['months'];
        $amount = Ad::effectivePrice($planKey, $sponsored);

        $paid = $this->ads->withLock($ad, function (Ad $locked) use ($planKey, $months, $sponsored, $amount) {
            // Same check as in activateFree: only an approved ad can be paid for (neither pending nor rejected).
            // Checked on the locked row, so a status change made in the meantime is taken into account.
            if ($locked->status !== Ad::STATUS_APPROVED) {
                return false;
            }

            $startsAt = $locked->isActive() ? $locked->paid_until : now();
            $locked->paid_until = $startsAt->copy()->addMonths($months);

            // If sponsored — extend sponsored_until as well
            if ($sponsored) {
                $sponsorStart = $locked->isSponsored() ? $locked->sponsored_until : now();
                $locked->sponsored_until = $sponsorStart->copy()->addMonths($months);
            }

            $this->ads->save($locked);

            $this->payments->create([
                'user_id'   => $locked->user_id,
                'ad_id'     => $locked->id,
                'plan'      => $planKey,
                'amount'    => $amount,
                'sponsored' => $sponsored,
                'paid_at'   => now(),
            ]);

            return true;
        });

        if (!$paid) {
            throw new ServiceException(__('The listing must be approved before payment.'), 422);
        }

        return new ServiceResult(
            $this->ads->freshForOwner($ad),
            $sponsored ? __('The listing has been activated as sponsored.') : __('The listing has been activated.'),
        );
    }

    /**
     * Free activation of an ad during the launch period.
     *
     * The free launch applies once per AD (not per user): every venue/band is
     * a separate ad that goes through moderation, and the launch offer says "all new listings".
     * Usage is stored in ads.free_launch_used_at (not in payments, so 0 RSD does not count as revenue).
     * Locking the row prevents two concurrent requests from both passing the check.
     *
     * @param  Ad  $ad
     * @return ServiceResult  data: the updated ad
     *
     * @throws ServiceException  422 if the period is over, the ad is not approved or the activation was already used
     */
    public function activateFree(Ad $ad): ServiceResult
    {
        if (!Ad::isFreeLaunchActive()) {
            throw new ServiceException(__('The free period has ended.'), 422);
        }

        if ($ad->status !== Ad::STATUS_APPROVED) {
            throw new ServiceException(__('The listing has not been approved yet.'), 422);
        }

        $alreadyUsed = $this->ads->withLock($ad, function (Ad $locked) {
            if ($locked->free_launch_used_at !== null) {
                return true;
            }

            $startsAt = $locked->isActive() ? $locked->paid_until : now();
            $locked->paid_until = $startsAt->copy()->addMonths(Ad::FREE_LAUNCH_MONTHS);
            $locked->free_launch_used_at = now();
            $this->ads->save($locked);

            return false;
        });

        if ($alreadyUsed) {
            throw new ServiceException(__('The free activation has already been used for this listing.'), 422);
        }

        return new ServiceResult(
            $this->ads->freshForOwner($ad),
            __('The listing has been activated for free for :months months.', ['months' => Ad::FREE_LAUNCH_MONTHS]),
        );
    }
}
