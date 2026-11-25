<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Statut d'onboarding d'un restaurant (ticket #60, ADR-027).
 *
 * Seules les fiches `approved` et actives sont visibles publiquement. Le
 * restaurateur voit son statut et le motif d'un refus ou d'une suspension.
 */
enum RestaurantOnboardingStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
}
