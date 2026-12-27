<?php

namespace App\Services\Workflow\Extractors;

use Illuminate\Support\Collection;

interface WorkflowRecipientExtractorInterface
{
    /**
     * Indique si l'extracteur prend en charge ce type de relation.
     */
    public function supports(string $relationName): bool;

    /**
     * Extrait les données nécessaires à la résolution
     * des destinataires workflow pour un groupe de documents.
     *
     * Le résultat doit être indexé par UUID du document.
     */
    public function extract(Collection $documents): array;
}