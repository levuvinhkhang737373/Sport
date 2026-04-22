<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MatchProjection extends Model
{
    use HasFactory;

    protected $fillable = [
        'tournament_id',
        'matchable_type',
        'matchable_id',
        'status',
        'score1',
        'score2',
        'et_score1',
        'et_score2',
        'pen_score1',
        'pen_score2',
        'winner_team_id',
        'result_type',
        'version',
        'cards_summary',
        'state_snapshot',
    ];

    protected $casts = [
        'cards_summary' => 'array',
        'state_snapshot' => 'array',
    ];

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function matchable(): MorphTo
    {
        return $this->morphTo();
    }

    public function winnerTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'winner_team_id');
    }
}
