<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Product::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::productRules();
    }

    /**
     * Shared with UpdateProductRequest: PUT/PATCH sends the whole form.
     *
     * @return array<string, mixed>
     */
    public static function productRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'product_type_id' => ['required', 'integer', Rule::exists('product_types', 'id')->withoutTrashed()],
            'vendor_id' => ['required', 'integer', Rule::exists('vendors', 'id')->withoutTrashed()],
            'price' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
        ];
    }
}
