<?php

namespace App\Services\Workflow\Extractors;

use Illuminate\Support\Collection;

class MissionWorkflowRecipientExtractor extends AbstractWorkflowRecipientExtractor
{
    public function supports(string $relationName): bool
    {
        return $relationName === 'mission';
    }

    public function extract(Collection $documents): array
    {
        $documents->loadMissing('mission');

        return $this->indexByUuid(
            $documents,
            function ($document) {
                $data = $this->extractCommonData($document);

                $mission = $document->mission;

                $data['mission'] = $mission
                    ? [
                        'id' => $mission->id,
                    ]
                    : null;

                return $data;
            }
        );
    }
}