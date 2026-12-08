<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Menu extends Model
{
    protected $fillable = ['branch_id', 'category_id', 'menu_category_id', 'name', 'menu_description', 'no_ingredients', 'selling_price', 'image', 'category', 'created_by'];

    protected $casts = [
        'selling_price' => 'decimal:2',
        'no_ingredients' => 'boolean',
    ];

    /** Dish photos are uploaded to the CDN disk, in storage/menu/. */
    public const IMAGE_DISK = 'cdn';

    public const IMAGE_DIRECTORY = 'menu';

    /**
     * Public URL of the dish photo: the CDN URL that is stored for photos, or,
     * for older uploads, a path on the public disk.
     */
    public function getImageUrlAttribute(): ?string
    {
        if (! $this->image) {
            return null;
        }

        if (Str::startsWith($this->image, ['http://', 'https://'])) {
            return $this->image;
        }

        return asset('storage/'.ltrim($this->image, '/'));
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function itemCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function menuCategory(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class);
    }

    /**
     * Inventory items (ingredients) required per unit of this menu item.
     */
    public function items(): BelongsToMany
    {
        return $this->belongsToMany(Item::class, 'menu_inventory')
            ->withPivot('quantity_required')
            ->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Compute the COGS per single unit of this menu item.
     */
    public function computeUnitCost(): float
    {
        $cost = 0.0;
        foreach ($this->items as $item) {
            $cost += (float) ($item->unit_price ?? 0) * (float) $item->pivot->quantity_required;
        }
        return $cost;
    }

    public function getCategoryLabelAttribute(): string
    {
        return $this->itemCategory?->name 
            ? ($this->itemCategory->location?->name . ' > ' . $this->itemCategory->name)
            : (string) $this->category;
    }
}