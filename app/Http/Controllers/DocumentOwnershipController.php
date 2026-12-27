<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\Document\DocumentOwnershipService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class DocumentOwnershipController extends Controller
{
    protected $documentOwnershipService;

    public function __construct(
        DocumentOwnershipService $documentOwnershipService
    ) {
        $this->documentOwnershipService = $documentOwnershipService;
    }

    /**
     * Documents dont l'utilisateur est propriétaire
     * ou bénéficiaire.
     */
    public function index(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|min:1',
            'employee_id' => 'nullable|integer|min:1',
        ]);

        try {
            $documents = $this->documentOwnershipService
                ->getOwnedOrBeneficiaryDocuments(
                    (int) $validated['user_id'],
                    isset($validated['employee_id'])
                        ? (int) $validated['employee_id']
                        : null
                );

            return response()->json([
                'success' => true,
                'data' => $documents,
                'count' => $documents->count(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Impossible de récupérer les documents.',
            ], 500);
        }
    }
}