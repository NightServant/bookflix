<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The "Publish on Bookflix" form. The rules are in the order of the fields: the first one that fails gets the focus.
 */
class StoreCreatorApplicationRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'works' => ['required', 'string', 'max:5000'],
            'links' => ['nullable', 'string', 'max:2000'],
            'rights_held' => ['required', 'string', 'max:5000'],
            'confirm' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('Enter your name.'),
            'email.required' => __('Enter your email address.'),
            'email.email' => __('Enter an email address like name@example.com.'),
            'works.required' => __('Tell us about your work.'),
            'rights_held.required' => __('Tell us which rights you hold.'),
            'confirm.accepted' => __('Confirm that you hold the rights.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('name'),
            'email' => __('email address'),
            'works' => __('description of your work'),
            'links' => __('list of links'),
            'rights_held' => __('description of your rights'),
        ];
    }
}
