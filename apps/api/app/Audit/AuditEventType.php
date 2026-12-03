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
    // Menu du restaurateur connecté (ticket #62) : une entrée par action
    // métier, le réordonnancement garde l'ordre avant et après.
    case CategoryCreated = 'category_created';
    case CategoryUpdated = 'category_updated';
    case CategoryDeleted = 'category_deleted';
    case CategoriesReordered = 'categories_reordered';
    case DishCreated = 'dish_created';
    case DishUpdated = 'dish_updated';
    case DishDeleted = 'dish_deleted';
    // Photos du restaurant et des plats (ticket #63) : l'upload, le
    // remplacement et la suppression ont chacun leur type. Le payload porte
    // les métadonnées du média, jamais le nom d'origine ni l'URL signée.
    case RestaurantCoverUploaded = 'restaurant_cover_uploaded';
    case RestaurantCoverDeleted = 'restaurant_cover_deleted';
    case RestaurantLogoUploaded = 'restaurant_logo_uploaded';
    case RestaurantLogoDeleted = 'restaurant_logo_deleted';
    case DishPhotoUploaded = 'dish_photo_uploaded';
    case DishPhotoDeleted = 'dish_photo_deleted';
    case RestaurantUpdated = 'restaurant_updated';
    // Onboarding restaurateur (ticket #60, ADR-027) : la soumission et chaque
    // décision admin ont leur propre type, jamais un `admin_action` générique.
    case RestaurantOnboardingSubmitted = 'restaurant_onboarding_submitted';
    case RestaurantOnboardingApproved = 'restaurant_onboarding_approved';
    case RestaurantOnboardingRejected = 'restaurant_onboarding_rejected';
    case RestaurantOnboardingSuspended = 'restaurant_onboarding_suspended';
    case OrderCreated = 'order_created';
    case OrderStatusChanged = 'order_status_changed';
    // Support admin des commandes (ticket #75) : la lecture du détail et la
    // révélation des coordonnées client sont deux traces distinctes. Aucune
    // valeur personnelle n'entre dans le payload.
    case AdminOrderViewed = 'admin_order_viewed';
    // Liste admin des restaurants (ticket #66) : elle expose le contact du
    // responsable des fiches non publiées. Noms de filtres seulement.
    case AdminRestaurantsListed = 'admin_restaurants_listed';
    case AdminOrderPersonalDataRevealed = 'admin_order_personal_data_revealed';
    // Journal d'erreurs admin (ticket #58) : la liste, le détail et la
    // révélation de `request` et `trace` sont trois traces distinctes. Le
    // payload ne contient que des noms de filtres ou de champs, jamais leur
    // valeur. L'anonymisation ciblée RGPD a sa propre trace.
    case AdminErrorEventsListed = 'admin_error_events_listed';
    case AdminErrorEventViewed = 'admin_error_event_viewed';
    case AdminErrorEventRevealed = 'admin_error_event_revealed';
    case ErrorEventsAnonymized = 'error_events_anonymized';
    // Paiement en ligne (ticket #82, ADR-032) : l'initiation, l'échec, le
    // remboursement à faire et le webhook reçu sont distincts du succès et du
    // remboursement déjà exposés. Aucune PII, aucun payload brut.
    case PaymentInitiated = 'payment_initiated';
    case PaymentSucceeded = 'payment_succeeded';
    case PaymentFailed = 'payment_failed';
    case PaymentRefunded = 'payment_refunded';
    case PaymentRefundRequired = 'payment_refund_required';
    case PaymentWebhookReceived = 'payment_webhook_received';
    case PaymentStatusChanged = 'payment_status_changed';
    // Remboursements et reversements (ticket #84, ADR-019) : la demande, le
    // traitement, l'échec et le reversement sont distincts. Aucun motif libre
    // ni donnée carte n'entre dans le payload.
    case RefundRequested = 'refund_requested';
    case RefundApproved = 'refund_approved';
    case RefundProcessed = 'refund_processed';
    case RefundFailed = 'refund_failed';
    case SettlementRecorded = 'settlement_recorded';
    // Abonnement (ticket #85, ADR-033) : le changement de plan ou de statut
    // est tracé avec le plan et le statut avant et après.
    case SubscriptionChanged = 'subscription_changed';
    // Paiement d'abonnement en mode démo (ADR-035) : référence, montant,
    // devise et méthode, jamais de donnée carte.
    case SubscriptionPaymentInitiated = 'subscription_payment_initiated';
    case SubscriptionPaymentSucceeded = 'subscription_payment_succeeded';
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
    // Compte client (ticket #74) : seuls les noms de champs modifiés entrent
    // dans le journal, jamais leur valeur (email, téléphone, nom). Un refus de
    // mot de passe actuel est tracé pour détecter une session détournée.
    case ClientProfileUpdated = 'client_profile_updated';
    case ClientProfileUpdateRejected = 'client_profile_update_rejected';
}
