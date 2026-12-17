<?php

namespace App\Models;

use App\Models\Concerns\LogsBackofficeChanges;
use App\Support\Seo;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory, LogsBackofficeChanges, SoftDeletes;

    protected $fillable = [
        'category_id', 'name', 'slug', 'sku', 'short_description', 'description', 'unit',
        'meta_title', 'meta_description', 'meta_keywords', 'og_image', 'noindex',
        'base_price', 'purchase_price', 'mrp', 'moq', 'order_step', 'stock_qty', 'track_stock', 'is_stock_out', 'image', 'gallery',
        'is_active', 'is_featured', 'vendor_id', 'commission_percent', 'approval_status', 'rejection_reason', 'approved_at', 'approved_by',
    ];

    public const APPROVAL = ['approved' => 'অনুমোদিত', 'pending' => 'অনুমোদনের অপেক্ষায়', 'rejected' => 'বাতিল'];

    /** Fields whose change by a vendor sends the product back for approval (stock is not one). */
    public const REVIEW_FIELDS = ['name', 'category_id', 'short_description', 'description', 'unit', 'base_price', 'mrp', 'moq', 'order_step', 'image', 'gallery', 'commission_percent',
        'meta_title', 'meta_description', 'meta_keywords', 'og_image'];

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'purchase_price' => 'decimal:2',
            'mrp' => 'decimal:2',
            'moq' => 'integer',
            'order_step' => 'integer',
            'stock_qty' => 'integer',
            'track_stock' => 'boolean',
            'is_stock_out' => 'boolean',
            'gallery' => 'array',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'noindex' => 'boolean',
            'vendor_id' => 'integer',
            'commission_percent' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $m) {
            if (blank($m->slug)) {
                $base = Str::slug($m->name) ?: 'item';
                $slug = $base;
                $i = 2;
                while (static::withoutGlobalScopes()->where('slug', $slug)->whereKeyNot($m->getKey())->exists()) {
                    $slug = $base.'-'.$i++;
                }
                $m->slug = $slug;
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort')->orderBy('id');
    }

    public function activeVariants(): HasMany
    {
        return $this->variants()->where('is_active', true);
    }

    /** Products with variants must be ordered by variant. */
    public function hasVariants(): bool
    {
        return $this->relationLoaded('activeVariants') ? $this->activeVariants->isNotEmpty() : $this->activeVariants()->exists();
    }

    /** With variants, product stock is the sum of all variant stock. */
    public function syncVariantStock(): void
    {
        if ($this->variants()->exists()) {
            $this->stock_qty = (int) $this->variants()->sum('stock_qty');
            $this->saveQuietly();
        }
    }

    /**
     * Our cost for one unit, frozen on order lines for profit reports.
     * Vendor goods cost what we pay the vendor (price minus commission); our own goods use the
     * variant's purchase price, else the product's. Null when no purchase price was entered.
     */
    public function unitCost(?ProductVariant $variant, float $unitPrice): ?float
    {
        if ($this->vendor_id !== null) {
            return round($unitPrice * (100 - (float) ($this->commissionRate() ?? 0)) / 100, 2);
        }
        $cost = $variant?->purchase_price ?? $this->purchase_price;

        return $cost !== null ? (float) $cost : null;
    }

    /** Commission % on this product: its own rate, else the vendor's default. Null for Paikarinin's own products. */
    public function commissionRate(): ?float
    {
        if ($this->vendor_id === null) {
            return null;
        }

        return $this->commission_percent !== null ? (float) $this->commission_percent : $this->vendor?->commissionPercent();
    }

    /** Visible and orderable on the website/app: "ওয়েবসাইটে দেখাবে" on, approved, and its vendor (if any) is active. */
    public function isAvailable(): bool
    {
        return $this->is_active && $this->isSellableByStaff();
    }

    /** Admin/staff can still put it on an order or invoice even when it is hidden from the website. */
    public function isSellableByStaff(): bool
    {
        return $this->approval_status === 'approved'
            && ($this->vendor_id === null || $this->vendor?->isActive());
    }

    public function groupPrices(): HasMany
    {
        return $this->hasMany(ProductGroupPrice::class);
    }

    public function priceTiers(): HasMany
    {
        return $this->hasMany(ProductPriceTier::class)->orderBy('min_qty');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('products.is_active', true)->sellableByStaff();
    }

    /** Admin order/invoice picker: includes products hidden from the website. */
    public function scopeSellableByStaff(Builder $q): Builder
    {
        return $q->where('products.approval_status', 'approved')
            ->where(fn ($w) => $w->whereNull('products.vendor_id')->orWhereHas('vendor', fn ($v) => $v->where('status', 'active')));
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        if (blank($term)) {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%"));
    }

    public function inStock(): bool
    {
        return ! $this->is_stock_out && (! $this->track_stock || $this->stock_qty > 0);
    }

    /** Admin setting "স্টক ০ হলেও অর্ডার": orders are taken beyond stock (stock goes negative). */
    public static function backorderAllowed(): bool
    {
        return (bool) Settings::get('allow_backorder', true);
    }

    public function canOrder(?ProductVariant $variant = null): bool
    {
        if ($this->is_stock_out) {
            return false; // "Stock Out" switch: no orders at all
        }
        if (! $this->track_stock || self::backorderAllowed()) {
            return true;
        }

        return ($variant ? $variant->stock_qty : $this->stock_qty) > 0;
    }

    /** <title> on Google: the product's own SEO title, else the admin template. */
    public function seoTitle(): string
    {
        return filled($this->meta_title) ? trim($this->meta_title) : Seo::defaultProductTitle($this->name, $this->category?->name);
    }

    public function seoDescription(): string
    {
        return filled($this->meta_description) ? Seo::plain($this->meta_description, 300)
            : Seo::defaultProductDescription($this->name, $this->short_description, $this->description);
    }

    public function seoKeywords(): string
    {
        return filled($this->meta_keywords) ? $this->meta_keywords : Seo::defaultKeywords($this->name, $this->category?->name);
    }

    public function imageUrl(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }

    /** Main image first, then gallery; only files that exist on the public disk. */
    public function imagePaths(): array
    {
        return collect([$this->image, ...((array) $this->gallery)])
            ->filter(fn ($p) => is_string($p) && $p !== '')
            ->unique()
            ->filter(fn ($p) => Storage::disk('public')->exists($p))
            ->values()->all();
    }

    public function imageUrls(): array
    {
        return array_map(fn ($p) => Storage::disk('public')->url($p), $this->imagePaths());
    }
}
