<?php

namespace App\Http\Requests\Traveler;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('expenses', $this->route('trip'));
    }

    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:255'],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'category' => ['required', Rule::in(array_keys(config('expenses.categories')))],
            'currency' => ['required', Rule::in(array_keys(config('expenses.currencies')))],
            'amount' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/D'],
            'paid_by_member_id' => ['required', 'integer', 'min:0'],
            'split_members' => ['required', 'array', 'min:1', 'max:50'],
            'split_members.*' => ['required', 'integer', 'min:0', 'distinct'],
            'request_key' => [$this->isMethod('POST') ? 'required' : 'nullable', 'uuid'],
            'revision' => [$this->isMethod('PATCH') ? 'required' : 'nullable', 'integer', 'min:1'],
        ];
    }
}
