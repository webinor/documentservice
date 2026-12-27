<?php

namespace App\Managers;

use App\Models\Misc\Document;
use App\Services\Regularization\RegularizationDocumentTypeEnrichmentHandler;
use App\Services\UserServiceClient;
use Illuminate\Support\Collection;

class DocumentTypeEnricherManager
{
    /**
     * Enrichissement classique des documents.
     */
    public function enrich(Collection $documents): Collection
    {
        return $documents
            ->map(function (Document $document) {
                return $this->enrichDocument($document);
            })
            ->values();
    }

    /**
     * Prépare uniquement les données nécessaires
     * au contrôle de visibilité Workflow.
     *
     * Aucun enrichissement métier n'est exécuté.
     */
    public function enrichForVisibility(
        Collection $documents
    ): Collection {
        $userClient = app(UserServiceClient::class);

        return $documents->map(function (Document $document) use ($userClient) {

            $documentType = $document->document_type;

            $actor = $userClient->resolveActor(
                $document->actor_type,
                (int) $document->actor_id
            );

            

            $base =  [
                'id' => (int) $document->id,

                'created_by' => $document->created_by,

                'actor_type' => $document->actor_type,

                'actor_id' => $document->actor_id,

                'document_type_id' => $document->document_type_id,

                'document_type' => $documentType ? [
                    'id' => $documentType->id,
                    'code' => $documentType->code,
                    'relation_name' => $documentType->relation_name,
                ] : null,

                'document_type_relation_name' => $documentType
                    ? $documentType->relation_name
                    : null,

                'child_type' => $document->child_type,

                'actor_details' => $actor ? [
                    'assignment_place' => data_get(
                        $actor,
                        'assignment_place'
                    ),
                ] : null,
            ];

            $handlerClass = $this->resolveEnricherHandler(
            $documentType->slug
        );

        if (!$handlerClass) {
            return $base;
        }

        return app($handlerClass)->enrich(
            $document,
            $base
        );

        })->values();
    }

    /**
     * Enrichit un document.
     */
    public function enrichDocument(Document $document): array
    {
        $documentType = $document->document_type;

        $data = [
            'id' => $document->id,
            'created_by' => $document->created_by,
            'actor_type' => $document->actor_type,
            'actor_id' => $document->actor_id,
            'document_type' => $documentType,
            'document_type_id' => $document->document_type_id,

            'document_type_relation_name' => $documentType
                ? $documentType->relation_name
                : null,

            'document_type_version' => $this->resolveVersion(
                $document,
                $documentType
            ),
        ];

        return $this->applyEnricher($document, $data);
    }

    /**
     * Applique l'enrichisseur correspondant
     * au type de document.
     */
    protected function applyEnricher(
        Document $document,
        array $data
    ): array {

        $userClient = app(UserServiceClient::class);

        $data['actor_details'] = $userClient->resolveActor(
            $document->actor_type,
            (int) $document->actor_id
        );

        $documentType = $document->document_type;

        if (!$documentType) {
            return $data;
        }

        $handlerClass = $this->resolveEnricherHandler(
            $documentType->slug
        );

        if (!$handlerClass) {
            return $data;
        }

        return app($handlerClass)->enrich(
            $document,
            $data
        );
    }

    /**
     * Détermine l'enrichisseur métier.
     */
    protected function resolveEnricherHandler(
        ?string $documentTypeSlug
    ): ?string {
        switch ($documentTypeSlug) {
            case 'papier-taxi':
            case 'note-de-frais':
            case 'demande-d-absence':
                return null;

            case 'fiche-a-regulariser':
                return RegularizationDocumentTypeEnrichmentHandler::class;

            default:
                return null;
        }
    }

    /**
     * Résout la version du type de document.
     */
    protected function resolveVersion(
        Document $document,
        $documentType
    ): int {
        return 1;
    }
}