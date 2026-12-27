<?php

namespace App\Services\Workflow\Extractors;

use Illuminate\Support\Collection;

class DefaultWorkflowRecipientExtractor extends AbstractWorkflowRecipientExtractor
{
    public function supports(string $relationName): bool
    {
        return true;
    }

    public function extract(Collection $documents): array
    {
        return $this->indexByUuid(
            $documents,
            function ($document) {
                return $this->extractCommonData($document);
            }
        );
    }
}