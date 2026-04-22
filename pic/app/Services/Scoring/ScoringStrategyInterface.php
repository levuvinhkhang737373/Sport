<?php

namespace App\Services\Scoring;

use App\Models\MatchEvent;
use App\Models\MatchProjection;

interface ScoringStrategyInterface
{
    public function applyEvent(MatchProjection $projection, MatchEvent $event): void;

    public function finalize(MatchProjection $projection): void;
}
