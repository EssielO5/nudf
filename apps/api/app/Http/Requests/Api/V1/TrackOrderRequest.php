<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Suivi d'une commande invitée (ticket #72, ADR-028).
 *
 * Le téléphone est dans le corps JSON, jamais en query string : il ne doit
 * pas entrer dans les journaux d'accès des proxies. La référence est
 * normalisée en majuscules par le service.
 */
class TrackOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $reference = $this->input('reference');
        $phone = $this->input('phone');

        $this->merge([
            'reference' => is_string($reference) ? trim($reference) : $reference,
            'phone' => is_string($phone) ? PhoneNumber::normalize($phone) : $phone,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'reference' => ['required', 'string', 'min:6', 'max:40', 'regex:/^[A-Za-z0-9-]+$/'],
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reference.required' => 'La référence de commande est obligatoire.',
            'reference.regex' => 'La référence de commande est invalide.',
            'phone.required' => 'Le téléphone est obligatoire.',
            'phone.regex' => 'Le téléphone doit être au format international, par exemple +229 01 23 45 67 89.',
        ];
    }
}
