<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ApplicationSettingItem extends Model
{
    protected $fillable = [
        'country_id',
        'type',
        'name',
        'code',
        'legacy_column',
        'legacy_date_column',
        'legacy_note_column',
        'has_date',
        'has_note',
        'sort_order',
        'is_active',
        'is_system',
    ];

    protected $casts = [
        'has_date' => 'boolean',
        'has_note' => 'boolean',
        'is_active' => 'boolean',
        'is_system' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $item) {
            if (empty($item->code)) {
                $item->code = Str::slug($item->name, '_');
            }
        });
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function statuses(): HasMany
    {
        return $this->hasMany(ApplicationItemStatus::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /**
     * Get active items applicable to a given country (global items + country-specific items).
     */
    public function scopeForCountry(Builder $query, ?int $countryId): Builder
    {
        return $query->where(function (Builder $q) use ($countryId) {
            $q->whereNull('country_id');
            if ($countryId) {
                $q->orWhere('country_id', $countryId);
            }
        });
    }
}
