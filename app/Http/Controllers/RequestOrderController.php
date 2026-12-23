<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRequestOrderRequest;
use App\Http\Requests\UpdateRequestOrderRequest;
use App\Models\PaymentTerm;
use App\Models\PurchaseRequest;
use App\Models\PurchaseSupplierQuote;
use App\Models\RequestOrder;
use App\Services\Purchase\RequestOrderFinancialService;
use App\Services\Purchase\RequestOrderNumberGenerator;
use App\Services\Purchase\SupplierTaxRateResolver;
use App\Services\RequestOrderPaymentScheduleService;
use App\Services\Supplier\SupplierServiceClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class RequestOrderController extends Controller
{
    protected $supplierServiceClient;

    protected $supplierTaxRateResolver;

    protected $financialService;

    protected $paymentScheduleService;

    public function __construct(
        SupplierServiceClient $supplierServiceClient,
        SupplierTaxRateResolver $supplierTaxRateResolver,
        RequestOrderFinancialService $financialService,
        RequestOrderPaymentScheduleService $paymentScheduleService
    ) {
        $this->supplierServiceClient = $supplierServiceClient;
        $this->supplierTaxRateResolver = $supplierTaxRateResolver;
        $this->financialService = $financialService;
        $this->paymentScheduleService = $paymentScheduleService;
    }

    /**
     * Liste des bons de commande.
     */
    public function index()
    {
        return response()->json([
            'success' => true,
            'data' => RequestOrder::with([
                'items',
                'paymentSchedules',
                'supplierQuote',
            ])->latest()->paginate(20),
        ]);
    }

    /**
     * Formulaire de création.
     */
    public function create()
    {
        return response()->json([
            'success' => true,
        ]);
    }

    /**
     * Configuration de paiement du BC.
     */
    public function paymentConfiguration(RequestOrder $purchaseOrder)
    {
        $triggerTypes = $purchaseOrder->paymentSchedules()
            ->pluck('trigger_type')
            ->filter()
            ->unique()
            ->values();

        $allowedModes = DB::table('payment_trigger_modes')
            ->join(
                'payment_triggers',
                'payment_triggers.id',
                '=',
                'payment_trigger_modes.payment_trigger_id'
            )
            ->whereIn('payment_triggers.code', $triggerTypes)
            ->where('payment_triggers.is_active', true)
            ->distinct()
            ->pluck('payment_trigger_modes.payment_mode')
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'payment_mode' => $purchaseOrder->payment_mode,

                /*
                 * Le nom de l'attribut exposé par l'API est conservé.
                 * Le stockage utilise payment_agent_employee_id, conformément
                 * au modèle RequestOrder transmis.
                 */
                'payment_agent_employee_id' =>
                    $purchaseOrder->payment_agent_employee_id,

                'allowed_payment_modes' => $allowedModes,
            ],
        ]);
    }

    /**
     * Enregistre le mode de paiement.
     */
    public function updatePaymentMode(
        Request $request,
        RequestOrder $purchaseOrder
    ) {
        $validated = $request->validate([
            'payment_mode' => [
                'required',
                Rule::in([
                    'DIRECT_SUPPLIER',
                    'ASSIGNED_AGENT',
                ]),
            ],

            'payment_agent_employee_id' => [
                'nullable',
                'integer',
                'required_if:payment_mode,ASSIGNED_AGENT',
            ],
        ]);

        $agentId = $validated['payment_mode'] === 'ASSIGNED_AGENT'
            ? $validated['payment_agent_employee_id']
            : null;

        $purchaseOrder->update([
            'payment_mode' => $validated['payment_mode'],
            'payment_agent_employee_id' => $agentId,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Mode de paiement enregistré.',
            'data' => [
                'payment_mode' => $purchaseOrder->payment_mode,
                'payment_agent_employee_id' =>
                    $purchaseOrder->payment_agent_employee_id,
            ],
        ]);
    }

    /**
     * Récupère le BC associé à un devis fournisseur.
     */
    public function showBySupplierQuote($supplierQuoteId)
    {
        $requestOrder = RequestOrder::with([
            'items.purchaseRequestItem',
            'paymentSchedules',
            'supplierQuote',
        ])
            ->where('supplier_quote_id', $supplierQuoteId)
            ->latest('id')
            ->first();

        if (!$requestOrder) {
            return response()->json([
                'success' => true,
                'data' => null,
                'message' => 'Aucun bon de commande associé à ce devis.',
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => $requestOrder,
        ]);
    }

    /**
     * Création du bon de commande à partir du devis sélectionné.
     *
     * Le devis fournit :
     * - le fournisseur ;
     * - les informations de paiement ;
     * - les pourcentages des échéances.
     *
     * Les montants du BC proviennent exclusivement de ses lignes.
     */
    public function store(
        StoreRequestOrderRequest $request,
         RequestOrderNumberGenerator $numberGenerator
    ): JsonResponse {
        $validated = $request->validated();

        try {
            /*
             * 1. Vérification d'un éventuel BC déjà créé.
             */
            $existingOrder = RequestOrder::with([
                'items.purchaseRequestItem',
                'paymentSchedules',
                'supplierQuote',
            ])
                ->where(
                    'supplier_quote_id',
                    $validated['supplier_quote_id']
                )
                ->first();

            if ($existingOrder) {
                return response()->json([
                    'success' => true,
                    'message' => 'Un bon de commande existe déjà pour ce devis.',
                    'data' => $existingOrder,
                ], 200);
            }

            /*
             * 2. Récupération initiale du devis.
             *
             * L'appel HTTP au Supplier Service est réalisé avant
             * la transaction afin de ne pas maintenir de verrou SQL
             * pendant un appel réseau.
             */
            $initialQuote = PurchaseSupplierQuote::where(
                'id',
                $validated['supplier_quote_id']
            )
                ->where(
                    'purchase_request_id',
                    $validated['purchase_request_id']
                )
                ->firstOrFail();

            /*
             * 3. Récupération du fournisseur.
             */
            $supplier = $this->supplierServiceClient->getSupplier(
                (int) $initialQuote->supplier_id
            );

            if (!$supplier || !is_array($supplier)) {
                throw new RuntimeException(
                    'Impossible de récupérer les informations du fournisseur depuis le Supplier Service.'
                );
            }

            $this->supplierTaxRateResolver->assertSupplierIsActive(
                $supplier
            );

            /*
             * 4. Résolution du taux de TVA selon le régime fiscal.
             */
            $vatRate = (string) $this->supplierTaxRateResolver
                ->resolveVatRate($supplier);

            /*
             * 5. Résolution du taux d'accise.
             *
             * Pour ITG STORE :
             * excise_right = 2
             *
             * Cette valeur est interprétée comme un taux de 2 %.
             * Si le fournisseur ne bénéficie d'aucun droit d'accise,
             * le taux appliqué est nul.
             *
             * On ne reprend donc plus systématiquement le taux
             * de configuration.
             */
            $exciseDutyRate = $this->resolveExciseDutyRate($supplier);

            /*
             * 6. Création transactionnelle du BC.
             */
            $purchaseOrder = DB::transaction(function () use (
                $validated,
                $supplier,
                $vatRate,
                $exciseDutyRate,
                $numberGenerator
            ) {
                /*
                 * Verrouillage de la DA.
                 */
                $purchaseRequest = PurchaseRequest::where(
                    'id',
                    $validated['purchase_request_id']
                )
                    ->lockForUpdate()
                    ->firstOrFail();

                /*
                 * Verrouillage du devis.
                 */
                $quote = PurchaseSupplierQuote::where(
                    'id',
                    $validated['supplier_quote_id']
                )
                    ->where(
                        'purchase_request_id',
                        $purchaseRequest->id
                    )
                    ->lockForUpdate()
                    ->firstOrFail();

                /*
                 * Vérification de cohérence du fournisseur.
                 */
                if ((int) $quote->supplier_id !== (int) $supplier['id']) {
                    throw new RuntimeException(
                        'Le fournisseur du devis a changé. Veuillez réessayer.'
                    );
                }

                if (!$quote->is_selected) {
                    throw new InvalidArgumentException(
                        'Le devis fournisseur doit être sélectionné avant de créer le bon de commande.'
                    );
                }

                /*
                 * Vérification d'idempotence sous verrou.
                 */
                $existingOrder = RequestOrder::where(
                    'supplier_quote_id',
                    $quote->id
                )
                    ->lockForUpdate()
                    ->first();

                if ($existingOrder) {
                    return $existingOrder->load([
                        'items',
                        'paymentSchedules',
                    ]);
                }

                /*
                 * 7. Récupération des articles de la DA.
                 *
                 * Chaque article du BC reprend les valeurs approuvées.
                 * Aucune répartition du montant du devis n'est effectuée.
                 */
                $purchaseRequestItems = $purchaseRequest
                    ->purchase_request_items()
                    ->lockForUpdate()
                    ->get();

                $itemsToCreate = [];
                $position = 1;

                foreach ($purchaseRequestItems as $requestItem) {
                    $approvedQuantity = (string) $requestItem->approved_quantity;
                    $approvedUnitPrice = (string) $requestItem->approved_amount;

                    /*
                     * On ignore les articles non approuvés.
                     */
                    if (
                        bccomp($approvedQuantity, '0', 3) <= 0
                        || bccomp($approvedUnitPrice, '0', 2) < 0
                    ) {
                        continue;
                    }

                    $itemsToCreate[] = [
                        'purchase_request_item_id' => $requestItem->id,

                        'designation' => $requestItem->designation,

                        'description' => $requestItem->description ?? null,

                        'specification' => $requestItem->specification ?? null,

                        'unit' => $requestItem->unit ?? null,

                        'quantity' => $approvedQuantity,

                        /*
                         * Prix unitaire HT approuvé dans la DA.
                         * Il reste modifiable dans le BC en brouillon.
                         */
                        'unit_price' => $approvedUnitPrice,

                        'discount_amount' => '0.00',

                        'tax_rate' => '0.0000',

                        'tax_amount' => '0.00',

                        'total_ht' => '0.00',

                        'total_amount' => '0.00',

                        'received_quantity' => 0,

                        'actual_unit_price' => '0.00',

                        'total_received_amount' => '0.00',

                        'position' => $position++,
                    ];
                }

                if (empty($itemsToCreate)) {
                    throw new InvalidArgumentException(
                        'Impossible de créer le bon de commande : aucun article ne possède une quantité et un montant approuvés.'
                    );
                }

                /*
                 * 8. Création initiale du BC.
                 *
                 * Les montants sont initialisés à zéro.
                 * Le service financier les calculera à partir des lignes.
                 *
                 * Le montant TTC du devis n'est volontairement
                 * pas utilisé ici.
                 */

                $orderNumber = $numberGenerator->generate();

                $purchaseOrder = RequestOrder::create([
                    'purchase_request_id' => $purchaseRequest->id,

                      'order_number' => $orderNumber,

                    'supplier_quote_id' => $quote->id,

                    'supplier_id' => $quote->supplier_id,

                    'supplier_name' => $supplier['name'] ?? null,

                    'supplier_tax_regime_snapshot' =>
                        $supplier['tax_regime'] ?? null,

                    'supplier_vat_number_snapshot' =>
                        $supplier['vat_number'] ?? null,

                    'order_date' => now()->toDateString(),

                    'subtotal' => '0.00',

                    'discount_amount' => '0.00',

                    'shipping_amount' => '0.00',

                    'tax_amount' => '0.00',

                    'total_amount' => '0.00',

                    'excise_duty_rate_snapshot' => $exciseDutyRate,

                    'vat_rate_snapshot' => $vatRate,

                    'taxable_amount_snapshot' => '0.00',

                    'excise_duty_amount_snapshot' => '0.00',

                    'vat_amount_snapshot' => '0.00',

                    'total_amount_snapshot' => '0.00',

                    'tax_calculated_at' => null,

                    'status' => 'DRAFT',

                    'created_by' => auth()->id(),
                ]);

                /*
                 * 9. Création des lignes.
                 */
                $purchaseOrder->items()->createMany($itemsToCreate);

                /*
                 * 10. Calcul financier réel à partir des lignes.
                 */
                $this->financialService->recalculate($purchaseOrder);

                /*
                 * 11. Création des échéances sur le TTC calculé du BC.
                 *
                 * Le montant du devis n'est pas utilisé.
                 */
                $this->paymentScheduleService->createFromQuote(
                    $purchaseOrder,
                    $quote
                );

                return $purchaseOrder->load([
                    'items.purchaseRequestItem',
                    'paymentSchedules',
                    'supplierQuote',
                ]);
            });

            return response()->json([
                'success' => true,
                'message' => 'Bon de commande créé avec succès.',
                'data' => $purchaseOrder,
            ], 201);
        } catch (Throwable $e) {
            Log::error(
                'Erreur lors de la création du bon de commande.',
                [
                    'purchase_request_id' =>
                        $validated['purchase_request_id'] ?? null,

                    'supplier_quote_id' =>
                        $validated['supplier_quote_id'] ?? null,

                    'error' => $e->getMessage(),
                ]
            );

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e instanceof InvalidArgumentException ? 422 : 500);
        }
    }

    /**
     * Résout le taux d'accise depuis le fournisseur.
     *
     * excise_right = 2 signifie un taux de 2 %.
     * null ou 0 signifie aucune accise.
     */
    private function resolveExciseDutyRate(array $supplier)
    {
        $value = $supplier['excise_right'] ?? null;

        if ($value === null || $value === '') {
            return '0.0000';
        }

        if (!is_numeric($value)) {
            throw new InvalidArgumentException(
                'La valeur excise_right du fournisseur est invalide.'
            );
        }

        $rate = (string) $value;

        if (bccomp($rate, '0', 4) < 0) {
            throw new InvalidArgumentException(
                'Le taux d’accise du fournisseur ne peut pas être négatif.'
            );
        }

        return bcadd($rate, '0', 4);
    }

    /**
     * Affiche un bon de commande.
     */
    public function show(RequestOrder $requestOrder)
    {
        return response()->json([
            'success' => true,
            'data' => $requestOrder->load([
                'items.purchaseRequestItem',
                'paymentSchedules',
                'supplierQuote',
                'financialCommitment',
            ]),
        ]);
    }

    /**
     * Affiche le formulaire de modification.
     */
    public function edit(RequestOrder $requestOrder)
    {
        return response()->json([
            'success' => true,
            'data' => $requestOrder->load([
                'items',
                'paymentSchedules',
            ]),
        ]);
    }

    /**
     * Les modifications financières du BC sont effectuées
     * par les endpoints des lignes et non par ce endpoint général.
     */
    public function update(
        UpdateRequestOrderRequest $request,
        RequestOrder $requestOrder
    ) {
        if ($requestOrder->status !== 'DRAFT') {
            return response()->json([
                'success' => false,
                'message' => 'Seul un bon de commande en brouillon peut être modifié.',
            ], 409);
        }

        $validated = $request->validated();

        $allowedFields = [
            'order_date',
            'delivery_date',
            'notes',
        ];

        $data = [];

        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $validated)) {
                $data[$field] = $validated[$field];
            }
        }

        $requestOrder->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Bon de commande mis à jour.',
            'data' => $requestOrder->fresh([
                'items',
                'paymentSchedules',
            ]),
        ]);
    }

    /**
     * Suppression du BC.
     *
     * On ne supprime pas un BC qui a déjà des réceptions
     * ou des paiements enregistrés.
     */
    public function destroy(RequestOrder $requestOrder)
    {
        if ($requestOrder->status !== 'DRAFT') {
            return response()->json([
                'success' => false,
                'message' => 'Seul un bon de commande en brouillon peut être supprimé.',
            ], 409);
        }

        if (
            $requestOrder->receipts()->exists()
            || $requestOrder->paymentSchedules()
                ->where('paid_amount', '>', 0)
                ->exists()
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Ce bon de commande possède déjà des opérations financières ou des réceptions.',
            ], 409);
        }

        DB::transaction(function () use ($requestOrder) {
            $requestOrder->paymentSchedules()->delete();
            $requestOrder->items()->delete();
            $requestOrder->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Bon de commande supprimé.',
        ]);
    }
}