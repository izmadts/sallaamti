<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\ValidPhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'nullable',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'phone' => [
                'nullable',
                'string',
                'max:20',
                new ValidPhoneNumber(),
                Rule::unique(User::class)->ignore($this->user()->id),
                new \App\Rules\PhoneNotTaken($this->user()->id),
            ],
            'gender' => ['nullable', 'in:male,female'],
            'city' => ['nullable', 'string', 'max:100'],
            'whatsapp_notify_opt_in' => ['nullable', 'boolean'],
            'username' => [
                'nullable', 'string', 'max:50', 'alpha_dash',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'public_bio' => ['nullable', 'string', 'max:300'],
        ];
    }
}
