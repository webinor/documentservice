<?php

namespace App\Models\Misc;

use App\Models\AbsenceRequest;
use App\Models\DocumentReference;
use App\Models\DocumentSignature;
use App\Models\DocumentSignaturePosition;
use App\Models\DocumentStatus;
use App\Models\FeeNote;
use App\Models\Finance\InvoiceProvider;
use App\Models\Folder;
use App\Models\ItSupplier;
use App\Models\Mission;
use App\Models\Payment;
use App\Models\PurchaseRequest;
use App\Models\RegularizationSheet;
use App\Models\TaxiPaper;
use App\Services\DocumentStatusResolver;
use App\Services\DocumentStatusUIMapper;
use App\Support\DocumentContext;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Http;

class Document extends Model
{
    use HasFactory;

    protected $fillable = [
        "title",
        "document_type_id",
        "department_id",
        "workflow_id",
        "created_by",
        "creator_employee_id",
        "actor_type",
        "actor_id",
        "reference",
        "folder_id", // 🆕 on ajoute folder_id
        "status",
        "date_due",
        "prestataire_name",
        "amount",
        "uuid"
    ];

    protected $casts = [
        "amount" => "decimal:2",
    ];

    protected $appends = ["dynamic_amount"];

    public function getDynamicAmountAttribute(): ?float
    {
        if (!$this->relationLoaded("document_type")) {
            $this->load("document_type");
        }

        if (!$this->document_type) {
            throw new \Exception(json_encode($this), 1);
            
        }
        $relationName = $this->document_type->relation_name;

        if (!$relationName) {
            return null;
        }

        if (!$this->relationLoaded($relationName)) {
            $this->load($relationName);
        }

        $child = $this->{$relationName};

        if (!$child instanceof \App\Contracts\PayableDocumentInterface) {
            return null;
        }

        // 🔥 récupération du workflow context
        $workflow = DocumentContext::getWorkflowStatus($this->id);

        // $status = $workflow ?? 'DEFAULT';

        $types = $workflow["transaction_types"] ?? [];

        
        $status = (new DocumentStatusResolver())->resolve($types);
        

        // throw new Exception(json_encode($child->getSettlementAmount($status , true)), 1);


        // $ui = (new DocumentStatusUIMapper())->map($status);

        return $child->getSettlementAmount($status , true);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function mission()
    {
        return $this->hasOne(Mission::class);
    }

    public function signature_positions()
{
    return $this->hasMany(
        DocumentSignaturePosition::class,
        'document_id'
    );
}

    /**
     * Met à jour le statut du document en fonction des paiements
     */
    public function updatePaymentStatus(): void
    {
        // $totalPaid = $this->payments()->where('status', 'completed')->sum('amount');

        // // throw new \Exception(json_encode($totalPaid));

        // if ($totalPaid == 0) {
        //     $this->status = 'En attente de paiement';
        // } elseif ($totalPaid < $this->amount) {
        //     $this->status = 'Partiellement payée';
        // } else {
        //     $this->status = 'Payée';
        // }

        // // throw new \Exception(json_encode($this->status));

        // $this->save();
    }

    /**
     * 🔁 Dossier parent du document
     */
    public function folder()
    {
        return $this->belongsTo(Folder::class);
    }

    /**
     * Get the document_type that owns the Document
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function document_type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function document_status(): BelongsTo
    {
        return $this->belongsTo(DocumentStatus::class);
    }

    /**
     * Get the invoice_provider associated with the Document
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function invoice_provider(): HasOne
    {
        return $this->hasOne(InvoiceProvider::class);
    }

    public function taxi_paper(): HasOne
    {
        return $this->hasOne(TaxiPaper::class);
    }

    /**
     * Get the it_supplier associated with the InvoiceProvider
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function it_supplier(): HasOne
    {
        return $this->hasOne(ItSupplier::class);
    }

    public function fee_note(): HasOne
    {
        return $this->hasOne(FeeNote::class);
    }

    /**
     * Get the purchase_request associated with the Document
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function purchase_request(): HasOne
    {
        return $this->hasOne(PurchaseRequest::class);
    }

    public function absence_request(): HasOne
    {
        return $this->hasOne(AbsenceRequest::class);
    }

    public function regularization_sheet(): HasOne
    {
        return $this->hasOne(RegularizationSheet::class);
    }

     /**
     * Retourne automatiquement le titre du document
     * en majuscules lors de chaque récupération.
     *
     * Exemple :
     *
     * Valeur en base :
     * "Demande de congé annuel"
     *
     * $document->title :
     * "DEMANDE DE CONGÉ ANNUEL"
     */
    public function getTitleAttribute($value)
    {
        if (!$value) {
            return $value;
        }

        return mb_strtoupper($value, 'UTF-8');
    }

    public function getCreatedAtAttribute($value)
    {
        if (!$value) {
            return null; // ou return '';
        }


        //     return Carbon::parse($value, 'Africa/Douala')
        // ->format('d-m-Y H:i');

        return \Carbon\Carbon::parse($value)->format("d-m-Y H:i");
    }

        protected function serializeDate(\DateTimeInterface $date)
    {
        return $date
            ->setTimezone(new \DateTimeZone('Africa/Douala'))
            ->format('Y-m-d\TH:i:s.uP');
    }

    /**
     * Get the attachment associated with the Document
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function document_references(): HasMany
    {
        return $this->hasMany(DocumentReference::class);
    }

    

   
    /**
     * Get the secondary_attachments associated with the Document
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function secondary_attachments(): HasMany
    {
        return $this->hasMany(Attachment::class)->whereIsMain(false);
    }

    /**
     * Get all of the document_signatures for the Document
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function document_signatures(): HasMany
    {
        return $this->hasMany(DocumentSignature::class);
    }

    public function main_attachment(): HasOne
    {
        return $this->hasOne(Attachment::class)->where("is_main", true);
    }

    public function contrat()
    {
        //return $this->hasOne(Contrat::class);
    }

    public function creator()
    {
        if ($this->created_by) {
            $response = Http::withToken(
                config("services.user_service.base_url")
            )->get(
                config("services.user_service.base_url") .
                    "/{$this->created_by}"
            );

            if ($response->ok()) {
                $creatorData = $response->json();
                return $creator = $creatorData["user"]["name"] ?? null;
            }

            return "inconnu";
        }
    }

    public function userCan($token, $user, $document, $action)
    {
        // 🔹 Vérifier la permission via microservice
        $permissionServiceUrl =
            config("services.user_service.base_url") . "/permissions/check";
        $permissionResponse = Http::withToken($token)->get(
            $permissionServiceUrl,
            [
                "userId" => $user["id"],
                "resourceType" => "document_type",
                "resourceId" => $document->document_type_id,
                "action" => $action,
                "folderId" => $document->folder_id,
            ]
        );

        if (
            !$permissionResponse->ok() ||
            !$permissionResponse->json("allowed")
        ) {
            return false;

            return response()->json(
                [
                    "success" => false,
                    "message" =>
                        "Vous n'avez pas la permission de consulter ce document.",
                ],
                403
            );
        }

        return $permissionResponse["allowed"];
    }

    public function demandeConge()
    {
        // return $this->hasOne(DemandeConge::class);
    }

    public function getActeurPrincipalAttribute()
    {
        switch ($this->document_type->slug) {
            case "facture-fournisseur":
                return $this->invoice_provider
                    ? $this->invoice_provider->provider
                    : null;
            case "CONTRAT":
                return $this->contrat ? $this->contrat->employe : null;
            case "CONGE":
            //  return $this->demandeConge?->demandeur;
            default:
                return null;
        }
    }
}
