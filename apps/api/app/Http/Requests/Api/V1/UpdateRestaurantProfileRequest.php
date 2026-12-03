<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Mise à jour de la fiche et des horaires (ticket #61).
 *
 * Le propriétaire, le slug, le statut d'onboarding et les drapeaux serveur ne
 * viennent jamais du client. L'objet `opening_hours` garde le format JSONB
 * d'ADR-004 §4 : une entrée par jour, une plage `open`/`close`, ou deux bornes
 * nulles pour une fermeture complète.
 */
class UpdateRestaurantProfileRequest extends FormRequest
{
    /**
     * Ordre d'affichage et clés acceptées dans `opening_hours`.
     *
     * @var list<string>
     */
    private const DAYS = [
        'lundi',
        'mardi',
        'mercredi',
        'jeudi',
        'vendredi',
        'samedi',
        'dimanche',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $trimmed = [];

        foreach (['name', 'description', 'address', 'city', 'cuisine_type'] as $field) {
            if (! $this->has($field)) {
                continue;
            }

            $value = $this->input($field);
            $trimmed[$field] = is_string($value) ? trim($value) : $value;
        }

        if ($this->has('email')) {
            $email = $this->input('email');
            $trimmed['email'] = is_string($email) ? mb_strtolower(trim($email)) : $email;
        }

        if ($this->has('phone')) {
            $phone = $this->input('phone');
            $trimmed['phone'] = is_string($phone) ? PhoneNumber::normalize($phone) : $phone;
        }

        if ($this->has('price_range')) {
            $priceRange = $this->input('price_range');
            $trimmed['price_range'] = is_int($priceRange) ? (string) $priceRange : $priceRange;
        }

        $this->merge($trimmed);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:180'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'phone' => ['sometimes', 'required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'email' => ['sometimes', 'nullable', 'string', 'email:rfc', 'max:180'],
            'address' => ['sometimes', 'required', 'string', 'min:5', 'max:255'],
            'city' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'cuisine_type' => ['sometimes', 'required', 'string', 'min:2', 'max:80'],
            'price_range' => ['sometimes', 'nullable', Rule::in(['1', '2', '3', '4'])],
            'delivery_fee' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            // Les photos ont leurs propres routes multipart (ticket #63).
            'cover_image' => ['prohibited'],
            'logo' => ['prohibited'],
            'opening_hours' => [
                'sometimes',
                'required',
                'array:'.implode(',', self::DAYS),
            ],
            // Champs serveur : une tentative de les imposer est refusée plutôt
            // que silencieusement ignorée (même règle que l'onboarding #60).
            'id' => ['prohibited'],
            'restaurant_id' => ['prohibited'],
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
            // Ticket #67 : la position passe par `lat` et `lng`, ensemble.
            // Deux valeurs nulles retirent la position. `location` brut reste
            // refusé. Suivi #68 : pas de re-modération au changement.
            'location' => ['prohibited'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'created_at' => ['prohibited'],
            'updated_at' => ['prohibited'],
        ];

        foreach (self::DAYS as $day) {
            // `sometimes` évite d'exiger les sept jours quand la requête ne
            // touche qu'un autre champ : `after()` ne vérifie les jours que si
            // `opening_hours` est réellement envoyé.
            $rules["opening_hours.$day"] = ['sometimes', 'required', 'array:open,close'];
            // La présence des deux clés est vérifiée par `after()` : `nullable`
            // laisse passer `null`, qui décrit une fermeture complète.
            $rules["opening_hours.$day.open"] = ['sometimes', 'nullable', 'date_format:H:i'];
            $rules["opening_hours.$day.close"] = ['sometimes', 'nullable', 'date_format:H:i'];
        }

        return $rules;
    }

    /**
     * Cohérence d'une journée : deux bornes valides, ou deux bornes nulles.
     *
     * Une seule plage par jour (ADR-004) : un chevauchement ne peut donc venir
     * que de bornes identiques ou d'une demi-plage. Une fermeture après
     * minuit (`18:00` - `01:30`) reste valide.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $hourErrors = collect($validator->errors()->keys())->contains(
                    static fn (string $key): bool => $key === 'opening_hours'
                        || str_starts_with($key, 'opening_hours.'),
                );

                if ($hourErrors || ! $this->has('opening_hours')) {
                    return;
                }

                $hours = $this->input('opening_hours');

                if (! is_array($hours)) {
                    return;
                }

                foreach (self::DAYS as $day) {
                    if (! array_key_exists($day, $hours)) {
                        $validator->errors()->add(
                            "opening_hours.$day",
                            "Les horaires du $day sont obligatoires.",
                        );

                        continue;
                    }

                    $range = $hours[$day];

                    if (! is_array($range)) {
                        continue;
                    }

                    if (! array_key_exists('open', $range) || ! array_key_exists('close', $range)) {
                        $validator->errors()->add(
                            "opening_hours.$day",
                            "Chaque journée doit contenir une heure d'ouverture et une heure de fermeture.",
                        );

                        continue;
                    }

                    $open = $range['open'];
                    $close = $range['close'];

                    if (($open === null) !== ($close === null)) {
                        $validator->errors()->add(
                            "opening_hours.$day.close",
                            "Indiquez l'heure d'ouverture et de fermeture, ou cochez la journée comme fermée.",
                        );

                        continue;
                    }

                    if ($open !== null && $open === $close) {
                        $validator->errors()->add(
                            "opening_hours.$day.close",
                            "L'heure de fermeture doit être différente de l'heure d'ouverture.",
                        );
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [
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
            'delivery_fee.integer' => 'Les frais de livraison doivent être un montant entier.',
            'delivery_fee.min' => 'Les frais de livraison ne peuvent pas être négatifs.',
            'delivery_fee.max' => 'Les frais de livraison ne peuvent pas dépasser 10 000 FCFA.',
            'cover_image.prohibited' => 'La photo de couverture se gère par la route dédiée.',
            'logo.prohibited' => 'Le logo se gère par la route dédiée.',
            'opening_hours.required' => 'Les horaires sont obligatoires.',
            'opening_hours.array' => 'Les horaires doivent contenir les sept jours de la semaine.',
            'id.prohibited' => 'L\'identifiant est déterminé par le serveur.',
            'restaurant_id.prohibited' => 'Le restaurant est déterminé par le compte connecté.',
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
            'location.prohibited' => 'Utilisez lat et lng pour modifier la position.',
            'lat.numeric' => 'La latitude doit être un nombre.',
            'lng.numeric' => 'La longitude doit être un nombre.',
            'lat.between' => 'La latitude doit être comprise entre -90 et 90.',
            'lng.between' => 'La longitude doit être comprise entre -180 et 180.',
            'lat.required_with' => 'La latitude et la longitude vont ensemble.',
            'lng.required_with' => 'La latitude et la longitude vont ensemble.',
            'created_at.prohibited' => 'La date de création est déterminée par le serveur.',
            'updated_at.prohibited' => 'La date de mise à jour est déterminée par le serveur.',
        ];

        foreach (self::DAYS as $day) {
            $messages["opening_hours.$day.required"] = "Les horaires du $day sont obligatoires.";
            $messages["opening_hours.$day.array"] = "Les horaires du $day doivent contenir une ouverture et une fermeture.";
            $messages["opening_hours.$day.open.date_format"] = "L'heure d'ouverture du $day doit être au format HH:MM.";
            $messages["opening_hours.$day.close.date_format"] = "L'heure de fermeture du $day doit être au format HH:MM.";
        }

        return $messages;
    }
}
