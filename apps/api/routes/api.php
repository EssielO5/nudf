<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\AdminErrorEventController;
use App\Http\Controllers\Api\V1\Admin\AdminHealthController;
use App\Http\Controllers\Api\V1\Admin\AdminOrderController;
use App\Http\Controllers\Api\V1\Admin\AdminPlanController;
use App\Http\Controllers\Api\V1\Admin\AdminRefundController;
use App\Http\Controllers\Api\V1\Admin\AdminRestaurantController;
use App\Http\Controllers\Api\V1\Admin\AdminSettlementController;
use App\Http\Controllers\Api\V1\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\ResendVerificationController;
use App\Http\Controllers\Api\V1\Auth\ResetPasswordController;
use App\Http\Controllers\Api\V1\Auth\VerifyEmailController;
use App\Http\Controllers\Api\V1\ClientOrderController;
use App\Http\Controllers\Api\V1\ClientProfileController;
use App\Http\Controllers\Api\V1\MediaController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PublicConfigController;
use App\Http\Controllers\Api\V1\RestaurantCategoryController;
use App\Http\Controllers\Api\V1\RestaurantController;
use App\Http\Controllers\Api\V1\RestaurantDishController;
use App\Http\Controllers\Api\V1\RestaurantMenuController;
use App\Http\Controllers\Api\V1\RestaurantOnboardingController;
use App\Http\Controllers\Api\V1\RestaurantOrderController;
use App\Http\Controllers\Api\V1\RestaurantProfileController;
use App\Http\Controllers\Api\V1\RestaurantStatsController;
use App\Http\Controllers\Api\V1\RestaurantSubscriptionController;
use App\Http\Controllers\Api\V1\RestaurateurController;
use App\Http\Middleware\RequireJson;
use App\Http\Middleware\RequireMagicLinkExpiration;
use App\Http\Middleware\ThrottleMagicLinkWrites;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

