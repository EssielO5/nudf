<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Soumission d'une fiche restaurant (ticket #60, ADR-027).
 *
 * Le propriétaire et le statut ne viennent jamais du client : le contrôleur
 * les pose côté serveur. La localisation est facultative mais les deux
 * coordonnées vont ensemble (même règle que la liste publique).
 */
class SubmitRestaurantOnboardingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $trimmed = [];

        foreach (['name', 'description', 'address', 'city', 'cuisine_type'] as $field) {
            $value = $this->input($field);
            $trimmed[$field] = is_string($value) ? trim($value) : $value;
        }

        $email = $this->input('email');
        $trimmed['email'] = is_string($email) ? mb_strtolower(trim($email)) : $email;

        $phone = $this->input('phone');
        $trimmed['phone'] = is_string($phone) ? PhoneNumber::normalize($phone) : $phone;

        $priceRange = $this->input('price_range');
        $trimmed['price_range'] = is_int($priceRange) ? (string) $priceRange : $priceRange;

        $this->merge($trimmed);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:180'],
            'address' => ['required', 'string', 'min:5', 'max:255'],
            'city' => ['required', 'string', 'min:2', 'max:120'],
            'cuisine_type' => ['required', 'string', 'min:2', 'max:80'],
            'price_range' => ['nullable', Rule::in(['1', '2', '3', '4'])],
            // Les photos se gèrent après la création, par les routes dédiées.
            'cover_image' => ['prohibited'],
            'logo' => ['prohibited'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            // Champs serveur : une tentative de les imposer est refusée plutôt
            // que silencieusement ignorée.
            'owner_id' => ['prohibited'],
            'slug' => ['prohibited'],
            'country' => ['prohibited'],
            'is_active' => ['prohibited'],
            'is_verified' => ['prohibited'],
            'is_demo' => ['prohibited'],
            'onboarding_status' => ['prohibited'],
            'onboarding_reason' => ['prohibited'],
            'onboarding_reviewed_at' => ['prohibited'],
            'onboarding_reviewed_by' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Le nom du restaurant est obligatoire.',
            'name.min' => 'Le nom du restaurant doit contenir au moins 2 caractères.',
            'name.max' => 'Le nom du restaurant ne peut pas dépasser 180 caractères.',
            'description.max' => 'La description ne peut pas dépasser 2000 caractères.',
            'phone.required' => 'Le téléphone du restaurant est obligatoire.',
            'phone.regex' => 'Le téléphone doit être au format international, par exemple +229 01 23 45 67 89.',
            'email.email' => 'L\'adresse e-mail est invalide.',
            'email.max' => 'L\'adresse e-mail ne peut pas dépasser 180 caractères.',
            'address.required' => 'L\'adresse est obligatoire.',
            'address.min' => 'L\'adresse doit contenir au moins 5 caractères.',
            'address.max' => 'L\'adresse ne peut pas dépasser 255 caractères.',
            'city.required' => 'La ville est obligatoire.',
            'city.min' => 'La ville doit contenir au moins 2 caractères.',
            'city.max' => 'La ville ne peut pas dépasser 120 caractères.',
            'cuisine_type.required' => 'Le type de cuisine est obligatoire.',
            'cuisine_type.min' => 'Le type de cuisine doit contenir au moins 2 caractères.',
            'cuisine_type.max' => 'Le type de cuisine ne peut pas dépasser 80 caractères.',
            'price_range.in' => 'La fourchette de prix doit valoir 1, 2, 3 ou 4.',
            'cover_image.prohibited' => 'La photo de couverture se gère par la route dédiée.',
            'logo.prohibited' => 'Le logo se gère par la route dédiée.',
            'lat.between' => 'La latitude doit être comprise entre -90 et 90.',
            'lng.between' => 'La longitude doit être comprise entre -180 et 180.',
            'lat.required_with' => 'La latitude et la longitude vont ensemble.',
            'lng.required_with' => 'La latitude et la longitude vont ensemble.',
            'owner_id.prohibited' => 'Le propriétaire est déterminé par le serveur.',
            'slug.prohibited' => 'Le slug est déterminé par le serveur.',
            'country.prohibited' => 'Le pays est déterminé par le serveur.',
            'is_active.prohibited' => 'L\'état de publication est déterminé par le serveur.',
            'is_verified.prohibited' => 'La vérification est déterminée par le serveur.',
            'is_demo.prohibited' => 'Le statut de démonstration est déterminé par le serveur.',
            'onboarding_status.prohibited' => 'Le statut est déterminé par le serveur.',
            'onboarding_reason.prohibited' => 'Le motif est déterminé par le serveur.',
            'onboarding_reviewed_at.prohibited' => 'La date de décision est déterminée par le serveur.',
            'onboarding_reviewed_by.prohibited' => 'Le décideur est déterminé par le serveur.',
        ];
    }
}
