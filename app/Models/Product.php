<?php

namespace App\Models;

use App\Models\Concerns\HasAdminShopPreview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasAdminShopPreview, HasFactory, SoftDeletes;

    protected $attributes = [
        'robots' => 'index,follow',
    ];

    protected $fillable = [
        'category_id',
        'brand_id',
        'product_family_id',
        'product_plant_id',
        'product_template_id',
        'name',
        'slug',
        'short_description',
        'description',
        'price',
        'reference_price',
        'sale_price',
        'stock',
        'sku',
        'weight',
        'is_active',
        'admin_shop_preview',
        'is_featured',
        'is_not_for_sale',
        'views',
        'last_edited_by_user_id',
        'created_by_user_id',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'focus_keyword',
        'og_title',
        'og_description',
        'og_image',
        'canonical_url',
        'robots',
    ];

    protected static function booted(): void
    {
        static::saving(function (Product $product): void {
            if ($product->stock === null) {
                $product->stock = 0;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'reference_price' => 'integer',
            'sale_price' => 'integer',
            'stock' => 'integer',
            'weight' => 'integer',
            'is_active' => 'boolean',
            'admin_shop_preview' => 'boolean',
            'is_featured' => 'boolean',
            'is_not_for_sale' => 'boolean',
            'views' => 'integer',
        ];
    }

    public function isNotForSale(): bool
    {
        return (bool) $this->is_not_for_sale;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function lastEditedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_edited_by_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function productFamily(): BelongsTo
    {
        return $this->belongsTo(ProductFamily::class);
    }

    public function productPlant(): BelongsTo
    {
        return $this->belongsTo(ProductPlant::class);
    }

    public function productTemplate(): BelongsTo
    {
        return $this->belongsTo(ProductTemplate::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function attributes(): BelongsToMany
    {
        return $this->belongsToMany(Attribute::class, 'product_attributes')
            ->withPivot(['is_required', 'is_variation', 'position'])
            ->withTimestamps();
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(ShoppingCart::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ProductQuestion::class);
    }

    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeDiscountedOnShop(Builder $query): Builder
    {
        return $query
            ->where('price', '>', 0)
            ->whereNotNull('sale_price')
            ->whereColumn('sale_price', '<', 'price');
    }

    public function getEffectivePriceAttribute(): int
    {
        if ($this->sale_price !== null && $this->sale_price < $this->price) {
            return (int) $this->sale_price;
        }

        return (int) $this->price;
    }

    public function getPrimaryImagePathAttribute(): ?string
    {
        $primary = $this->images->firstWhere('is_primary', true)
            ?? $this->images->first();

        return $primary?->image;
    }

    public function hasDiscount(): bool
    {
        return $this->sale_price !== null && $this->sale_price < $this->price;
    }
}