// API publique v1 - découverte (contrat : docs/annexes/endpoints-v1.md).
// Routes stateless (#52) : aucune session ni cookie de session, même quand le
// navigateur envoie l'en-tête `Origin` du site.
//
// Quotas (#54, docs/annexes/rate-limits-v1.md) : lectures 300 req/min par IP,
// clics publics 60 req/min par IP, écritures du lien magique 60 req/min par
// restaurant signé. Un appel SSR portant la clé de service ne consomme pas le
// quota de lecture ; les écritures ne l'acceptent jamais.
Route::prefix('v1')->group(function (): void {
    Route::get('restaurants', [RestaurantController::class, 'index'])
        ->middleware('throttle:public-reads')
        ->name('api.v1.restaurants.index');
    Route::get('restaurants/{slug}', [RestaurantController::class, 'show'])
        ->where('slug', '[A-Za-z0-9\-]+')
        ->middleware('throttle:public-reads')
        ->name('api.v1.restaurants.show');
    Route::get('restaurants/{slug}/menu', [RestaurantController::class, 'menu'])
        ->where('slug', '[A-Za-z0-9\-]+')
        ->middleware('throttle:public-reads')
        ->name('api.v1.restaurants.menu');
    // Configuration publique : seulement le drapeau du mode démo (ADR-035),
    // jamais un secret ni le nom du prestataire.
    Route::get('config', PublicConfigController::class)
        ->middleware('throttle:public-config')
        ->name('api.v1.config');

    Route::post('restaurants/{slug}/click', [RestaurantController::class, 'click'])
        ->where('slug', '[A-Za-z0-9\-]+')
        ->middleware([RequireJson::class, 'throttle:public-clicks'])
        ->name('api.v1.restaurants.click');

    // Photos (ticket #63) : disque privé, URL signée permanente. La signature
    // est vérifiée dans le contrôleur, pas par le middleware `signed` de
    // Laravel, pour rester stable quand APP_URL change.
    Route::get('media/{media}/{filename}', MediaController::class)
        ->where([
            'media' => '[0-9a-fA-F\-]{36}',
            'filename' => '[A-Za-z0-9._-]{1,140}',
        ])
        ->middleware('throttle:public-media')
        ->name('api.v1.media.show');

    // Commandes invitées (ticket #72, ADR-028) : routes publiques stateless,
    // corps JSON obligatoire. Le suivi exige la référence et le téléphone,
    // jamais en query string. Quotas dédiés : 10 créations/min/IP et
    // 30 lectures/min/IP.
    Route::post('orders', [OrderController::class, 'store'])
        ->middleware([RequireJson::class, 'throttle:order-create'])
        ->name('api.v1.orders.store');
    Route::post('orders/track', [OrderController::class, 'track'])
        ->middleware([RequireJson::class, 'throttle:order-track'])
        ->name('api.v1.orders.track');
    Route::post('orders/cancel', [OrderController::class, 'cancel'])
        ->middleware([RequireJson::class, 'throttle:order-cancel'])
        ->name('api.v1.orders.cancel');

    // Paiement en ligne (ticket #82, ADR-032). Les URLs de navigation sont
    // signées et temporaires : aucune ne porte de téléphone ni de donnée
    // client. Le webhook reçoit le corps brut, vérifie la signature et ne
    // dépend d'aucune session. `payment-link-probe` s'exécute avant `signed`
    // pour borner les signatures invalides sans consommer le budget métier.
    Route::post('payments/start/{order}', [PaymentController::class, 'start'])
        ->where('order', '[A-Za-z0-9\-]+')
        ->middleware(['throttle:payment-link-probe', 'signed', 'throttle.after-signature:payment-initiate'])
        ->name('api.v1.payments.start');
    Route::get('payments/{payment}/status', [PaymentController::class, 'status'])
        ->where('payment', '[A-Za-z0-9\-]+')
        ->middleware(['throttle:payment-link-probe', 'signed', 'throttle.after-signature:payment-status'])
        ->name('api.v1.payments.status');
    Route::post('payments/{payment}/retry', [PaymentController::class, 'retry'])
        ->where('payment', '[A-Za-z0-9\-]+')
        ->middleware(['throttle:payment-link-probe', 'signed', 'throttle.after-signature:payment-retry'])
        ->name('api.v1.payments.retry');
    Route::post('webhooks/fedapay', [PaymentController::class, 'webhook'])
        ->middleware('throttle:payment-webhook')
        ->name('api.v1.webhooks.fedapay');
});

// Comptes et sessions (ticket #59, ADR-018 et ADR-026).
// Stateful explicite : la connexion et l'inscription ouvrent une session
// Sanctum pour le SPA Next. Les écritures publiques et le lien magique
// restent, eux, stateless (#52). Quota `auth` : 10 req/min/IP (ADR-007a).
Route::prefix('v1/auth')
    ->middleware([EnsureFrontendRequestsAreStateful::class])
    ->group(function (): void {
        Route::post('register', RegisterController::class)
            ->middleware('throttle:auth')
            ->name('api.v1.auth.register');
        Route::post('login', LoginController::class)
            ->middleware('throttle:auth')
            ->name('api.v1.auth.login');
        Route::post('forgot-password', ForgotPasswordController::class)
            ->middleware('throttle:auth')
            ->name('api.v1.auth.forgot-password');
        Route::post('reset-password', ResetPasswordController::class)
            ->middleware('throttle:auth')
            ->name('api.v1.auth.reset-password');

        // Lien signé temporaire envoyé par email : la signature et le hash de
        // l'email sont revérifiés, sans exiger une session sur l'appareil qui
        // ouvre la boîte. Un navigateur est redirigé vers la page web.
        Route::get('email/verify/{id}/{hash}', VerifyEmailController::class)
            ->whereNumber('id')
            ->where('hash', '[0-9a-f]{40}')
            ->middleware(['signed', 'throttle:auth'])
            ->name('api.v1.auth.email.verify');

        Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
            Route::get('me', MeController::class)
                ->name('api.v1.auth.me');
            Route::post('logout', LogoutController::class)
                ->name('api.v1.auth.logout');
        });

        Route::post('email/resend', ResendVerificationController::class)
            ->middleware(['auth:sanctum', 'throttle:auth'])
            ->name('api.v1.auth.email.resend');
    });

