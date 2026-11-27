<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Upload d'une photo (ticket #63).
 *
 * Seule la présence du fichier est validée ici. Le type réel, la taille et
 * les dimensions sont contrôlés par `ImageSanitizer`, qui répond avec les
 * codes UPLOAD_* du catalogue plutôt qu'un 422 de validation générique.
 */
final class PhotoUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'file'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.required' => 'Choisissez une photo.',
            'photo.file' => 'Le fichier envoyé est invalide.',
            'photo.uploaded' => 'L\'envoi de la photo a échoué. Réessayez.',
        ];
    }
}
