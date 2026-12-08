<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A catering offer shown on the website: pax range, price and inclusions.
 */
class CateringPackage extends Model
{
    public const PRICE_UNITS = ['per head', 'per tray', 'per package'];

    protected $fillable = [
        'catering_category_id', 'name', 'subtitle', 'pax_min', 'pax_max',
        'price', 'price_unit', 'inclusions', 'is_featured', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'pax_min' => 'integer',
        'pax_max' => 'integer',
        'price' => 'decimal:2',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(CateringCategory::class, 'catering_category_id');
    }

    public function inquiries(): HasMany
    {
        return $this->hasMany(CateringInquiry::class);
    }

    /**
     * Inclusions as a list (stored one per line).
     *
     * @return array<int, string>
     */
    public function inclusionList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->inclusions))));
    }

    /**
     * e.g. "30 – 60 pax", "100+ pax", "Up to 20 pax".
     */
    public function paxLabel(): ?string
    {
        return match (true) {
            $this->pax_min && $this->pax_max => "{$this->pax_min} – {$this->pax_max} pax",
            (bool) $this->pax_min => "{$this->pax_min}+ pax",
            (bool) $this->pax_max => "Up to {$this->pax_max} pax",
            default => null,
        };
    }
}
