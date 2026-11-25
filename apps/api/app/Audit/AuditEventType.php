<?php

declare(strict_types=1);

namespace App\Audit;

/**
 * Catalogue des événements d'audit métier (ticket #55, ADR-021).
 *
 * Les types de commande, paiement, remboursement, abonnement et action admin
 * sont poses ici pour que les lots suivants branchent leurs hooks sans
 * inventer de nom ni casser le journal.
 */
enum AuditEventType: string
{
    case MenuVerified = 'menu_verified';
    case DishAvailabilityToggled = 'dish_availability_toggled';
    case RestaurantUpdated = 'restaurant_updated';
    case OrderCreated = 'order_created';
    case OrderStatusChanged = 'order_status_changed';
    case PaymentSucceeded = 'payment_succeeded';
    case PaymentRefunded = 'payment_refunded';
    case PaymentStatusChanged = 'payment_status_changed';
    // Réservé au lot abonnement : le hook sera branché avec le modèle.
    case SubscriptionChanged = 'subscription_changed';
    case AdminAction = 'admin_action';
    // Comptes et sessions (ticket #59) : aucune valeur d'email, de téléphone
    // ni de mot de passe n'entre dans le payload.
    case AuthRegistered = 'auth_registered';
    case AuthLoginSucceeded = 'auth_login_succeeded';
    case AuthLoginFailed = 'auth_login_failed';
    case AuthLogout = 'auth_logout';
    case AuthPasswordResetRequested = 'auth_password_reset_requested';
    case AuthPasswordReset = 'auth_password_reset';
    case AuthEmailVerified = 'auth_email_verified';
}
