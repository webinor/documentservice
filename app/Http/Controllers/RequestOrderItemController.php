<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRequestOrderItemRequest;
use App\Http\Requests\UpdateRequestOrderItemRequest;
use App\Models\RequestOrder;
use App\Models\RequestOrderItem;
use App\Services\Purchase\RequestOrderFinancialService;
use App\Services\RequestOrderPaymentScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

class RequestOrderItemController extends Controller
{
    protected $financialService;

    protected $paymentScheduleService;

    public function __construct(
        RequestOrderFinancialService $financialService,
        RequestOrderPaymentScheduleService $paymentScheduleService
    ) {
        $this->financialService = $financialService;
        $this->paymentScheduleService = $paymentScheduleService;
    }

    /**
     * Liste les articles d'un BC.
     */
    public function index(RequestOrder $requestOrder): JsonResponse
    {
        $requestOrder->load([
            'items.purchaseRequestItem',
            'paymentSchedules',
        ]);

        return response()->json([
            'success' => true,
            'data' => $requestOrder->items,
        ]);
    }

    /**
     * Vérifie que le BC est encore modifiable.
     *
     * tax_calculated_at indique le dernier calcul fiscal.
     * Ce champ ne signifie pas que le BC a été émis.
     */
    private function ensureOrderIsEditable(RequestOrder $requestOrder)
    {
        if ($requestOrder->status !== 'DRAFT') {
            abort(
                409,
                'Ce bon de commande n’est plus en brouillon. Ses articles ne sont plus modifiables.'
            );
        }
    }

    /**
     * Vérifie que la ligne appartient au BC demandé.
     */
    private function ensureItemBelongsToOrder(
        RequestOrder $requestOrder,
        RequestOrderItem $item
    ) {
        if ((int) $item->request_order_id !== (int) $requestOrder->id) {
            abort(404, 'Cet article n’appartient pas à ce bon de commande.');
        }
    }

    /**
     * Vérifie qu'aucune réception ne bloque une modification financière.
     */
    private function ensureItemHasNoReception(RequestOrderItem $item)
    {
        if (
            (int) $item->received_quantity > 0
            || $item->receipts()->exists()
        ) {
            abort(
                409,
                'Cet article a déjà fait l’objet d’une réception. Sa quantité et son prix ne peuvent plus être modifiés.'
            );
        }
    }

