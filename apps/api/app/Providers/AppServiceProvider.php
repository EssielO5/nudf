<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Observers\OrderAuditObserver;
use App\Observers\OrderNotificationObserver;
use App\Observers\OrderObserver;
use App\Observers\OrderPaymentObserver;
use App\Observers\PaymentNotificationObserver;
use App\Observers\RestaurantAuditObserver;
use App\Payments\DemoPaymentProvider;
use App\Payments\FakePaymentProvider;
use App\Payments\FedapayPaymentProvider;
use App\Payments\PaymentProvider;
use App\RateLimiting\SsrServiceKey;
use App\Support\DeploymentGuards;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Service Provider racine.
 * Source : ADR-007a §Rate limiting, ticket #54 pour les budgets publics.
 */
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Le provider est résolu à l'usage, pas au boot : les tests peuvent
        // basculer sur le faux provider après le démarrage de l'application.
        $this->app->singleton(PaymentProvider::class, function (): PaymentProvider {
            $provider = strtolower(trim((string) config('payments.provider')));

            return match ($provider) {
                'fake' => new FakePaymentProvider,
                'demo' => new DemoPaymentProvider,
                default => new FedapayPaymentProvider,
            };
        });
    }

    public function boot(): void
    {
        $this->guardDeploymentConfiguration();

        $this->guardSecureSessionCookie();

        $this->configureRateLimiting();

        // Journal d'audit métier (ticket #55) : commandes, paiements,
        // remboursements et changements de fiche sont tracés au niveau modèle,
        // pour que les endpoints des lots suivants n'aient rien à dupliquer.
        // L'audit est enregistré avant l'analytics : une erreur du journal
        // d'analyse ne doit jamais empêcher la preuve d'audit.
        Order::observe(OrderAuditObserver::class);
        Restaurant::observe(RestaurantAuditObserver::class);

        // Journal d'analyse (ticket #48) : le cycle de vie de la commande est
        // observé au niveau modèle, sans dépendre d'un endpoint particulier.
        Order::observe(OrderObserver::class);

        // Emails du cycle de commande (ticket #73) : nouvelle commande au
        // restaurant, changements de statut au client lié à un compte. L'envoi
        // est différé après le commit par l'observateur.
        Order::observe(OrderNotificationObserver::class);

        // Paiement en ligne (ticket #82, ADR-032) : une annulation après
        // paiement marque le remboursement à faire, sans promettre un
        // remboursement automatique.
        Order::observe(OrderPaymentObserver::class);

        // Suivi de paiement (ticket #83) : chaque transition de tentative
        // notifie le client lié à un compte, quel que soit le chemin
        // (webhook, relecture ou expiration).
        Payment::observe(PaymentNotificationObserver::class);
    }

    /**
     * Refuse un mailer qui écrirait les jetons dans les logs et une URL
     * publique en HTTP hors local/testing (revue sécurité #59).
     *
     * Les emails de vérification et de réinitialisation portent un secret
     * porteur. Un déploiement staging/production avec `MAIL_MAILER=log` ou
     * une URL `http://` le transmettrait en clair, dans un fichier ou sur le
     * réseau. Les valeurs locales restent libres pour le développement.
     */
    private function guardDeploymentConfiguration(): void
    {
        $environment = (string) $this->app->environment();

        $mailer = config('mail.default');
        DeploymentGuards::assertSecureMailTransport(
            $environment,
            is_string($mailer) ? $mailer : null,
        );

        $appUrl = config('app.url');
        DeploymentGuards::assertHttpsUrl(
            $environment,
            'APP_URL',
            is_string($appUrl) ? $appUrl : null,
        );

        $frontendUrl = config('app.frontend_url');
        DeploymentGuards::assertHttpsUrl(
            $environment,
            'FRONTEND_URL',
            is_string($frontendUrl) ? $frontendUrl : null,
        );

        // ADR-032 et revue sécurité #82 : le faux provider et les secrets
        // FedaPay incomplets sont refusés hors local/testing. Un sandbox en
        // production exige un opt-in explicite, et l'URL de retour doit être
        // HTTPS. Un démarrage raté vaut mieux qu'un paiement perdu.
        DeploymentGuards::assertPaymentConfiguration(
            $environment,
            (string) config('payments.provider'),
            config('payments.fedapay.secret_key'),
            config('payments.fedapay.webhook_secret'),
            config('payments.fedapay.environment'),
            (bool) config('payments.allow_sandbox', false),
            config('payments.return_url'),
        );

        if ($environment === 'production'
            && strtolower(trim((string) config('payments.fedapay.environment'))) === 'sandbox'
            && (bool) config('payments.allow_sandbox', false)) {
            Log::warning('payments.sandbox_in_production', []);
        }
    }

    /**
     * Interdit un cookie de session non Secure hors local/testing (ADR-007a).
     *
     * La valeur par défaut de `config/session.php` est déjà vraie hors
     * local/testing ; ce garde-fou refuse une surcharge explicite à false en
     * staging ou production, où l'API est servie en HTTPS.
     */
    private function guardSecureSessionCookie(): void
    {
        if ($this->app->environment(['production', 'staging']) && config('session.secure') !== true) {
            throw new \RuntimeException(
                'SESSION_SECURE_COOKIE doit valoir true hors local/testing (HTTPS obligatoire).',
            );
        }
    }

    /**
     * Définit les limiteurs de débit utilisés dans routes/api.php (#54).
     *
     * - `public-reads`     : 300 req/min/IP, liste, fiche, menu et lien magique.
     *   Une clé de service valide (SSR Next) ne consomme pas ce budget ; elle
     *   obtient 300 req/min par visiteur (IP transmise par Next) et un plafond
     *   global anti-abus de 6000 req/min. Sans IP visiteur valide, seul le
     *   plafond global s'applique.
     * - `public-media`     : 900 req/min/IP, photos signées. Budget séparé :
     *   l'optimiseur Next charge les images depuis l'IP du serveur web, et un
     *   menu à cache froid ne doit pas affamer les lectures JSON.
     * - `uploads`          : 10 req/min/utilisateur et 30 req/min/IP pour les
     *   uploads et suppressions de photos. Le décodage d'image est coûteux ;
     *   le limiteur `api` de 60 req/min est trop large pour cette surface.
     * - `public-clicks`    : 60 req/min/IP pour le clic public.
     * - `public-config`    : 60 req/min/IP pour la configuration publique.
     * - `subscription-checkout` : 10 req/min/utilisateur, souscription démo.
     * - `order-create`     : 10 req/min/IP pour la création d'une commande
     *   invitée (#72, ADR-028).
     * - `order-track`      : 30 req/min/IP pour le suivi référence +
     *   téléphone (#72, ADR-028).
     * - `payment-initiate` : 10 req/min/IP pour démarrer un paiement signé.
     * - `payment-link-probe` : 120 req/min/IP avant la vérification de
     *   signature, pour borner les URLs de paiement invalides.
     * - `payment-status`   : 60 req/min/IP pour relire un statut signé.
     * - `payment-retry`    : 10 req/min/IP pour une nouvelle tentative signée.
     * - `payment-webhook`  : 120 req/min/IP pour le webhook prestataire.
     * - `magic-link-writes`: 60 req/min par restaurant signé, après validation
     *   de la signature : une rafale invalide ne consomme pas le quota.
     * - `sanctum-csrf`     : 10 req/min/IP pour `/sanctum/csrf-cookie`, séparé
     *   du budget de connexion.
     * - `auth`             : 10 req/min/IP (ADR-007a, protection brute-force).
     * - `api`              : 60 req/min par utilisateur authentifié (ou IP).
     *
     * Chaque route porte explicitement son limiteur : `throttleApi()` n'est
     * plus appelé, car il plafonnait toutes les lectures à 60. Le test
     * `ApiRoutesThrottleTest` refuse une route API sans limiteur déclaré et
     * vérifie que le limiteur nommé existe.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('public-reads', function (Request $request) {
            if (SsrServiceKey::matches($request)) {
                $limits = [
                    // Plafond anti-abus, pas un budget produit : une clé fuie
                    // ne doit pas ouvrir un débit illimité sur les lectures.
                    Limit::perMinute(
                        max(1, (int) config('services.ssr.per_minute', 6000)),
                    )->by('ssr-global'),
                ];

                $clientIp = SsrServiceKey::clientIp($request);

                if ($clientIp !== null) {
                    // Une IP visiteuse ne peut pas épuiser le budget des
                    // autres visiteurs ; le plafond global reste partagé.
                    $limits[] = Limit::perMinute(
                        max(1, (int) config('services.ssr.per_client_per_minute', 300)),
                    )->by('ssr-client:'.$clientIp);
                }

                return $limits;
            }

            return Limit::perMinute(300)->by($request->ip());
        });

        RateLimiter::for('public-media', function (Request $request) {
            return Limit::perMinute(
                max(1, (int) config('media.public_per_minute', 900)),
            )->by($request->ip());
        });

        // Configuration publique (mode démo) : lecture légère, 60 req/min/IP.
        RateLimiter::for('public-config', function (Request $request) {
            return Limit::perMinute(60)->by('public-config:'.$request->ip());
        });

        // Souscription démo d'une offre payante : 10 req/min/utilisateur.
        RateLimiter::for('subscription-checkout', function (Request $request) {
            return Limit::perMinute(10)->by('subscription-checkout:'.($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('public-clicks', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        // Commandes invitées (ticket #72, ADR-028) : la création est plus
        // coûteuse qu'un clic et engage une commande réelle ; le suivi est une
        // lecture par couple référence + téléphone. Deux budgets séparés.
        RateLimiter::for('order-create', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('order-track', function (Request $request) {
            // La validation arrive après le middleware : borner la clé de
            // cache évite qu'une référence géante fasse grossir le stockage.
            $reference = $request->input('reference');
            $reference = is_string($reference) ? substr($reference, 0, 40) : '';
            $reference = strtoupper(trim($reference));

            // Deux budgets : le plafond par IP borne un client, et le plafond
            // par référence freine les essais répétés sur une même cible. Il
            // ne remplace pas le plafond IP, qui reste la borne globale.
            return [
                Limit::perMinute(30)->by('order-track-ip:'.$request->ip()),
                Limit::perMinute(10)->by('order-track-ref:'.$request->ip().':'.$reference),
            ];
        });

        // Annulation invitée (ticket #73) : même preuve que le suivi, mais une
        // écriture. Le budget reste par IP et par référence pour freiner les
        // essais répétés sans ouvrir un levier d'énumération.
        RateLimiter::for('order-cancel', function (Request $request) {
            $reference = $request->input('reference');
            $reference = is_string($reference) ? substr($reference, 0, 40) : '';
            $reference = strtoupper(trim($reference));

            return [
                Limit::perMinute(10)->by('order-cancel-ip:'.$request->ip()),
                Limit::perMinute(10)->by('order-cancel-ref:'.$request->ip().':'.$reference),
            ];
        });

        // Paiement en ligne (ticket #82, ADR-032) : le démarrage et la
        // nouvelle tentative ouvrent une intention chez le prestataire, donc
        // un budget resserré. La lecture de statut est plus fréquente (retour
        // navigateur, attente active) et le webhook doit absorber les reprises
        // du prestataire sans bloquer la file. `payment-link-probe` s'exécute
        // avant la signature pour borner les URLs invalides sans consommer le
        // budget métier.
        RateLimiter::for('payment-link-probe', function (Request $request) {
            return Limit::perMinute(120)->by('payment-link-probe:'.$request->ip());
        });

        RateLimiter::for('payment-initiate', function (Request $request) {
            return Limit::perMinute(10)->by('payment-initiate:'.$request->ip());
        });

        RateLimiter::for('payment-status', function (Request $request) {
            return Limit::perMinute(60)->by('payment-status:'.$request->ip());
        });

        RateLimiter::for('payment-retry', function (Request $request) {
            return Limit::perMinute(10)->by('payment-retry:'.$request->ip());
        });

        RateLimiter::for('payment-webhook', function (Request $request) {
            return Limit::perMinute(120)->by('payment-webhook:'.$request->ip());
        });

        // Cycle de commande restaurateur (ticket #73) : les lectures de la
        // liste et du détail ont un budget plus large que les actions, qui
        // engagent un changement d'état réel.
        RateLimiter::for('restaurant-orders', function (Request $request) {
            return Limit::perMinute(60)
                ->by('restaurant-orders:'.(optional($request->user())->id ?: $request->ip()));
        });

        RateLimiter::for('order-actions', function (Request $request) {
            return Limit::perMinute(30)
                ->by('order-actions:'.(optional($request->user())->id ?: $request->ip()));
        });

        // Back-office des commandes (ticket #75) : la liste et le détail sont
        // des lectures de support, partagées par un même budget. La révélation
        // de coordonnées est plus sensible et plus rare, donc plus bornée.
        RateLimiter::for('admin-orders', function (Request $request) {
            return Limit::perMinute(30)
                ->by('admin-orders:'.(optional($request->user())->id ?: $request->ip()));
        });

        RateLimiter::for('admin-order-reveals', function (Request $request) {
            return Limit::perMinute(10)
                ->by('admin-order-reveals:'.(optional($request->user())->id ?: $request->ip()));
        });

        // Journal d'erreurs admin (ticket #58) : lecture partagée, et
        // révélation du contexte et de la trace plus rare, donc plus bornée.
        RateLimiter::for('admin-errors', function (Request $request) {
            return Limit::perMinute(30)
                ->by('admin-errors:'.(optional($request->user())->id ?: $request->ip()));
        });

        RateLimiter::for('admin-error-reveals', function (Request $request) {
            return Limit::perMinute(10)
                ->by('admin-error-reveals:'.(optional($request->user())->id ?: $request->ip()));
        });

        // Remboursements admin (ticket #84) : une demande engage de l'argent
        // réel et une tentative chez le prestataire ; le budget est plus
        // resserré que les lectures de support.
        RateLimiter::for('admin-refunds', function (Request $request) {
            return Limit::perMinute(10)
                ->by('admin-refunds:'.(optional($request->user())->id ?: $request->ip()));
        });

        // Reversements admin (ticket #84) : enregistrer un reversement fige
        // des paiements ; la lecture de la liste partage le même budget.
        RateLimiter::for('admin-settlements', function (Request $request) {
            return Limit::perMinute(10)
                ->by('admin-settlements:'.(optional($request->user())->id ?: $request->ip()));
        });

        // Plans et abonnements (ticket #85) : le catalogue et l'assignation
        // sont des actions d'exploitation rares. Le budget est volontairement
        // resserré, et l'assignation reste tracée.
        RateLimiter::for('admin-plans', function (Request $request) {
            return Limit::perMinute(10)
                ->by('admin-plans:'.(optional($request->user())->id ?: $request->ip()));
        });

        // Compte client (ticket #74) : l'historique et le détail ont un budget
        // de lecture resserré à 30/min, distinct de `api` (60/min), pour que
        // le quota `client-orders` soit réellement mesurable. La création et
        // l'annulation d'une commande ont chacune leur budget d'écriture.
        RateLimiter::for('client-orders', function (Request $request) {
            return Limit::perMinute(30)
                ->by('client-orders:'.(optional($request->user())->id ?: $request->ip()));
        });

        RateLimiter::for('client-order-create', function (Request $request) {
            return Limit::perMinute(10)
                ->by('client-order-create:'.(optional($request->user())->id ?: $request->ip()));
        });

        RateLimiter::for('client-order-cancel', function (Request $request) {
            return Limit::perMinute(10)
                ->by('client-order-cancel:'.(optional($request->user())->id ?: $request->ip()));
        });

        // Changement de profil client (ticket #74) : la vérification du mot de
        // passe actuel est coûteuse et sensible au brute-force. Un budget plus
        // serré que le limiteur `api` protège cette écriture.
        RateLimiter::for('client-profile', function (Request $request) {
            return Limit::perMinute(10)
                ->by('client-profile:'.(optional($request->user())->id ?: $request->ip()));
        });

        RateLimiter::for('magic-link-writes', function (Request $request) {
            $restaurant = $request->route('restaurant');
            $key = is_string($restaurant) && $restaurant !== ''
                ? 'magic-link:'.$restaurant
                : $request->ip();

            return Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('sanctum-csrf', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by(optional($request->user())->id ?: $request->ip());
        });

        RateLimiter::for('uploads', function (Request $request) {
            $limits = [
                // Plafond par IP pour couvrir plusieurs comptes créés depuis
                // le même poste.
                Limit::perMinute(30)->by('uploads-ip:'.$request->ip()),
            ];

            $user = $request->user();

            if ($user !== null) {
                $limits[] = Limit::perMinute(10)->by('uploads-user:'.$user->getAuthIdentifier());
            }

            return $limits;
        });
    }
}
