<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MatchEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'tournament_id',
        'matchable_type',
        'matchable_id',
        'sequence_no',
        'event_type',
        'team_id',
        'player_id',
        'actor_user_id',
        'match_period',
        'base_minute',
        'stoppage_minute',
        'decision_status',
        'metadata',
        'voided_by_event_id',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function matchable(): MorphTo
    {
        return $this->morphTo();
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'voided_by_event_id');
    }
}
