<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMissionAllowanceRequest;
use App\Http\Requests\UpdateMissionAllowanceRequest;
use App\Models\Misc\Document;
use App\Models\Mission;
use App\Models\MissionAllowance;
use App\Models\MissionPolicy;
use App\Services\Document\DocumentService;
use App\Services\Mission\MissionAllowanceCalculator;
use App\Services\Mission\MissionAllowanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MissionAllowanceController extends Controller
{
    protected MissionAllowanceCalculator $mission_allowance_calculator;

    public function __construct(
        MissionAllowanceCalculator $mission_allowance_calculator
    ) {
        $this->mission_allowance_calculator = $mission_allowance_calculator;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(
        Request $request,
         $documentIdentifier,
        MissionAllowanceService $service,
        DocumentService $documentService
    ) {
        $document = $documentService->getDoc($documentIdentifier);
        $document->load("mission");

        $mission = $document->mission;

        if (!$mission) {
            Log::warning("Mission introuvable", [
                "document" => $document,
            ]);

            return response()->json(
                [
                    "success" => false,
                    "message" => "Mission not found",
                ],
                404
            );
        }

        return response()->json(
            array_merge(
                [
                    "success" => true,
                ],
                $service->calculate($mission , $document->actor_id)
            )
        );

        $document->load(["mission"]);

        $missionId = $document->mission->id;

        Log::info("Consultation des indemnités mission", [
            "mission_id" => $missionId,
            "viewer_id" => auth()->id(),
            "ip" => request()->ip(),
        ]);

        $mission = Mission::find($missionId);

        if (!$mission) {
            Log::warning("Mission introuvable", [
                "mission_id" => $missionId,
            ]);

            return response()->json(
                [
                    "success" => false,
                    "message" => "Mission not found",
                ],
                404
            );
        }

        $allowances = $mission
            ->allowances()
            ->with("allowanceType")
            ->orderBy("id", "desc")
            ->get();

        $total = $allowances->sum("total");

        Log::info("Indemnités récupérées", [
            "mission_id" => $missionId,
            "count" => $allowances->count(),
            "total" => $total,
        ]);

        return response()->json([
            "success" => true,

            "mission_id" => $mission->id,

            "total_allowances" => $total,

            "allowances" => $allowances->map(function ($item) {
                return [
                    "id" => $item->id,

                    "allowance_type_id" => $item->allowance_type_id,

                    "name" => optional($item->allowanceType)->name,

                    "code" => optional($item->allowanceType)->code,

                    "quantity" => $item->quantity,

                    "unit_amount" => (float) $item->unit_amount,

                    "total" => (float) $item->total,

                    "currency" => $item->currency,

                    "status" => $item->status,

                    "calculation_stage" => $item->calculation_stage,

                    "approved_at" => $item->approved_at,

                    "paid_at" => $item->paid_at,

                    "created_at" => $item->created_at,
                ];
            }),
        ]);
    }


  

public function calculate(Request $request, MissionAllowanceService $service)
{
    $data = $request->validate([
        'departure_date'       => 'required|date',
        'return_date'          => 'required|date|after_or_equal:departure_date',
        'scope'                => 'required|string',
        'employee_id'          => 'required|integer',
        'allowance_type_ids'   => 'required|array|min:1',
        'allowance_type_ids.*' => 'required|integer|distinct|exists:allowance_types,id',
        'calculation_stage'    => 'required|in:ESTIMATED,FINAL',
    ]);

    $token = $request->bearerToken();
    $userServiceUrl = config('services.user_service.base_url');

    /*
     * Récupération des informations de l'employé.
     */
    // try {
    //     $userResponse = Http::withToken($token)
    //         ->acceptJson()
    //         ->timeout(5)
    //         ->get("$userServiceUrl/employees/{$data['employee_id']}");

    //     if (!$userResponse->successful()) {
    //         Log::warning('User service failed', [
    //             'status' => $userResponse->status(),
    //             'body' => $userResponse->body(),
    //             'employee_id' => $data['employee_id'],
    //         ]);

    //         return response()->json([
    //             'success' => false,
    //             'message' => 'Impossible de récupérer les informations de l’employé.',
    //         ], 502);
    //     }

    //     $userData = $userResponse->json('employee') ?? [];

    //     if (empty($userData)) {
    //         return response()->json([
    //             'success' => false,
    //             'message' => 'Les informations de l’employé sont introuvables.',
    //         ], 404);
    //     }
    // } catch (\Throwable $e) {
    //     Log::error('User service connection error', [
    //         'employee_id' => $data['employee_id'],
    //         'error' => $e->getMessage(),
    //     ]);

    //     return response()->json([
    //         'success' => false,
    //         'message' => 'Le service utilisateur est temporairement indisponible.',
    //     ], 502);
    // }
    /*
 * Récupération des informations de l'employé.
 */
try {
    $userData = $service->getEmployee(
        (int) $data['employee_id'],
        $request->bearerToken()
    );

} catch (HttpException $e) {
    return response()->json([
        'success' => false,
        'message' => $e->getMessage(),
    ], $e->getStatusCode());
}

    /*
     * Calcul de chaque type d'indemnité.
     */
    $allowances = [];

    foreach ($data['allowance_type_ids'] as $allowanceTypeId) {
        $calculation = $this->mission_allowance_calculator->calculateDetails(
            $data['departure_date'],
            $data['return_date'],
            $data['scope'],
            $userData,
            (int) $allowanceTypeId,
            $data['calculation_stage']
        );

        $allowances[] = [
            'allowance_type_id' => (int) $allowanceTypeId,
            'calculation_stage' => $data['calculation_stage'],
            'calculation' => $calculation,
        ];
    }

    return response()->json([
        'success' => true,
        'data' => [
        'employee_id' => (int) $data['employee_id'],
        'departure_date' => $data['departure_date'],
        'return_date' => $data['return_date'],
        'scope' => $data['scope'],
        'allowances' => $allowances,]
    ]);
}

  public function Oldcalculate(Request $request, Document $document)
{
    $token = $request->bearerToken();
    $userServiceUrl = config("services.user_service.base_url");

   $data = $request->validate([
    "departure_date"     => "required|date",
    "return_date"        => "required|date|after_or_equal:departure_date",
    "scope"              => "required|string",
    "employee_id"        => "required|numeric",
    "allowance_type_ids" => "required|array|min:1",
    "allowance_type_ids.*" => "required|integer|exists:allowance_types,id",
    "calculation_stage"  => "required|in:ESTIMATED,FINAL",
]);

    // Récupération des informations de l'employé.
    $userData = [];

    $userResponse = Http::withToken($token)
        ->acceptJson()
        ->timeout(5)
        ->get("$userServiceUrl/employees/{$data['employee_id']}");

    if ($userResponse->ok()) {
        $userData = $userResponse->json("employee") ?? [];
        // return
    } else {
        Log::warning("User service failed", [
            "status" => $userResponse->status(),
            "body" => $userResponse->body(),
        ]);
    }


    // Calcul avec les dates directement fournies.
    // $allowances = $this->mission_allowance_calculator->calculate(
    //     $data['departure_date'],
    //     $data['return_date'],
    //     $data['scope'],
    //     $userData
    // );

    return response()->json([
        "success" => true,
        "allowances" => []//$allowances,
    ]);
}

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\StoreMissionAllowanceRequest  $request
     * @return \Illuminate\Http\Response
     */

    /**
 * Enregistre les indemnités réelles d'une mission.
 *
 * Une indemnité FINAL est créée si elle n'existe pas.
 * Si elle existe déjà, elle est mise à jour.
 * Les indemnités ESTIMATED ne sont jamais modifiées.
 */
public function store(
    StoreMissionAllowanceRequest $request,
    $documentIdentifier,
    DocumentService $documentService,
    MissionAllowanceService $service
) {
    $document = $documentService->getDoc($documentIdentifier);
    $document->load('mission');

    $mission = $document->mission;

    if (!$mission) {
        return response()->json([
            'success' => false,
            'message' => 'Mission introuvable.',
        ], 404);
    }

    $data = $request->validated();

    try {
        DB::transaction(function () use ($mission, $data) {

            foreach ($data['allowances'] as $input) {

                // Vérifier que le type existe dans le prévisionnel.
                $estimated = $mission->allowances()
                    ->where('allowance_type_id', $input['allowance_type_id'])
                    ->where('calculation_stage', 'ESTIMATED')
                    ->lockForUpdate()
                    ->first();

                if (!$estimated) {
                    throw ValidationException::withMessages([
                        'allowances' => [
                            "Le type d'indemnité {$input['allowance_type_id']} "
                            . "n'existe pas dans le prévisionnel.",
                        ],
                    ]);
                }

                // Rechercher l'indemnité réelle existante.
                $final = $mission->allowances()
                    ->where('allowance_type_id', $input['allowance_type_id'])
                    ->where('calculation_stage', 'FINAL')
                    ->lockForUpdate()
                    ->first();

                if ($final && ($final->approved_at || $final->paid_at)) {
                    throw ValidationException::withMessages([
                        'allowances' => [
                            "L'indemnité {$estimated->allowance_type_id} "
                            . "est déjà approuvée ou payée et ne peut plus être modifiée.",
                        ],
                    ]);
                }

                if ($final && $final->status !== 'ACTIVE') {
                    throw ValidationException::withMessages([
                        'allowances' => [
                            "L'indemnité {$estimated->allowance_type_id} "
                            . "n'est pas modifiable.",
                        ],
                    ]);
                }

                $unitAmount = (float) $estimated->unit_amount;
                $quantity = (int) $input['quantity'];

                $values = [
                    'quantity' => $quantity,
                    'unit_amount' => $unitAmount,
                    'total' => round($unitAmount * $quantity, 2),
                    'status' => 'ACTIVE',
                    'currency' => $estimated->currency,
                    'policy_id' => $estimated->policy_id,
                    'policy_snapshot' => $estimated->policy_snapshot,
                    'metadata' => $estimated->metadata,
                ];

//                 $allowance->quantity = $quantity;
// $allowance->unit_amount = $unitAmount;
// $allowance->total = $total;

// $allowance->policy_id = $policy->id;

// $allowance->policy_snapshot = $this->buildPolicySnapshot(
//     $policy,
//     $quantity,
//     $unitAmount,
//     $total
// );

// $allowance->save();

                if ($final) {
                    $final->update($values);
                } else {
                    $mission->allowances()->create(array_merge(
                        $values,
                        [
                            'allowance_type_id' => $estimated->allowance_type_id,
                            'calculation_stage' => 'FINAL',
                        ]
                    ));
                }
            }
        });

        return response()->json(array_merge(
            [
                'success' => true,
                'message' => 'Les indemnités réelles ont été enregistrées.',
            ],
            $service->calculate($mission->fresh() , $document->actor_id)
        ));

    } catch (ValidationException $exception) {
        throw $exception;

    } catch (\Throwable $exception) {

        Log::error('Erreur lors de l’enregistrement des indemnités réelles.', [
            'mission_id' => $mission->id,
            'error' => $exception->getMessage(),
        ]);

        return response()->json([
            'success' => false,
            'message' => 'Une erreur est survenue lors de l’enregistrement des indemnités.',
        ], 500);
    }
}


/**
 * Met à jour une indemnité réelle.
 */
public function update(
    UpdateMissionAllowanceRequest $request,
    DocumentService $documentService,
    string $documentIdentifier,
    MissionAllowance $missionAllowance
) {

  $document = $documentService->getDoc($documentIdentifier);
        $document->load("mission");

if ((int) $missionAllowance->mission_id !== (int) $document->mission->id) {
    return response()->json([
        'success' => false,
        'message' => 'Cette indemnité n’appartient pas à ce document.',
    ], 404);
}

    if ($missionAllowance->calculation_stage !== 'FINAL') {
        return response()->json([
            'success' => false,
            'message' => 'Seules les indemnités réelles peuvent être modifiées.',
        ], 422);
    }

    if ($missionAllowance->approved_at || $missionAllowance->paid_at) {
        return response()->json([
            'success' => false,
            'message' => 'Cette indemnité est déjà approuvée ou payée.',
        ], 422);
    }

    if ($missionAllowance->status !== 'ACTIVE') {
        return response()->json([
            'success' => false,
            'message' => 'Cette indemnité ne peut plus être modifiée.',
        ], 422);
    }

    $data = $request->validated();

    $missionAllowance->quantity = (int) $data['quantity'];
    $missionAllowance->unit_amount = (int) $data['unit_amount'];

    

    $missionAllowance->total = round(
        (float) $missionAllowance->unit_amount
        * (int) $data['quantity'],
        2
    );

    $missionAllowance->save();

    return response()->json([
        'success' => true,
        'message' => 'Indemnité mise à jour.',
        'allowance' => $missionAllowance->fresh()->load('allowanceType'),
    ]);
}
   

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\MissionAllowance  $missionAllowance
     * @return \Illuminate\Http\Response
     */
    public function show(MissionAllowance $missionAllowance)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\MissionAllowance  $missionAllowance
     * @return \Illuminate\Http\Response
     */
    public function edit(MissionAllowance $missionAllowance)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\UpdateMissionAllowanceRequest  $request
     * @param  \App\Models\MissionAllowance  $missionAllowance
     * @return \Illuminate\Http\Response
     */
    public function Oldupdate(
        UpdateMissionAllowanceRequest $request,
        MissionAllowance $missionAllowance
    ) {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\MissionAllowance  $missionAllowance
     * @return \Illuminate\Http\Response
     */
    public function destroy(MissionAllowance $missionAllowance)
    {
        //
    }
}
