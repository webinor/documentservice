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
        
    
    if ($documents->isEmpty()) {
        return collect();
    }




    $userClient = app(UserServiceClient::class);

    /*
    |--------------------------------------------------------------------------
    | 1. Préparer les acteurs uniques
    |--------------------------------------------------------------------------
    */

    $actors = $documents
        ->map(function (Document $document) {
            return [
                'type' => strtoupper(trim((string) $document->actor_type)),
                'id' => (int) $document->actor_id,
            ];
        })
        ->filter(function ($actor) {
            return in_array($actor['type'], ['EMPLOYEE', 'USER'], true)
                && $actor['id'] > 0;
        })
        ->unique(function ($actor) {
            return $actor['type'] . ':' . $actor['id'];
        })
        ->values()
        ->all();

    /*
    |--------------------------------------------------------------------------
    | 2. Résoudre tous les acteurs en un seul appel
    |--------------------------------------------------------------------------
    */

    $actorsByKey = $userClient->resolveActorsBatch($actors);


        return $documents->map(function (Document $document) use ($actorsByKey) {

            $documentType = $document->document_type;

            // $actor = $userClient->resolveActor(
            //     $document->actor_type,
            //     (int) $document->actor_id
            // );

                $actorKey = strtoupper(trim((string) $document->actor_type))
            . ':'
            . (int) $document->actor_id;

        $actor = $actorsByKey[$actorKey] ?? null;

            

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


                'actor_details' => $actor ? [
                    'assignment_place' => data_get(
                        $actor,
                        'assignment_place'
                    ),
                ] : null,
            ];

           $handlerClass = $documentType
    ? $this->resolveEnricherHandler($documentType->slug)
    : null;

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