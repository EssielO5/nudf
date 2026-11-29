<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AssignRequestId;
use App\Http\Resources\OrderResource;
use App\Http\Resources\PaymentOrderResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\PaymentStatusResource;
use App\Models\Order;
use App\Models\Payment;
use App\Payments\PaymentProvider;
use App\Payments\PaymentRejected;
use App\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Paiement en ligne d'une commande (ticket #82, ADR-032).
 *
 * Les trois routes de navigation sont signées et temporaires : la possession
 * de l'URL prouve que le navigateur vient de créer ou de suivre la commande,
 * sans transporter le téléphone dans l'URL. Aucune ne porte de donnée client.
 * Le statut et la relance renvoient une commande minimale (revue #83) : une
 * URL signée ne doit pas devenir un bearer de nom, d'adresse ou de notes.
 */
final class PaymentController extends Controller
{
    use AbortsWithErrorCode;

    public function __construct(
        private readonly PaymentService $payments,
        private readonly PaymentProvider $provider,
    ) {}

    public function start(string $order): JsonResponse
    {
        $model = Order::query()
            ->where('reference', Str::upper(trim($order)))
            ->first();

        if ($model === null) {
            $this->abortWithErrorCode('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
        }

        return $this->respondStart(
            $this->run(fn (): Payment => $this->payments->start($model)),
            $model,
        );
    }

    public function status(string $payment): JsonResponse
    {
        $model = $this->findPayment($payment);

        return $this->respondStatus(
            $this->run(fn (): Payment => $this->payments->refresh($model)),
            $model->order,
        );
    }

    public function retry(string $payment): JsonResponse
    {
        $model = $this->findPayment($payment);

        return $this->respondStatus(
            $this->run(fn (): Payment => $this->payments->retry($model)),
            $model->order,
            withAttemptLinks: true,
        );
    }

    public function webhook(Request $request): JsonResponse
    {
        try {
            $event = $this->provider->parseWebhook(
                $request->getContent(),
                $request->header('X-FEDAPAY-SIGNATURE'),
            );

            $this->payments->handleWebhook($event);
        } catch (PaymentRejected $rejection) {
            if ($rejection->errorCode === 'PAYMENT_WEBHOOK_SIGNATURE_INVALID') {
                // Trace bornée, sans payload ni en-tête : la valeur de la
                // signature et le contenu FedaPay ne doivent pas entrer au
                // journal. Le request_id corrèle avec les logs du proxy.
                Log::warning('payments.webhook_signature_invalid', [
                    'request_id' => $request->attributes->get(AssignRequestId::ATTRIBUTE),
                ]);
            }

            $this->abortWithErrorCode(
                $rejection->errorCode,
                $rejection->getMessage(),
                $rejection->status,
                $rejection->details,
            );
        }

        return response()->json(['ok' => true]);
    }

    private function findPayment(string $reference): Payment
    {
        $payment = Payment::query()
            ->where('merchant_reference', Str::upper(trim($reference)))
            ->first();

        if ($payment === null) {
            $this->abortWithErrorCode('PAYMENT_NOT_FOUND', 'Paiement introuvable.', 404);
        }

        return $payment;
    }

    /**
     * @param  callable(): Payment  $action
     */
    private function run(callable $action): Payment
    {
        try {
            return $action();
        } catch (PaymentRejected $rejection) {
            $this->abortWithErrorCode(
                $rejection->errorCode,
                $rejection->getMessage(),
                $rejection->status,
                $rejection->details,
            );
        }
    }

    private function respondStart(Payment $payment, ?Order $order): JsonResponse
    {
        $order ??= $payment->order;

        if ($order === null) {
            $this->abortWithErrorCode('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
        }

        $fresh = $order->fresh();

        if ($fresh === null) {
            $this->abortWithErrorCode('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
        }

        $fresh->load(['restaurant', 'items', 'statusEvents', 'latestPayment', 'refunds']);

        // TODO(#86): décision propriétaire sur le TTL des URLs signées
        // (ADR-032 fixe deux heures) et minimisation de la réponse de
        // démarrage. Le statut et la relance sont déjà minimaux (#83).
        return response()->json([
            'order' => new OrderResource($fresh),
            'payment' => new PaymentResource($payment),
        ]);
    }

    private function respondStatus(
        Payment $payment,
        ?Order $order,
        bool $withAttemptLinks = false,
    ): JsonResponse {
        $order ??= $payment->order;

        if ($order === null) {
            $this->abortWithErrorCode('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
        }

        $fresh = $order->fresh();

        if ($fresh === null) {
            $this->abortWithErrorCode('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
        }

        return response()->json([
            'order' => new PaymentOrderResource($fresh),
            'payment' => new PaymentStatusResource($payment, $withAttemptLinks),
        ]);
    }
}
