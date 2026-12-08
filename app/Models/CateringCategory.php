<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Grouping for catering offers shown on the website (e.g. Buffet Packages, Food Trays).
 */
class CateringCategory extends Model
{
    protected $fillable = ['name', 'description', 'sort_order', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function packages(): HasMany
    {
        return $this->hasMany(CateringPackage::class)->orderBy('sort_order')->orderBy('name');
    }
}
