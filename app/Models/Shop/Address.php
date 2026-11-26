<?php

namespace App\Models\Shop;

use App\Enums\CountryCode;
use Database\Factories\Shop\AddressFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * Shared by customers and brands through `shop_addressables`; `full_address` is a generated column.
 *
 * @property CountryCode|null $country
 */
class Address extends Model
{
    /** @use HasFactory<AddressFactory> */
    use HasFactory;

    protected $table = 'shop_addresses';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['country' => CountryCode::class];
    }

    /** @return MorphToMany<Customer, $this> */
    public function customers(): MorphToMany
    {
        return $this->morphedByMany(Customer::class, 'addressable', 'shop_addressables');
    }

    /** @return MorphToMany<Brand, $this> */
    public function brands(): MorphToMany
    {
        return $this->morphedByMany(Brand::class, 'addressable', 'shop_addressables');
    }
}