// Statistiques privées du restaurateur (ticket #48, contrat ADR-005 §4).
// Lecture seule ; l'isolation entre restaurants est vérifiée par Policy.
// Stateful explicite : seules les routes authentifiées créent une session.
// Rôle `restaurant` et email vérifié (ticket #59) : un client, un admin ou
// un compte non vérifié n'entre jamais dans l'espace restaurateur.
// Quota #54 : 60 req/min par utilisateur.
Route::prefix('v1/restaurant')
    ->middleware([
        EnsureFrontendRequestsAreStateful::class,
        'auth:sanctum',
        'verified',
        'role:restaurant',
        'throttle:api',
    ])
    ->group(function (): void {
        Route::get('dashboard/stats', RestaurantStatsController::class)
            ->name('api.v1.restaurant.stats');

        // Plan et statut d'abonnement (ticket #85, ADR-033). Lecture seule :
        // le restaurateur ne peut jamais changer son plan.
        Route::get('subscription', [RestaurantSubscriptionController::class, 'show'])
            ->name('api.v1.restaurant.subscription.show');

        // Offres actives et souscription en mode démo (ADR-035). Le prix est
        // relu en base ; hors démo, la souscription répond 409.
        Route::get('plans', [RestaurantSubscriptionController::class, 'plans'])
            ->name('api.v1.restaurant.plans.index');
        Route::post('subscription/checkout', [RestaurantSubscriptionController::class, 'checkout'])
            ->middleware('throttle:subscription-checkout')
            ->name('api.v1.restaurant.subscription.checkout');

        // Onboarding (ticket #60, ADR-027) : la fiche est toujours celle du
        // compte connecté, aucun identifiant de restaurant dans l'URL.
        Route::get('onboarding', [RestaurantOnboardingController::class, 'show'])
            ->name('api.v1.restaurant.onboarding.show');
        Route::post('onboarding', [RestaurantOnboardingController::class, 'store'])
            ->name('api.v1.restaurant.onboarding.store');

        // Fiche et horaires (ticket #61) : même invariant, la cible est la
        // fiche du compte. Lecture et écriture stateful, donc protégées CSRF.
        Route::get('profile', [RestaurantProfileController::class, 'show'])
            ->name('api.v1.restaurant.profile.show');
        Route::put('profile', [RestaurantProfileController::class, 'update'])
            ->name('api.v1.restaurant.profile.update');

        // Photos de la fiche (ticket #63). Le POST remplace la photo unique :
        // l'ancien média et son fichier sont supprimés par la médiathèque.
        Route::post('profile/cover', [RestaurantProfileController::class, 'uploadCover'])
            ->middleware('throttle:uploads')
            ->name('api.v1.restaurant.profile.cover.store');
        Route::delete('profile/cover', [RestaurantProfileController::class, 'deleteCover'])
            ->middleware('throttle:uploads')
            ->name('api.v1.restaurant.profile.cover.destroy');
        Route::post('profile/logo', [RestaurantProfileController::class, 'uploadLogo'])
            ->middleware('throttle:uploads')
            ->name('api.v1.restaurant.profile.logo.store');
        Route::delete('profile/logo', [RestaurantProfileController::class, 'deleteLogo'])
            ->middleware('throttle:uploads')
            ->name('api.v1.restaurant.profile.logo.destroy');

        // Menu complet (ticket #62) : même invariant, aucune route ne porte
        // d'identifiant de restaurant. `order` est déclaré avant `{category}`
        // pour ne jamais être capturé comme un identifiant.
        Route::get('categories', [RestaurantCategoryController::class, 'index'])
            ->name('api.v1.restaurant.categories.index');
        Route::post('categories', [RestaurantCategoryController::class, 'store'])
            ->name('api.v1.restaurant.categories.store');
        Route::put('categories/order', [RestaurantCategoryController::class, 'reorder'])
            ->name('api.v1.restaurant.categories.reorder');
        Route::get('categories/{category}', [RestaurantCategoryController::class, 'show'])
            ->whereNumber('category')
            ->name('api.v1.restaurant.categories.show');
        Route::put('categories/{category}', [RestaurantCategoryController::class, 'update'])
            ->whereNumber('category')
            ->name('api.v1.restaurant.categories.update');
        Route::delete('categories/{category}', [RestaurantCategoryController::class, 'destroy'])
            ->whereNumber('category')
            ->name('api.v1.restaurant.categories.destroy');

        Route::get('dishes', [RestaurantDishController::class, 'index'])
            ->name('api.v1.restaurant.dishes.index');
        Route::post('dishes', [RestaurantDishController::class, 'store'])
            ->name('api.v1.restaurant.dishes.store');
        Route::get('dishes/{dish}', [RestaurantDishController::class, 'show'])
            ->whereNumber('dish')
            ->name('api.v1.restaurant.dishes.show');
        Route::put('dishes/{dish}', [RestaurantDishController::class, 'update'])
            ->whereNumber('dish')
            ->name('api.v1.restaurant.dishes.update');
        Route::patch('dishes/{dish}/availability', [RestaurantDishController::class, 'availability'])
            ->whereNumber('dish')
            ->name('api.v1.restaurant.dishes.availability');
        Route::delete('dishes/{dish}', [RestaurantDishController::class, 'destroy'])
            ->whereNumber('dish')
            ->name('api.v1.restaurant.dishes.destroy');

        Route::post('dishes/{dish}/image', [RestaurantDishController::class, 'uploadImage'])
            ->whereNumber('dish')
            ->middleware('throttle:uploads')
            ->name('api.v1.restaurant.dishes.image.store');
        Route::delete('dishes/{dish}/image', [RestaurantDishController::class, 'deleteImage'])
            ->whereNumber('dish')
            ->middleware('throttle:uploads')
            ->name('api.v1.restaurant.dishes.image.destroy');

        Route::get('menu', [RestaurantMenuController::class, 'show'])
            ->name('api.v1.restaurant.menu.show');
        Route::post('menu/verify', [RestaurantMenuController::class, 'verify'])
            ->name('api.v1.restaurant.menu.verify');

        // Cycle de commande (ticket #73, ADR-028) : liste, détail et actions
        // du restaurant connecté. Le périmètre est la fiche du compte, donc
        // aucune commande d'un autre restaurant n'est atteignable. Les
        // lectures et les actions ont des budgets séparés.
        Route::get('orders', [RestaurantOrderController::class, 'index'])
            ->middleware('throttle:restaurant-orders')
            ->name('api.v1.restaurant.orders.index');
        Route::get('orders/{order}', [RestaurantOrderController::class, 'show'])
            ->whereNumber('order')
            ->middleware('throttle:restaurant-orders')
            ->name('api.v1.restaurant.orders.show');
        Route::post('orders/{order}/accept', [RestaurantOrderController::class, 'accept'])
            ->whereNumber('order')
            ->middleware('throttle:order-actions')
            ->name('api.v1.restaurant.orders.accept');
        Route::post('orders/{order}/reject', [RestaurantOrderController::class, 'reject'])
            ->whereNumber('order')
            ->middleware('throttle:order-actions')
            ->name('api.v1.restaurant.orders.reject');
        Route::post('orders/{order}/transition', [RestaurantOrderController::class, 'transition'])
            ->whereNumber('order')
            ->middleware('throttle:order-actions')
            ->name('api.v1.restaurant.orders.transition');
        Route::post('orders/{order}/cancel', [RestaurantOrderController::class, 'cancel'])
            ->whereNumber('order')
            ->middleware('throttle:order-actions')
            ->name('api.v1.restaurant.orders.cancel');
    });

