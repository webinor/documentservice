<?php

namespace App\Services\Workflow\Extractors;

use Illuminate\Support\Collection;

class AbsenceRequestWorkflowRecipientExtractor extends AbstractWorkflowRecipientExtractor
{
    public function supports(string $relationName): bool
    {
        return $relationName === 'absence_request';
    }

    public function extract(Collection $documents): array
    {
        return $this->indexByUuid($documents, function ($document) {
            $data = $this->extractCommonData($document);

            $data['business_data'] = [
                'relation' => 'absence_request',
                'record_id' => $document->relationLoaded('absence_request')
                    ? optional($document->getRelation('absence_request'))->getKey()
                    : null,
            ];

            return $data;
        });
    }
}