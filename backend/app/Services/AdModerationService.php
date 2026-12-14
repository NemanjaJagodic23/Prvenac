<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\User;
use App\Notifications\AdApproved;
use App\Notifications\AdRejected;
use App\Repositories\AdRepository;
use App\Support\ServiceResult;

/**
 * Moderation of ads: the admin queue, approving and rejecting, and sending
 * an edited ad back for review.
 */
class AdModerationService
{
    public function __construct(private readonly AdRepository $ads)
    {
    }

    /**
     * Ads for the moderation queue with the number of ads in each status.
     *
     * @param  array<string, mixed>  $query  status (default pending; "all" or any unknown value = every status),
     *                                       search, type, per_page (5–100, default 20)
     * @return ServiceResult  data: paginator of ads with owner, media and pricing rules; meta.counts: { pending, approved, rejected }
     */
    public function queue(array $query): ServiceResult
    {
        $status = (string) ($query['status'] ?? Ad::STATUS_PENDING);

        $page = $this->ads->paginateForModeration([
            'status' => array_key_exists($status, Ad::STATUSES) ? $status : null,
            'search' => trim((string) ($query['search'] ?? '')),
            'type'   => ($query['type'] ?? null) ?: null,
        ], min(100, max(5, (int) ($query['per_page'] ?? 20))));

        return new ServiceResult($page, null, [
            'counts' => [
                'pending'  => $this->ads->countByStatus(Ad::STATUS_PENDING),
                'approved' => $this->ads->countByStatus(Ad::STATUS_APPROVED),
                'rejected' => $this->ads->countByStatus(Ad::STATUS_REJECTED),
            ],
        ]);
    }

    /**
     * Approves the ad, gives back the paid time lost while it waited for moderation
     * and emails the owner if the status actually changed (not on a repeated click).
     *
     * @param  Ad  $ad
     * @param  User  $admin
     * @return ServiceResult  data: { id, status }
     */
    public function approve(Ad $ad, User $admin): ServiceResult
    {
        $wasApproved = $ad->status === Ad::STATUS_APPROVED;

        $ad->forceFill([
            'status'           => Ad::STATUS_APPROVED,
            'rejection_reason' => null,
            'moderated_at'     => now(),
            'moderated_by'     => $admin->id,
        ]);
        // Give back the paid time lost while an edited active ad was waiting for approval
        $ad->resumeAfterModeration();
        $this->ads->save($ad);

        if (!$wasApproved) {
            $ad->user?->notify(new AdApproved($ad));
        }

        return new ServiceResult(['id' => $ad->id, 'status' => $ad->status], __('The listing has been approved.'));
    }

    /**
     * Rejects the ad and emails the owner the reason.
     *
     * @param  Ad  $ad
     * @param  User  $admin
     * @param  string  $reason
     * @return ServiceResult  data: { id, status }
     */
    public function reject(Ad $ad, User $admin, string $reason): ServiceResult
    {
        $ad->forceFill([
            'status'           => Ad::STATUS_REJECTED,
            'rejection_reason' => $reason,
            'moderated_at'     => now(),
            'moderated_by'     => $admin->id,
        ]);
        $this->ads->save($ad);

        $ad->user?->notify(new AdRejected($ad, $reason));

        return new ServiceResult(['id' => $ad->id, 'status' => $ad->status], __('The listing has been rejected.'));
    }

    /**
     * Sends an approved ad back to moderation after a content change. Until an administrator
     * approves it again, the ad is not public (the old version is not shown publicly either).
     *
     * @param  Ad  $ad
     * @return bool  true if the status was changed
     */
    public function sendBackToModeration(Ad $ad): bool
    {
        if ($ad->status !== Ad::STATUS_APPROVED) {
            return false;
        }

        $ad->forceFill([
            'status'           => Ad::STATUS_PENDING,
            'rejection_reason' => null,
            'moderated_at'     => null,
            'moderated_by'     => null,
            // Paid time must not run while the ad is waiting: the moment it was taken down is stored,
            // but only for an ad that was active at the time (an inactive one has nothing to lose)
            'moderation_paused_at' => $ad->isActive() ? now() : null,
        ]);
        $this->ads->save($ad);

        return true;
    }
}
