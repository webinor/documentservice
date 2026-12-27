<?php

namespace App\Http\Controllers;

use App\Exports\DocumentsExport;
use App\Http\Requests\StoreDocumentRequest;
use App\Http\Requests\UpdateDocumentRequest;
use App\Jobs\GeneratePdfThumbnail;
use App\Managers\DocumentDataManager;
use App\Managers\DocumentEnrichmentManager;
use App\Managers\DocumentTypeEnricherManager;
use App\Models\DocumentStatus;
use App\Models\Finance\InvoiceProvider;
use App\Models\Folder;
use App\Models\Misc\Attachment;
use App\Models\Misc\AttachmentType;
use App\Models\Misc\Document;
use App\Models\Misc\DocumentType;
use App\Models\Misc\File;
use App\Services\BeneficiaryEligibilityService;
use App\Services\Document\DocumentCapabilitiesService;
use App\Services\Document\DocumentContextService;
use App\Services\Document\DocumentEnricher;
use App\Services\Document\DocumentFilterService;
use App\Services\Document\DocumentService;
use App\Services\Document\LegacyDocumentEnricher;
use App\Services\DocumentChildHandler;
use App\Services\DocumentPdfService;
use App\Services\DocumentViewService;
use App\Services\NotifyBeneficiaryService;
use App\Services\Pdf\PdfMetadataService;
use App\Services\ResponsibilityService;
use App\Services\SignerVisibilityPolicyFactory;
use App\Services\UserServiceClient;
use App\Services\Workflow\WorkflowParticipantService;
use App\Services\WorkflowRecipientDataService;
use App\Support\DocumentContext;
use Barryvdh\DomPDF\Facade\Pdf; // package barryvdh/laravel-dompdf
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

// 1. Champ ajouté dans form ✔
// 2. Ajouté dans mapData ✔
// 3. Ajouté en migration ✔
// 4. Ajouté dans $fillable ✔

class DocumentController extends Controller
{
    private DocumentChildHandler $childHandler;
    private NotifyBeneficiaryService $notifyBeneficiaryService;
    protected LegacyDocumentEnricher $legacyDocumentEnricher;
    protected DocumentEnrichmentManager $documentEnrichmentManager;
    protected UserServiceClient $user_service_client;
    private WorkflowParticipantService $workflowParticipantService;
    private DocumentFilterService $documentFilterService;

    protected DocumentTypeEnricherManager $documentTypeEnricherManager;


    private $documents_relation = [
        "facture-fournisseur-medical" => "invoice_provider.ledger_code",
        "facture-fournisseur-informatique" => "invoice_provider",
        "facture-note-honoraire" => "invoice_provider",
        "papier-taxi" => "taxi_paper",
        "note-de-frais" => "fee_note",
        "demande-d-absence" => "absence_request",
        "mission" => "mission.mission_expenses.expense_category",
        "demande-achat" => "purchase_request.purchase_request_items",

        "purchase-settlement" =>
            "purchase_settlement.purchase_settlement_items",
    ];

    public function __construct(
        DocumentChildHandler $childHandler,
        NotifyBeneficiaryService $notifyBeneficiaryService,
        LegacyDocumentEnricher $legacyDocumentEnricher,
        DocumentEnrichmentManager $documentEnrichmentManager,
        UserServiceClient $user_service_client,
        WorkflowParticipantService $workflowParticipantService,
        DocumentFilterService $documentFilterService,
        DocumentTypeEnricherManager $documentTypeEnricherManager
        
    ) {
        $this->childHandler = $childHandler;
        $this->notifyBeneficiaryService = $notifyBeneficiaryService;
        $this->legacyDocumentEnricher = $legacyDocumentEnricher;
        $this->documentEnrichmentManager = $documentEnrichmentManager;
        $this->user_service_client = $user_service_client;
        $this->workflowParticipantService = $workflowParticipantService;
        $this->documentFilterService = $documentFilterService;
        $this->documentTypeEnricherManager =    $documentTypeEnricherManager;
    }


    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        return response()->json([
            "success" => true,
            "data" => "ok",
        ]);
    }

    public function typesByIds(Request $request)
    {
        $ids = $request->input("ids", []);

        $documents = Document::whereIn("id", $ids)
            ->with("document_type")
            // ->select('id', 'document_type_id')
            ->get();

         $result =
        $this->documentTypeEnricherManager
            ->enrich($documents);

    return response()->json([
        "data" => $result,
    ]);
    

        $result = $documents
            ->map(function ($doc) {
                return [
                    "id" => $doc->id,
                    "created_by" => $doc->created_by,
                    "actor_type" => $doc->actor_type,
                    "actor_id" => $doc->actor_id,
                    "document_type" => $doc->document_type,
                    "document_type_id" => $doc->document_type_id,
                    "document_type_relation_name" => $doc->document_type->relation_name,
                    "document_type_version" => 1
                    // "type" => $doc->document_type->slug ?? null,
                ];
            })
            ->values();

        // $result = $documents->mapWithKeys(function ($doc) {
        //     return ["id" => $doc->document_type_id , "type" => $doc->document_type->slug ];
        // });

        return response()->json([
            "data" => $result,
        ]);
    }

    public function notifyBeneficiary(Request $request)
    {
        $request->validate([
            "document" => "required|string|exists:documents,uuid",
            "transactionTypeCode" => "required|string",
        ]);


        
        // throw new \Exception('$transaction_type_code', 1);



        try {
            $result = $this->notifyBeneficiaryService->execute(
                $request->input("document"),
                $request->input("transactionTypeCode")
            );

            return response()->json(
                array_merge(
                    [
                        "success" => true,
                        "message" => "OTP envoyé avec succès.",
                    ],
                    $result
                )
            );
        } catch (\Exception $e) {
            return response()->json(
                [
                    "success" => false,
                    "message" => $e->getMessage(),
                    "file" => $e->getFile(),
                    "line" => $e->getLine(),
                    "trace" => $e->getTraceAsString(),
                ],
                400
            );
        }
    }

    /**
     * Retourne les documents par status
     */
    public function getByStatus(Request $request)
    {
        $statusId = $request->status_id;

        if (!$statusId) {
            return response()->json(
                [
                    "success" => false,
                    "message" => "status_id is required",
                ],
                422
            );
        }

        // $status = DocumentStatus::find($statusId);

        $documents = Document::query()
            ->with(["document_type", "document_status"])
            ->where("document_status_id", $statusId)
            // ->where('status', $status->code)
            ->get()
            ->map(function ($document) {
                return [
                    "id" => $document->id,

                    "type" => optional($document->document_type)->name,

                    "status" => optional($document->document_status)->code,

                    /*
                    |--------------------------------------------------------------------------
                    | IMPORTANT
                    |--------------------------------------------------------------------------
                    | utilisé par le Reminder Service
                    */

                    "status_updated_at" => $document->status_updated_at,

                    "created_at" => $document->created_at,
                ];
            });

        return response()->json($documents);
    }

    private function storeUploadedAttachment(
    $file,
    Document $document,
    array $user_connected,
    $attachment_slug
) {
    if (!$file || !$file->isValid()) {
        throw new \Exception(
            "Le fichier transmis est invalide."
        );
    }

    // Récupérer les informations AVANT le déplacement.
    $originalName = $file->getClientOriginalName();
    $mimeType = $file->getClientMimeType();
    $size = $file->getSize();
    $extension = $file->extension();

    $attachmentType = AttachmentType::whereSlug(
        $attachment_slug
    )->first();

    if (!$attachmentType) {
        throw new \Exception(
            "Type de pièce jointe introuvable : {$attachment_slug}"
        );
    }

    $fileName = Str::random(20)
        . '_'
        . time()
        . '.'
        . $extension;

    $directory = storage_path(
        'app/public/documents_attachments'
    );

    if (!is_dir($directory)) {
        mkdir($directory, 0755, true);
    }

    $file->move($directory, $fileName);

    try {
        $attachment = new Attachment();

        $attachment->document_id = $document->id;
        $attachment->is_main = true;
        $attachment->source = 'UPLOAD';
        $attachment->created_by = $user_connected['id'];
        $attachment->attachment_type_id = $attachmentType->id;

        $attachment->save();

        $fileModel = new File();

        $fileModel->name = $originalName;
        $fileModel->path =
            'documents_attachments/' . $fileName;
        $fileModel->type = $mimeType;
        $fileModel->size = $size;

        $attachment->file()->save($fileModel);

        GeneratePdfThumbnail::dispatch($attachment);

        return $attachment;

    } catch (\Throwable $exception) {

        Storage::disk('public')->delete(
            'documents_attachments/' . $fileName
        );

        throw $exception;
    }
}
private function deletePhysicalAttachmentFiles(array $paths)
{
    foreach (array_unique($paths) as $path) {
        Storage::disk('public')->delete($path);
    }
}

private function deleteDocumentAttachments(
    Document $document,
    array $attachmentIds
) {
    $pathsToDelete = [];

    if (empty($attachmentIds)) {
        return $pathsToDelete;
    }

    $attachments = Attachment::where(
        'document_id',
        $document->id
    )
        ->whereIn('id', $attachmentIds)
        ->with('file')
        ->get();

    foreach ($attachments as $attachment) {
        $file = $attachment->file;

        if ($file) {
            if (!empty($file->path)) {
                $pathsToDelete[] = $file->path;
            }

            $file->delete();
        }

        $attachment->delete();
    }

    return $pathsToDelete;
}

    private function handleUploadedFiles(
    $request,
    Document $document,
    array $user_connected,
    $input,
    $attachment_slug
) {
    $files = $request->file($input, []);

    if (!$files) {
        return [];
    }

    if (!is_array($files)) {
        $files = [$files];
    }

    $attachments = [];

    foreach ($files as $file) {
        if (!$file || !$file->isValid()) {
            throw new \Exception(
                "Une pièce jointe transmise est invalide."
            );
        }

        $attachments[] = $this->storeUploadedAttachment(
            $file,
            $document,
            $user_connected,
            $attachment_slug
        );
    }

    return $attachments;
}

    /**
     * Formate récursivement un tableau ou une collection
     *
     * @param array|object $data Le tableau ou objet à parcourir
     * @param array $formatMap Tableau associatif clé => fonction de formatage
     *                        Ex : ['amount' => fn($v)=>number_format($v,0,',','.'), 'created_at' => fn($v)=>Carbon::parse($v)->format('d-m-Y')]
     * @return array Le tableau formaté
     */
    function formatRecursive($data, array $formatMap = [])
    {
        // Transformer l'objet en tableau
        if (is_object($data)) {
            $data = (array) $data;
        }

        $result = [];

        foreach ($data as $key => $value) {
            // Si la valeur est un objet ou tableau, on appelle récursivement
            if (is_array($value) || is_object($value)) {
                $result[$key] = $this->formatRecursive($value, $formatMap);
            } else {
                // Appliquer la fonction de format si définie pour cette clé
                if (isset($formatMap[$key]) && is_callable($formatMap[$key])) {
                    $result[$key] = $formatMap[$key]($value);
                } else {
                    $result[$key] = $value;
                }
            }
        }

        return $result;
    }

    public function exportInvoices(Request $request)
    {
        $documents = $this->getFilteredDocuments($request);

        $formatRules = [
            "amount" => fn($v) => number_format($v, 0, ",", " "), // 500000 → 500.000
    //         "created_at" => fn($v) => $v
    // ? Carbon::createFromFormat(
    //     'Y-m-d H:i:s',
    //     $v,
    //     'Africa/Douala'
    // )->format('d-m-Y H:i')
    // : null,
            "date_due" => fn($v) => ucfirst(
                Carbon::parse($v)
                    ->locale("fr")
                    ->translatedFormat("d F Y")
            ),
        ];

        $formattedDocuments = $documents->map(
            fn($doc) => $this->formatRecursive($doc, $formatRules)
        );
        $columnMap = [
            "title" => "Titre",
            "document_type_name" => "Type de facture",
            "prestataire_name" => "Fournisseur / Prestataire",
            "amount" => "Montant ( FCFA )",
            "status" => "Statut",
            "date_due" => "Echeance",
            "created_at" => "Créé le",
        ];

        // dd($formattedDocuments);
        // throw new Exception($formattedDocuments->count(), 1);

        return Excel::download(
            new DocumentsExport($formattedDocuments, $columnMap),
            "documents.xlsx",
            \Maatwebsite\Excel\Excel::XLSX
        );
    }

    /**
     * Télécharge le document au format PDF
     */

    /**
 * Télécharge le document au format PDF
 */
