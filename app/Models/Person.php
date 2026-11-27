<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Person extends Model
{
    use SoftDeletes;

    protected $fillable = ['full_name', 'phone', 'nin', 'created_by'];

    protected $hidden = ['nin'];

    protected function casts(): array
    {
        return ['nin' => 'encrypted'];
    }

    public function assessments(): HasMany { return $this->hasMany(Assessment::class); }
    public function latestAssessment(): HasOne { return $this->hasOne(Assessment::class)->latestOfMany(); }
    public function latestRatedAssessment(): HasOne { return $this->hasOne(Assessment::class)->ofMany(['id' => 'max'], fn ($query) => $query->whereNotNull('story_rating')); }
    public function pendingLegacyAssessment(): HasOne { return $this->hasOne(Assessment::class)->ofMany(['id' => 'max'], fn ($query) => $query->whereNull('legacy_verified_at')->whereHas('legacySource')); }
    public function distributionEvents(): BelongsToMany { return $this->belongsToMany(DistributionEvent::class)->withPivot('assigned_directly')->withTimestamps(); }
    public function mediaConsents(): HasMany { return $this->hasMany(MediaConsent::class); }
    public function therapyChild() { return $this->hasOne(TherapyChild::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    public function scopeMatchingSearch(Builder $query, string $search): Builder
    {
        $search = trim($search);
        if ($search === '') return $query;

        $words = preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY);

        return $query->where(function (Builder $matches) use ($words, $search) {
            $matches->where(function (Builder $names) use ($words) {
                foreach ($words as $word) $names->where('full_name', 'like', '%'.$word.'%');
            })->orWhere('phone', 'like', '%'.$search.'%');

            if (ctype_digit($search) && strlen($search) < 19) $matches->orWhere('id', $search);
        });
    }
}
