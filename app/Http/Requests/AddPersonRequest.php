<?php

namespace App\Http\Requests;

use App\Support\Family;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddPersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->canHost();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'nickname' => ['nullable', 'string', 'max:80'],
            'name_note' => ['nullable', 'string', 'max:40'],
            'maiden_name' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('people', 'email'), Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:40'],
            'birth_date' => ['nullable', 'date', 'before:tomorrow'],
            'deceased' => ['boolean'],
            'death_year' => ['nullable', 'integer', 'min:1500', 'max:'.now()->year],
            'household' => ['required', Rule::in(['none', 'existing', 'new'])],
            'household_id' => ['nullable', 'required_if:household,existing', 'integer', 'exists:households,id'],
            'household_name' => ['nullable', 'required_if:household,new', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:80'],
            'state' => ['nullable', 'string', 'max:40'],
            'relative_id' => ['nullable', 'integer', 'exists:people,id'],
            'relation' => ['nullable', 'required_with:relative_id', Rule::in(Family::RELATIONS)],
            'also' => ['array'],
            'also.*.relative_id' => ['required', 'integer'],
            'also.*.relation' => ['required', Rule::in(Family::RELATIONS)],
            'tribes' => ['array'],
            'tribes.*' => ['integer', 'exists:tribes,id'],
            'login' => ['boolean'],
            'send_link' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.required' => 'A first name is needed.',
            'email.unique' => 'Someone on the site already has that email.',
            'household_id.required_if' => 'Pick their household.',
            'household_name.required_if' => 'Name the new household, like “The Ettingers (Springfield)”.',
            'relation.required_with' => 'Say how they’re related.',
        ];
    }
}
