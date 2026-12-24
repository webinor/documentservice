<?php

namespace App\Services\Purchase;

use App\Services\DepartmentServiceClient;
use App\Services\UserServiceClient;
use Exception;
use Illuminate\Support\Facades\Log;

class PurchaseOrderSignatoryService
{
    protected DepartmentServiceClient $departmentClient;
    protected UserServiceClient $userClient;

    public function __construct(
        DepartmentServiceClient $departmentClient,
        UserServiceClient $userClient
    ) {
        $this->departmentClient = $departmentClient;
        $this->userClient = $userClient;
    }

    /**
     * Récupère le signataire du bon de commande
     * à partir de son code de responsabilité.
     *
     * @throws Exception
     */
    public function getSignatory(string $responsibilityCode): array
    {
        $responsibilityCode = strtoupper(trim($responsibilityCode));

        if (empty($responsibilityCode)) {
            throw new Exception(
                'Le code de responsabilité du signataire est obligatoire.'
            );
        }

        //  throw new Exception($responsibilityCode);

        /*
        |--------------------------------------------------------------------------
        | Récupération des employés
        |--------------------------------------------------------------------------
        */

        $departmentEmployees = $this->departmentClient
            ->employeesByResponsibilities($responsibilityCode);

        
        //  throw new Exception(json_encode($employeeIds));




        /*
        |--------------------------------------------------------------------------
        | Vérification du résultat
        |--------------------------------------------------------------------------
        */

        if (empty($departmentEmployees)) {
            Log::warning(
                'PurchaseOrderSignatoryService: aucun titulaire trouvé.',
                [
                    'responsibility' => $responsibilityCode,
                ]
            );

            throw new Exception(
                "Aucun titulaire actif trouvé pour la responsabilité : "
                . $responsibilityCode
            );
        }

        $employeeIds = collect($departmentEmployees)->pluck('employee_id')->toArray();

        //  throw new Exception(json_encode($employeeIds));



        $employees = $this->userClient->getEmployeesByIds(
    $employeeIds
);


        //  throw new Exception(json_encode($employees));


        /*
        |--------------------------------------------------------------------------
        | Un seul titulaire attendu
        |--------------------------------------------------------------------------
        */

        if (count($employees) > 1) {
            Log::error(
                'PurchaseOrderSignatoryService: plusieurs titulaires trouvés.',
                [
                    'responsibility' => $responsibilityCode,
                    'employee_count' => count($employees),
                    'employees' => $employees,
                ]
            );

            throw new Exception(
                "Plusieurs titulaires possèdent la responsabilité : "
                . $responsibilityCode
                . ". Impossible de déterminer automatiquement le signataire."
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Signataire identifié
        |--------------------------------------------------------------------------
        */

        $employee = reset($employees);

        return [
            'responsibility_code' => $responsibilityCode,
            'employee' => $employee,
        ];
    }
}