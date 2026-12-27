<?php

namespace App\Services\Workflow\Extractors;

use Illuminate\Support\Collection;

abstract class AbstractWorkflowRecipientExtractor implements WorkflowRecipientExtractorInterface
{
    /**
     * Retourne les données communes à tous les documents.
     */
    protected function extractCommonData($document): array
    {
        return [
            'id' => $document->id,
            'uuid' => $document->uuid,
            'document_type_id' => $document->document_type_id,
            'relation_name' => optional($document->document_type)->relation_name,

            'actor_type' => $document->actor_type,
            'actor_id' => $document->actor_id,

            'created_by' => $document->created_by,
            'creator_employee_id' => $document->creator_employee_id,

            'department_id' => $document->department_id,
            'workflow_id' => $document->workflow_id,
        ];
    }

    /**
     * Indexe les résultats par UUID.
     */
    protected function indexByUuid(Collection $documents, callable $callback): array
    {
        $result = [];

        foreach ($documents as $document) {
            $result[$document->uuid] = $callback($document);
        }

        return $result;
    }
}