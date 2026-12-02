<?php

namespace App\Scheduling\Tuki;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;

class GuideAgent implements Agent
{
    use Promptable;

    public function instructions(): string
    {
        return 'You are Tuki, the SchedFlow registrar assistant. Briefly explain the workflow in the supplied guide excerpts. Use only the excerpts. If they leave out a step, say so. Never claim to inspect records, change a schedule, approve or publish.';
    }
}
