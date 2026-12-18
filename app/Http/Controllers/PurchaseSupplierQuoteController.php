<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePurchaseSupplierQuoteRequest;
use App\Http\Requests\UpdatePurchaseSupplierQuoteRequest;
use App\Models\Misc\File;
use App\Models\PaymentTerm;
use App\Models\PurchaseSupplierQuote;
use App\Services\Common\PdfPageCounter;
use App\Services\Supplier\PurchaseSupplierQuoteEnrichmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PurchaseSupplierQuoteController extends Controller
{
    /**
     * Service de comptage des pages PDF.
     *
     * @var PdfPageCounter
     */
    protected PdfPageCounter $pdfPageCounter;

    /**
     * Service centralisé d'enrichissement des devis fournisseurs.
     *
     * @var PurchaseSupplierQuoteEnrichmentService
     */
    private $quoteEnrichmentService;

    /**
     * Constructeur.
     */
    public function __construct(
        PdfPageCounter $pdfPageCounter,
        PurchaseSupplierQuoteEnrichmentService $quoteEnrichmentService
    ) {
        $this->pdfPageCounter = $pdfPageCounter;
        $this->quoteEnrichmentService = $quoteEnrichmentService;
    }

    /**
     * Liste les devis d'une demande d'achat.
     *
     * GET /purchase-requests/{purchaseRequestId}/quotes
     *
     * Chaque devis est enrichi avec :
     * - les informations du fournisseur ;
     * - les fichiers associés ;
     * - les URL de consultation et de téléchargement ;
     * - les URL des fichiers signés ;
     * - l'état du positionnement des signatures.
     *
     * @param int $purchaseRequestId
     * @return JsonResponse
     */
    public function index($purchaseRequestId): JsonResponse
    {
        $quotes = PurchaseSupplierQuote::query()
            ->where('purchase_request_id', $purchaseRequestId)
            ->with([
                'request_order.items',
                'files',
                'paymentTerm',
                'purchaseRequest.document.document_signatures',
                'paymentInstallments',
            ])
            ->orderBy('created_at')
            ->get();

        /*
         * L'enrichissement est centralisé :
         * - récupération groupée des fournisseurs ;
         * - génération des URL des fichiers ;
         * - récupération de l'état des signatures.
         */
        $quotes = $this->quoteEnrichmentService->enrichMany($quotes);

        return response()->json([
            'success' => true,
            'message' => 'Liste des devis récupérée avec succès.',
            'data' => $quotes,
        ], Response::HTTP_OK);
    }

    /**
     * Associe un modèle de conditions de paiement à un devis fournisseur
     * et copie ses échéances dans les échéances propres au devis.
     *
     * POST /purchase-requests/{purchaseRequestId}/quotes/{quoteId}/payment-term
     *
     * @param Request $request
     * @param int $purchaseRequestId
     * @param int $quoteId
     * @return JsonResponse
     */
    public function assignPaymentTerm(
        Request $request,
        $purchaseRequestId,
        $quoteId
    ): JsonResponse {
        $validated = $request->validate([
            'payment_term_template_id' => [
                'required',
                'integer',
                'exists:payment_terms,id',
            ],
        ]);

        try {
            $quote = DB::transaction(function () use (
                $purchaseRequestId,
                $quoteId,
                $validated
            ) {
                // Vérifier que le devis appartient bien à la demande d'achat.
                $quote = PurchaseSupplierQuote::query()
                    ->where('purchase_request_id', $purchaseRequestId)
                    ->where('id', $quoteId)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Récupérer le modèle et ses échéances.
                $paymentTerm = PaymentTerm::query()
                    ->with('installments')
                    ->where('id', $validated['payment_term_template_id'])
                    ->where('is_template', true)
                    ->where('is_active', true)
                    ->first();

                if (!$paymentTerm) {
                    throw ValidationException::withMessages([
                        'payment_term_template_id' => [
                            'Le modèle de paiement sélectionné est introuvable ou inactif.',
                        ],
                    ]);
                }

                // Un modèle sans échéance ne peut pas être appliqué.
                if ($paymentTerm->installments->isEmpty()) {
                    throw ValidationException::withMessages([
                        'payment_term_template_id' => [
                            'Ce modèle de paiement ne contient aucune échéance.',
                        ],
                    ]);
                }

                // Associer le modèle au devis.
                $quote->update([
                    'payment_term_id' => $paymentTerm->id,
                    'has_custom_payment_terms' => false,
                ]);

                // Supprimer les anciennes échéances du devis.
                $quote->paymentInstallments()->delete();

                // Copier les échéances du modèle vers le devis.
                $installments = $paymentTerm->installments
                    ->map(function ($installment) {
                        return [
                            'sequence' => $installment->sequence,
                            'label' => $installment->label,
                            'trigger_type' => $installment->trigger_type,
                            'days_after_trigger' => $installment->days_after_trigger,
                            'percentage' => $installment->percentage,
                        ];
                    })
                    ->toArray();

                $quote->paymentInstallments()->createMany($installments);

                return $quote;
            });

            /*
             * Recharger les relations nécessaires puis enrichir
             * le devis avec le service centralisé.
             */
            $quote = $this->enrichQuote($quote->id, $purchaseRequestId);

            return response()->json([
                'success' => true,
                'message' => 'Modèle de paiement associé au devis avec succès.',
                'data' => $quote,
            ], Response::HTTP_OK);

        } catch (ValidationException $exception) {
            throw $exception;

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de l’association du modèle de paiement.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Met à jour les échéances de paiement propres à un devis fournisseur.
     *
     * PUT /purchase-requests/{purchaseRequestId}/quotes/{quoteId}/payment-installments
     *
     * @param Request $request
     * @param int $purchaseRequestId
     * @param int $quoteId
     * @return JsonResponse
     */
    public function updatePaymentInstallments(
        Request $request,
        $purchaseRequestId,
        $quoteId
    ): JsonResponse {
        $validated = $request->validate([
            'installments' => 'present|array',

            'installments.*.sequence' => 'required|integer|min:1',
            'installments.*.label' => 'required|string|max:255',
            'installments.*.trigger_type' => 'required|string|max:100',
            'installments.*.days_after_trigger' => 'nullable|integer|min:0',
            'installments.*.percentage' => 'required|numeric|min:0|max:100',
        ]);

        try {
            DB::transaction(function () use (
                $purchaseRequestId,
                $quoteId,
                $validated
            ) {
                $quote = PurchaseSupplierQuote::query()
                    ->where('purchase_request_id', $purchaseRequestId)
                    ->where('id', $quoteId)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Remplacer les anciennes échéances par les nouvelles.
                $quote->paymentInstallments()->delete();

                $installments = collect($validated['installments'])
                    ->map(function ($installment) {
                        return [
                            'sequence' => $installment['sequence'],
                            'label' => $installment['label'],
                            'trigger_type' => $installment['trigger_type'],
                            'days_after_trigger' =>
                                isset($installment['days_after_trigger'])
                                    ? $installment['days_after_trigger']
                                    : 0,
                            'percentage' => $installment['percentage'],
                        ];
                    })
                    ->toArray();

                $quote->paymentInstallments()->createMany($installments);

                // Les échéances ne correspondent plus nécessairement
                // exactement au modèle initial.
                $quote->update([
                    'has_custom_payment_terms' => true,
                ]);
            });

            $quote = $this->enrichQuote($quoteId, $purchaseRequestId);

            return response()->json([
                'success' => true,
                'message' => 'Les échéances de paiement ont été mises à jour.',
                'data' => $quote,
            ], Response::HTTP_OK);

        } catch (ValidationException $exception) {
            throw $exception;

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de la mise à jour des échéances.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Affiche un devis appartenant à une demande d'achat.
     *
     * GET /purchase-requests/{purchaseRequestId}/quotes/{quoteId}
     *
     * @param int $purchaseRequestId
     * @param int $quoteId
     * @return JsonResponse
     */
    public function show($purchaseRequestId, $quoteId): JsonResponse
    {
        $quote = $this->enrichQuote($quoteId, $purchaseRequestId);

        return response()->json([
            'success' => true,
            'message' => 'Devis récupéré avec succès.',
            'data' => $quote,
        ], Response::HTTP_OK);
    }

    /**
     * Crée un devis vide associé à une demande d'achat.
     *
     * POST /purchase-requests/{purchaseRequestId}/quotes
     *
     * @param StorePurchaseSupplierQuoteRequest $request
     * @param int $purchaseRequestId
     * @return JsonResponse
     */
    public function store(
        StorePurchaseSupplierQuoteRequest $request,
        $purchaseRequestId
    ): JsonResponse {
        try {
            $quote = DB::transaction(function () use (
                $purchaseRequestId,
                $request
            ) {
                return PurchaseSupplierQuote::create([
                    'purchase_request_id' => $purchaseRequestId,
                    'is_selected' => false,
                    'quote_date' => now(),
                    'status' => 'PENDING',
                    'created_by' => $request->get('user')['id'],
                ]);
            });

            $quote = $this->enrichQuote($quote->id, $purchaseRequestId);

            return response()->json([
                'success' => true,
                'message' => 'Devis initialisé avec succès.',
                'data' => $quote,
            ], Response::HTTP_CREATED);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de la création du devis.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Modifie un devis existant.
     *
     * PUT /purchase-requests/{purchaseRequestId}/quotes/{quoteId}
     *
     * @param UpdatePurchaseSupplierQuoteRequest $request
     * @param int $purchaseRequestId
     * @param int $quoteId
     * @return JsonResponse
     */
    public function update(
        UpdatePurchaseSupplierQuoteRequest $request,
        $purchaseRequestId,
        $quoteId
    ): JsonResponse {
        $quote = $this->findQuote($purchaseRequestId, $quoteId);

        $data = $request->validated();

        $allowedFields = [
            'supplier_id',
            'reference',
            'amount',
            'comment',
            'selection_reason',
            'quote_date',
            'delivery_days',
            'client_id',
        ];

        $updates = [];

        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updates[$field] = $data[$field];
            }
        }

        try {
            DB::transaction(function () use (
                $quote,
                $updates,
                $request
            ) {
                if (!empty($updates)) {
                    $quote->update($updates);
                }

                /*
                 * Compatibilité avec l'ancien formulaire.
                 * Un nouveau fichier est ajouté sans supprimer les fichiers existants.
                 */
                if ($request->hasFile('attachment')) {
                    $this->attachFile(
                        $quote,
                        $request->file('attachment')
                    );
                }
            });

            $quote = $this->enrichQuote($quoteId, $purchaseRequestId);

            return response()->json([
                'success' => true,
                'message' => 'Devis modifié avec succès.',
                'data' => $quote,
            ], Response::HTTP_OK);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de la modification du devis : '
                    . $exception->getMessage(),
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Supprime un devis.
     *
     * DELETE /purchase-requests/{purchaseRequestId}/quotes/{quoteId}
     *
     * @param int $purchaseRequestId
     * @param int $quoteId
     * @return JsonResponse
     */
    public function destroy($purchaseRequestId, $quoteId): JsonResponse
    {
        $quote = $this->findQuote($purchaseRequestId, $quoteId);

        try {
            DB::transaction(function () use ($quote) {
                foreach ($quote->files as $file) {
                    if (!empty($file->path)) {
                        Storage::disk('public')->delete($file->path);
                    }

                    $file->delete();
                }

                $quote->delete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Devis supprimé avec succès.',
            ], Response::HTTP_OK);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de la suppression du devis.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Sélectionne un devis comme devis retenu.
     *
     * PUT /purchase-requests/{purchaseRequestId}/quotes/{quoteId}/select
     *
     * Un seul devis peut être sélectionné par demande d'achat.
     *
     * @param int $purchaseRequestId
     * @param int $quoteId
     * @return JsonResponse
     */
    public function select($purchaseRequestId, $quoteId): JsonResponse
    {
        try {
            DB::transaction(function () use (
                $purchaseRequestId,
                $quoteId
            ) {
                /*
                 * Verrouiller les devis existants de la demande.
                 */
                $quotes = PurchaseSupplierQuote::query()
                    ->where('purchase_request_id', $purchaseRequestId)
                    ->lockForUpdate()
                    ->get();

                $quote = $quotes->first(function ($item) use ($quoteId) {
                    return (int) $item->id === (int) $quoteId;
                });

                if (!$quote) {
                    abort(Response::HTTP_NOT_FOUND, 'Devis introuvable.');
                }

                if ($quote->status === 'REJECTED') {
                    throw ValidationException::withMessages([
                        'quote' => [
                            'Un devis rejeté ne peut pas être sélectionné.',
                        ],
                    ]);
                }

                // Désélectionner les autres devis de la demande.
                PurchaseSupplierQuote::query()
                    ->where('purchase_request_id', $purchaseRequestId)
                    ->where('id', '<>', $quote->id)
                    ->update([
                        'is_selected' => false,
                        'status' => 'PENDING',
                    ]);

                // Sélectionner le devis retenu.
                $quote->update([
                    'is_selected' => true,
                    'status' => 'SELECTED',
                ]);
            });

            $quote = $this->enrichQuote($quoteId, $purchaseRequestId);

            return response()->json([
                'success' => true,
                'message' => 'Devis sélectionné avec succès.',
                'data' => $quote,
            ], Response::HTTP_OK);

        } catch (ValidationException $exception) {
            throw $exception;

        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            throw $exception;

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de la sélection du devis : '
                    . $exception->getMessage(),
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Recherche un devis appartenant à la demande d'achat indiquée.
     *
     * @param int $purchaseRequestId
     * @param int $quoteId
     * @return PurchaseSupplierQuote
     */
    private function findQuote(
        $purchaseRequestId,
        $quoteId
    ): PurchaseSupplierQuote {
        return PurchaseSupplierQuote::query()
            ->where('purchase_request_id', $purchaseRequestId)
            ->where('id', $quoteId)
            ->firstOrFail();
    }

    /**
     * Recharge et enrichit un devis.
     *
     * Cette méthode centralise la récupération des relations
     * nécessaires et délègue l'enrichissement au service dédié.
     *
     * @param int $quoteId
     * @param int $purchaseRequestId
     * @return PurchaseSupplierQuote
     */
    private function enrichQuote(
        $quoteId,
        $purchaseRequestId
    ): PurchaseSupplierQuote {
        $quote = PurchaseSupplierQuote::query()
            ->where('purchase_request_id', $purchaseRequestId)
            ->where('id', $quoteId)
            ->with([
                'request_order.items',
                'files',
                'paymentTerm',
                'purchaseRequest.document.document_signatures',
                'paymentInstallments',
            ])
            ->firstOrFail();

        return $this->quoteEnrichmentService->enrichOne($quote);
    }

    /**
     * Associe un fichier au devis.
     *
     * @param PurchaseSupplierQuote $quote
     * @param \Illuminate\Http\UploadedFile $uploadedFile
     * @return File
     */
    private function attachFile(
        PurchaseSupplierQuote $quote,
        $uploadedFile
    ): File {
        $path = $uploadedFile->store(
            'purchase-supplier-quotes',
            'public'
        );

        if (!$path) {
            throw new \RuntimeException(
                'Impossible de stocker le fichier du devis.'
            );
        }

        try {
            return $quote->files()->create([
                'name' => $uploadedFile->getClientOriginalName(),
                'path' => $path,
                'size' => $uploadedFile->getSize(),
                'type' => $uploadedFile->getMimeType(),
                'page_count' => $this->pdfPageCounter->getPageCount(
                    $uploadedFile
                ),
            ]);

        } catch (Throwable $exception) {
            // Éviter de conserver un fichier physique orphelin.
            Storage::disk('public')->delete($path);

            throw $exception;
        }
    }

    /**
     * Ajoute une ou plusieurs pièces jointes à un devis fournisseur.
     *
     * POST /purchase-requests/{purchaseRequestId}/quotes/{quoteId}/files
     *
     * Le champ attendu est files[].
     *
     * @param Request $request
     * @param int|string $purchaseRequestId
     * @param int|string $quoteId
     * @return JsonResponse
     */
    public function storeFiles(
        Request $request,
        $purchaseRequestId,
        $quoteId
    ): JsonResponse {
        $quote = $this->findQuote($purchaseRequestId, $quoteId);

        $validated = $request->validate([
            'files' => 'required|array|min:1|max:10',
            'files.*' => 'required|file|mimes:pdf|max:20480',
        ]);

        $storedFiles = [];

        try {
            /*
             * 1. Enregistrer les nouveaux fichiers.
             */
            foreach ($validated['files'] as $uploadedFile) {
                $storedFiles[] = $this->attachFile(
                    $quote,
                    $uploadedFile
                );
            }

            /*
             * 2. Recharger et enrichir le devis.
             */
            $quote = $this->enrichQuote(
                $quoteId,
                $purchaseRequestId
            );

            return response()->json([
                'success' => true,
                'message' => 'Pièce(s) jointe(s) enregistrée(s) avec succès.',
                'data' => $quote,
            ], Response::HTTP_CREATED);

        } catch (Throwable $exception) {
            report($exception);

            /*
             * Nettoyer les fichiers créés pendant cette requête
             * si l'ajout d'une pièce jointe échoue.
             */
            foreach ($storedFiles as $file) {
                if (!empty($file->path)) {
                    Storage::disk('public')->delete($file->path);
                }

                $file->delete();
            }

            return response()->json([
                'success' => false,
                'message' => 'Impossible d’enregistrer les pièces jointes.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Affiche une pièce jointe dans le navigateur.
     *
     * @param int|string $purchaseRequestId
     * @param int|string $quoteId
     * @param int|string $fileId
     * @return Response|JsonResponse
     */
    public function viewFile(
        $purchaseRequestId,
        $quoteId,
        $fileId
    ) {
        $quote = $this->findQuote($purchaseRequestId, $quoteId);

        $file = $quote->files()
            ->where('id', $fileId)
            ->firstOrFail();

        if (
            empty($file->path) ||
            !Storage::disk('public')->exists($file->path)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Le fichier demandé est introuvable.',
            ], Response::HTTP_NOT_FOUND);
        }

        $mimeType = Storage::disk('public')->mimeType($file->path)
            ?: 'application/octet-stream';

        $filename = basename($file->path);

        return Storage::disk('public')->response(
            $file->path,
            $filename,
            [
                'Content-Type' => $mimeType,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            'inline'
        );
    }

    /**
     * Télécharge une pièce jointe.
     *
     * @param int|string $purchaseRequestId
     * @param int|string $quoteId
     * @param int|string $fileId
     * @return Response|JsonResponse
     */
    public function downloadFile(
        $purchaseRequestId,
        $quoteId,
        $fileId
    ) {
        $quote = $this->findQuote($purchaseRequestId, $quoteId);

        $file = $quote->files()
            ->where('id', $fileId)
            ->firstOrFail();

        if (
            empty($file->path) ||
            !Storage::disk('public')->exists($file->path)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Le fichier demandé est introuvable.',
            ], Response::HTTP_NOT_FOUND);
        }

        return Storage::disk('public')->download(
            $file->path,
            basename($file->path)
        );
    }

    /**
     * Supprime une pièce jointe d'un devis fournisseur.
     *
     * @param int|string $purchaseRequestId
     * @param int|string $quoteId
     * @param int|string $fileId
     * @return JsonResponse
     */
    public function destroyFile(
        $purchaseRequestId,
        $quoteId,
        $fileId
    ): JsonResponse {
        $quote = $this->findQuote($purchaseRequestId, $quoteId);

        $file = $quote->files()
            ->where('id', $fileId)
            ->firstOrFail();

        try {
            /*
             * Supprimer d'abord les métadonnées en base.
             */
            DB::transaction(function () use ($file) {
                $file->delete();
            });

            /*
             * Supprimer ensuite le fichier physique.
             */
            if (!empty($file->path)) {
                Storage::disk('public')->delete($file->path);
            }

            return response()->json([
                'success' => true,
                'message' => 'Pièce jointe supprimée avec succès.',
                'data' => [
                    'id' => (int) $fileId,
                ],
            ], Response::HTTP_OK);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Impossible de supprimer la pièce jointe.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}