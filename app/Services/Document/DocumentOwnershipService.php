<?php

namespace App\Services\Document;

use App\Models\Misc\Document;
use Illuminate\Support\Collection;

class DocumentOwnershipService
{
    /**
     * Récupère les documents dont l'utilisateur est propriétaire
     * ou bénéficiaire.
     *
     * Propriétaire : documents.created_by = userId
     * Bénéficiaire : documents.actor_type = EMPLOYEE
     *                et documents.actor_id = employeeId
     */
    public function getOwnedOrBeneficiaryDocuments(
        int $userId,
        ?int $employeeId = null
    ): Collection {
        return Document::query()
            ->select([
                'id',
                'uuid',
                'document_type_id',
                'created_by',
                'actor_type',
                'actor_id',
            ])
            ->where(function ($query) use ($userId, $employeeId) {
                $query->where('created_by', $userId);

                if ($employeeId !== null) {
                    $query->orWhere(function ($subQuery) use ($employeeId) {
                        $subQuery
                            ->where('actor_type', 'EMPLOYEE')
                            ->where('actor_id', $employeeId);
                    });
                }
            })
            ->get()
            ->map(function (Document $document) {
                return [
                    'id' => $document->id,
                    'uuid' => $document->uuid,
                    'document_type_id' => $document->document_type_id,
                    'created_by' => $document->created_by,
                    'actor_type' => $document->actor_type,
                    'actor_id' => $document->actor_id,
                ];
            });
    }

}