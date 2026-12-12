<?php

namespace App\Http\Requests;

use App\Models\ProductType;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT/PATCH replaces the editable fields: clients send the whole form.
 */
class UpdateProductTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var ProductType $productType */
        $productType = $this->route('product_type');

        return $this->user()?->can('update', $productType) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
