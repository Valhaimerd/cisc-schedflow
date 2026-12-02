<?php

namespace App\Scheduling\Tuki;

class PendingReviewState
{
    public function exists(string $owner): bool
    {
        $proposals = app(Proposals::class);

        return $proposals->available() && $proposals->pending($owner) !== null;
    }
}
