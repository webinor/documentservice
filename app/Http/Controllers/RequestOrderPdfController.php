<?php

namespace App\Http\Controllers;

use App\Models\RequestOrder;
use App\Services\Purchase\RequestOrderPdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class RequestOrderPdfController extends Controller
{
    protected $pdfService;

    public function __construct(RequestOrderPdfService $pdfService)
    {
        $this->pdfService = $pdfService;
    }

    public function download(Request $request , $document , RequestOrder $requestOrder)
    {
        // return $requestOrder;
        try {
            return $this->pdfService->generate($requestOrder);

        } catch (RuntimeException $e) {

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);

        } catch (Throwable $e) {

            Log::error('Erreur génération PDF bon de commande', [
                'request_order_id' => $requestOrder->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de la génération du bon de commande.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}