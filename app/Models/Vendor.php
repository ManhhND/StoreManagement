<?php

namespace App\Models;

use App\Models\Concerns\Searchable;
use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property string|null $address
 * @property string|null $phone
 */
class Vendor extends Model
{
    /** @use HasFactory<VendorFactory> */
    use HasFactory, Searchable, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'address',
        'phone',
    ];

    /**
     * Active (not soft-deleted) products of this vendor.
     *
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
