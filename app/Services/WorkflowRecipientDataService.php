<?php

namespace App\Services;

use App\Models\Misc\Document;
use App\Services\UserServiceClient;
use App\Services\Workflow\Extractors\WorkflowRecipientExtractorRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

class WorkflowRecipientDataService
{
    protected WorkflowRecipientExtractorRegistry $extractorRegistry;

    protected UserServiceClient $userServiceClient;

    protected array $supportedRelations = [
        'mission',
        'purchase_request',
        'invoice_provider',
        'taxi_paper',
        'fee_note',
        'absence_request',
        'regularization_sheet',
        'it_supplier',
    ];

    public function __construct(
        WorkflowRecipientExtractorRegistry $extractorRegistry,
        UserServiceClient $userServiceClient
    ) {
        $this->extractorRegistry = $extractorRegistry;
        $this->userServiceClient = $userServiceClient;
    }

    /**
     * Extrait les données nécessaires à la résolution
     * des destinataires workflow.
     */
    public function extract(array $documentUuids): array
    {
        $documentUuids = $this->normalizeUuids($documentUuids);

        if (empty($documentUuids)) {
            return [
                'documents' => [],
                'missing_uuids' => [],
            ];
        }

        // 1. Récupération groupée des documents.
        $documents = $this->fetchDocuments($documentUuids);

        // 2. Chargement des relations métier.
        $this->loadBusinessRelations($documents);

        // 3. Extraction des données par type.
        $extractedDocuments = $this->extractorRegistry->extract($documents);

        // 4. Ajout des informations des créateurs.
        $this->attachCreatorUsers($extractedDocuments);

        $documentsData = $this->attachActorDetails($extractedDocuments);

        // 5. Identification des documents introuvables.
        $foundUuids = array_keys($extractedDocuments);

        $missingUuids = array_values(
            array_diff($documentUuids, $foundUuids)
        );

        return [
            'documents' => $extractedDocuments,
            'missing_uuids' => $missingUuids,
        ];
    }

    /**
     * Normalise les UUID.
     */
    protected function normalizeUuids(array $uuids): array
    {
        return array_values(
            array_unique(
                array_filter(
                    array_map(function ($uuid) {
                        return is_string($uuid)
                            ? trim($uuid)
                            : '';
                    }, $uuids)
                )
            )
        );
    }

    /**
     * Récupère les documents et leurs types.
     */
    protected function fetchDocuments(array $documentUuids): Collection
    {
        return Document::query()
            ->select([
                'id',
                'uuid',
                'document_type_id',
                'actor_type',
                'actor_id',
                'created_by',
                'creator_employee_id',
                'department_id',
                'workflow_id',
            ])
            ->with([
                'document_type:id,slug,relation_name',
            ])
            ->whereIn('uuid', $documentUuids)
            ->get();
    }

    /**
     * Charge les relations métier nécessaires.
     *
     * Les demandes d'achat nécessitent une relation imbriquée :
     *
     * purchase_request.request_order
     */
    protected function loadBusinessRelations(Collection $documents): void
    {
        if ($documents->isEmpty()) {
            return;
        }

        $groups = $documents->groupBy(function ($document) {
            return optional($document->document_type)->relation_name;
        });

        foreach ($groups as $relationName => $group) {
            if (!$relationName) {
                continue;
            }

            if (!in_array(
                $relationName,
                $this->supportedRelations,
                true
            )) {
                continue;
            }

            try {
                if ($relationName === 'purchase_request') {
                    // Chargement de la demande et de son bon de commande.
                    $group->load(
                        'purchase_request.request_order'
                    );

                    continue;
                }

                $group->load($relationName);

            } catch (Throwable $exception) {
                Log::error(
                    'Unable to load workflow recipient business relation.',
                    [
                        'relation' => $relationName,
                        'document_uuids' => $group
                            ->pluck('uuid')
                            ->values()
                            ->toArray(),
                        'exception' => $exception->getMessage(),
                    ]
                );

                throw $exception;
            }
        }
    }

