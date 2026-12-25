<?php

namespace App\Services\SocialPublishing\Contracts;

use App\Models\SocialAccount;
use App\Models\SocialPostDispatch;

// Platforms that publish through an uploaded "container" (Instagram,
// Threads). The container id is saved on the dispatch, so a later check or
// an admin retry carries on with the same upload and never posts twice.
//
// Returns ['success' => bool, 'external_id' => ?string, 'error' => ?string,
// 'pending' => bool]. pending = the platform is still processing the media;
// the job checks again a minute later.
interface ResumableSocialPublisher
{
    public function publishDispatch(SocialPostDispatch $dispatch, SocialAccount $account): array;
}