// Compte client (ticket #74, ADR-030). Le rôle `client` ouvre le profil et
// l'historique ; un restaurateur ou un admin n'entre jamais ici. Aucune route
// ne porte d'identifiant utilisateur : la cible est toujours la session.
// L'email vérifié n'est pas exigé (ADR-018), contrairement au restaurateur.
Route::prefix('v1/client')
    ->middleware([
        EnsureFrontendRequestsAreStateful::class,
        'auth:sanctum',
        'role:client',
        'throttle:api',
    ])
    ->group(function (): void {
        Route::get('profile', [ClientProfileController::class, 'show'])
            ->name('api.v1.client.profile.show');
        Route::put('profile', [ClientProfileController::class, 'update'])
            ->middleware('throttle:client-profile')
            ->name('api.v1.client.profile.update');

        // Historique et détail (ticket #74). La référence publique remplace
        // l'identifiant interne et les routes ne portent jamais `client_id`.
        Route::get('orders', [ClientOrderController::class, 'index'])
            ->middleware('throttle:client-orders')
            ->name('api.v1.client.orders.index');
        Route::get('orders/{reference}', [ClientOrderController::class, 'show'])
            ->where('reference', '[A-Za-z0-9\-]+')
            ->middleware('throttle:client-orders')
            ->name('api.v1.client.orders.show');
        Route::get('orders/{reference}/refunds', [ClientOrderController::class, 'refunds'])
            ->where('reference', '[A-Za-z0-9\-]+')
            ->middleware('throttle:client-orders')
            ->name('api.v1.client.orders.refunds');
        Route::post('orders', [ClientOrderController::class, 'store'])
            ->middleware('throttle:client-order-create')
            ->name('api.v1.client.orders.store');
        Route::post('orders/{reference}/cancel', [ClientOrderController::class, 'cancel'])
            ->where('reference', '[A-Za-z0-9\-]+')
            ->middleware('throttle:client-order-cancel')
            ->name('api.v1.client.orders.cancel');
    });