public function download_document(
    Request $request,
    DocumentPdfService $documentPdfService,
    string $documentIdentifier
) {


   $validated = $request->validate([
        'context' => 'nullable|string',
        'contextualData' => 'nullable|array',
    ]);

    // throw new Exception(json_encode($validated), 1);

    $context = $validated['context'] ?? null;
    $contextualData = $validated['contextualData'] ?? [];


    if (Str::isUuid($documentIdentifier)) {

        $doc =
            Document::where(
                'uuid',
                $documentIdentifier
            )->firstOrFail();

    } else {

        $doc =
            Document::findOrFail(
                $documentIdentifier
            );
    }

    // throw new Exception("Error Processing Request", 1);
    

    $result =
        $documentPdfService->generate(
            $doc,
            $request->bearerToken(),
            $context,
            $contextualData
            
        );

    // throw new Exception($doc, 1);


    return $result['pdf']->download(
        $result['file_name']
    );
}


    public function Old_download_document(
        Request $request,
        DocumentEnrichmentManager $documentEnrichmentManager,
        PdfMetadataService $metadataService,
         $documentIdentifier
    ) {
        // throw new Exception(json_encode($doc), 1);

        if (Str::isUuid($documentIdentifier)) {
    $doc = Document::where('uuid', $documentIdentifier)->firstOrFail();
} else {
    $doc = Document::findOrFail($documentIdentifier);
}

        $doc->load(["document_type","document_references.documentReferenceType"]);

        $document = $documentEnrichmentManager->enrich($doc);

        // throw new Exception(json_encode($document), 1);

        $data = $this->workflowParticipantService->getParticipants(
            $document,
            $request->bearerToken()
        );

        $participants = $data["participants"];
        $business_signatures = $data["business_signatures"];

        // throw new Exception(json_encode((collect($business_signatures)->count())), 1);
        // throw new Exception(json_encode((collect($participants)->pluck('source_value'))), 1);
        // throw new Exception(json_encode((collect($participants))), 1);
        // Log::info(json_encode($participants));

        $policy = SignerVisibilityPolicyFactory::make(
            $document["document_type"]["slug"]
        );

        $visibleParticipants = collect($participants)
            ->filter(fn($p) => $policy->isVisible($p , $document))
            ->values()
            ->toArray();

        // throw new Exception(json_encode(sizeof($visibleParticipants)), 1);

        // Chercher le template selon le type de document
        $template = $document["document_type"]["slug"] ?? null;

        if (!$template || !view()->exists("templates.$template")) {
            abort(404, "Template $template introuvable");
        }

        // throw new Exception(json_encode($template), 1);

        $signatureDonneur = asset("assets/img/signaturearol.jpg");
        $signatureBeneficiaire = asset("assets/img/benef.jpg");
        // Générer le PDF depuis le template Blade

        //    throw new Exception(json_encode("oui ui"), 1);

        $allSignatures = collect($visibleParticipants)
            ->map(function ($p) {
                if ($p["user"]["signature"]) {
                    //  throw new Exception(json_encode($p['user']['signatureUrl']), 1);
                    // throw new Exception(json_encode(($p["user"]["signature"])), 1);

                }

                

                return [
                    "type_block" => "VALIDATION",
                    "user" => $p["user"] ?? null,
                    // "role" => $p["user"]["role"] ?? "",
                    "display_job_title" => $p["user"]['active_position']['display_job_title'] ?? $p['user']['active_position']['position']['name'] ?? 'Position inconue',
                    "date" => $p["decided_at"] ?? null,
                    // "signatureUrl" => $p["user"]["signatureUrl"] ?? null,
                       "signatureUrl" =>
                        isset( $p["user"]
                        ["signature"])
                            ? 
                            "http://localhost:8088/storage/" .$p["user"]["signature"] : null,
                ];
            })
            ->merge(
                collect($business_signatures)->map(function ($s) {

                    // throw new Exception(json_encode(($s['actor']['active_position']['position']['name'])), 1);
                    // throw new Exception(json_encode(($s['actor']["nom_complet"])), 1);

                    return [
                        "type_block" => "RECEPTION",
                        "user" => $s['actor']["nom_complet"] ?? $s["actor_name"] ?? null,
                        // "role" => $s["actor_role"] ?? null,
                        "display_job_title" => $s['actor']['active_position']['display_job_title'] ?? $s['actor']['active_position']['position']['name'] ?? 'Position inconue',
                        "signature_type" => $s["signature_type"]["name"] ?? "",
                        "date" => $s["signed_at"] ?? null,
    //                     "signatureUrl" => $employee->authentication
    // ? Storage::url($employee->authentication->signature_image)
    // : null,
                        "signatureUrl" =>
                        isset( $s["actor"]
                        ["signature"])
                            ? 
                            "http://localhost:8088/storage/" .$s["actor"]["signature"] : null,
                    ];
                })
            )
            ->values();

        // throw new Exception(json_encode($allSignatures->count()), 1);
        // throw new Exception(json_encode($document['actor_details']['organization']), 1);

          $metadata = $metadataService->build($document);

          $jobTitle = data_get($document, 'actor_details.organization.position.display_job_title')
    ?: data_get($document, 'actor_details.organization.position.position.name');


        // throw new Exception(json_encode($document['actor_details']['organization']), 1);
        // throw new Exception(json_encode(data_get($document, 'actor_details.organization.position.display_job_title')), 1);


        $pdf = Pdf::loadView("templates.$template", [
            "document" => $document,
                'accounting_reference' => optional(collect($document['document_references'])
            ->firstWhere('reference_type_code', 'ACCOUNTING_ENTRY')
    )['reference'],
            "signatureDonneur" => $signatureDonneur,
            "jobTitle" => $jobTitle,
            "signatureBeneficiaire" => $signatureBeneficiaire,
            "participants" => $visibleParticipants,
            "business_signatures" => $business_signatures,
            "allSignatures" => $allSignatures,
            'metadata'=>$metadata
        ]);

        $pdfContent = $pdf->output();

        //new Exception(json_encode($template));

        // Nom du fichier pour le téléchargement
        $fileName = $template . "-" . $document["reference"] . ".pdf";

        // Retourner le PDF en téléchargement {{ $document['reference'] }}
        return $pdf->download($fileName);
    }



    public function download($id)
    {
        $document = Document::with("main_attachment.file")->findOrFail($id);

        $file = $document->main_attachment->file;
        $path = storage_path("app/public/documents_attachments/" . $file->path);

        if (!file_exists($path)) {
            abort(404, "Fichier introuvable");
        }

        // Récupère l'extension réelle
        $extension = pathinfo($file->path, PATHINFO_EXTENSION);

        // Définir le nom de téléchargement avec l'extension correcte
        $downloadName = $document->title . ($extension ? ".{$extension}" : "");

        return response()->download($path, $downloadName);
    }

    public function getDetails(Request $request, $id)
    {
        // Récupérer l'utilisateur courant (ou depuis un paramètre)
        $user = $request->get("user");

        $userId = $user["id"];
        if (!$userId) {
            return response()->json(
                [
                    "success" => false,
                    "message" => "Utilisateur non identifié.",
                ],
                401
            );
        }

        $document = Document::with([
            "folder",
            "document_type",
            "main_attachment.file" /*'history.user', 'relatedDocuments'*/,
        ])->findOrFail($id);

        $creator = $document->creator();
        // 🧠 Déterminer le type de fichier
        $fileType = $document->main_attachment->file->type ?? null;

        $canView = $document->userCan(
            request()->bearerToken(),
            $user,
            $document,
            "view_all"
        );

        if (!$canView || $document->workflow_id) {
            return response()->json(
                [
                    "success" => false,
                    "message" =>
                        "Vous n'avez pas la permission de consulter ce document.",
                ],
                403
            );
        }
        $canUpdate = $document->userCan(
            request()->bearerToken(),
            $user,
            $document,
            "update"
        );
        $canDelete = $document->userCan(
            request()->bearerToken(),
            $user,
            $document,
            "delete"
        );
        $canShare = $document->userCan(
            request()->bearerToken(),
            $user,
            $document,
            "share"
        );

        // 🗂️ Construire les pathSegments
        $pathSegments = $document->folder
            ? $document->folder->getPathSegments()
            : [];

        // 📦 Définir les icônes selon le type MIME
        $attachmentType = $fileType;
        $attachmentIcon = "📄";
        $attachmentSlug = "autre";

        if ($attachmentType) {
            switch (true) {
                case str_contains($attachmentType, "pdf"):
                    $attachmentIcon = "📕";
                    $attachmentSlug = "pdf";
                    break;
                case str_contains($attachmentType, "image"):
                    $attachmentIcon = "🖼️";
                    $attachmentSlug = "image";
                    break;
                case str_contains($attachmentType, "word"):
                case str_contains(
                    $attachmentType,
                    "officedocument.wordprocessingml"
                ):
                    $attachmentIcon = "📘";
                    $attachmentSlug = "word";
                    break;
                case str_contains($attachmentType, "excel"):
                case str_contains($attachmentType, "spreadsheet"):
                    $attachmentIcon = "📗";
                    $attachmentSlug = "excel";
                    break;
                case str_contains($attachmentType, "powerpoint"):
                case str_contains($attachmentType, "presentation"):
                    $attachmentIcon = "📙";
                    $attachmentSlug = "powerpoint";
                    break;
                case str_contains($attachmentType, "zip") ||
                    str_contains($attachmentType, "compressed"):
                    $attachmentIcon = "🗜️";
                    $attachmentSlug = "zip";
                    break;
                case str_contains($attachmentType, "audio"):
                    $attachmentIcon = "🎵";
                    $attachmentSlug = "audio";
                    break;
                case str_contains($attachmentType, "video"):
                    $attachmentIcon = "🎬";
                    $attachmentSlug = "video";
                    break;
            }
        }

        // 🗂️ Construire la structure de retour
        $response = [
            "id" => $document->id,
            "title" => $document->title,
            "type" => $document->document_type->name ?? "Autre document",
            "folderPath" => isset($document->folder)
                ? $document->folder->full_path
                : null,
            "pathSegments" => $pathSegments, // ✅ ajouté
            "date_creation" => $document->created_at,
            "created_by" => $creator ?? "Système",
            "attachment_type" => $attachmentType,
            "preview_url" => $document->main_attachment
                ? secure_url(
                    "storage/documents_attachments/" .
                        $document->main_attachment->file->path
                )
                : null,

            "download_url" => secure_url(
                "api/documents/" . $document->id . "/download"
            ),
            // "download_url" => route("documents.download", [
            //     "id" => $document->id,
            // ],true),

            // 🔖 Métadonnées dynamiques (champs spécifiques à ce type de document)
            //'metadata' => $document->metadata ?? [],
            "metadata" => [
                "Titre" => $document->title,
                "Créé le" => $document->created_at,
                "Référence" => $document->reference,
            ],

            // 🔐 Permissions calculées
            "permissions" => [
                "lecture" => $canView,
                "modification" => $canUpdate,
                "suppression" => $canDelete,
                "partage" => $canShare,
            ],

            // 📜 Historique
            "history" => [] /* $document->history->map(function ($entry) {
                return [
                    'user' => $entry->user->name ?? 'Système',
                    'action' => $entry->action,
                    'date' => $entry->created_at->format('d/m/Y H:i'),
                ];
            })*/,

            // 🔗 Documents liés
            "related" => [] /*$document->relatedDocuments->map(function ($related) {
                return [
                    'id' => $related->id,
                    'title' => $related->title,
                ];
            }),*/,
        ];

        return response()->json(["success" => true, "document" => $response]);
    }

    public function searchDocumentByReference(Request $request)
    {
        $reference = $request->query("reference_engagement");

        $document = Document::whereReference($reference)->first();

        if (!$document) {
            return response()->json(["message" => "Document non trouvé"], 404);
        }

        return response()->json([
            "success" => true,
            "document" => $document,
            "message" => "Document trouvé",
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function enrichAttachments($user, $attachments)
    {
        // Liste des attachment_type_id
        $attachmentTypeIds = $attachments
            ->pluck("attachment_type_id")
            ->unique()
            ->values();

        // Appel au microservice user
        return $response = Http::withToken(request()->bearerToken())
            ->acceptJson()
            ->post(
                config("services.user_service.base_url") .
                    "/permissions/by-attachment-types",
                [
                    "user_id" => $user["id"],
                    "attachment_type_ids" => $attachmentTypeIds,
                ]
            );

        // Vérifier la réponse
        if ($response->successful()) {
            $permissions = collect($response->json());
            // Format attendu: [ attachment_type_id => ['view' => true, 'edit' => false, ...] ]

            // Fusionner les permissions dans chaque attachment
            $attachments = $attachments->map(function ($attachment) use (
                $permissions
            ) {
                $attachment["permissions"] =
                    $permissions[$attachment["attachment_type_id"]] ?? [];
                return $attachment;
            });
        }
    }

    public function getAttachments($documentId)
{
    if (Str::isUuid($documentId)) {

        $document = Document::with([
            "attachments.attachmentType.attachmentTypeCategory",
            "attachments.file",
            "document_references.documentReferenceType",
        ])->whereUuid($documentId)->firstOrFail();

    } else {

        $document = Document::with([
            "attachments.attachmentType.attachmentTypeCategory",
            "attachments.file",
            "document_references.documentReferenceType",
        ])->findOrFail($documentId);
    }


    /*
    |--------------------------------------------------------------------------
    | Attachments
    |--------------------------------------------------------------------------
    */

    $attachments = $document->attachments->map(function ($attachment) {

        return [
            "id" => $attachment->id,
            "attachment_number" => $attachment->attachment_number,
            "attachment_type_id" => $attachment->attachment_type_id,
            "attachment_type" => $attachment->attachmentType,
            "comment" => $attachment->comment,

            "generation_mode" =>
                $attachment->attachmentType->generation_mode ?? null,

            "attachment_type_slug" =>
                optional($attachment->attachmentType)->slug ?? "--",

            "name" =>   optional($attachment->attachmentType)->name ?? "--",

            

            "created_by_id" => $attachment->created_by,

            "created_at" =>
                $attachment->created_at
                    ? $attachment->created_at->format("d/m/Y à H:i")
                    : null,

            "url" =>
                optional($attachment->file)->path ?? "#",
        ];
    });


    /*
    |--------------------------------------------------------------------------
    | References
    |--------------------------------------------------------------------------
    */

    $references = $document->document_references->map(function ($reference) {

        return [
            "id" => $reference->id,

            "reference_type_id" => $reference->documentReferenceType->id,

            "reference_type" => $reference->documentReferenceType,

            "reference_type_code" =>
                $reference->reference_type_code,

            "reference_type_slug" =>
                optional($reference->documentReferenceType)->slug ?? "--",

            "name" =>
                optional($reference->documentReferenceType)->label ?? "--",

            "reference" =>
                $reference->reference,

            "attachment" =>
                $reference->attachment,

            "metadata" =>
                $reference->metadata,

            "created_by_id" =>
                $reference->created_by,

            "created_at" =>
                $reference->created_at
                    ? $reference->created_at->format("d/m/Y à H:i")
                    : null,
        ];
    });



    /*
    |--------------------------------------------------------------------------
    | Récupération des utilisateurs
    |--------------------------------------------------------------------------
    */

    $userIds = collect()
        ->merge($attachments->pluck("created_by_id"))
        ->merge($references->pluck("created_by_id"))
        ->filter()
        ->unique()
        ->values()
        ->all();


    $users = [];

    if (!empty($userIds)) {

        $response = Http::withToken(request()->bearerToken())
            ->acceptJson()
            ->get(
                config("services.user_service.base_url") . "/getByIds",
                [
                    "ids" => implode(",", $userIds),
                ]
            );


        if ($response->successful()) {
            $users = collect($response->json())
                ->keyBy("id");
        }
    }



    /*
    |--------------------------------------------------------------------------
    | Formatage final attachments
    |--------------------------------------------------------------------------
    */

    $attachments = $attachments->map(function ($att) use ($users) {

        $userName =
            $users[$att["created_by_id"]]["name"] ??
            "Utilisateur ID: {$att["created_by_id"]}";


        $attachmentNumber =
            $att["attachment_number"]
                ? " #" . $att["attachment_number"]
                : "";


        $generationMode =
            $att["generation_mode"] ?? "USER";


        $generatedLabel =
            $generationMode === "SYSTEM"
                ? "généré automatiquement le"
                : "le";


        $authorPart =
            $generationMode === "SYSTEM"
                ? ""
                : " par {$userName}";


        return [
            "id" => $att["id"],
            "name" => "{$att["name"]}{$attachmentNumber}{$authorPart} {$generatedLabel} {$att["created_at"]}",
            "url" => $att["url"],
            "comment" => $att["comment"],
            "slug" => $att["attachment_type_slug"],
            "attachment_type" => $att['attachment_type']
        ];
    });



    /*
    |--------------------------------------------------------------------------
    | Formatage final references
    |--------------------------------------------------------------------------
    */

    $references = $references->map(function ($ref) use ($users) {

        $userName =
            $users[$ref["created_by_id"]]["name"] ??
            "Utilisateur ID: {$ref["created_by_id"]}";


        return [
            "id" => $ref["id"],

            "name" => "{$ref["name"]} : {$ref["reference"]} par {$userName} le {$ref["created_at"]}",

            "reference_type_id" => $ref["reference_type_id"],

            "reference_type" => $ref["reference_type"],

            "referenceHasAttachment" => $ref["reference_type"]["has_attachment"],

            "reference" => $ref["reference"],

            "slug" => $ref["reference_type_slug"],

            "code" => $ref["reference_type_code"],

            "attachment" => $ref["attachment"],

            "metadata" =>  $ref["metadata"],
        ];
    });



    return response()->json([
        "success" => true,
        "data" => [
            "attachments" => $attachments,
            "references" => $references,
        ],
    ]);
}

    public function OldgetAttachments($documentId)
    {


         if (Str::isUuid($documentId)) {
   
           $document = Document::with([
            "attachments.attachmentType",
            "attachments.file",
        ])->whereUuid($documentId)->first();
         
} else {
    

  $document = Document::with([
            "attachments.attachmentType",
            "attachments.file",
        ])->findOrFail($documentId);


}

      

        // $user = request()->get("user");

        $attachments = $document->attachments->map(function ($attachment) {

            return [
                "id" => $attachment->id,
                "attachment_number" => $attachment->attachment_number,
                "attachment_type_id" => $attachment->attachment_type_id,
                "generation_mode" =>
                    $attachment->attachmentType->generation_mode ?? null,
                "attachment_type_slug" => $attachment->attachmentType
                    ? $attachment->attachmentType->slug
                    : "--",
                "name" => $attachment->attachmentType
                    ? $attachment->attachmentType->name
                    : "--",
                "created_by_id" => $attachment->created_by,
                "created_at" => $attachment->created_at->format("d/m/Y à H:i"),
                "url" => $attachment->file->path ?? "#",
            ];
        });

        //  return $attachments = $this->enrichAttachments($user , $attachments);;

        // Extraire tous les IDs uniques d'utilisateurs
        $userIds = $attachments
            ->pluck("created_by_id")
            ->unique()
            ->values()
            ->all();

        $users = [];
        if (!empty($userIds)) {
            // Appel au microservice User
            $response = Http::withToken(request()->bearerToken())
                ->acceptJson()
                ->get(config("services.user_service.base_url") . "/getByIds", [
                    "ids" => implode(",", $userIds),
                ]);

            if ($response->successful()) {
                // Exemple de retour attendu: [{id:1, name:"Leanne"}, {id:2, name:"Gabin"}, ...]
                $users = collect($response->json())->keyBy("id");
            }
        }

    

        $attachments = $attachments->map(function ($att) use ($users) {
            $userName =
                $users[$att["created_by_id"]]["name"] ??
                "Utilisateur ID: {$att["created_by_id"]}";

            $attachment_number = $att["attachment_number"]
                ? " #" . $att["attachment_number"] . ""
                : ",";

            $by = "par";

            $date = $att["created_at"];

            $generationMode = $att["generation_mode"] ?? "USER";

            $generatedLabel =
                $generationMode === "SYSTEM"
                    ? "généré automatiquement le"
                    : "le";

            $authorPart =
                $generationMode === "SYSTEM" ? "" : " {$by} {$userName} ";

            return [
                "id" => $att["id"],
                "name" => "{$att["name"]}{$attachment_number}{$authorPart}{$generatedLabel} {$date}",
                "url" => $att["url"],
                "slug" => $att["attachment_type_slug"],
            ];
        });

        return response()->json([
            "success" => true,
            "data" => ["attachments" => $attachments],
        ]);
    }

    public function getAvailableActions(Request $request, DocumentService $documentService, $id)
    {
        $user = $request->get("user");

        

        $document = $documentService->getDoc($id);

//            if (Str::isUuid($id)) {
   
//            $document = Document::whereUuid($id)->first();
         
// } else {
    

//  $document = Document::findOrFail($id);


// }



        $documentType = $document->document_type_id;

        // Vérifie bien que $user contient bien une clé "id"
        if (!isset($user["id"])) {
            return response()->json(
                [
                    "error" => "User ID manquant",
                ],
                400
            );
        }

        try {
            $response = Http::withHeaders([
                "Accept" => "application/json",
            ])
                ->timeout(10)
                ->get(
                    config("services.user_service.base_url") .
                        "/permissions/actions?user_id={$user["id"]}&document_type={$documentType}"
                    /*[
            
                'user_ido' => $user['id'],
                'document_type' => $documentType,
          //  ],
            //'timeout' => 10, // éviter blocage long
        ]*/
                );

            if ($response->failed()) {
                return response()->json(
                    [
                        "error" => "Erreur lors de l’appel au service user",
                        "details" => $response->body(),
                    ],
                    $response->status()
                );
            }

            return response()->json(
                ["success" => true, "data" => ["actions" => $response->json()]],
                200
            );
        } catch (\Exception $e) {
            return response()->json(
                [
                    "error" =>
                        "Exception levée lors de l’appel au service user",
                    "details" => $e->getMessage(),
                ],
                500
            );
        }
    }

    /**
     * Génère une référence interne unique en base alphanumérique sans caractères ambigus
     * @param int $length
     * @return string
     * @throws \Exception
     */
    function generateUniqueReference(int $length = 8): string
    {
        $characters = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
        $charactersLength = strlen($characters);

        do {
            $reference = "";
            for ($i = 0; $i < $length; $i++) {
                $reference .= $characters[random_int(0, $charactersLength - 1)];
            }

            // Vérifier en base si la référence existe déjà
            $exists = Document::where("reference", $reference)->exists();
        } while ($exists); // Regénérer tant que la référence existe

        return $reference;
    }

    public function attachmentMapping(Document $linkedDocument)
    {
        $attachmentTypes = AttachmentType::pluck("id", "name")->toArray();

        //throw new Exception(json_encode($attachmentTypes), 1);

        // On charge tous les attachment_types une fois
        $attachmentTypes = AttachmentType::pluck("id", "name")->toArray();

        $documentAttachmentMap = [
            "invoice_provider" => [
                "attachment_type_name" => "Facture",
                "attachment_type_id" => $attachmentTypes["Facture"] ?? null,
            ],
            "order" => [
                "attachment_type_name" => "Bon de commande",
                "attachment_type_id" =>
                    $attachmentTypes["Bon de commande"] ?? null,
            ],
            "delivery_note" => [
                "attachment_type_name" => "Bon de livraison",
                "attachment_type_id" =>
                    $attachmentTypes["Bon de livraison"] ?? null,
            ],
            "payment" => [
                "attachment_type_name" => "Ordre de virement",
                "attachment_type_id" =>
                    $attachmentTypes["Ordre de virement"] ?? null,
            ],
            "treasury" => [
                "attachment_type_name" => "Attestation de règlement",
                "attachment_type_id" =>
                    $attachmentTypes["Attestation de règlement"] ?? null,
            ],
        ];

        //   $relationSlug = $linkedDocument->getTable(); // ou un champ slug dans ta BDD

        $specializedIds = [
            "invoice_provider" => InvoiceProvider::pluck(
                "document_id"
            )->toArray(),
            // 'order' => \App\Models\Order::pluck('document_id')->toArray(),
        ];

        $relationSlug = null;
        foreach ($specializedIds as $slug => $ids) {
            if (in_array($linkedDocument->id, $ids)) {
                $relationSlug = $slug;
                break;
            }
        }

        throw new Exception(json_encode($attachmentTypes), 1);

        if (
            !empty($documentAttachmentMap[$relationSlug]["attachment_type_id"])
        ) {
            return $documentAttachmentMap[$relationSlug]["attachment_type_id"];
        }

        //throw new Exception(json_encode($relationSlug), 1);
    }

    public function notify_users(Request $request, $document)
    {
        $userServiceUrl =
            config("services.user_service.base_url") . "/by-permissions";

        $response = Http::withToken($request->bearerToken())
            ->acceptJson()
            ->get($userServiceUrl, [
                "actions" => ["be_notify"],
                "document_type_id" => $document->document_type->id,
                "folder_id" => $document->folder_id,
            ]);

        if ($response->failed()) {
            throw new \Exception(
                "Erreur lors de la récupération des utilisateurs autorisés : " .
                    $response->body()
            );
        }

        $users_to_notify = $response->json("data");

        $message = sprintf(
            "Bonjour,
Un nouveau courrier a été déposé dans votre espace documentaire\n. Objet: {$document->title} \n 
👉 Veuillez le consulter et, le cas échéant, effectuer les actions nécessaires."
        );

        // Récupérer juste les IDs
        $userIds = collect($users_to_notify)
            ->pluck("id")
            ->toArray();

        // Notifier en une seule requête
        return Http::withToken($request->bearerToken())->post(
            config("services.user_service.base_url") . "/mail-notifications",
            [
                "user_ids" => $userIds,
                "message" => $message,
                "document_id" => $document->id,
                "document_type_id" => $document->document_type->id,
            ]
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\StoreDocumentRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function store(
        StoreDocumentRequest $request,
        DocumentDataManager $documentDataManager,
        BeneficiaryEligibilityService $eligibilityService
    ) {


//     Log::info('DOCUMENT SERVICE - Réception document', [
//     'method' => request()->method(),
//     'content_type' => request()->header('Content-Type'),

//     'input' => request()->except(['attachments']),

//     'files' => collect(request()->allFiles())->map(function ($file) {
//         return [
//             'name' => $file->getClientOriginalName(),
//             'mime' => $file->getMimeType(),
//             'size' => $file->getSize(),
//             'valid' => $file->isValid(),
//             'error' => $file->getError(),
//         ];
//     })->toArray(),
// ]);

        try {
            DB::beginTransaction();

            // Récupérer les données validées par le FormRequest
            // return

            // BeneficiaryEligibilityService $eligibilityService
            $validated = $request->validated();


               // Récupérer l'identifiant du bénéficiaire validé.
            // $beneficiaryId = (int) $validated["beneficiaire"] ?? null;
            

             // Bloquer la création si le bénéficiaire n'est pas éligible.
            // $eligibilityService->assertEligible($beneficiaryId);
            
            // return

            $user_connected = $request->get("user"); // récupéré du user-service
            $documentType = DocumentType::find($validated["document_type_id"]);

            // return $validated;

            //on recupere le workflow

            if ($documentType->reception_mode == "AUTO_BY_ROLE") {
                //non lié a un workflow
                $reference = $this->generateUniqueReference(6); // ex: longueur 6
                // Créer le document
                $document = Document::create([
                    "title" => $validated["titre"],
                    "document_type_id" => $validated["document_type_id"],
                    "department_id" => $validated["departement"] ?? null, // ✅ optionnel,
                    "workflow_id" => null,
                    "created_by" => $user_connected["id"], // si tu veux stocker l’utilisateur connecté
                    "created_at" => now(),
                    "updated_at" => now(),
                    "reference" => $reference,
                    "folder_id" => $validated["destination"] ?? null,
                    // autres champs génériques...
                ]);

                // Gestion du fichier uploadé
                if ($request->hasFile("courrier")) {
                    $this->handleUploadedFile(
                        $request,
                        $document,
                        $user_connected,
                        "courrier",
                        "autre"
                    );
                }

                      // Gestion des pièces jointes
if ($request->hasFile('attachments')) {
    $this->handleUploadedFiles(
        $request,
        $document,
        $user_connected,
        'attachments',
        'autre'
    );
}

                $current_folder = Folder::find($validated["destination"]);

                if ($current_folder && $current_folder->notify_allowed_user) {
                    $this->notify_users($request, $document);
                }

                DB::commit();

                return response()->json(
                    [
                        "success" => true,
                        "message" =>
                            "Document créé avec succès et sans workflow",
                        "document" => $document,
                    ],
                    201
                );
            } else {
                //lié a un workflow
                // 🔹 Appel au microservice workflow
                $workflowServiceUrl = config(
                    "services.workflow_service.base_url"
                ); // ex: http://workflow-service/api
                $workflowResponse = Http::withToken($request->bearerToken())
                    ->acceptJson()
                    ->get(
                        "$workflowServiceUrl/by-document-type/{$validated["document_type_id"]}"
                    );

                //dd($workflowResponse);

                $workflowId = null;
                if ($workflowResponse->ok()) {
                    $workflowId = $workflowResponse->json("id"); // récupère l'id du workflow
                } else {
                    $workflowResponse->json();
                }

                if (!$workflowId) {
                    throw new Exception(
                        "Aucun workflow defini pour {$documentType->name}",
                        1
                    );
                }

                if (
                    isset($validated["prestataire"]) &&
                    $validated["prestataire"]
                ) {
                    $supplier = getSupplierInfo($validated["prestataire"]);

                    if ($supplier) {
                        $validated["dueDate"] = isset($supplier["dueDate"])
                            ? now()->addDays($supplier["dueDate"])
                            : null;
                        $validated["provider_name"] = $supplier["name"] ?? null;
                    }
                }

                if (isset($validated["libelles"])) {

    $montantTotal = collect($validated["libelles"])->sum(function ($ligne) {
        $quantite = (int) ($ligne["quantite"] ?? 1);
        $montant = (float) ($ligne["montant"] ?? 0);

        return $quantite * $montant;
    });

    // Injecter dans les données du document
    $validated["montant"] = $montantTotal;
}

                // return $validated;

                $destinationServiceId = $validated['destination_service_id'] ?? null;
$clientId = $validated['client_id'] ?? null;

$actorType = !empty($destinationServiceId)
    ? 'DEPARTMENT'
    : (!empty($clientId) ? 'CLIENT' : 'EMPLOYEE');

$actorId = $validated['actor']
    ?? $validated['actor_collaborator']
    ?? $validated['beneficiaire']
    ?? $destinationServiceId
    ?? $clientId
    ?? 0;

                $reference = $this->generateUniqueReference(6); // ex: longueur 6
                // return
                // Créer le document
                $document = Document::create([
                    "title" => $validated["titre"],
                    "document_type_id" => $validated["document_type_id"],
                    'uuid' => (string) Str::uuid(),

                    "status" => $this->get_initial_status(
                        $validated["document_type_id"]
                    ),
                    "date_due" => $validated["dueDate"] ?? null,
                    "amount" => $validated["montant"] ?? null,
                    "prestataire_name" => $validated["provider_name"] ?? null,

                    "department_id" => $validated["departement"] ?? null, // ✅ optionnel,
                    "workflow_id" => $workflowId,
                    "created_by" => $user_connected["id"], // si tu veux stocker l’utilisateur connecté
                    "creator_employee_id" => $user_connected["employee_id"], // identifiant de l'employee qui cree le papier taxi
                    "created_at" => now(),
                    "updated_at" => now(),
                    "reference" => $reference,
                    // "actor_type" => $validated["actor_type"] ?? "EMPLOYEE",
                    // "actor_type" => ( $validated['destination_service_id'] && $validated['destination_service_id'] != "" ) ? "DEPARTMENT" 
                    // :( ( $validated['client_id'] && $validated['client_id'] != "" ) ? "CLIENT" : "EMPLOYEE"),
                    // "actor_id" =>  $validated["actor"] ?? $validated["actor_collaborator"] ??  $validated["beneficiaire"] ?? $validated['destination_service_id'] ??$validated['client_id'] ?? 0,
                     'actor_type' => $actorType,
    'actor_id' => $actorId,
                ]);

                $documentType = $document->document_type()->first(); // Objet avec class_name, relation_name et type

                // return(get_class($documentDataManager));

                // return
                $documentDataManager->create($document, $validated);

                // Si on veut gérer des fichiers uploadés
                if ($request->hasFile("facture")) {
                    $document->save();
                    $this->handleUploadedFile(
                        $request,
                        $document,
                        $user_connected,
                        "facture",
                        "facture-originale"
                    );
                }

                      // Gestion des pièces jointes
if ($request->hasFile('attachments')) {
    $this->handleUploadedFiles(
        $request,
        $document,
        $user_connected,
        'attachments',
        'autre'
    );
}

                //Si la reference de l'engagement correspond a un document dans le systeme, on associe directement a la facture
                if (isset($validated["linkedDocument"])) {
                    $this->handleLinkedDocument(
                        $validated,
                        $document,
                        $user_connected
                    );
                }

                // 3️⃣ Création de l’instance de workflow
                //  $workflowInstanceUrl = config('services.workflow.base_url') . "/api/workflow-instances";
// return
                $workflow = $workflowResponse->json();

                if ($documentType->reception_mode == "WORKFLOW_DRIVEN") {
                    if ($workflow) {
                        $firstStep = $workflow["steps"][0];

                        $payload = [
                            "workflow_id" => $workflow["id"],

                            "department_id" => $validated["departement"] ?? null,

                            "document_id" => $document->id,
                            "document_uuid" => $document->uuid,

                            "document_type_id" => $documentType->id,
                            "document_type_relation_name" => $documentType->relation_name,
                            "document_type_version" => $documentType->version ?? 1,

                            "status" => "IN_PROGRESS",

                            "current_step_id" => $firstStep["id"] ?? null,

                            "created_by" => $user_connected,

                            "steps" => $workflow["steps"],
                        ];

                        DB::commit();

                        
// 
                        $instanceResponse = Http::withToken(
                            $request->bearerToken()
                        )
                            ->acceptJson()
                            ->post(
                                $workflowServiceUrl . "/workflow-instances",
                                $payload
                            );

                        if ($instanceResponse->failed()) {
                            DB::rollBack();
                            $document->delete(); // supprime le doc créé
                            return response()->json(
                                [
                                    "message" =>
                                        "Échec de l’init. doc del.",
                                    "msg" => $instanceResponse->body(),
                                ],
                                500
                            );
                        }

// return
                        
                        $workflowInstance = $instanceResponse->json();

                        return response()->json(
                            [
                                "success" => true,
                                "message" =>
                                "Document créé avec succès et workflow démarré",
                                "document" => $document,
                                "workflow_instance" => $workflowInstance,
                            ],
                            201
                        );
                    } else {
                        throw new Exception(
                            "Aucun workflow defini pour {$documentType->name}",
                            1
                        );
                    }
                } else {
                    DB::commit();

                    return response()->json(
                        [
                            "message" =>
                                "Document créé avec succès et sans workflow",
                            "document" => $document,
                        ],
                        201
                    );
                }
            }
        } catch (\Throwable $th) {
            DB::rollback();
            throw $th;
        }
    }

    private function createDocument(
        array $validated,
        array $user_connected,
        DocumentType $documentType
    ): Document {
        $reference = $this->generateUniqueReference(6);

        $document = Document::create([
            "title" => $validated["titre"],
            "document_type_id" => $validated["document_type_id"],
            "department_id" => $validated["departement"] ?? null,
            "workflow_id" => null, // sera rempli par le workflow
            "created_by" => $user_connected["id"],
            "created_at" => now(),
            "updated_at" => now(),
            "reference" => $reference,
        ]);

        // Création d’une instance liée au document selon le type
        $className = $documentType->class_name;
        $relationName = $documentType->relation_name;

        if (class_exists($className) && $relationName) {
            $instance = new $className();
            $document->{$relationName}()->save($instance);
        }

        return $document;
    }

    private function get_initial_status($document_type_id)
    {
        $documentType = DocumentType::findOrFail($document_type_id);
        $slug = $documentType->slug;

        switch ($slug) {
            case "facture-fournisseur-medical":
            case "facture-fournisseur-informatique":
            case "facture-note-honoraire":
            case "papier-taxi":
            case "note-de-frais":
                return "Non payé(e)";
                break;

            default:
                return "Aucun statut";
                break;
        }
    }

    private function processWorkflow(
        DocumentType $documentType,
        array $validated,
        Document $document,
        array $user_connected,
        $request
    ) {
        // Choix du traitement workflow selon le mode de réception
        if ($documentType->reception_mode === "AUTO_BY_ROLE") {
            $workflowInstance = 
            $this->processAutoByRoleWorkflow(
                $validated,
                $document,
                $user_connected,
                $request
            );
        } else {
            $workflowInstance = $this->processManualWorkflow(
                $validated,
                $document,
                $user_connected,
                $request
            );
        }

        return $workflowInstance;
    }

    private function handleUploadedFile(
    $request,
    Document $document,
    array $user_connected,
    $input,
    $attachment_slug
) {
    $file = $request->file($input);

    if (!$file || !$file->isValid()) {
        throw new \Exception("Le fichier transmis est invalide.");
    }

    $attachmentType = AttachmentType::whereSlug($attachment_slug)->first();

    if (!$attachmentType) {
        throw new \Exception(
            "Type de pièce jointe introuvable : {$attachment_slug}"
        );
    }

    $fileName = Str::random(20) . "_" . time() . "." . $file->extension();

    $type = $file->getClientMimeType();
    $size = $file->getSize();

    $directory = storage_path("app/public/documents_attachments");

    if (!is_dir($directory)) {
        mkdir($directory, 0755, true);
    }

    $file->move($directory, $fileName);

    $attachment = new Attachment();
    $attachment->document_id = $document->id;
    $attachment->is_main = true;
    $attachment->source = "UPLOAD";
    $attachment->created_by = $user_connected["id"];
    $attachment->attachment_type_id = $attachmentType->id;
    $attachment->save();

    $fileModel = new File();
    $fileModel->name = $file->getClientOriginalName();
    $fileModel->path = "documents_attachments/$fileName";
    $fileModel->type = $type;
    $fileModel->size = $size;

    $attachment->file()->save($fileModel);

    GeneratePdfThumbnail::dispatch($attachment);

    return $attachment;
}

  

    private function handleLinkedDocument(
        array $validated,
        Document $document,
        array $user_connected
    ) {
        $linkedDocument = Document::with([
            "main_attachment.file",
            "document_type",
        ])
            ->whereReference($validated["linkedDocument"])
            ->first();

        if (
            !$linkedDocument ||
            !$linkedDocument->main_attachment ||
            !$linkedDocument->main_attachment->file
        ) {
            throw new \Exception("Reference introuvable ou fichier manquant.");
        }

        $originalFile = $linkedDocument->main_attachment->file;
        $folder = "documents_attachments";

        $newFileName =
            Str::random(20) .
            "_" .
            time() .
            "." .
            pathinfo($originalFile->path, PATHINFO_EXTENSION);
        $newPath = $folder . "/" . $newFileName;
        $originalPath = $folder . "/" . $originalFile->path;

        Storage::disk("public")->copy($originalPath, $newPath);

        $newFile = new File();
        $newFile->path = $newFileName;
        $newFile->type = $originalFile->type;
        $newFile->size = $originalFile->size;

        $newAttachment = new Attachment();
        $newAttachment->is_main = false;
        $newAttachment->attachment_type_id = $this->attachmentMapping(
            $linkedDocument
        );
        $newAttachment->created_by = $user_connected["id"];

        $document->attachments()->save($newAttachment);
        $newAttachment->file()->save($newFile);
    }

    private function processAutoByRoleWorkflow(
        array $validated,
        Document $document,
        array $user_connected,
        $request
    ) {
    }

    private function processManualWorkflow(
        array $validated,
        Document $document,
        array $user_connected,
        $request
    ) {
        // Ici tu peux traiter les workflows manuels ou toute logique spécifique
        // Par exemple, créer une instance vide ou notifier des utilisateurs sans lancer d’instance automatique
        return null; // pas de workflow automatique
    }
    private function getDocumentTypeCodeById(int $id): ?string
    {
        return explode(
            ".",
            DocumentType::where("id", $id)->value("relation_name")
        )[0];
    }


private function getFilteredDocuments(Request $request)
{
    /*
    |--------------------------------------------------------------------------
    | Instrumentation des performances
    |--------------------------------------------------------------------------
    */

    $perfStart = microtime(true);
    $perfLast = $perfStart;

    $logPerf = function (
        string $step,
        array $context = []
    ) use (&$perfLast, $perfStart) {
        $now = microtime(true);

        logger()->info('DOCUMENT FILTERED - PERF', array_merge([
            'step' => $step,
            'step_ms' => round(($now - $perfLast) * 1000, 2),
            'total_ms' => round(($now - $perfStart) * 1000, 2),
        ], $context));

        $perfLast = $now;
    };

    /*
    |--------------------------------------------------------------------------
    | 1. Initialisation des paramètres
    |--------------------------------------------------------------------------
    */

    $DOC_CONFIG = config('document_types');

    $ids = $request->input('ids', []);
    $userId = $request->input('userId', null);
    $from = $request->input('from', null);
    $documentTypes = $request->input('documentTypes', []);
    $filters = $request->input('filters', []);

            // throw new \Exception(json_encode($userId));


    $shouldEnrich = filter_var(
        $request->input('shouldEnrich', true),
        FILTER_VALIDATE_BOOLEAN
    );

    $shouldEnrichBatch = filter_var(
        $request->input('shouldEnrichBatch', true),
        FILTER_VALIDATE_BOOLEAN
    );

    $isStat = filter_var(
        $request->input('isStat', true),
        FILTER_VALIDATE_BOOLEAN
    );

    $logPerf('01_INITIALISATION', [
        'ids_count' => is_countable($ids) ? count($ids) : null,
        'document_types_input_type' => gettype($documentTypes),
        'filters_count' => is_array($filters) ? count($filters) : null,
        'should_enrich' => $shouldEnrich,
        'is_stat' => $isStat,
    ]);

    /*
    |--------------------------------------------------------------------------
    | 2. Détermination de la ville de l'utilisateur
    |--------------------------------------------------------------------------
    */

    $cityStart = microtime(true);

    $currentUser = $request->get('user', []);
    $currentUserCity = data_get(
        $currentUser,
        'employee.assignment_place'
    );

    if (
        !isset($filters['city'])
        && $currentUserCity === 'YAOUNDE'
    ) {
        $filters['city'] = $currentUserCity;
    }

    $logPerf('02_USER_CITY', [
        'duration_ms' => round(
            (microtime(true) - $cityStart) * 1000,
            2
        ),
        'city_filter_applied' => isset($filters['city']),
    ]);

    /*
    |--------------------------------------------------------------------------
    | 3. Normalisation des types de documents
    |--------------------------------------------------------------------------
    */

    $typeStart = microtime(true);

    if (is_int($documentTypes)) {
        $documentTypes = [
            $this->getDocumentTypeCodeById($documentTypes),
        ];
    }

    if (is_string($documentTypes)) {
        $documentTypes = [$documentTypes];
    }

    if (is_array($documentTypes)) {
        $documentTypes = array_values(
            array_filter($documentTypes)
        );
    }

    $logPerf('03_NORMALIZE_DOCUMENT_TYPES', [
        'duration_ms' => round(
            (microtime(true) - $typeStart) * 1000,
            2
        ),
        'document_types_count' => is_array($documentTypes)
            ? count($documentTypes)
            : null,
    ]);

    /*
    |--------------------------------------------------------------------------
    | 4. Construction de la requête de base
    |--------------------------------------------------------------------------
    */

    $queryStart = microtime(true);

    $query = Document::query();

    $query->whereIn('id', $ids);


   

    /*
     * Filtre sur le créateur ou le bénéficiaire.
     */
    if (!empty($userId)) {
        $query->where(function ($q) use (
            $userId,
            $documentTypes
        ) {
            $q->where('created_by', $userId);

            $q->orWhereHas(
                $documentTypes[0],
                function ($qr) use ($userId) {
                    $qr->where('beneficiary', $userId);
                }
            );
        });
    }

    /*
     * Filtre sur les relations des types de documents.
     */
    if (!empty($documentTypes)) {
        $query->where(function ($q) use ($documentTypes) {
            foreach ($documentTypes as $relation) {
                $q->whereHas($relation);
            }
        });
    }

  

    $logPerf('04_BUILD_BASE_QUERY', [
        'duration_ms' => round(
            (microtime(true) - $queryStart) * 1000,
            2
        ),
    ]);

    /*
    |--------------------------------------------------------------------------
    | 5. Filtres simples
    |--------------------------------------------------------------------------
    */

    $simpleFiltersStart = microtime(true);

    if (!empty($filters['status_paid'])) {
        $statuses = is_array($filters['status_paid'])
            ? $filters['status_paid']
            : explode(',', $filters['status_paid']);

        $query->whereIn('status', $statuses);
    }

    if (!empty($filters['employee_id'])) {

            // throw new \Exception(json_encode($documentTypes));

        $query->whereActorId($filters['employee_id']);
    }

    if (!empty($filters['accounting_entry_number'])) {
        $query->whereHas(
            'document_references',
            function ($q) use ($filters) {
                $q->where(
                    'reference',
                    'like',
                    '%' . $filters['accounting_entry_number'] . '%'
                );
            }
        );
    }

    if (!empty($filters['reference'])) {
        $query->where(
            'reference',
            'like',
            '%' . $filters['reference'] . '%'
        );
    }

        

    if (!empty($filters['supplier_type'])) {
        $query->whereHas(
            'invoice_provider.' . $filters['supplier_type']
        );
    }

    if (!empty($filters['status'])) {
        $query->whereStatus($filters['status']);
    }

    if (!empty($filters['document_type_id'])) {
        $documentTypeId = $filters['document_type_id'];

        $query->whereHas(
            'document_type',
            function ($q) use ($documentTypeId) {
                $q->whereId($documentTypeId);
            }
        );
    }

    if (!empty($filters['fournisseur_id'])) {
        $fournisseurId = $filters['fournisseur_id'];

        $query->whereHas(
            'invoice_provider',
            function ($q) use ($fournisseurId) {
                $q->where('id', $fournisseurId);
            }
        );
    }



    /*
     * Normalisation des dates.
     */
    if (!empty($filters['date_start'])) {
        $filters['date_start'] = Carbon::parse(
            $filters['date_start']
        )->format('Y-m-d');
    }

    if (!empty($filters['date_end'])) {
        $filters['date_end'] = Carbon::parse(
            $filters['date_end']
        )->format('Y-m-d');
    }

    if (
        !empty($filters['date_start'])
        && !empty($filters['date_end'])
    ) {
        $query->whereBetween('created_at', [
            $filters['date_start'],
            $filters['date_end'],
        ]);
    } elseif (!empty($filters['date_start'])) {
        $query->whereDate(
            'created_at',
            '>=',
            $filters['date_start']
        );
    } elseif (!empty($filters['date_end'])) {
        $query->whereDate(
            'created_at',
            '<=',
            $filters['date_end']
        );
    }

        

    $logPerf('05_SIMPLE_FILTERS', [
        'duration_ms' => round(
            (microtime(true) - $simpleFiltersStart) * 1000,
            2
        ),
    ]);

    /*
    |--------------------------------------------------------------------------
    | 6. Application des filtres métier
    |--------------------------------------------------------------------------
    |
    | Cette étape peut déclencher des appels aux microservices User
    | et Workflow, selon les filtres actifs.
    |--------------------------------------------------------------------------
    */

    $filterServiceStart = microtime(true);

    //   $count = $query->count();

            // throw new \Exception(json_encode($filters));

    $query = $this->documentFilterService->apply(
        $query,
        $filters,
        $documentTypes
    );

    

    $logPerf('06_DOCUMENT_FILTER_SERVICE', [
        'duration_ms' => round(
            (microtime(true) - $filterServiceStart) * 1000,
            2
        ),
        'active_filter_keys' => array_keys(
            array_filter(
                $filters,
                function ($value) {
                    return $value !== null
                        && $value !== ''
                        && $value !== [];
                }
            )
        ),
    ]);

    /*
    |--------------------------------------------------------------------------
    | 7. Chargement des relations
    |--------------------------------------------------------------------------
    */

    $relationsStart = microtime(true);

    $query->with(
        array_merge(['document_type'], $documentTypes)
    );

    $logPerf('07_CONFIGURE_RELATIONS', [
        'duration_ms' => round(
            (microtime(true) - $relationsStart) * 1000,
            2
        ),
        'relations_count' => count(
            array_unique(
                array_merge(['document_type'], $documentTypes)
            )
        ),
    ]);

    /*
    |--------------------------------------------------------------------------
    | 8. Mode statistiques
    |--------------------------------------------------------------------------
    */

    if ($isStat) {
        $countStart = microtime(true);

        $count = $query->count();

            // throw new \Exception(json_encode($count));


        $logPerf('08_STAT_COUNT', [
            'duration_ms' => round(
                (microtime(true) - $countStart) * 1000,
                2
            ),
            'count' => $count,
        ]);

        return $count;
    }

    /*
    |--------------------------------------------------------------------------
    | 9. Exécution SQL et chargement des relations
    |--------------------------------------------------------------------------
    */

    $sqlStart = microtime(true);

$documents = $query->orderByDesc('id')->get();

$logPerf('09_EXECUTE_QUERY_AND_LOAD_RELATIONS', [
    'duration_ms' => round(
        (microtime(true) - $sqlStart) * 1000,
        2
    ),
    'documents_count' => $documents->count(),
]);


            // throw new \Exception(json_encode($documents));


   

    /*
    |--------------------------------------------------------------------------
    | 10. Initialisation des statistiques d'enrichissement
    |--------------------------------------------------------------------------
    */

    
    /*
|--------------------------------------------------------------------------
| 10. Enrichissement batch
|--------------------------------------------------------------------------
*/

$enrichedDocs = null;
/*
|--------------------------------------------------------------------------
| 10. Préparation des données de base
|--------------------------------------------------------------------------
|
| On conserve exactement la structure utilisée auparavant.
| Les bases sont indexées par ID pour éviter toute dépendance
| à l'ordre ou aux index numériques de la Collection.
|
*/

$baseDocuments = $documents->mapWithKeys(
    function ($doc) {

        $documentType = $doc->document_type;

        if (!$documentType) {
            throw new \RuntimeException(
                "Type introuvable pour le document ID {$doc->id}"
            );
        }

        if (!$documentType->enrichment_handler_class) {
            throw new \RuntimeException(
                "Aucun enricher pour {$documentType->name}"
            );
        }

        return [
            (int) $doc->id => [
                'id' => $doc->id,
                'code' => $doc->code,
                'amount' => $doc->dynamic_amount,
                'title' => $doc->title,
                'date_due' => $doc->date_due,
                'document_type_name' => $documentType->name,
                'document_type_slug' => $documentType->slug,
                'document_type_id' => $doc->document_type_id,
                'type' => $documentType->name,
                'status' => $doc->status,
                'created_at' => $doc->created_at,
                'created_by' => $doc->created_by,
            ],
        ];
    }
);


/*
|--------------------------------------------------------------------------
| 11. Enrichissement en masse
|--------------------------------------------------------------------------
*/

if ($shouldEnrichBatch) {

    $batchStart = microtime(true);

    /*
     * Un seul appel au gestionnaire.
     *
     * Le gestionnaire :
     * - charge les relations en masse ;
     * - charge les transactions en masse ;
     * - charge les numéros de pièces en masse ;
     * - appelle le handler métier adapté à chaque document.
     */
    $documentsEnrich =
        $this->documentEnrichmentManager->enrichBatch(
            $documents,
            $baseDocuments
        );

    /*
     * Sécurité sur le résultat du gestionnaire.
     */
    if (!$documentsEnrich instanceof \Illuminate\Support\Collection) {
        throw new \RuntimeException(
            'Le gestionnaire d’enrichissement en masse doit retourner une Collection.'
        );
    }

    if ($documentsEnrich->count() !== $documents->count()) {
        throw new \RuntimeException(
            sprintf(
                'Enrichissement incomplet : %d documents reçus, %d documents enrichis.',
                $documents->count(),
                $documentsEnrich->count()
            )
        );
    }

    $logPerf('11_ENRICHMENT_BATCH', [
        'duration_ms' => round(
            (microtime(true) - $batchStart) * 1000,
            2
        ),
        'documents_count' => $documents->count(),
        'enriched_count' => $documentsEnrich->count(),
    ]);

            // throw new \Exception(json_encode($userId));

    return $documentsEnrich;

} 




if ($shouldEnrich) {

    /*
     * Mode individuel conservé pour les autres usages
     * qui ne demandent pas explicitement un enrichissement batch.
     */
    $individualStart = microtime(true);

    $documentsEnrich = $documents->map(
        function ($doc) use ($baseDocuments) {

            $base = $baseDocuments->get((int) $doc->id);

            return $this->documentEnrichmentManager->enrich(
                $doc,
                $base
            );
        }
    );

    $logPerf('11_ENRICHMENT_INDIVIDUAL', [
        'duration_ms' => round(
            (microtime(true) - $individualStart) * 1000,
            2
        ),
        'documents_count' => $documentsEnrich->count(),
    ]);

} else {

    /*
     * Aucun enrichissement demandé :
     * on retourne uniquement les données de base.
     */
    $documentsEnrich = $baseDocuments->values();
}


/*
|--------------------------------------------------------------------------
| 12. Résultat
|--------------------------------------------------------------------------
*/

return $documentsEnrich;

}


/**
 * Retourne les données minimales nécessaires
 * à la résolution des destinataires du workflow.
 *
 * POST /documents/workflow-recipient-data
 */
public function getWorkflowRecipientData(
    Request $request,
    WorkflowRecipientDataService $service
) {
    $validated = $request->validate([
        'document_uuids' => 'required|array|min:1|max:500',
        'document_uuids.*' => 'required|string|distinct',
    ]);

    try {
        $result = $service->extract($validated['document_uuids']);

        return response()->json([
            'success' => true,
            'data' => $result['documents'],
            'missing_uuids' => $result['missing_uuids'],
        ]);
    } catch (\Throwable $exception) {
        Log::error(
            'Workflow recipient data extraction failed.',
            [
                'exception' => $exception->getMessage(),
                'document_uuids' => $validated['document_uuids'],
            ]
        );

        return response()->json([
            'success' => false,
            'message' => 'Impossible de récupérer les données nécessaires à la résolution du workflow.',
        ], 500);
    }
}
    

 
    public function NewgetDocumentsByIds(Request $request)
{
    $validated = $request->validate([
        'ids' => ['required', 'array'],
        'ids.*' => ['integer', 'min:1'],
        'from' => ['nullable', 'string'],
        'isStat' => ['sometimes', 'boolean'],
    ]);

    $ids = $validated['ids'];
    $from = $validated['from'] ?? null;
    $isStat = $request->boolean('isStat');

    if ($from === 'command') {
        return Document::query()
            ->whereIn('id', $ids)
            ->get();
    }

    $documents = $this->getFilteredDocuments($request);

    if ($isStat) {
        return response()->json([
            $documents
        ]);
    }

    $formatRules = [
        'amount' => function ($value) {
            return number_format($value, 0, ',', '.');
        },
    ];

    $formattedDocuments = $documents->map(function ($doc) use ($formatRules) {
        return $this->formatRecursive($doc, $formatRules);
    });

    return response()->json($formattedDocuments);
}

    public function getDocumentsByIds(Request $request)
    {

                $ids = $request->input("ids", []);
                $from = $request->input("from", null);
                    $isStat = filter_var(
                    $request->input("isStat", false),
                    FILTER_VALIDATE_BOOLEAN);

                        // throw new \Exception(json_encode($ids));

                    if ($from == "command" ) {
                        $query = Document::query();
                        $query->whereIn("id", $ids);
                        return  $query->get();
                    }

                    $documents = $this->getFilteredDocuments(
                    $request
                );



                        if ($isStat) {
                    return response()->json([
                        $documents
                    ]);
                }




                    $formatRules = [
                        "amount" => fn($v) => number_format($v, 0, ",", "."), // 500000 → 500.000
                        // "created_at" => fn($v) => \Carbon\Carbon::parse($v)->format(
                        //     "d-m-Y H:i"
                        // ),
                    ];



                    $formattedDocuments = $documents->map(
                        fn($doc) => $this->formatRecursive($doc, $formatRules)
                    );

                    return response()->json($formattedDocuments);
    }


    /**
 * Enrichit plusieurs documents en une seule requête.
 *
 * Les documents peuvent être identifiés par leur ID ou leur UUID.
 *
 * Options disponibles :
 *
 * - include_workflow_context
 * - include_context
 * - include_capabilities
 *
 * L'enrichissement métier du document est toujours effectué.
 *
 * @param Request $request
 * @param DocumentService $documentService
 * @param DocumentViewService $documentViewService
 * @param DocumentCapabilitiesService $documentCapabilitiesService
 * @param DocumentContextService $documentContextService
 *
 * @return \Illuminate\Http\JsonResponse
 */
public function batchEnrich(
    Request $request,
    DocumentService $documentService,
    DocumentViewService $documentViewService,
    DocumentCapabilitiesService $documentCapabilitiesService,
    DocumentContextService $documentContextService
) {
    $request->validate([
        'documents' => 'required|array|min:1',
        'documents.*' => 'required',

        'include_workflow_context' => 'sometimes|boolean',
        'include_context' => 'sometimes|boolean',
        'include_capabilities' => 'sometimes|boolean',
    ]);

//    throw new Exception("Error Processing Request", 1);
    

    $includeWorkflowContext = $request->boolean(
        'include_workflow_context',
        false
    );

    $includeContext = $request->boolean(
        'include_context',
        false
    );

    $includeCapabilities = $request->boolean(
        'include_capabilities',
        false
    );

    /*
     * Le context et les capabilities dépendent du workflow context.
     *
     * On l'active automatiquement si l'un des deux est demandé.
     */
    if ($includeContext || $includeCapabilities) {
        $includeWorkflowContext = true;
    }

    $userInfo = $request->get('user', []);

    $user = [
        'id' => $userInfo['id'] ?? null,
        'employee_id' => $userInfo['employee_id'] ?? null,
        'role_id' => $userInfo['role_ids'] ?? null,
    ];

    $results = [];

    foreach ($request->input('documents', []) as $documentIdentifier) {
        try {
            /*
             * ---------------------------------------------------------
             * Récupération du document
             * ---------------------------------------------------------
             */

            $document = $documentService->getDoc(
                $documentIdentifier
            );

            /*
             * ---------------------------------------------------------
             * Enrichissement métier
             * ---------------------------------------------------------
             *
             * Cet enrichissement est toujours effectué.
             */

            $enrichedDocument = $documentService->enrichDocument(
                $document
            );

            /*
             * ---------------------------------------------------------
             * Workflow Context
             * ---------------------------------------------------------
             */

            $workflowContext = null;

            if ($includeWorkflowContext) {
                
                $workflowContext =
                    $documentViewService->getWorkflowStatusStatus(
                        $document->id
                    );

                DocumentContext::setWorkflowStatus(
                    $document->id,
                    $workflowContext
                );
            }

            /*
             * ---------------------------------------------------------
             * Capacités utilisateur
             * ---------------------------------------------------------
             */

            $capabilities = null;

            if ($includeCapabilities) {
                $capabilities = $documentCapabilitiesService->resolve(
                        $enrichedDocument,
                        $workflowContext,
                        $user
                    );
            }

            /*
             * ---------------------------------------------------------
             * Context document
             * ---------------------------------------------------------
             */

            $context = null;

            if ($includeContext) {
                $context =
                    $documentContextService->resolve(
                        $enrichedDocument,
                        $workflowContext,
                        $user
                    );
            }

            /*
             * ---------------------------------------------------------
             * Injection des données optionnelles
             * ---------------------------------------------------------
             */

            if ($includeCapabilities) {
                $enrichedDocument['user_capabilities'] =
                    $capabilities;
            }

            if ($includeWorkflowContext) {
                $enrichedDocument['workflowContext'] =
                    $workflowContext;
            }

            if ($includeContext) {
                $enrichedDocument['context'] =
                    $context;
            }

            /*
             * On retourne également l'identifiant demandé.
             * Cela facilite le mapping côté Reminder.
             */

            $results[] = [
                'identifier' => $documentIdentifier,
                'success' => true,
                'document' => $enrichedDocument,
            ];
        } catch (\Throwable $e) {
            Log::error(
                'Document Service: erreur enrichissement batch',
                [
                    'document_identifier' =>
                        $documentIdentifier,

                    'message' =>
                        $e->getMessage(),

                    'file' =>
                        $e->getFile(),

                    'line' =>
                        $e->getLine(),
                ]
            );

            /*
             * On ne fait pas échouer tout le batch.
             *
             * Un document problématique ne doit pas empêcher
             * les autres documents d'être enrichis.
             */

            $results[] = [
                'identifier' => $documentIdentifier,
                'success' => false,
                'document' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    return response()->json([
        'success' => true,
        'count' => count($results),
        'data' => $results,
    ]);
}


    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Misc\Document  $document
     * @return \Illuminate\Http\Response
     */
    public function show(
        Request $request,
        DocumentViewService $documentViewService,
        DocumentService $documentService,
        DocumentCapabilitiesService $documentCapabilitiesService,
        DocumentContextService $documentContextService,
        string $documentIdentifier
    ) {
      
    
    
     $document = $documentService->getDoc($documentIdentifier);


            
        $workflowContext = $documentViewService->getWorkflowStatusStatus(
            $document->id
        );     
        
        // throw new Exception(json_encode($workflowContext), 1);
        
        DocumentContext::setWorkflowStatus($document->id, $workflowContext);



        $enrichedDocument = $documentService->enrichDocument($document);



        $userInfo = request()->get("user");
        

        $isHead = data_get(
    $userInfo,
    'employeeContext.active_position.is_head',
    false
);




        $user = [
            'id' => $userInfo['id'],
            'employee_id' =>$userInfo['employee_id'],
            'role_id' => $userInfo['role_ids'] ?? null,
            'isHead' => $isHead
        ];

        // throw new Exception(json_encode($user), 1);


         /**
         * Résolution des capacités
         */
        $capabilities = $documentCapabilitiesService->resolve(
            $enrichedDocument,
            $workflowContext,
            $user
            );

        // throw new Exception(json_encode($capabilities), 1);
        

        $context = $documentContextService->resolve(
            $enrichedDocument,
            $workflowContext,
            $user
            );


            
        // throw new Exception(json_encode($context), 1);

            
        $enrichedDocument['user_capabilities'] = $capabilities;
        $enrichedDocument['workflowContext'] = $workflowContext;
        $enrichedDocument['context'] = $context;

        return $enrichedDocument ;
    }



    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Misc\Document  $document
     * @return \Illuminate\Http\Response
     */
    public function edit(Document $document)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\UpdateDocumentRequest  $request
     * @param  \App\Models\Misc\Document  $document
     * @return \Illuminate\Http\Response
     */

    public function update(
    UpdateDocumentRequest $request,
    DocumentService $documentService,
    DocumentDataManager $documentDataManager,
    string $document_uuid
) {
    $document = $documentService->getDoc($document_uuid);

    $pathsToDelete = [];

    try {
        DB::beginTransaction();
// return
        $validated = $request->validated();

        $user_connected = $request->get('user');

        if (!is_array($user_connected) || empty($user_connected['id'])) {
            throw new \Exception(
                "Utilisateur connecté introuvable."
            );
        }

        /*
         * Informations du prestataire.
         */
        if (
            isset($validated['prestataire']) &&
            $validated['prestataire']
        ) {
            $supplier = getSupplierInfo(
                $validated['prestataire']
            );

            if ($supplier) {
                $validated['dueDate'] = isset($supplier['dueDate'])
                    ? now()->addDays($supplier['dueDate'])
                    : null;

                $validated['provider_name'] =
                    $supplier['name'] ?? null;
            }
        }

        /*
         * Calcul du montant total.
         */
        if (isset($validated['libelles'])) {
            $validated['montant'] = collect(
                $validated['libelles']
            )->sum(function ($ligne) {
                $quantite = (float) (
                    $ligne['quantite'] ?? 1
                );

                $montant = (float) (
                    $ligne['montant'] ?? 0
                );

                return $quantite * $montant;
            });
        }

          $destinationServiceId = $validated['destination_service_id'] ?? null;
$clientId = $validated['client_id'] ?? null;

$actorType = !empty($destinationServiceId)
    ? 'DEPARTMENT'
    : (!empty($clientId) ? 'CLIENT' : 'EMPLOYEE');

$actorId = $validated['actor']
    ?? $validated['actor_collaborator']
    ?? $validated['beneficiaire']
    ?? $destinationServiceId
    ?? $clientId
    ?? 0;

        /*
         * Mise à jour des informations générales.
         */
        $document->update([
            'title' => $validated['titre'],

            'amount' => $validated['montant'] ?? null,

            'prestataire_name' =>
                $validated['provider_name'] ?? null,

            'department_id' =>
                $validated['departement'] ?? null,

            'updated_at' => now(),

            'actor_type' => $actorType,

            'actor_id' =>   $actorId
        ]);

        /*
         * Mise à jour des données métier.
         */
        $documentDataManager->update(
            $document,
            $validated
        );

        /*
         * Ajout de la facture.
         */
        if ($request->hasFile('facture')) {
            $this->handleUploadedFile(
                $request,
                $document,
                $user_connected,
                'facture',
                'facture-originale'
            );
        }

        /*
         * Suppression des pièces jointes sélectionnées.
         *
         * Les identifiants ont déjà été validés par
         * UpdateDocumentRequest et sont également limités
         * au document courant dans cette méthode.
         */
        $attachmentIdsToDelete = $validated[
            'attachments_to_delete'
        ] ?? [];

        $pathsToDelete = $this->deleteDocumentAttachments(
            $document,
            $attachmentIdsToDelete
        );

        /*
         * Ajout des nouvelles pièces jointes.
         */
        if ($request->hasFile('attachments')) {
            $this->handleUploadedFiles(
                $request,
                $document,
                $user_connected,
                'attachments',
                'autre'
            );
        }

        /*
         * Association éventuelle à un autre document.
         */
        if (isset($validated['linkedDocument'])) {
            $this->handleLinkedDocument(
                $validated,
                $document,
                $user_connected
            );
        }

        /*
         * Préparation des données du workflow.
         */
        $workflowServiceUrl = config(
            'services.workflow_service.base_url'
        );

        $payload = [
            'document_id' => $document->id,
            'document_uuid' => $document->uuid,
        ];

        /*
         * Validation et enregistrement SQL terminés.
         */
        DB::commit();

        /*
         * Suppression physique après le commit.
         */
        $this->deletePhysicalAttachmentFiles(
            $pathsToDelete
        );

        /*
         * Reprise du workflow.
         */
        $instanceResponse = Http::withToken(
            $request->bearerToken()
        )
            ->acceptJson()
            ->post(
                $workflowServiceUrl
                    . '/workflow-instances/'
                    . $document->uuid
                    . '/continue',
                $payload
            );

        if ($instanceResponse->failed()) {
            return response()->json([
                'success' => false,
                'message' =>
                    'Le document a été modifié, mais la reprise du workflow a échoué.',

                'backend-message' =>
                    $instanceResponse->body(),
            ], 500);
        }

        $document->refresh();
        $document->load('attachments.file');

        return response()->json([
            // 'success' => true,
            'success' => true,

            'message' =>
                'Document modifié avec succès et workflow démarré',

            'document' => $document,

            'workflow_instance' =>
                $instanceResponse->json(),
        ], 200);
    } catch (\Throwable $th) {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        throw $th;
    }
}
    public function Oldupdate(UpdateDocumentRequest $request, 
     DocumentService $documentService,
     DocumentDataManager $documentDataManager,
    string $document_uuid
    )
    {   
        // return
        $document = $documentService->getDoc($document_uuid);
        
        
        //  return response()->json(
        //                     [
        //                         "success" => true,
        //                         "message" =>"Document modifié avec succès et workflow démarré",
        //                         "document" => $document,
        //                     ],
        //                     200
        //                 );

         try {
            DB::beginTransaction();

            // Récupérer les données validées par le FormRequest
            // return
            $validated = $request->validated();
            $user_connected = $request->get("user"); // récupéré du user-service
            $documentType = $document->document_type;// DocumentType::find($validated["document_type_id"]);

            // return $validated;

            //on recupere le workflow

            // if ($documentType->reception_mode == "AUTO_BY_ROLE") {
                
            // } else {
                
                //lié a un workflow
                // 🔹 Appel au microservice workflow
                $workflowServiceUrl = config(
                    "services.workflow_service.base_url"
                ); // ex: http://workflow-service/api
                

                
                

                if (
                    isset($validated["prestataire"]) &&
                    $validated["prestataire"]
                ) {
                    $supplier = getSupplierInfo($validated["prestataire"]);

                    if ($supplier) {
                        $validated["dueDate"] = isset($supplier["dueDate"])
                            ? now()->addDays($supplier["dueDate"])
                            : null;
                        $validated["provider_name"] = $supplier["name"] ?? null;
                    }
                }

                if (isset($validated["libelles"])) {

    $montantTotal = collect($validated["libelles"])->sum(function ($ligne) {
        $quantite = (int) ($ligne["quantite"] ?? 1);
        $montant = (float) ($ligne["montant"] ?? 0);

        return $quantite * $montant;
    });

    // Injecter dans les données du document
    $validated["montant"] = $montantTotal;
}

                // return $validated;

                // $reference = $this->generateUniqueReference(6); // ex: longueur 6
                // return
                // Créer le document
                 $document->update([
                    "title" => $validated["titre"],

                    // "status" => $this->get_initial_status(
                    //     $document->document_type->id
                    // ),
                    // "date_due" => $validated["dueDate"] ?? null,
                    "amount" => $validated["montant"] ?? null,
                    "prestataire_name" => $validated["provider_name"] ?? null,

                    "department_id" => $validated["departement"] ?? null, // ✅ optionnel,
                    "updated_at" => now(),
                    "actor_type" => "EMPLOYEE",
                    "actor_id" =>  $validated["actor"] ?? $validated["actor_collaborator"] ??  $validated["beneficiaire"] ?? 0,
                    // autres champs génériques...
                ]);

                $documentType = $document->document_type()->first(); // Objet avec class_name, relation_name et type


                $documentDataManager->update($document, $validated);

                // Si on veut gérer des fichiers uploadés
                if ($request->hasFile("facture")) {
                    $document->save();
                    $this->handleUploadedFile(
                        $request,
                        $document,
                        $user_connected,
                        "facture",
                        "facture-originale"
                    );
                }

                // Gestion des pièces jointes
if ($request->hasFile('attachments')) {
    $this->handleUploadedFile(
        $request,
        $document,
        $user_connected,
        'attachments',
        'autre'
    );
}

                //Si la reference de l'engagement correspond a un document dans le systeme, on associe directement a la facture
                if (isset($validated["linkedDocument"])) {
                    $this->handleLinkedDocument(
                        $validated,
                        $document,
                        $user_connected
                    );
                }

                // 3️⃣ Création de l’instance de workflow
                //  $workflowInstanceUrl = config('services.workflow.base_url') . "/api/workflow-instances";
// return
                // $workflow = $workflowResponse->json();

                    // if ($workflow) {
                        // $firstStep = $workflow["steps"][0];

                        $payload = [
                            // "workflow_id" => $workflow["id"],

                            // "department_id" => $validated["departement"] ?? null,

                            "document_id" => $document->id,

                            "document_uuid" => $document->uuid,

                            // "steps" => $workflow["steps"],
                        ];

                        DB::commit();

                        // return

                        $instanceResponse = Http::withToken(
                            $request->bearerToken()
                        )
                            ->acceptJson()
                            ->post(
                                $workflowServiceUrl . "/workflow-instances/{$document->uuid}/continue",
                                $payload
                            );

                        if ($instanceResponse->failed()) {
                            DB::rollBack();
                       
                            return response()->json(
                                [
                                    "message" =>
                                        "Échec de l’initialisation du workflow. Modification Document annulée.",
                                    "backend-message" => $instanceResponse->body(),
                                ],
                                500
                            );
                        }

// return
                        
                        $workflowInstance = $instanceResponse->json();

                        return response()->json(
                            [
                                "success" => true,
                                "message" =>
                                "Document modifié avec succès et workflow démarré",
                                "document" => $document,
                                "workflow_instance" => $workflowInstance,
                            ],
                            200
                        );
                    // }
            // }
        } catch (\Throwable $th) {
            DB::rollback();
            throw $th;
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Misc\Document  $document
     * @return \Illuminate\Http\Response
     */
    public function destroy(Request $request,ResponsibilityService $responsibilityService,  DocumentService $documentService , $documentId)
{
    DB::beginTransaction();

    try {

    
    $user = request()->get('user');

    // return
    $responsibilities =
    $user['employeeContext']['responsibilities'] ?? [];

    $canDelete = $responsibilityService->hasAnyCode(
    $responsibilities,
    [
        'SUPER_ADMIN',
        'DOCUMENT_ADMIN',
    ]
);

if (!$canDelete) {
    {
    return response()->json([
        'message' => 'Vous n’avez pas les responsabilités nécessaires.'
    ], 403);
}
}



         $document = $documentService->getDoc($documentId);


        /*
         * 1. Supprimer les dépendances du workflow
         */
        $workflowResponse = Http::timeout(10)
        ->withToken(request()->bearerToken())
            ->delete(
                config('services.workflow_service.base_url') .
                '/workflows/by-document/' .
                $document->uuid
            );

        if (!$workflowResponse->successful()) {
            throw new Exception(
                'Impossible de supprimer le workflow du document -> '. $workflowResponse->body()
            );
        }

        /*
         * 2. Supprimer le document
         */
        $document->delete();

        DB::commit();

        return response()->json([
            'success' => true,
            'message' => 'Document supprimé avec succès.',
            'document_id' => $document->id,
        ]);

    } catch (Throwable $e) {

        DB::rollBack();

        report($e);

        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
        ], 500);
    }
}



}
