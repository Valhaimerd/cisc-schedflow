<?php

namespace App\Scheduling\Tuki;

use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Temperature;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;

#[MaxTokens(240)]
#[Temperature(0)]
class PilotAgent implements Agent
{
    use Promptable;

    public function __construct(private bool $classify = false) {}

    public function instructions(): string
    {
        if ($this->classify) {
            return 'Classify this fictional scheduling utterance. Reply with one token: feasibility (checking only), move (explicit request), or clarify (ambiguous). Honor prohibitions. You cannot perform actions.';
        }

        return 'You are Tuki, a read-only assistant for a fictional registrar rehearsal. Answer the supplied question briefly using only the provided facts and current guide. If insufficient, say what is missing. Never claim to change a schedule, approve or publish. The application displays exact supporting records and citations with your answer.';
    }
}
