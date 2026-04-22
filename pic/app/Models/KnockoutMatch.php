<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class KnockoutMatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'tournament_id',
        'stage',
        'match_key',
        'slot_no',
        'team1_id',
        'team2_id',
        'score1',
        'score2',
        'winner_team_id',
        'lock_version',
    ];

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function team1(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team1_id');
    }

    public function team2(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team2_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'winner_team_id');
    }

    public function events(): MorphMany
    {
        return $this->morphMany(MatchEvent::class, 'matchable');
    }

    public function projection(): MorphOne
    {
        return $this->morphOne(MatchProjection::class, 'matchable');
    }
}
