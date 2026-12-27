<?php

namespace App\Services\Workflow\Extractors;

use Illuminate\Support\Collection;

class FeeNoteWorkflowRecipientExtractor extends AbstractWorkflowRecipientExtractor
{
    public function supports(string $relationName): bool
    {
        return $relationName === 'fee_note';
    }

    public function extract(Collection $documents): array
    {
        return $this->indexByUuid($documents, function ($document) {
            $data = $this->extractCommonData($document);

            $data['business_data'] = [
                'relation' => 'fee_note',
                'record_id' => $document->relationLoaded('fee_note')
                    ? optional($document->getRelation('fee_note'))->getKey()
                    : null,
            ];

            return $data;
        });
    }
}