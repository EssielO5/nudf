<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ProcessRefundRequest;
use App\Http\Requests\Api\V1\StoreRefundRequest;
use App\Http\Resources\AdminRefundResource;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Payments\RefundRejected;
use App\Payments\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Remboursements admin (ticket #84, ADR-019).
 *
 * La route est réservée au rôle admin par le groupe `v1/admin` et par les
 * Policies. La demande est idempotente et ne peut jamais dépasser le montant
 * payé. MTN est tenté automatiquement chez FedaPay ; les autres moyens
 * restent manuels et sont clôturés par l'admin.
 */
final class AdminRefundController extends Controller
{
    use AbortsWithErrorCode;

    public function __construct(private readonly RefundService $refunds) {}

    public function store(StoreRefundRequest $request, int $payment): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        $model = Payment::query()->with('order')->find($payment);

        if ($model === null) {
            $this->abortWithErrorCode('PAYMENT_NOT_FOUND', 'Paiement introuvable.', 404);
        }

        if (! Gate::forUser($admin)->allows('refund', $model)) {
            $this->abortForbidden();
        }

        try {
            $refund = $this->refunds->request(
                $model,
                $admin,
                (int) $request->input('amount'),
                (string) $request->input('reason'),
                (string) $request->input('idempotency_key'),
            );
        } catch (RefundRejected $rejection) {
            $this->abortWithErrorCode(
                $rejection->errorCode,
                $rejection->getMessage(),
                $rejection->status,
                $rejection->details,
            );
        }

        $refund->loadMissing('payment');

        return response()->json(
            ['refund' => new AdminRefundResource($refund)],
            $refund->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function update(ProcessRefundRequest $request, int $refund): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        $model = Refund::query()->find($refund);

        if ($model === null) {
            $this->abortWithErrorCode('REFUND_NOT_FOUND', 'Remboursement introuvable.', 404);
        }

        if (! Gate::forUser($admin)->allows('process', $model)) {
            $this->abortForbidden();
        }

        try {
            $processed = $this->refunds->process(
                $model,
                $admin,
                (string) $request->input('status'),
                $request->input('provider_reference') === null
                    ? null
                    : (string) $request->input('provider_reference'),
            );
        } catch (RefundRejected $rejection) {
            $this->abortWithErrorCode(
                $rejection->errorCode,
                $rejection->getMessage(),
                $rejection->status,
                $rejection->details,
            );
        }

        $processed->loadMissing('payment');

        return response()->json(['refund' => new AdminRefundResource($processed)]);
    }
}