    /**
     * Ajoute un article au BC.
     */
    public function store(
        StoreRequestOrderItemRequest $request,
        RequestOrder $requestOrder
    ): JsonResponse {
        $validated = $request->validated();

        try {
            $item = DB::transaction(function () use (
                $validated,
                $requestOrder
            ) {
                $order = RequestOrder::whereKey($requestOrder->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->ensureOrderIsEditable($order);

                /*
                 * Vérification des échéances avant toute modification
                 * du montant financier du BC.
                 */
                $this->assertSchedulesCanBeRecalculated($order);

                $lastPosition = (int) $order->items()
                    ->max('position');

                $item = $order->items()->create([
                    'designation' => $validated['designation'] ?? null,
                    'quantity' => $validated['quantity'] ?? '1.000',
                    'unit_price' => $validated['unit_price'] ?? '0.00',
                    'discount_amount' => '0.00',
                    'received_quantity' => 0,
                    'actual_unit_price' => '0.00',
                    'total_received_amount' => '0.00',
                    'tax_rate' => '0.0000',
                    'tax_amount' => '0.00',
                    'total_ht' => '0.00',
                    'total_amount' => '0.00',
                    'position' => $lastPosition + 1,
                ]);

                $this->financialService->recalculate($order);

                $this->paymentScheduleService->recalculateAmounts($order);

                return $item->fresh();
            });

            return response()->json([
                'success' => true,
                'message' => 'Article ajouté au bon de commande.',
                'data' => $item,
                'financial_summary' => $requestOrder->fresh([
                    'items',
                    'paymentSchedules',
                ]),
            ], 201);
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    /**
     * Affiche un article.
     */
    public function show(
        RequestOrder $requestOrder,
        RequestOrderItem $item
    ): JsonResponse {
        $this->ensureItemBelongsToOrder($requestOrder, $item);

        return response()->json([
            'success' => true,
            'data' => $item->load('purchaseRequestItem'),
        ]);
    }

    /**
     * Modifie un article.
     */
    public function update(
        UpdateRequestOrderItemRequest $request,
        RequestOrder $requestOrder,
        RequestOrderItem $item
    ): JsonResponse {
        $validated = $request->validated();

        try {
            $updatedItem = DB::transaction(function () use (
                $validated,
                $requestOrder,
                $item
            ) {
                $order = RequestOrder::whereKey($requestOrder->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->ensureOrderIsEditable($order);

                $lockedItem = $order->items()
                    ->whereKey($item->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->ensureItemBelongsToOrder($order, $lockedItem);

                $financialFields = [
                    'designation',
                    'quantity',
                    'unit_price',
                ];

                $financialChange = false;

                foreach ($financialFields as $field) {
                    if (array_key_exists($field, $validated)) {
                        $financialChange = true;
                        break;
                    }
                }

                if ($financialChange) {
                    $this->ensureItemHasNoReception($lockedItem);
                    $this->assertSchedulesCanBeRecalculated($order);
                }

                /*
                 * Les champs financiers modifiables sont limités
                 * à la désignation, la quantité et le prix unitaire HT.
                 */
                foreach ([
                    'designation',
                    'quantity',
                    'unit_price',
                ] as $field) {
                    if (array_key_exists($field, $validated)) {
                        $lockedItem->{$field} = $validated[$field];
                    }
                }

                /*
                 * Les informations de réception restent distinctes
                 * des informations de commande.
                 */
                if (array_key_exists('received_quantity', $validated)) {
                    $lockedItem->received_quantity =
                        $validated['received_quantity'];
                }

                if (array_key_exists('actual_unit_price', $validated)) {
                    $lockedItem->actual_unit_price =
                        $validated['actual_unit_price'];
                }

                if (
                    array_key_exists('received_quantity', $validated)
                    || array_key_exists('actual_unit_price', $validated)
                ) {
                    $lockedItem->total_received_amount = bcmul(
                        (string) $lockedItem->received_quantity,
                        (string) $lockedItem->actual_unit_price,
                        2
                    );
                }

                $lockedItem->save();

                if ($financialChange) {
                    $this->financialService->recalculate($order);

                    $this->paymentScheduleService->recalculateAmounts(
                        $order
                    );
                }

                return $lockedItem->fresh();
            });

            return response()->json([
                'success' => true,
                'message' => 'Article du bon de commande mis à jour.',
                'data' => $updatedItem,
                'financial_summary' => $requestOrder->fresh([
                    'items',
                    'paymentSchedules',
                ]),
            ]);
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    /**
     * Supprime un article.
     */
    public function destroy(
        RequestOrder $requestOrder,
        RequestOrderItem $item
    ): JsonResponse {
        try {
            DB::transaction(function () use (
                $requestOrder,
                $item
            ) {
                $order = RequestOrder::whereKey($requestOrder->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->ensureOrderIsEditable($order);

                $lockedItem = $order->items()
                    ->whereKey($item->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->ensureItemBelongsToOrder($order, $lockedItem);
                $this->ensureItemHasNoReception($lockedItem);
                $this->assertSchedulesCanBeRecalculated($order);

                $lockedItem->delete();

                $this->financialService->recalculate($order);

                $this->paymentScheduleService->recalculateAmounts($order);
            });

            return response()->json([
                'success' => true,
                'message' => 'Article supprimé du bon de commande.',
                'data' => $requestOrder->fresh([
                    'items',
                    'paymentSchedules',
                ]),
            ]);
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    /**
     * Vérifie les échéances avant de modifier le montant du BC.
     */
    private function assertSchedulesCanBeRecalculated(
        RequestOrder $requestOrder
    ) {
        $schedules = $requestOrder->paymentSchedules()
            ->lockForUpdate()
            ->get();

        foreach ($schedules as $schedule) {
            if (
                bccomp((string) $schedule->paid_amount, '0.00', 2) > 0
                || in_array($schedule->status, [
                    'PAID',
                    'PARTIALLY_PAID',
                    'CANCELLED',
                ], true)
                || $schedule->receipts()->exists()
            ) {
                throw new InvalidArgumentException(
                    'Le montant du bon de commande ne peut plus être modifié car une échéance a déjà été payée, justifiée ou annulée.'
                );
            }
        }
    }

    /**
     * Réponse d'erreur homogène.
     */
    private function errorResponse(Throwable $e): JsonResponse
    {
        $status = $e instanceof InvalidArgumentException
            ? 422
            : 500;

        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
        ], $status);
    }
}