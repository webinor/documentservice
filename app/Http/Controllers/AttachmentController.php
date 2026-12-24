<?php

namespace App\Http\Controllers;

use Illuminate\Support\Str;
use App\Models\Misc\Document;
use App\Models\Misc\Attachment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\StoreAttachmentRequest;
use App\Http\Requests\UpdateAttachmentRequest;
use App\Jobs\GeneratePdfThumbnail;
use App\Models\Finance\InvoiceProvider;
use App\Models\Misc\File;
use App\Services\Document\DocumentService;
use Illuminate\Http\Request;

class AttachmentController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        //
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

    public function download($id)
{
    $attachment = Attachment::with(['file' , 'attachmentType'])->findOrFail($id);

    $file = $attachment->file;

    $path = storage_path('app/public/documents_attachments/' . $file->path);

    $filename = $attachment->attachmentType->slug.'-' . $attachment->id . '.pdf';

    abort_unless(file_exists($path), 404);

    return response()->download(
        $path,
        $filename,
        ['Content-Type' => $file->type]
    );
}

    /**
     * Store a newly created resource in storage.
     *
     * @param  \App\Http\Requests\StoreAttachmentRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function store(StoreAttachmentRequest $request,
        string $documentUuid,
        DocumentService $documentService
    
    )
    {
        // Validation
        //  return
        $validated = $request->validated();

        $user = $request->get("user");

        try {
            DB::beginTransaction();

            // Vérifier que le document existe
            // $document = Document::findOrFail($validated["documentId"]);
            $document = $documentService->getDoc($validated["documentId"]);

            $existing_attachment = isset($validated["attachment_number"])
                ? Attachment::whereAttachmentNumber(
                    $validated["attachment_number"]
                )->first()
                : null;

            if (
                $existing_attachment &&
                $existing_attachment->document_id != $document->id
            ) {
                return response()->json(
                    [
                        "message" =>
                            "Ce numero de piece est déjà rattaché à un autre document.",
                        "errors" => [
                            "attachment_number" => [
                                "Ce numero de piece est déjà rattaché à un autre document.",
                            ],
                        ],
                    ],
                    422
                );
            } elseif (
                $existing_attachment &&
                $existing_attachment->document_id == $document->id
            ) {
                return $response = response()->json(
                    [
                        "success" => true,
                        "existing_attachment" => $existing_attachment,
                    ],
                    201
                );
            } elseif (!$existing_attachment) {
                //on verifie si le document en cours a deja un attachment de ce type, meme si le numero de piece est different

                $attachment_document = $document
                    ->attachments()
                    ->whereAttachmentTypeId($validated["attachmentType"])
                    ->first();

                if ($attachment_document) {
                    //alors on met  jour l'exixtant

                    $attachment_document->attachment_number =
                        $validated["attachment_number"];
                    $attachment_document->save();
                    // return $attachment_document;

                    DB::commit();

                    return response()->json(
                        [
                            "success" => true,
                            "existing_attachment" => $attachment_document,
                        ],
                        201
                    );
                }
            }

            // if (isset($validated["source"]) && $validated["source"] == "new") {
            if (true) {
                // Créer l'enregistrement en base
                $attachment = Attachment::create([
                    "document_id" => $document->id,
                    "attachment_type_id" => $validated["attachmentType"],
                    "attachment_number" => $validated["attachment_number"] ?? null,
                    "comment" => $validated["comment"] ?? null,
                    "created_by" => $user["id"],
                ]);

                if ($request->hasFile('attachment')) {

    $fileName =
        Str::random(20) .
        "_" .
        time() .
        "." .
        $request->attachment->extension();

    $type = $request->attachment->getClientMimeType();
    $size = $request->attachment->getSize();

    $request->attachment->move(
        storage_path("app/public/documents_attachments"),
        $fileName
    );

    $file = new File();

    $file->path = $fileName;
    $file->type = $type;
    $file->size = $size;

    $attachment->file()->save($file);

    // Génération miniature uniquement si fichier présent
    GeneratePdfThumbnail::dispatch($attachment);
}

                $response = response()->json(
                    [
                        "success" => true,
                        "message" => "Fichier enregistré avec succès",
                        "data" => $attachment,
                    ],
                    201
                );
            } elseif (isset($validated["source"]) && $validated["source"] == "exist") {
                ////////////on duplique le fichier

                $document = Document::with("main_attachment.file")
                    ->whereReference($validated["reference"])
                    ->first();

                if (
                    !$document ||
                    !$document->main_attachment ||
                    !$document->main_attachment->file
                ) {
                    return response()->json(
                        [
                            "message" => "Reference introuvable.",
                            "errors" => [
                                "reference" => ["Reference introuvable."],
                            ],
                        ],
                        422
                    );
                    throw new \Exception("Fichier introuvable");
                }

                $originalFile = $document->main_attachment->file;

                // 1️⃣ Chemin source et nouveau nom
                $folder = "documents_attachments";
                $originalPath = $folder . "/" . $originalFile->path;
                $newFileName =
                    Str::random(20) .
                    "_" .
                    time() .
                    "." .
                    pathinfo($originalFile->path, PATHINFO_EXTENSION);
                $newPath = $folder . "/" . $newFileName;

                // 2️⃣ Copier le fichier dans le même dossier
                Storage::disk("public")->copy($originalPath, $newPath);

                // 3️⃣ Créer la nouvelle instance File
                $newFile = new File();
                $newFile->path = $newFileName;
                $newFile->type = $originalFile->type;
                $newFile->size = $originalFile->size;
                //$newFile->save();

                // return $validated;
                // 4️⃣ Créer le nouvel attachment et lier au document
                $newAttachment = new Attachment();
                $newAttachment->is_main = false; // ou true selon le cas
                $newAttachment->attachment_type_id =
                    $validated["attachmentType"];
                $newAttachment->attachment_number =
                    $validated["attachment_number"];
                $newAttachment->created_by = $user["id"];

                $document->attachments()->save($newAttachment);

                $newAttachment->file()->save($newFile);

                $response = response()->json(
                    [
                        "success" => true,
                        "new_file" => $newFile,
                        "new_attachment" => $newAttachment,
                    ],
                    201
                );
            }

            DB::commit();

            return $response ;
        } catch (\Throwable $th) {
            DB::rollback();
            throw $th;
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Misc\Attachment  $attachment
     * @return \Illuminate\Http\Response
     */
    public function show(Request $request, Attachment $attachment)
    {
        //return $document;

        //$attachment->load('attachment.file');
        //$attachment = $document->load(['attachments' => fn($query) => $query->where('is_main', true)->with('file')]);
        $attachment = $attachment->load(["file"]);

        //return $attachment;

        $path = "documents_attachments/" . $attachment->file->path;

        if (!Storage::disk("public")->exists($path)) {
            return response()->json(["message" => "Fichier introuvable"], 404);
        }

        $disk = Storage::disk("public");
        $file = $disk->get($path);
        $mimeType = $disk->mimeType($path);
        // $mimeType = Storage::disk('public')->getMimeType($path);

        return response($file, 200)->header("Content-Type", $mimeType);
    }

    public function getMainAttachment(Request $request, Document $document)
    {
        //  return $document;

        //$attachment->load('attachment.file');
        $document = $document->load(["main_attachment.file"]);

        //return $attachment;

        $path =
            "documents_attachments/" . $document->main_attachment->file->path;

        if (!Storage::disk("public")->exists($path)) {
            return response()->json(["message" => "Fichier introuvable"], 404);
        }

        $disk = Storage::disk("public");
        $file = $disk->get($path);
        $mimeType = $disk->mimeType($path);
        // $mimeType = Storage::disk('public')->getMimeType($path);

        return response($file, 200)->header("Content-Type", $mimeType);
    }

    public function old_show(Attachment $attachment)
    {
        $attachment->load("file");

        $path = "documents_attachments/" . $attachment->file->path;

        if (!Storage::disk("public")->exists($path)) {
            return response()->json(["message" => "Fichier introuvable"], 404);
        }

        $disk = Storage::disk("public");
        $file = $disk->get($path);
        $mimeType = $disk->mimeType($path);
        // $mimeType = Storage::disk('public')->getMimeType($path);

        return response($file, 200)->header("Content-Type", $mimeType);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Models\Misc\Attachment  $attachment
     * @return \Illuminate\Http\Response
     */
    public function edit(Attachment $attachment)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\UpdateAttachmentRequest  $request
     * @param  \App\Models\Misc\Attachment  $attachment
     * @return \Illuminate\Http\Response
     */
    public function update(
    UpdateAttachmentRequest $request,
    string $document,
    Attachment $attachment,
    DocumentService $documentService
) {
    // return
    $validated = $request->validated();

    $newFilePath = null;
    $oldFilePath = null;
    $fileWasReplaced = false;

    try {
        DB::beginTransaction();

        /*
        |--------------------------------------------------------------------------
        | 1. Vérifier le document
        |--------------------------------------------------------------------------
        */

        $document = $documentService->getDoc(
            $validated['documentId']
        );

        if (!$document || $attachment->document_id != $document->id) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Cette pièce jointe n’appartient pas au document indiqué.',
            ], 403);
        }

        /*
        |--------------------------------------------------------------------------
        | 2. Vérifier le numéro de pièce
        |--------------------------------------------------------------------------
        */

        $existingAttachment = Attachment::where(
            'attachment_number',
            $validated['attachment_number'] ?? null
        )
            ->whereNotNull('attachment_number')
            ->where('id', '!=', $attachment->id)
            ->first();

        if ($existingAttachment) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Ce numéro de pièce est déjà utilisé.',
                'errors' => [
                    'attachment_number' => [
                        'Ce numéro de pièce est déjà rattaché à une autre pièce jointe.',
                    ],
                ],
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | 3. Mettre à jour les informations de la pièce jointe
        |--------------------------------------------------------------------------
        */

        $attachment->attachment_type_id =
            $validated['attachmentType'];

        $attachment->attachment_number =
            $validated['attachment_number'] ?? null;

        $attachment->comment =
            $validated['comment'] ?? null;

        $attachment->save();

        /*
        |--------------------------------------------------------------------------
        | 4. Remplacer le fichier si un nouveau fichier est transmis
        |--------------------------------------------------------------------------
        */

        if ($request->hasFile('attachment')) {

            $uploadedFile = $request->file('attachment');

            // Récupérer l'ancien fichier.
            $file = $attachment->file;

            if ($file) {
                $oldFilePath = 'documents_attachments/' . $file->path;
            }

            // Générer le nouveau nom.
            $fileName = Str::random(20)
                . '_'
                . time()
                . '.'
                . $uploadedFile->extension();

            $newFilePath = 'documents_attachments/' . $fileName;

            // Enregistrer physiquement le nouveau fichier.
            $uploadedFile->move(
                storage_path('app/public/documents_attachments'),
                $fileName
            );

            $fileWasReplaced = true;

            // Créer ou mettre à jour l'enregistrement File.
            if (!$file) {
                $file = new File();
            }

            $file->path = $fileName;
            $file->type = $uploadedFile->getClientMimeType();
            $file->size = $uploadedFile->getSize();

            $attachment->file()->save($file);
        }

        DB::commit();

        /*
        |--------------------------------------------------------------------------
        | 5. Supprimer l'ancien fichier après validation de la transaction
        |--------------------------------------------------------------------------
        */

        if ($fileWasReplaced && $oldFilePath) {
            Storage::disk('public')->delete($oldFilePath);
        }

        /*
        |--------------------------------------------------------------------------
        | 6. Régénérer la miniature PDF
        |--------------------------------------------------------------------------
        */

        if ($fileWasReplaced) {
            GeneratePdfThumbnail::dispatch($attachment);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pièce jointe modifiée avec succès.',
            'data' => $attachment->load(['file', 'attachmentType']),
        ], 200);

    } catch (\Throwable $th) {

        DB::rollBack();

        // Nettoyer le nouveau fichier en cas d'échec.
        if ($newFilePath && Storage::disk('public')->exists($newFilePath)) {
            Storage::disk('public')->delete($newFilePath);
        }

        report($th);

        return response()->json([
            'success' => false,
            'message' => 'Une erreur est survenue lors de la modification de la pièce jointe.',
            'error' => $th->getMessage(),
        ], 500);
    }
}

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Misc\Attachment  $attachment
     * @return \Illuminate\Http\Response
     */
    public function destroy(Attachment $attachment)
    {
        //
    }
}
