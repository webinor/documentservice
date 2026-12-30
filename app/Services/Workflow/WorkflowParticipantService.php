<?php

namespace App\Services\Workflow;

use Exception;
use Illuminate\Support\Facades\Http;

class WorkflowParticipantService
{
    public function getParticipants(array $document, string $token): array
    {

            // throw new Exception(json_encode($document['document_type']));

        $response = Http::withToken($token)
            ->acceptJson()
            ->post(
                config('services.workflow_service.base_url') .
                "/documents/{$document['id']}/participants",
                [
                    'document_type' => $document['document_type']['slug'],
                    'context' => $document,
                ]
            );

        if (!$response->ok()) {
            throw new Exception("Error While retrieving participants :".($response->body()));
        }

        return [
            'participants' => $response->json('participants'),
            'business_signatures' => $response->json('business_signatures'),
        ];
    }
}