// Back-office admin (ticket #59). Première route réellement réservée au rôle
// `admin`, pour prouver que le rôle est appliqué côté serveur. Le reste du
// back-office arrive avec les lots suivants.
Route::prefix('v1/admin')
    ->middleware([
        EnsureFrontendRequestsAreStateful::class,
        'auth:sanctum',
        'verified',
        'role:admin',
        'throttle:api',
    ])
    ->group(function (): void {
        Route::get('dashboard/health', AdminHealthController::class)
            ->name('api.v1.admin.health');

        // Validation admin des restaurants (ticket #60). Les décisions sont
        // des POST explicites, tracées dans le journal d'audit.
        Route::get('restaurants', [AdminRestaurantController::class, 'index'])
            ->name('api.v1.admin.restaurants.index');
        Route::post('restaurants/{restaurant}/approve', [AdminRestaurantController::class, 'approve'])
            ->whereNumber('restaurant')
            ->name('api.v1.admin.restaurants.approve');
        Route::post('restaurants/{restaurant}/reject', [AdminRestaurantController::class, 'reject'])
            ->whereNumber('restaurant')
            ->name('api.v1.admin.restaurants.reject');
        Route::post('restaurants/{restaurant}/suspend', [AdminRestaurantController::class, 'suspend'])
            ->whereNumber('restaurant')
            ->name('api.v1.admin.restaurants.suspend');

        // Commandes en lecture seule (ticket #75). Aucune route de mutation :
        // le statut reste piloté par le restaurant. La révélation des
        // coordonnées est une action explicite et auditée, bornée plus
        // sévèrement que la lecture. La liste et le détail partagent le même
        // budget `admin-orders`.
        Route::get('orders', [AdminOrderController::class, 'index'])
            ->middleware('throttle:admin-orders')
            ->name('api.v1.admin.orders.index');
        Route::get('orders/restaurants', [AdminOrderController::class, 'restaurants'])
            ->middleware('throttle:admin-orders')
            ->name('api.v1.admin.orders.restaurants');
        Route::get('orders/{order}', [AdminOrderController::class, 'show'])
            ->whereNumber('order')
            ->middleware('throttle:admin-orders')
            ->name('api.v1.admin.orders.show');
        Route::post('orders/{order}/reveal', [AdminOrderController::class, 'reveal'])
            ->whereNumber('order')
            ->middleware('throttle:admin-order-reveals')
            ->name('api.v1.admin.orders.reveal');

        // Journal d'erreurs en lecture seule (ticket #58). Aucune route de
        // mutation. `request` et `trace` restent masqués ; leur révélation est
        // une action explicite, auditée et plus bornée que la lecture. La
        // liste et le détail partagent le budget `admin-errors`.
        Route::get('errors', [AdminErrorEventController::class, 'index'])
            ->middleware('throttle:admin-errors')
            ->name('api.v1.admin.errors.index');
        Route::get('errors/{errorEvent}', [AdminErrorEventController::class, 'show'])
            ->whereNumber('errorEvent')
            ->middleware('throttle:admin-errors')
            ->name('api.v1.admin.errors.show');
        Route::post('errors/{errorEvent}/reveal', [AdminErrorEventController::class, 'reveal'])
            ->whereNumber('errorEvent')
            ->middleware('throttle:admin-error-reveals')
            ->name('api.v1.admin.errors.reveal');

        // Remboursements (ticket #84, ADR-019) : réservés au rôle admin, avec
        // un budget resserré. Une clé d'idempotence protège du double
        // remboursement ; la clôture manuelle est une action séparée.
        Route::post('payments/{payment}/refunds', [AdminRefundController::class, 'store'])
            ->whereNumber('payment')
            ->middleware('throttle:admin-refunds')
            ->name('api.v1.admin.payments.refunds.store');
        Route::patch('refunds/{refund}', [AdminRefundController::class, 'update'])
            ->whereNumber('refund')
            ->middleware('throttle:admin-refunds')
            ->name('api.v1.admin.refunds.update');

        // Reversements restaurant (ticket #84, ADR-019). Le serveur calcule
        // le brut, les frais et le net ; l'admin ne fournit aucun montant.
        Route::get('settlements', [AdminSettlementController::class, 'index'])
            ->middleware('throttle:admin-settlements')
            ->name('api.v1.admin.settlements.index');
        Route::post('settlements', [AdminSettlementController::class, 'store'])
            ->middleware('throttle:admin-settlements')
            ->name('api.v1.admin.settlements.store');

        // Plans et abonnement gratuit (ticket #85, ADR-033). Le catalogue est
        // une lecture admin ; l'assignation ne reçoit qu'un code de plan, le
        // prix restant en base.
        Route::get('plans', [AdminPlanController::class, 'index'])
            ->middleware('throttle:admin-plans')
            ->name('api.v1.admin.plans.index');
        Route::post('restaurants/{restaurant}/plan', [AdminPlanController::class, 'assign'])
            ->whereNumber('restaurant')
            ->middleware('throttle:admin-plans')
            ->name('api.v1.admin.restaurants.plan.assign');
    });

