<?php

namespace App\Http\Requests;

use App\Models\Vendor;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT/PATCH replaces the editable fields: clients send the whole form.
 */
class UpdateVendorRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Vendor $vendor */
        $vendor = $this->route('vendor');

        return $this->user()?->can('update', $vendor) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:30'],
        ];
    }
}
