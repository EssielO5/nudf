<?php

declare(strict_types=1);

namespace App\Analytics;

/**
 * Catalogue des evenements d'analyse (ticket #48).
 *
 * Le journal est append-only et ne contient aucune donnee personnelle.
 * `CartItemAdded` est reserve au panier (lot client) : le type existe deja
 * pour que le journal et la documentation restent stables.
 */
enum AnalyticsEventType: string
{
    case RestaurantViewed = 'restaurant_viewed';
    case ContactClicked = 'contact_clicked';
    case CartItemAdded = 'cart_item_added';
    case OrderCreated = 'order_created';
    case PaymentSucceeded = 'payment_succeeded';
    case PaymentRefunded = 'payment_refunded';
    case OrderStatusChanged = 'order_status_changed';
}
