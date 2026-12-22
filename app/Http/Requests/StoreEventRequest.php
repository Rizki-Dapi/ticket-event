<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreEventRequest extends FormRequest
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
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'venue_name' => ['required', 'string', 'max:150'],
            'city' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['required', 'date', 'after:now'],
            'sales_start_at' => ['nullable', 'date'],
            'sales_end_at' => array_merge(
                ['nullable', 'date', 'required_with:sales_start_at', 'before_or_equal:starts_at'],
                $this->filled('sales_start_at') ? ['after:sales_start_at'] : [],
            ),
            'ticket_types' => ['sometimes', 'array', 'max:10'],
            'ticket_types.*.name' => ['required', 'string', 'max:100'],
            'ticket_types.*.price' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'ticket_types.*.quota' => ['required', 'integer', 'min:1', 'max:1000000'],
            'ticket_types.*.max_per_order' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ];
    }
}
