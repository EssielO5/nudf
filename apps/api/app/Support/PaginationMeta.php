<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Méta de pagination du contrat API v1 (ADR-005).
 *
 * Forme unique `current_page`, `total`, `per_page`, `last_page`, `prev`,
 * `next`, partagée par les listes privées. L'URL `prev`/`next` reste celle de
 * l'API ; le web ne l'affiche jamais et reconstruit ses propres liens.
 */
final class PaginationMeta
{
    /**
     * @return array{
     *     current_page: int,
     *     total: int,
     *     per_page: int,
     *     last_page: int,
     *     prev: string|null,
     *     next: string|null
     * }
     */
    public static function from(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'total' => $paginator->total(),
            'per_page' => $paginator->perPage(),
            'last_page' => $paginator->lastPage(),
            'prev' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ];
    }
}
