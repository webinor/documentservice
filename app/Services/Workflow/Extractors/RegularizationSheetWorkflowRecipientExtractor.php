<?php

namespace App\Services\Workflow\Extractors;

use Illuminate\Support\Collection;

class RegularizationSheetWorkflowRecipientExtractor extends AbstractWorkflowRecipientExtractor
{
    public function supports(string $relationName): bool
    {
        return $relationName === 'regularization_sheet';
    }

    public function extract(Collection $documents): array
    {
        return $this->indexByUuid($documents, function ($document) {
            $data = $this->extractCommonData($document);

            $data['business_data'] = [
                'relation' => 'regularization_sheet',
                'record_id' => $document->relationLoaded('regularization_sheet')
                    ? optional($document->getRelation('regularization_sheet'))->getKey()
                    : null,
            ];

            return $data;
        });
    }
}