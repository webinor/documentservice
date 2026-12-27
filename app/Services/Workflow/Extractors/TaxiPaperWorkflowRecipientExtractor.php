<?php

namespace App\Services\Workflow\Extractors;

use Illuminate\Support\Collection;

class TaxiPaperWorkflowRecipientExtractor extends AbstractWorkflowRecipientExtractor
{
    public function supports(string $relationName): bool
    {
        return $relationName === 'taxi_paper';
    }

    public function extract(Collection $documents): array
    {
        return $this->indexByUuid($documents, function ($document) {
            $data = $this->extractCommonData($document);

            $data['business_data'] = [
                'relation' => 'taxi_paper',
                'record_id' => $document->relationLoaded('taxi_paper')
                    ? optional($document->getRelation('taxi_paper'))->getKey()
                    : null,
            ];

            return $data;
        });
    }
}