<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // otorisasi dilakukan di controller lewat Policy
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'venue_name' => ['sometimes', 'string', 'max:150'],
            'city' => ['sometimes', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['sometimes', 'date', 'after:now'],
            'sales_start_at' => ['nullable', 'date'],
            'sales_end_at' => array_merge(
                ['nullable', 'date', 'required_with:sales_start_at'],
                $this->filled('sales_start_at') ? ['after:sales_start_at'] : [],
                $this->filled('starts_at') ? ['before_or_equal:starts_at'] : [],
            ),
        ];
    }
}
