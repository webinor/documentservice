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

                // Documents dont l'utilisateur est propriétaire.
                $query->where('created_by', $userId);

                // Documents dont l'utilisateur est bénéficiaire.
                if ($employeeId !== null) {
                    $query->orWhere(function ($subQuery) use ($employeeId) {
                        $subQuery
                            ->where('actor_type', 'EMPLOYEE')
                            ->where('actor_id', $employeeId);
                    });
                }
            })
            ->get();
    }
}