    /**
     * Ajoute les informations des utilisateurs créateurs.
     */
    protected function attachCreatorUsers(array &$documents): void
    {
        $userIds = [];

        foreach ($documents as $documentData) {
            $userId = (int) ($documentData['created_by'] ?? 0);

            if ($userId > 0) {
                $userIds[] = $userId;
            }
        }

        $userIds = array_values(array_unique($userIds));

        if (empty($userIds)) {
            foreach ($documents as &$documentData) {
                $documentData['user'] = null;
            }

            unset($documentData);

            return;
        }

        try {
            $users = $this->userServiceClient->getUsersByIds($userIds);

            $usersById = $this->indexUsersById($users);

            foreach ($documents as &$documentData) {
                $userId = (int) ($documentData['created_by'] ?? 0);

                $documentData['user'] = $usersById[$userId] ?? null;
            }

            unset($documentData);

        } catch (Throwable $exception) {
            Log::error(
                'Unable to retrieve creator users for workflow recipient data.',
                [
                    'user_ids' => $userIds,
                    'exception' => $exception->getMessage(),
                ]
            );

            throw $exception;
        }
    }

    /**
 * Enrichit les documents avec les informations de leurs acteurs employés.
 *
 * Un employé peut exister sans compte utilisateur.
 * Les informations de l'employé restent donc disponibles
 * indépendamment de l'existence de son compte.
 *
 * @param array $documentsData
 * @return array
 */
protected function attachActorDetails(array &$documentsData): array
{
    $employeeIds = [];

    foreach ($documentsData as $documentData) {
        if (
            data_get($documentData, 'actor_type') === 'EMPLOYEE'
            && !empty(data_get($documentData, 'actor_id'))
        ) {
            $employeeIds[] = (int) $documentData['actor_id'];
        }
    }

    $employeeIds = array_values(array_unique($employeeIds));

    if (empty($employeeIds)) {
        return $documentsData;
    }

    try {
        $employees = $this->userServiceClient->getEmployeesByIds($employeeIds);
    } catch (\Throwable $exception) {
        \Illuminate\Support\Facades\Log::error(
            'Erreur lors de la récupération des acteurs employés.',
            [
                'employee_ids' => $employeeIds,
                'error' => $exception->getMessage(),
            ]
        );

        return $documentsData;
    }

    $employeesById = [];

    foreach ($employees as $employee) {
        if (!empty($employee['id'])) {
            $employeesById[(int) $employee['id']] = $employee;
        }
    }

    foreach ($documentsData as $uuid => $documentData) {

        if (data_get($documentData, 'actor_type') !== 'EMPLOYEE') {
            continue;
        }

        $actorId = (int) data_get($documentData, 'actor_id');

        if (empty($actorId) || !isset($employeesById[$actorId])) {
            $documentsData[$uuid]['actor_details'] = null;
            continue;
        }

        $employee = $employeesById[$actorId];

        $employeeUser = $employee['user'] ?? null;

        $documentsData[$uuid]['actor_details'] = [
            'id' => (int) $employee['id'],
            'nom_complet' => $employee['nom_complet'] ?? null,
            'email' => $employee['email'] ?? null,
            'status' => $employee['status'] ?? null,

            'user' => $employeeUser ? [
                'id' => (int) $employeeUser['id'],
                'role_ids' => array_values(
                    array_map('intval', $employeeUser['role_ids'] ?? [])
                ),
            ] : null,
        ];
    }

    return $documentsData;
}

    /**
     * Indexe les utilisateurs en conservant uniquement
     * les informations nécessaires au workflow.
     */
    protected function indexUsersById(array $users): array
    {
        $result = [];

        foreach ($users as $user) {
            if (!is_array($user) || empty($user['id'])) {
                continue;
            }

            $roleIds = $user['role_ids'] ?? [];

            if (empty($roleIds) && !empty($user['roles'])) {
                $roleIds = array_map(function ($role) {
                    return is_array($role)
                        ? ($role['id'] ?? null)
                        : null;
                }, $user['roles']);
            }

            $roleIds = array_values(
                array_unique(
                    array_filter(
                        array_map('intval', $roleIds)
                    )
                )
            );

            $result[(int) $user['id']] = [
                'id' => (int) $user['id'],
                'roles' => $roleIds,
            ];
        }

        return $result;
    }
}