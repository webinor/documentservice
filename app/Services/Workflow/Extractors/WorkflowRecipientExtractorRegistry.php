<?php

namespace App\Services\Workflow\Extractors;

use Illuminate\Support\Collection;
use InvalidArgumentException;

class WorkflowRecipientExtractorRegistry
{
    /**
     * Extracteurs spécialisés.
     *
     * Le DefaultWorkflowRecipientExtractor est utilisé
     * lorsqu'aucun extracteur spécialisé ne correspond.
     */
    protected array $extractors;

    protected DefaultWorkflowRecipientExtractor $defaultExtractor;

    public function __construct(
        MissionWorkflowRecipientExtractor $missionExtractor,
        PurchaseRequestWorkflowRecipientExtractor $purchaseRequestExtractor,
        TaxiPaperWorkflowRecipientExtractor $taxiPaperExtractor,
        FeeNoteWorkflowRecipientExtractor $feeNoteExtractor,
        AbsenceRequestWorkflowRecipientExtractor $absenceRequestExtractor,
        RegularizationSheetWorkflowRecipientExtractor $regularizationSheetExtractor,
        DefaultWorkflowRecipientExtractor $defaultExtractor
    ) {
        $this->extractors = [
            $missionExtractor,
            $purchaseRequestExtractor,
            $taxiPaperExtractor,
            $feeNoteExtractor,
            $absenceRequestExtractor,
            $regularizationSheetExtractor
        ];

        $this->defaultExtractor = $defaultExtractor;
    }

    /**
     * Retourne l'extracteur correspondant à une relation.
     */
    public function resolve(string $relationName): WorkflowRecipientExtractorInterface
    {
        foreach ($this->extractors as $extractor) {
            if ($extractor->supports($relationName)) {
                return $extractor;
            }
        }

        return $this->defaultExtractor;
    }

    /**
     * Extrait les données de tous les documents.
     *
     * Les documents sont regroupés par relation métier
     * afin de laisser chaque extracteur traiter son groupe.
     *
     * Résultat indexé par UUID.
     */
    public function extract(Collection $documents): array
    {
        if ($documents->isEmpty()) {
            return [];
        }

        $groupedDocuments = $documents->groupBy(function ($document) {
            return optional($document->document_type)->relation_name ?? '';
        });

        $result = [];

        foreach ($groupedDocuments as $relationName => $group) {
            $extractor = $this->resolve((string) $relationName);

            $extractedData = $extractor->extract($group);

            $result = array_merge($result, $extractedData);
        }

        return $result;
    }

    /**
     * Retourne les extracteurs spécialisés enregistrés.
     */
    public function all(): array
    {
        return $this->extractors;
    }
}