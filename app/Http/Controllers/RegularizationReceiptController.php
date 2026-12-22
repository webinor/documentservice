<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRegularizationReceiptRequest;
use App\Http\Requests\SyncRegularizationReceiptItemsRequest;
use App\Http\Requests\UpdateRegularizationReceiptRequest;
use App\Models\Misc\Document;
use App\Models\RegularizationReceipt;
use App\Services\Common\FileManager;
use App\Services\Document\DocumentService;
use App\Services\RegularizationReceiptCompletionService;
use App\Services\ResponsibilityService;
use App\Services\WorkflowServiceClient;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class RegularizationReceiptController extends Controller
{

 private DocumentService $documentService;

  

    public function __construct(
        DocumentService $documentService
    ) {
        $this->documentService = $documentService;
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        //
    }


 
/**
 * Confirme la transmission physique de tous les justificatifs
 * d'une fiche de régularisation.
 *
 * Cette opération est appelée par le Workflow Service
 * avant l'enregistrement de la signature du bénéficiaire.
 *
 * POST /api/documents/{document}/regularization-receipts/confirm-physical-transmission
 *
 * L'opération est idempotente :
 * - un justificatif déjà reçu reste reçu ;
 * - la date de première réception est conservée ;
 * - l'employé de première réception est conservé.
 */
public function confirmPhysicalTransmission(
    Request $request,
    int $document
): JsonResponse {
    /*
     * 1. Validation du payload envoyé par le Workflow Service.
     */
    // $validated = $request->validate([
    //     'document_uuid' => ['required', 'uuid'],

    //     // Identifiants de l'acteur
    //     'received_by' => ['required', 'integer', 'min:1'],
    //     'received_by_employee_id' => ['required', 'integer', 'min:1'],
    //     'received_by_role_id' => ['nullable', 'integer', 'min:1'],

    //     // Informations de l'acteur
    //     'received_by_name' => ['required', 'string', 'max:255'],
    //     'received_by_type' => ['required', 'string', 'max:100'],
    //     'received_by_role' => ['nullable', 'string', 'max:255'],
    //     'received_by_department' => ['nullable', 'string', 'max:255'],

        // // Informations de l'opération
        // 'source' => ['required', 'string', 'max:100'],
        // 'transaction_type_code' => ['required', 'string', 'max:100'],
    // ]);

    $validated = $request->validate([
        'document_uuid' => ['required', 'uuid'],
    'received_by_source' => ['required', 'in:USER,SYSTEM'],

'received_by' => [
    'nullable',
    'required_if:received_by_source,USER',
    'integer',
    'min:1',
],

'received_by_employee_id' => [
    'nullable',
    'required_if:received_by_source,USER',
    'integer',
    'min:1',
],

'received_by_role_id' => ['nullable', 'integer', 'min:1'],

'received_by_name' => ['required', 'string', 'max:255'],
'received_by_type' => ['required', 'string', 'max:100'],
'received_by_role' => ['nullable', 'string', 'max:255'],
'received_by_department' => ['nullable', 'string', 'max:255'],

      // Informations de l'opération
        'source' => ['required', 'string', 'max:100'],
        'transaction_type_code' => ['required', 'string', 'max:100'],

]);

    $requestId = (string) Str::uuid();

    $transactionTypeCode = strtoupper(
        trim($validated['transaction_type_code'])
    );

    Log::info(
        'Début de la confirmation automatique de transmission physique.',
        [
            'request_id' => $requestId,
            'document_id' => $document,
            'document_uuid' => $validated['document_uuid'],
            'received_by' => $validated['received_by'],
            'received_by_employee_id' => $validated['received_by_employee_id'],
            'received_by_role_id' => $validated['received_by_role_id'] ?? null,
            'received_by_name' => $validated['received_by_name'],
            'received_by_type' => $validated['received_by_type'],
            'received_by_role' => $validated['received_by_role'] ?? null,
            'received_by_department' => $validated['received_by_department'] ?? null,
            'source' => $validated['source'],
            'transaction_type_code' => $transactionTypeCode,
        ]
    );

    /*
     * 2. Vérifier le type de transaction.
     */
    if ($transactionTypeCode !== 'REGULARIZATION_SETTLEMENT') {
        Log::warning(
            'Confirmation physique refusée : type de transaction invalide.',
            [
                'request_id' => $requestId,
                'document_id' => $document,
                'transaction_type_code' => $transactionTypeCode,
            ]
        );

        return response()->json([
            'success' => false,
            'message' =>
                'La confirmation physique est autorisée uniquement lors de la régularisation.',
            'error_code' => 'INVALID_PHYSICAL_TRANSMISSION_TRANSACTION',
            'request_id' => $requestId,
        ], 422);
    }

    try {
        /*
         * 3. Vérifier le document, sa fiche et ses justificatifs,
         * puis mettre à jour tous les justificatifs dans une
         * seule transaction de base de données.
         */
        $result = DB::transaction(function () use (
            $document,
            $validated,
            $requestId
        ) {
            /*
             * 3.1. Verrouiller le document.
             */
            $documentModel = Document::query()
                ->where('id', $document)
                ->where('uuid', $validated['document_uuid'])
                ->lockForUpdate()
                ->first();

            if (!$documentModel) {
                return [
                    'http_status' => 404,
                    'body' => [
                        'success' => false,
                        'message' =>
                            'Document introuvable ou UUID non correspondant.',
                        'error_code' => 'DOCUMENT_NOT_FOUND',
                        'request_id' => $requestId,
                    ],
                ];
            }

            /*
             * 3.2. Vérifier l'existence de la fiche.
             */
            $sheet = $documentModel->regularization_sheet;

            if (!$sheet) {
                return [
                    'http_status' => 404,
                    'body' => [
                        'success' => false,
                        'message' =>
                            'Aucune fiche de régularisation associée au document.',
                        'error_code' => 'REGULARIZATION_SHEET_NOT_FOUND',
                        'request_id' => $requestId,
                    ],
                ];
            }

            /*
             * 3.3. Charger et verrouiller les justificatifs.
             */
            $receipts = RegularizationReceipt::query()
                ->where('regularization_sheet_id', $sheet->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($receipts->isEmpty()) {
                Log::warning(
                    'Aucun justificatif trouvé pour la fiche de régularisation.',
                    [
                        'request_id' => $requestId,
                        'document_id' => $documentModel->id,
                        'regularization_sheet_id' => $sheet->id,
                    ]
                );

                return [
                    'http_status' => 422,
                    'body' => [
                        'success' => false,
                        'message' =>
                            'Aucun justificatif n’est enregistré pour cette fiche.',
                        'error_code' => 'NO_REGULARIZATION_RECEIPTS',
                        'request_id' => $requestId,
                    ],
                ];
            }

            /*
 * 3.3.1. Empêcher une double confirmation.
 */
$allAlreadyReceived = $receipts->every(
    fn ($receipt) => (bool) $receipt->physical_receipt_received
);

if ($allAlreadyReceived) {
    Log::warning(
        'Double confirmation physique ignorée.',
        [
            'request_id' => $requestId,
            'document_id' => $documentModel->id,
            'regularization_sheet_id' => $sheet->id,
            'total_receipts' => $receipts->count(),
            'received_by' => $validated['received_by'] ?? null,
            'received_by_source' => $validated['received_by_source'],
        ]
    );

    throw new Exception(json_encode([
            'request_id' => $requestId,
            'document_id' => $documentModel->id,
            'regularization_sheet_id' => $sheet->id,
            'total_receipts' => $receipts->count(),
            'received_by' => $validated['received_by'] ?? null,
            'received_by_source' => $validated['received_by_source'],
        ]), 1);


    return [
    'http_status' => 200,
    'body' => [
        'success' => true,
        'already_confirmed' => true,
        'message' => 'La transmission physique a déjà été confirmée.',
        'request_id' => $requestId,
    ],
];


    return [
        'http_status' => 409,
        'body' => [
            'success' => false,
            'message' => 'La transmission physique a déjà été confirmée.',
            'error_code' => 'PHYSICAL_TRANSMISSION_ALREADY_CONFIRMED',
            'request_id' => $requestId,
        ],
    ];
}

            /*
             * 3.4. Mettre à jour les justificatifs.
             *
             * La colonne physical_receipt_received_by stocke
             * l'identifiant de l'employé.
             */
            $now = now();

            $updatedCount = 0;
            $alreadyReceivedCount = 0;

            foreach ($receipts as $receipt) {
                if ((bool) $receipt->physical_receipt_received) {
                    $alreadyReceivedCount++;

                    // Préserver la première réception.
                    continue;
                }

                $receipt->physical_receipt_received = true;
                $receipt->physical_receipt_received_at = $now;
                $receipt->physical_receipt_received_by =
                    $validated['received_by_employee_id'];

                $receipt->save();

                $updatedCount++;
            }

            /*
             * 3.5. Vérifier que tous les justificatifs
             * sont effectivement marqués comme reçus.
             */
            $receivedCount = RegularizationReceipt::query()
                ->where('regularization_sheet_id', $sheet->id)
                ->where('physical_receipt_received', true)
                ->count();

            $totalCount = $receipts->count();

            if ($receivedCount !== $totalCount) {
                throw new \RuntimeException(
                    sprintf(
                        'Confirmation physique incomplète : %d justificatif(s) reçu(s) sur %d.',
                        $receivedCount,
                        $totalCount
                    )
                );
            }

            Log::info(
                'Transmission physique confirmée pour tous les justificatifs.',
                [
                    'request_id' => $requestId,
                    'document_id' => $documentModel->id,
                    'document_uuid' => $documentModel->uuid,
                    'regularization_sheet_id' => $sheet->id,
                    'total_receipts' => $totalCount,
                    'updated_receipts' => $updatedCount,
                    'already_received_receipts' => $alreadyReceivedCount,
                    'received_by' => $validated['received_by'],
                    'received_by_employee_id' => $validated['received_by_employee_id'],
                    'received_by_name' => $validated['received_by_name'],
                    'source' => $validated['source'],
                ]
            );

            return [
                'http_status' => 200,
                'body' => [
                    'success' => true,
                    'message' =>
                        'La transmission physique de tous les justificatifs a été confirmée.',
                    'request_id' => $requestId,
                    'data' => [
                        'document_id' => $documentModel->id,
                        'document_uuid' => $documentModel->uuid,
                        'regularization_sheet_id' => $sheet->id,
                        'total_receipts' => $totalCount,
                        'updated_receipts' => $updatedCount,
                        'already_received_receipts' => $alreadyReceivedCount,
                        'all_receipts_received' => true,
                        'received_by' => [
                            'user_id' => $validated['received_by'],
                            'employee_id' => $validated['received_by_employee_id'],
                            'role_id' => $validated['received_by_role_id'] ?? null,
                            'name' => $validated['received_by_name'],
                            'type' => $validated['received_by_type'],
                            'role' => $validated['received_by_role'] ?? null,
                            'department' => $validated['received_by_department'] ?? null,
                        ],
                    ],
                ],
            ];
        }, 3);

        return response()->json(
            $result['body'],
            $result['http_status']
        );

    } catch (Throwable $exception) {
        Log::error(
            'Échec de la confirmation automatique de transmission physique.',
            [
                'request_id' => $requestId,
                'document_id' => $document,
                'document_uuid' => $validated['document_uuid'],
                'transaction_type_code' => $transactionTypeCode,
                'received_by' => $validated['received_by'],
                'received_by_employee_id' => $validated['received_by_employee_id'],
                'exception' => get_class($exception),
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]
        );

        return response()->json([
            'success' => false,
            'message' =>
                'Impossible de confirmer la transmission physique des justificatifs.',
            'error_code' => 'PHYSICAL_TRANSMISSION_CONFIRMATION_ERROR',
            'request_id' => $requestId,
        ], 500);
    }
}

    /**
 * Confirme la transmission physique de tous les justificatifs
 * d'une fiche de régularisation.
 *
 * Cette opération est appelée par le Workflow Service
 * avant l'enregistrement de la signature du bénéficiaire.
 *
 * POST /api/documents/{document}/regularization-receipts/confirm-physical-transmission
 *
 * L'opération est idempotente :
 * - un justificatif déjà reçu reste reçu ;
 * - la date de première réception est conservée ;
 * - l'employé de première réception est conservé.
 *
 * @param Request $request
 * @param int $document
 * @return JsonResponse
 */
public function OldconfirmPhysicalTransmission(
    Request $request,
    int $document
)//: JsonResponse
 {
    /*
     * 1. Validation du payload envoyé par le Workflow Service.
     */
    // return
    $validated = $request->validate([
        'document_uuid' => ['required', 'string'],
        'received_by' => ['required', 'integer'],
        'received_by_name' => ['required', 'string', 'max:255'],
        'received_by_type' => ['required', 'string', 'max:100'],
        'received_by_role' => ['required', 'string', 'max:255'],
        'source' => ['required', 'string', 'max:100'],
        'transaction_type_code' => ['required', 'string', 'max:100'],
    ]);

    $requestId = (string) Str::uuid();

    $transactionTypeCode = strtoupper(
        trim($validated['transaction_type_code'])
    );

    Log::info(
        'Début de la confirmation automatique de transmission physique.',
        [
            'request_id' => $requestId,
            'document_id' => $document,
            'document_uuid' => $validated['document_uuid'],
            'received_by' => $validated['received_by'],
            'received_by_name' => $validated['received_by_name'],
            'source' => $validated['source'],
            'transaction_type_code' => $transactionTypeCode,
        ]
    );

    /*
     * 2. Vérifier le type de transaction.
     *
     * La transmission est confirmée à la régularisation,
     * et non au paiement de l'avance.
     */
    if ($transactionTypeCode !== 'REGULARIZATION_SETTLEMENT') {
        Log::warning(
            'Confirmation physique refusée : type de transaction invalide.',
            [
                'request_id' => $requestId,
                'document_id' => $document,
                'transaction_type_code' => $transactionTypeCode,
            ]
        );

        return response()->json([
            'success' => false,
            'message' =>
                'La confirmation physique est autorisée uniquement lors de la régularisation.',
            'error_code' => 'INVALID_PHYSICAL_TRANSMISSION_TRANSACTION',
            'request_id' => $requestId,
        ], 422);
    }

    try {
        /*
         * 3. Vérifier le document, sa fiche et ses justificatifs,
         * puis mettre à jour tous les justificatifs dans une
         * seule transaction de base de données.
         */
        $result = DB::transaction(function () use (
            $document,
            $validated,
            $requestId
        ) {
            /*
             * 3.1. Verrouiller le document pour éviter que deux
             * requêtes concurrentes traitent simultanément
             * la même fiche.
             */
            $documentModel = Document::query()
                ->where('id', $document)
                ->where('uuid', $validated['document_uuid'])
                ->lockForUpdate()
                ->first();

            if (!$documentModel) {
                return [
                    'http_status' => 404,
                    'body' => [
                        'success' => false,
                        'message' =>
                            'Document introuvable ou UUID non correspondant.',
                        'error_code' => 'DOCUMENT_NOT_FOUND',
                        'request_id' => $requestId,
                    ],
                ];
            }

            /*
             * 3.2. Vérifier l'existence de la fiche.
             */
            $sheet = $documentModel->regularization_sheet;

            if (!$sheet) {
                return [
                    'http_status' => 404,
                    'body' => [
                        'success' => false,
                        'message' =>
                            'Aucune fiche de régularisation associée au document.',
                        'error_code' => 'REGULARIZATION_SHEET_NOT_FOUND',
                        'request_id' => $requestId,
                    ],
                ];
            }

            /*
             * 3.3. Charger et verrouiller les justificatifs.
             */
            $receipts = RegularizationReceipt::query()
                ->where('regularization_sheet_id', $sheet->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /*
             * Sans justificatif, nous ne pouvons pas confirmer
             * que la transmission des pièces a été enregistrée.
             */
            if ($receipts->isEmpty()) {
                Log::warning(
                    'Aucun justificatif trouvé pour la fiche de régularisation.',
                    [
                        'request_id' => $requestId,
                        'document_id' => $documentModel->id,
                        'regularization_sheet_id' => $sheet->id,
                    ]
                );

                return [
                    'http_status' => 422,
                    'body' => [
                        'success' => false,
                        'message' =>
                            'Aucun justificatif n’est enregistré pour cette fiche.',
                        'error_code' => 'NO_REGULARIZATION_RECEIPTS',
                        'request_id' => $requestId,
                    ],
                ];
            }

            /*
             * 3.4. Mettre à jour les justificatifs.
             *
             * Si un justificatif est déjà reçu, on conserve
             * son historique de première réception.
             */
            $now = now();

            $updatedCount = 0;
            $alreadyReceivedCount = 0;

            foreach ($receipts as $receipt) {
                $alreadyReceived =
                    (bool) $receipt->physical_receipt_received;

                if ($alreadyReceived) {
                    $alreadyReceivedCount++;

                    /*
                     * Ne pas écraser la date ou l'employé
                     * d'une réception déjà enregistrée.
                     */
                    continue;
                }

                $receipt->physical_receipt_received = true;
                $receipt->physical_receipt_received_at = $now;
                $receipt->physical_receipt_received_by =
                    $validated['received_by'];

                $receipt->save();

                $updatedCount++;
            }

            /*
             * 3.5. Vérifier le résultat avant de confirmer
             * le succès de l'opération.
             */
            $receivedCount = RegularizationReceipt::query()
                ->where('regularization_sheet_id', $sheet->id)
                ->where('physical_receipt_received', true)
                ->count();

            $totalCount = $receipts->count();

            if ($receivedCount !== $totalCount) {
                /*
                 * Une exception annule toute la transaction.
                 */
                throw new \RuntimeException(
                    sprintf(
                        'Confirmation physique incomplète : %d justificatif(s) reçu(s) sur %d.',
                        $receivedCount,
                        $totalCount
                    )
                );
            }

            Log::info(
                'Transmission physique confirmée pour tous les justificatifs.',
                [
                    'request_id' => $requestId,
                    'document_id' => $documentModel->id,
                    'document_uuid' => $documentModel->uuid,
                    'regularization_sheet_id' => $sheet->id,
                    'total_receipts' => $totalCount,
                    'updated_receipts' => $updatedCount,
                    'already_received_receipts' => $alreadyReceivedCount,
                    'received_by' => $validated['received_by'],
                    'source' => $validated['source'],
                ]
            );

            return [
                'http_status' => 200,
                'body' => [
                    'success' => true,
                    'message' =>
                        'La transmission physique de tous les justificatifs a été confirmée.',
                    'request_id' => $requestId,
                    'data' => [
                        'document_id' => $documentModel->id,
                        'document_uuid' => $documentModel->uuid,
                        'regularization_sheet_id' => $sheet->id,
                        'total_receipts' => $totalCount,
                        'updated_receipts' => $updatedCount,
                        'already_received_receipts' =>
                            $alreadyReceivedCount,
                        'all_receipts_received' => true,
                    ],
                ],
            ];
        }, 3);

        return response()->json(
            $result['body'],
            $result['http_status']
        );
    } catch (Throwable $exception) {
        Log::error(
            'Échec de la confirmation automatique de transmission physique.',
            [
                'request_id' => $requestId,
                'document_id' => $document,
                'document_uuid' => $validated['document_uuid'],
                'transaction_type_code' => $transactionTypeCode,
                'exception' => get_class($exception),
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]
        );

        return response()->json([
            'success' => false,
            'message' =>
                'Impossible de confirmer la transmission physique des justificatifs.',
            'error_code' => 'PHYSICAL_TRANSMISSION_CONFIRMATION_ERROR',
            'request_id' => $requestId,
        ], 500);
    }
}


   /**
 * Enregistre la réception physique d'une pièce justificative.
 *
 * Seul un utilisateur possédant la responsabilité TREASURER
 * peut modifier ce statut.
 *
 * PATCH /api/documents/regularization-receipts/{receipt}/physical-receipt
 *
 * Payload :
 * {
 *     "received": true
 * }
 *
 * @param Request $request
 * @param ResponsibilityService $responsibilityService
 * @param RegularizationReceiptCompletionService $completionService
 * @param int $receipt
 * @return JsonResponse
 */
public function updatePhysicalReceiptStatus(
    Request $request,
    ResponsibilityService $responsibilityService,
    WorkflowServiceClient $workflowServiceClient,
    RegularizationReceiptCompletionService $completionService,
    int $receipt
)//: JsonResponse
 {

    /*
     * 1. Valider la requête.
     */
    $validated = $request->validate([
        'received' => ['required', 'boolean'],
    ]);

    /*
     * 2. Vérifier la responsabilité TREASURER.
     */
    $user = $request->get('user');

    if (!$user) {
        return response()->json([
            'success' => false,
            'message' => 'Utilisateur non authentifié.',
        ], 401);
    }

    $responsibilities =
        $user['employeeContext']['responsibilities'] ?? [];

    $canManagePhysicalReceipts =
        $responsibilityService->hasAnyCode(
            $responsibilities,
            ['TREASURER']
        );

    if (!$canManagePhysicalReceipts) {
        return response()->json([
            'success' => false,
            'message' =>
                'Vous ne disposez pas de la responsabilité TREASURER.',
        ], 403);
    }

    /*
     * 3. Charger le justificatif et sa fiche.
     */
    $regularizationReceipt = RegularizationReceipt::query()
        ->with('sheet.document')
        ->findOrFail($receipt);

    if (!$regularizationReceipt->sheet) {
        return response()->json([
            'success' => false,
            'message' =>
                'La fiche de régularisation associée est introuvable.',
        ], 404);
    }

    $received = (bool) $validated['received'];

    /*
     * 4. Enregistrer la réception physique.
     */
    DB::transaction(function () use (
        $regularizationReceipt,
        $received,
        $user
    ) {
        $regularizationReceipt->physical_receipt_received =
            $received;

        $regularizationReceipt->physical_receipt_received_at =
            $received ? now() : null;

        $regularizationReceipt->physical_receipt_received_by =
            $received ? $user['employee_id'] : null;

        $regularizationReceipt->save();
    });

    /*
     * 5. Vérifier si tous les justificatifs sont reçus.
     */
    $allReceiptsReceived = $completionService
        ->areAllReceiptsReceived(
            $regularizationReceipt->sheet
        );

   

    /*
 * 6. Mettre à jour le statut du workflow selon
 *    la réception physique de tous les justificatifs.
 */

$workflowResult = null;

$documentUuid = $regularizationReceipt
    ->sheet
    ->document -> uuid;

$statusCode = $allReceiptsReceived
    ? 'RECEIPTS_RECEIVED_WAITING_CLOSURE'
    : 'WAITING_PHYSICAL_SUPPORTING_DOCUMENTS';

$workflowResponse = $workflowServiceClient
    ->markReceiptsReceivedWaitingClosure(
        $documentUuid,
        $statusCode
    );

$workflowResult = $workflowResponse->json();

if (!$workflowResponse->successful()) {

// throw new Exception(json_encode($workflowResponse->body()), 1);

    Log::error(
        'Échec de la mise à jour du statut Workflow après modification de la réception physique.',
        [
            'document_uuid' => $documentUuid,
            'requested_status_code' => $statusCode,
            'http_status' => $workflowResponse->status(),
            'response' => $workflowResult,
        ]
    );

    return response()->json([
        'success' => true,
        'message' => 'La réception physique a été enregistrée, mais la mise à jour du workflow a échoué.',
        'workflow_updated' => false,
        'workflow_error' => $workflowResult['message']
            ?? 'Erreur de communication avec le service Workflow.',
        'data' => [
            'receipt_id' => $regularizationReceipt->id,
            'physical_receipt_received' => $received,
            'all_receipts_received' => $allReceiptsReceived,
        ],
    ], 200);
}

    /*
     * 7. Journaliser la modification.
     */
    Log::info(
        'Statut de réception physique d’un justificatif mis à jour.',
        [
            'receipt_id' => $regularizationReceipt->id,
            'received' => $received,
            'user_id' => $user['employee_id'],
            'all_receipts_received' => $allReceiptsReceived,
        ]
    );

    /*
     * 8. Retourner le résultat.
     */
    return response()->json([
        'success' => true,
        'message' => $received
            ? 'Le justificatif physique a été déclaré reçu.'
            : 'Le justificatif physique est déclaré en attente.',
        'data' => [
            'receipt_id' =>
                $regularizationReceipt->id,

            'physical_receipt_received' =>
                (bool) $regularizationReceipt
                    ->physical_receipt_received,

            'physical_receipt_received_at' =>
                $regularizationReceipt
                    ->physical_receipt_received_at,

            'physical_receipt_received_by' =>
                $regularizationReceipt
                    ->physical_receipt_received_by,

            'all_receipts_received' =>
                $allReceiptsReceived,
        ],
    ]);
}

    public function getRegularizationReceipts($documentIdentifier)
{
    $document = $this->documentService->getDoc($documentIdentifier);

    $document->load([
        'regularization_sheet',
        'regularization_sheet.receipts.file',
        'regularization_sheet.receipts.items',
    ]);

    if (!$document->regularization_sheet) {
        return response()->json([
            'success' => true,
            'receipts' => [],
        ]);
    }

    $baseUrl = rtrim(config('app.url'), '/');

    $receipts = $document
        ->regularization_sheet
        ->receipts
        ->map(function ($receipt) use ($baseUrl) {

            $file = $receipt->file;

            /*
            |--------------------------------------------------------------------------
            | Aucun fichier
            |--------------------------------------------------------------------------
            */

            if (!$file) {
                return [
                    'id' => $receipt->id,
                    'code' => $receipt->code,
                    'reference' => $receipt->reference,

                    'file' => null,

                    'items' => $receipt->items,

                    'created_at' => $receipt->created_at,
                    'updated_at' => $receipt->updated_at,
                ];
            }


            /*
            |--------------------------------------------------------------------------
            | URL ORIGINAL
            |--------------------------------------------------------------------------
            */

            $viewUrl =
                "{$baseUrl}/api/documents/regularization-items/{$file->path}/view";

            $downloadUrl =
                "{$baseUrl}/api/documents/regularization-items/{$file->path}/download";


            /*
            |--------------------------------------------------------------------------
            | URL VERSION SIGNÉE
            |--------------------------------------------------------------------------
            */

            $signedViewUrl = null;
            $signedDownloadUrl = null;

            if (!empty($file->signed_path)) {

                $signedViewUrl =
                    "{$baseUrl}/api/documents/regularization-items/{$file->signed_path}/view";

                $signedDownloadUrl =
                    "{$baseUrl}/api/documents/regularization-items/{$file->signed_path}/download";
            }


            /*
            |--------------------------------------------------------------------------
            | RESPONSE
            |--------------------------------------------------------------------------
            */

            return [

                'id' =>
                    $receipt->id,

                'code' =>
                    $receipt->code,

                'reference' =>
                    $receipt->reference,

                  'physical_receipt_received' =>
                    $receipt
                        ->physical_receipt_received,

                'physical_receipt_received_at' =>
                    $receipt
                        ->physical_receipt_received_at,

                'physical_receipt_received_by' =>
                    $receipt
                        ->physical_receipt_received_by,


                /*
                |--------------------------------------------------------------------------
                | FILE
                |--------------------------------------------------------------------------
                */

                'file' => [

                    'id' =>
                        $file->id,

                    'name' =>
                        $file->name,

                    /*
                    |--------------------------------------------------------------------------
                    | ORIGINAL
                    |--------------------------------------------------------------------------
                    */

                    'path' =>
                        $file->path,

                    'view_url' =>
                        $viewUrl,

                    'download_url' =>
                        $downloadUrl,


                    /*
                    |--------------------------------------------------------------------------
                    | SIGNED COPY
                    |--------------------------------------------------------------------------
                    */

                    'signed_path' =>
                        $file->signed_path,

                    'signed_view_url' =>
                        $signedViewUrl,

                    'signed_download_url' =>
                        $signedDownloadUrl,

                    'signed_at' =>
                        $file->signed_at,

                    'is_signed' =>
                        !empty($file->signed_path),
                ],


                /*
                |--------------------------------------------------------------------------
                | ITEMS
                |--------------------------------------------------------------------------
                */

                'items' =>
                    $receipt->items,


                /*
                |--------------------------------------------------------------------------
                | DATES
                |--------------------------------------------------------------------------
                */

                'created_at' =>
                    $receipt->created_at,

                'updated_at' =>
                    $receipt->updated_at,
            ];
        });

    return response()->json([
        'success' => true,
        'receipts' => $receipts,
    ]);
}

    public function OldgetRegularizpationReceipts($documentIdentifier)
{
   
$document = $this->documentService->getDoc($documentIdentifier);

    $document->load([
        'regularization_sheet',
        'regularization_sheet.receipts.file',
        'regularization_sheet.receipts.items',
    ]);

    if (!$document->regularization_sheet) {
        return response()->json([
            'success' => true,
            'receipts' => [],
        ]);
    }

    $baseUrl = rtrim(config('app.url'), '/');

    $receipts = $document
        ->regularization_sheet
        ->receipts
        ->map(function ($receipt) use ($baseUrl) {

            return [
                'id' => $receipt->id,

                'code' => $receipt->code,

                'reference' => $receipt->reference,

                'file' => $receipt->file
                    ? [
                        'id' => $receipt->file->id,
                        'name' => $receipt->file->name,
                        'path' => $receipt->file->path,

                        'view_url' =>
                            "{$baseUrl}/api/documents/regularization-items/{$receipt->file->path}/view",

                        'download_url' =>
                            "{$baseUrl}/api/documents/regularization-items/{$receipt->file->path}/download",
                    ]
                    : null,

                'items' => $receipt->items,

                'created_at' => $receipt->created_at,
                'updated_at' => $receipt->updated_at,
            ];
        });

    return response()->json([
        'success' => true,
        'receipts' => $receipts,
    ]);
}

  

/**
     * Synchroniser les dépenses couvertes par un justificatif.
     */
    public function syncItems(
        SyncRegularizationReceiptItemsRequest $request,
        $documentIdentifier,
        $receiptCode
    ) {

$document = $this->documentService->getDoc($documentIdentifier);

$receipt = RegularizationReceipt::whereCode($receiptCode)->first();


        /*
         * =====================================================
         * 1. Vérifier que le document possède une fiche
         * =====================================================
         */

        $document->load('regularization_sheet');

        abort_if(
            !$document->regularization_sheet,
            404,
            "Aucune fiche de régularisation associée à ce document."
        );


        /*
         * =====================================================
         * 2. Vérifier que le justificatif appartient
         *    à cette fiche
         * =====================================================
         */

        abort_if(
            $receipt->regularization_sheet_id !==
            $document->regularization_sheet->id,
            403,
            "Ce justificatif n'appartient pas à cette fiche."
        );


        /*
         * =====================================================
         * 3. Récupérer les données validées
         * =====================================================
         */

        $validated = $request->validated();
// return
        $items = $validated['items'] ?? [];


        return DB::transaction(function () use (
            $items,
            $document,
            $receipt
        ) {

            /*
             * =================================================
             * 4. Récupérer les IDs des dépenses
             * =================================================
             */

            $itemIds = collect($items)
                ->pluck('item_id')
                ->unique()
                ->values();

            


            /*
             * =================================================
             * 5. Vérifier que toutes les dépenses appartiennent
             *    à la fiche de régularisation du document
             * =================================================
             */

            $validItemCount = $document
                ->regularization_sheet
                ->items()
                ->whereIn('id', $itemIds)
                ->count();


            abort_if(
                $validItemCount !== $itemIds->count(),
                422,
                "Une ou plusieurs dépenses n'appartiennent pas à cette fiche."
            );


            /*
             * =================================================
             * 6. Construire les données de la table pivot
             * =================================================
             *
             * Exemple :
             *
             * [
             *     10 => [
             *         'allocated_amount' => 80000
             *     ],
             *
             *     11 => [
             *         'allocated_amount' => 20000
             *     ]
             * ]
             *
             */

            $syncData = collect($items)
                ->mapWithKeys(function ($item) {

                    return [
                        $item['item_id'] => [
                            'allocated_amount' =>
                                (int)$item['allocated_amount'],
                        ],
                    ];

                })
                ->toArray();


            /*
             * =================================================
             * 7. Synchroniser la table pivot
             * =================================================
             *
             * Les anciennes associations qui ne sont plus
             * présentes dans $syncData seront supprimées.
             *
             * Les nouvelles seront ajoutées.
             *
             * Les allocated_amount seront mises à jour.
             */

            $receipt
                ->items()
                ->sync($syncData);


            /*
             * =================================================
             * 8. Recharger les relations
             * =================================================
             */

            $receipt->load([
                'file',
                'items',
            ]);


            /*
             * =================================================
             * 9. Retourner le justificatif mis à jour
             * =================================================
             */

            return response()->json([
                'success' => true,

                'message' =>
                    'Les dépenses couvertes par le justificatif ont été mises à jour.',

                'data' => $receipt,
            ]);
        });
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\StoreRegularizationReceiptRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function store(
    StoreRegularizationReceiptRequest $request,
    $documentIdentifier,
    FileManager $fileManager
) {

 $document = Str::isUuid($documentIdentifier)
        ? Document::where('uuid', $documentIdentifier)->firstOrFail()
        : Document::findOrFail($documentIdentifier);

    $document->load('regularization_sheet');

    abort_if(
        !$document->regularization_sheet,
        404,
        "Aucune fiche de régularisation associée à ce document."
    );

    return DB::transaction(function () use (
        $request,
        $document,
        $fileManager
    ) {

        /*
         * Création du justificatif
         */
        $receipt = RegularizationReceipt::create([
            'code' => Str::random(10),
            'regularization_sheet_id' => $document->regularization_sheet->id,
            'reference' => $request->input('reference'),
        ]);


        /*
         * Enregistrement du fichier
         */
        if ($request->hasFile('receipt')) {

            $uploadedFile =  $request->file('receipt');

            $receipt->name = $uploadedFile->getClientOriginalName();
            $receipt->save();

            $fileManager->replace(
                $receipt,
                'RECEIPT',
                $uploadedFile
            );

        }


        /*
         * Retour
         */
        $receipt->load('file');

        return response()->json([
            'success' => true,
            'message' => 'Justificatif ajouté avec succès.',

            'data' => $receipt,

        ], 201);
    });
}

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\RegularizationReceipt  $regularizationReceipt
     * @return \Illuminate\Http\Response
     */
    public function show(RegularizationReceipt $regularizationReceipt)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\RegularizationReceipt  $regularizationReceipt
     * @return \Illuminate\Http\Response
     */
    public function edit(RegularizationReceipt $regularizationReceipt)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\UpdateRegularizationReceiptRequest  $request
     * @param  \App\Models\RegularizationReceipt  $regularizationReceipt
     * @return \Illuminate\Http\Response
     */
    public function update(UpdateRegularizationReceiptRequest $request, RegularizationReceipt $regularizationReceipt)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\RegularizationReceipt  $regularizationReceipt
     * @return \Illuminate\Http\Response
     */
    public function destroy(
    string $documentIdentifier,
    string $receiptCode
) {


$document = $this->documentService->getDoc($documentIdentifier);

$receipt = RegularizationReceipt::whereCode($receiptCode)->first();

    $document->load('regularization_sheet');

    abort_if(
        ! $document->regularization_sheet,
        404,
        'Aucune fiche de régularisation associée à ce document.'
    );

    abort_if(
        $receipt->regularization_sheet_id !==
        $document->regularization_sheet->id,
        403,
        'Ce justificatif n’appartient pas à cette fiche.'
    );

    DB::transaction(function () use ($receipt) {

        // Supprime les associations avec les dépenses
        $receipt->items()->detach();

        // Si tu veux également supprimer le fichier physique
        if ($receipt->file) {
            Storage::delete($receipt->file->path);
            $receipt->file->delete();
        }

        $receipt->delete();
    });

    return response()->json([
        'success' => true,
        'message' => 'Justificatif supprimé avec succès.',
    ]);
}
}

