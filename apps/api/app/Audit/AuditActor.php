<?php

declare(strict_types=1);

namespace App\Audit;

use App\Models\Restaurant;
use App\Models\User;

/**
 * Acteur d'un événement d'audit.
 *
 * `user` désigne un compte authentifié (client, restaurateur ou admin) ;
 * `magic_link` désigne l'accès signé d'un restaurant, identifié par le
 * restaurant autorisé et non par un compte ; `system` couvre le console, les
 * commandes planifiées et les actions sans requête authentifiée.
 */
final readonly class AuditActor
{
    private function __construct(
        public string $type,
        public ?int $id,
    ) {}

    public static function user(User $user): self
    {
        return new self('user', (int) $user->getKey());
    }

    public static function magicLink(Restaurant $restaurant): self
    {
        return new self('magic_link', (int) $restaurant->getKey());
    }

    public static function system(): self
    {
        return new self('system', null);
    }
}
