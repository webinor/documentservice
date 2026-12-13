<?php

namespace App\Services\Mission;

use App\Models\MissionPolicy;

class PolicyMatcherService
{
    public function match(
        array $employee,
        string $scope,
        int $allowanceTypeId
    ) {
        $categoryId = data_get($employee, 'category_id');

        $positionId = data_get(
            $employee,
            'organization.position.position_id'
        );

        return MissionPolicy::query()
            ->where('is_active', true)
            ->where('allowance_type_id', $allowanceTypeId)
            ->where(function ($q) use ($categoryId) {
                $q->whereNull('employee_category_id');

                if ($categoryId !== null) {
                    $q->orWhere('employee_category_id', $categoryId);
                }
            })
              // ->where(function ($q) use ($positionId) {
            //     $q->whereNull('position_id');

            //     if ($positionId !== null) {
            //         $q->orWhere('position_id', $positionId);
            //     }
            // })
            ->where('scope', $scope)
            ->get();
    }
}