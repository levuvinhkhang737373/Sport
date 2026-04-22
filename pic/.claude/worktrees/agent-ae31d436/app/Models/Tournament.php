<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tournament extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'knockout_locked_at',
    ];

    protected function casts(): array
    {
        return [
            'knockout_locked_at' => 'datetime',
        ];
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    public function groupMatches(): HasMany
    {
        return $this->hasMany(GroupMatch::class);
    }

    public function knockoutMatches(): HasMany
    {
        return $this->hasMany(KnockoutMatch::class);
    }
}
