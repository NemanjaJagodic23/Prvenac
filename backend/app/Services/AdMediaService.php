<?php

namespace App\Services;

use App\Exceptions\ServiceException;
use App\Models\Ad;
use App\Models\AdMedia;
use App\Repositories\AdMediaRepository;
use App\Support\ServiceResult;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Images and video of an ad: limits, formats, storage on the public disk.
 * Any change to the files of an approved ad sends it back to moderation.
 */
class AdMediaService
{
    public function __construct(
        private readonly AdMediaRepository $media,
        private readonly AdModerationService $moderation,
    ) {
    }

    /**
     * Checks the limits and the format, stores the file and adds it to the end of the gallery.
     *
     * @param  Ad  $ad
     * @param  UploadedFile  $file
     * @param  string  $type  image|video
     * @return ServiceResult  data: the new media; meta.requires_moderation: whether the ad was sent back to moderation
     *
     * @throws ValidationException  too many files, wrong format or too large
     */
    public function upload(Ad $ad, UploadedFile $file, string $type): ServiceResult
    {
        if ($type === 'image') {
            if ($this->media->countOfType($ad, 'image') >= AdMedia::MAX_IMAGES) {
                throw ValidationException::withMessages(['file' => __('A maximum of :max images is allowed.', ['max' => AdMedia::MAX_IMAGES])]);
            }
            Validator::make(['file' => $file], [
                'file' => ['bail', 'image', 'mimes:' . implode(',', AdMedia::IMAGE_MIMES), 'max:' . AdMedia::IMAGE_MAX_KB],
            ], [
                'file.image' => __('The file is not a valid image. Allowed formats: JPG, PNG, WEBP.'),
                'file.mimes' => __('Allowed formats: JPG, PNG, WEBP.'),
                'file.max'   => __('The image is larger than :size MB.', ['size' => AdMedia::IMAGE_MAX_KB / 1024]),
            ])->validate();
        } else {
            if ($this->media->countOfType($ad, 'video') >= AdMedia::MAX_VIDEOS) {
                throw ValidationException::withMessages(['file' => __('Only :max video is allowed.', ['max' => AdMedia::MAX_VIDEOS])]);
            }
            Validator::make(['file' => $file], [
                'file' => ['bail', 'mimetypes:' . implode(',', AdMedia::VIDEO_MIMETYPES), 'max:' . AdMedia::VIDEO_MAX_KB],
            ], [
                'file.mimetypes' => __('Allowed formats: MP4, WEBM, MOV.'),
                'file.max'       => __('The video is larger than :size MB.', ['size' => AdMedia::VIDEO_MAX_KB / 1024]),
            ])->validate();
        }

        $path  = $file->store("ads/{$ad->id}", 'public');
        $media = $this->media->append($ad, $type, $path);

        // A new image/video on an approved ad requires approval again
        $sentToModeration = $this->moderation->sendBackToModeration($ad);

        return new ServiceResult($media, null, ['requires_moderation' => $sentToModeration]);
    }

    /**
     * Deletes the file from the disk and the database.
     *
     * @param  Ad  $ad
     * @param  AdMedia  $media
     * @return ServiceResult  message; meta.requires_moderation: whether the ad was sent back to moderation
     *
     * @throws ServiceException  404 if the file belongs to another ad
     */
    public function delete(Ad $ad, AdMedia $media): ServiceResult
    {
        // The file must belong to this very ad — otherwise someone could use their own ad
        // to delete another user's image (DELETE /ads/{mine}/media/{theirs})
        if ($media->ad_id !== $ad->id) {
            throw new ServiceException(__('File not found.'), 404);
        }

        Storage::disk('public')->delete($media->path);
        $this->media->delete($media);

        // Removing an image/video changes the public content — the ad goes back for approval
        $sentToModeration = $this->moderation->sendBackToModeration($ad);

        return new ServiceResult(
            null,
            $sentToModeration
                ? __('The file has been deleted. The listing is awaiting administrator approval again.')
                : __('The file has been deleted.'),
            ['requires_moderation' => $sentToModeration],
        );
    }
}
