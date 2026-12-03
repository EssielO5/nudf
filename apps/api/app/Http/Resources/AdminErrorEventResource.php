<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ErrorEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Erreur du journal exposée au back-office admin (ticket #58).
 *
 * `request` et `trace` ne sortent jamais par défaut : seul `reveal` les rend,
 * après une trace d'audit. La liste n'indique que leur présence. Tous les
 * textes (message, url, contexte, trace) sont des données non fiables : le
 * rendu web les traite comme du texte brut.
 *
 * @mixin ErrorEvent
 */
final class AdminErrorEventResource extends JsonResource
{
    public function __construct($resource, private readonly bool $detail = false, private readonly bool $revealed = false)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $attributes = $this->resource->getAttributes();

        $summary = [
            'id' => (int) $this->id,
            'level' => (string) $this->level,
            'type' => (string) $this->type,
            'exception' => (string) $this->exception,
            'message' => (string) $this->message,
            'file' => $this->file,
            'line' => $this->line,
            'url' => $this->url,
            'user_id' => $this->user_id,
            'request_id' => $this->request_id,
            'fingerprint' => (string) $this->fingerprint,
            'occurred_at' => $this->occurred_at?->toISOString(),
            // La liste ne charge ni le contexte ni la trace : elle reçoit
            // deux booléens calculés par la base.
            'has_request' => array_key_exists('has_request', $attributes)
                ? (bool) $attributes['has_request']
                : ($attributes['request'] ?? null) !== null,
            'has_trace' => array_key_exists('has_trace', $attributes)
                ? (bool) $attributes['has_trace']
                : ($attributes['trace'] ?? null) !== null,
        ];

        if (! $this->detail) {
            return $summary;
        }

        return $summary + [
            'revealed' => $this->revealed,
            'request' => $this->revealed ? $this->request : null,
            'trace' => $this->revealed ? ($attributes['trace'] ?? null) : null,
        ];
    }
}
