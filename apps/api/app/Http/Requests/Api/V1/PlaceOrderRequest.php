<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Rules\NoControlCharacters;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Création d'une commande invitée (ticket #72, ADR-028).
 *
 * Le client ne fixe ni le prix, ni le total, ni le statut, ni le restaurant
 * d'une ligne. `items[].unit_price` est seulement un prix attendu, comparé
 * au prix courant par le service ; il n'entre jamais dans le calcul.
 */
class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $trimmed = [];

        foreach (['customer_name', 'delivery_address', 'delivery_notes'] as $field) {
            $value = $this->input($field);
            $trimmed[$field] = is_string($value) ? trim($value) : $value;
        }

        $phone = $this->input('customer_phone');
        $trimmed['customer_phone'] = is_string($phone)
            ? PhoneNumber::normalize($phone)
            : $phone;

        $this->merge($trimmed);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'restaurant_id' => ['required', 'integer', 'min:1'],
            'fulfillment_type' => ['required', Rule::in(['pickup', 'restaurant_delivery'])],
            'customer_name' => [
                'required',
                'string',
                'min:2',
                'max:120',
                new NoControlCharacters,
            ],
            'customer_phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'delivery_address' => [
                'exclude_if:fulfillment_type,pickup',
                'nullable',
                'string',
                'min:5',
                'max:255',
                new NoControlCharacters,
                Rule::requiredIf(
                    fn (): bool => $this->input('fulfillment_type') === 'restaurant_delivery',
                ),
            ],
            'delivery_notes' => ['nullable', 'string', 'max:500', new NoControlCharacters],
            'payment_method' => ['required', 'string', 'max:40'],
            'idempotency_key' => [
                'required',
                'string',
                'min:16',
                'max:64',
                'regex:/^[A-Za-z0-9._-]+$/',
            ],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['required', 'array:dish_id,quantity,unit_price'],
            'items.*.dish_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'items.*.unit_price' => ['nullable', 'integer', 'min:0', 'max:100000000'],

            // Champs serveur : refusés plutôt que silencieusement ignorés.
            'client_id' => ['prohibited'],
            'reference' => ['prohibited'],
            'status' => ['prohibited'],
            'fulfillment_fee' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'delivery_fee' => ['prohibited'],
            'total' => ['prohibited'],
            'currency' => ['prohibited'],
            'payment_status' => ['prohibited'],
            'payment_id' => ['prohibited'],
            'confirmed_at' => ['prohibited'],
            'prepared_at' => ['prohibited'],
            'delivered_at' => ['prohibited'],
            'cancelled_at' => ['prohibited'],
            'paid_at' => ['prohibited'],
            'cancellation_reason' => ['prohibited'],
            'items.*.dish_name' => ['prohibited'],
            'items.*.total_price' => ['prohibited'],
            'items.*.name' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'restaurant_id.required' => 'Le restaurant est obligatoire.',
            'restaurant_id.integer' => 'Le restaurant est invalide.',
            'fulfillment_type.required' => 'Choisissez le retrait ou la livraison.',
            'fulfillment_type.in' => 'Le mode de remise doit être le retrait ou la livraison restaurant.',
            'customer_name.required' => 'Le nom est obligatoire.',
            'customer_name.min' => 'Le nom doit contenir au moins 2 caractères.',
            'customer_name.max' => 'Le nom ne peut pas dépasser 120 caractères.',
            'customer_phone.required' => 'Le téléphone est obligatoire.',
            'customer_phone.regex' => 'Le téléphone doit être au format international, par exemple +229 01 23 45 67 89.',
            'delivery_address.required' => 'L\'adresse est obligatoire pour une livraison.',
            'delivery_address.min' => 'L\'adresse doit contenir au moins 5 caractères.',
            'delivery_address.max' => 'L\'adresse ne peut pas dépasser 255 caractères.',
            'delivery_notes.max' => 'La note ne peut pas dépasser 500 caractères.',
            'payment_method.required' => 'Le moyen de paiement est obligatoire.',
            'idempotency_key.required' => 'La clé d\'idempotence est obligatoire.',
            'idempotency_key.min' => 'La clé d\'idempotence est invalide.',
            'idempotency_key.max' => 'La clé d\'idempotence est invalide.',
            'idempotency_key.regex' => 'La clé d\'idempotence est invalide.',
            'items.required' => 'La commande doit contenir au moins un plat.',
            'items.min' => 'La commande doit contenir au moins un plat.',
            'items.max' => 'La commande ne peut pas dépasser 50 lignes.',
            'items.*.array' => 'Une ligne de commande est invalide.',
            'items.*.dish_id.required' => 'Le plat est obligatoire.',
            'items.*.dish_id.integer' => 'Le plat est invalide.',
            'items.*.dish_id.distinct' => 'Un plat ne peut apparaître qu\'une fois dans la commande.',
            'items.*.quantity.required' => 'La quantité est obligatoire.',
            'items.*.quantity.integer' => 'La quantité doit être un nombre entier.',
            'items.*.quantity.min' => 'La quantité doit être au moins 1.',
            'items.*.quantity.max' => 'La quantité ne peut pas dépasser 20.',
            'items.*.unit_price.integer' => 'Le prix attendu est invalide.',
            'items.*.unit_price.min' => 'Le prix attendu est invalide.',
            'items.*.unit_price.max' => 'Le prix attendu est invalide.',
            'client_id.prohibited' => 'Le client est déterminé par le serveur.',
            'reference.prohibited' => 'La référence est déterminée par le serveur.',
            'status.prohibited' => 'Le statut est déterminé par le serveur.',
            'subtotal.prohibited' => 'Le sous-total est calculé par le serveur.',
            'delivery_fee.prohibited' => 'Les frais de livraison sont calculés par le serveur.',
            'total.prohibited' => 'Le total est calculé par le serveur.',
            'currency.prohibited' => 'La devise est déterminée par le serveur.',
            'payment_status.prohibited' => 'Le statut de paiement est déterminé par le serveur.',
            'payment_id.prohibited' => 'La référence de paiement est déterminée par le serveur.',
            'confirmed_at.prohibited' => 'La date de confirmation est déterminée par le serveur.',
            'prepared_at.prohibited' => 'La date de préparation est déterminée par le serveur.',
            'delivered_at.prohibited' => 'La date de remise est déterminée par le serveur.',
            'cancelled_at.prohibited' => 'La date d\'annulation est déterminée par le serveur.',
            'paid_at.prohibited' => 'La date de paiement est déterminée par le serveur.',
            'cancellation_reason.prohibited' => 'Le motif d\'annulation est déterminé par le serveur.',
            'items.*.dish_name.prohibited' => 'Le nom du plat est recopié par le serveur.',
            'items.*.total_price.prohibited' => 'Le total d\'une ligne est calculé par le serveur.',
            'items.*.name.prohibited' => 'Le nom du plat est recopié par le serveur.',
        ];
    }
}
