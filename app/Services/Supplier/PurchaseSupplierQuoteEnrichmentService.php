<?php

namespace App\Services\Supplier;

use App\Models\PurchaseSupplierQuote;
use Exception;
use Illuminate\Support\Collection;

class PurchaseSupplierQuoteEnrichmentService
{
    private $supplierServiceClient;

    public function __construct(
        SupplierServiceClient $supplierServiceClient
    ) {
        $this->supplierServiceClient = $supplierServiceClient;
    }

    /**
     * Récupère les devis d'une demande d'achat
     * et les enrichit automatiquement.
     *
     * @param int $purchaseRequestId
     * @param array $relations
     * @return Collection
     */
    public function getForPurchaseRequest(
        int $purchaseRequestId,
        array $relations = [
            'request_order.items',
            'files',
            'paymentTerm',
            'paymentInstallments',
        ]
    ): Collection {
        $quotes = PurchaseSupplierQuote::query()
            ->where('purchase_request_id', $purchaseRequestId)
            ->with($relations)
            ->orderBy('id')
            ->get();

        return $this->enrichMany($quotes);
    }

    /**
     * Enrichit plusieurs devis.
     *
     * Les fournisseurs sont récupérés en un seul appel groupé.
     *
     * @param Collection $quotes
     * @return Collection
     */
    public function enrichMany(Collection $quotes): Collection
    {
        if ($quotes->isEmpty()) {
            return $quotes;
        }

        $baseUrl = rtrim(config('app.url'), '/');

        // Récupération groupée des fournisseurs.
        $supplierIds = $quotes
            ->pluck('supplier_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $suppliersById = empty($supplierIds)
            ? []
            : $this->supplierServiceClient->getSuppliersByIds(
                $supplierIds
            );

            // throw new Exception(json_encode($this->supplierServiceClient->getSuppliersByIds(
            //     $supplierIds
            // )), 1);
            

        // Enrichissement de chaque devis.
        return $quotes->map(function ($quote) use (
            $suppliersById,
            $baseUrl
        ) {
            $supplierId = (int) $quote->supplier_id;

            $quote->supplier = $suppliersById[$supplierId] ?? null;

            return $this->enrichQuoteFiles($quote, $baseUrl);
        });
    }

    /**
     * Enrichit un seul devis.
     *
     * @param PurchaseSupplierQuote|null $quote
     * @return PurchaseSupplierQuote|null
     */
    public function enrichOne(?PurchaseSupplierQuote $quote)
    {
        if (!$quote) {
            return null;
        }

        return $this->enrichMany(
            collect([$quote])
        )->first();
    }

    /**
     * Enrichit les fichiers d'un devis.
     *
     * @param PurchaseSupplierQuote $quote
     * @param string $baseUrl
     * @return PurchaseSupplierQuote
     */
    private function enrichQuoteFiles(
        PurchaseSupplierQuote $quote,
        string $baseUrl
    ): PurchaseSupplierQuote {
        $files = $quote->files ?? collect();

        $quote->files = $files->map(function ($file) use ($baseUrl) {

            // Fichier original.
            $file->view_url =
                "{$baseUrl}/api/documents/supplier-quote-files/{$file->path}/view";

            $file->download_url =
                "{$baseUrl}/api/documents/supplier-quote-files/{$file->path}/download";

            // Fichier signé.
            $file->signed_view_url = null;
            $file->signed_download_url = null;

            if (!empty($file->signed_path)) {
                $file->signed_view_url =
                    "{$baseUrl}/api/documents/supplier-quote-files/{$file->signed_path}/view";

                $file->signed_download_url =
                    "{$baseUrl}/api/documents/supplier-quote-files/{$file->signed_path}/download";
            }

            // Présence d'une position de signature.
            $file->has_signature_position =
                $file->signaturePositions()->exists();

            return $file;
        });

        return $quote;
    }
}