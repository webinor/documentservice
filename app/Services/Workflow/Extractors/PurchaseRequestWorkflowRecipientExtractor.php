<?php

namespace App\Services\Workflow\Extractors;

use Illuminate\Support\Collection;

class PurchaseRequestWorkflowRecipientExtractor extends AbstractWorkflowRecipientExtractor
{
    /**
     * Identifie les documents de type demande d'achat.
     */
    public function supports(string $relationName): bool
    {
        return $relationName === 'purchase_request';
    }

    /**
     * Extrait les informations nécessaires au workflow.
     */
    public function extract(Collection $documents): array
    {
        return $this->indexByUuid($documents, function ($document) {

            $data = $this->extractCommonData($document);

            $purchaseRequest = $document->relationLoaded('purchase_request')
                ? $document->getRelation('purchase_request')
                : null;

            $requestOrder = $purchaseRequest
                && $purchaseRequest->relationLoaded('request_order')
                    ? $purchaseRequest->getRelation('request_order')
                    : null;

            $data['purchase_request'] = $purchaseRequest ? [
                'id' => $purchaseRequest->getKey(),

                'request_order' => $requestOrder ? [
                    'id' => $requestOrder->getKey(),

                    'payment_agent_employee_id' =>
                        $requestOrder->payment_agent_employee_id,
                ] : null,
            ] : null;

            $data['business_data'] = [
                'relation' => 'purchase_request',

                'record_id' => $purchaseRequest
                    ? $purchaseRequest->getKey()
                    : null,
            ];

            return $data;
        });
    }
}