// Lien magique restaurateur (ADR-010) : routes signées à expiration,
// sans compte ni session. Liens générés via `php artisan restaurant:link {slug}`.
// Quotas #54 : lecture 300 req/min (partagée avec les autres lectures
// publiques), écritures 60 req/min par restaurant, après validation de la
// signature pour qu'une rafale invalide ne consomme pas le quota.
Route::prefix('v1/r')->middleware([
    'signed',
    RequireMagicLinkExpiration::class,
])->group(function (): void {
    // Lecture de l'écran : renvoie le restaurant, le menu et les URLs
    // d'action signées. Ne touche jamais `views_count` (cf. #33).
    Route::get('{restaurant}', [RestaurateurController::class, 'show'])
        ->where('restaurant', '[A-Za-z0-9\-]+')
        ->middleware('throttle:public-reads')
        ->name('api.v1.r.show');

    Route::post('verify/{restaurant}', [RestaurateurController::class, 'verifyToday'])
        ->where('restaurant', '[A-Za-z0-9\-]+')
        ->middleware(ThrottleMagicLinkWrites::class)
        ->name('api.v1.r.verify');
    Route::patch('verify/{restaurant}/dishes/{dish}', [RestaurateurController::class, 'toggleDish'])
        ->where(['restaurant' => '[A-Za-z0-9\-]+', 'dish' => '[0-9]+'])
        ->middleware(ThrottleMagicLinkWrites::class)
        ->name('api.v1.r.toggle-dish');
});
