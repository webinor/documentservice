<?php

use App\Http\Controllers\AbsenceRequestController;
use App\Http\Controllers\AllowanceTypeController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AttachmentTypeCategoryController;
use App\Http\Controllers\AttachmentTypeController;
use App\Http\Controllers\BeneficiaryEligibilityController;
use App\Http\Controllers\DepartmentDocumentTypeController;
use App\Http\Controllers\DocumentCapabilitiesController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentExportController;
use App\Http\Controllers\DocumentOwnershipController;
use App\Http\Controllers\DocumentPaymentController;
use App\Http\Controllers\DocumentReferenceController;
use App\Http\Controllers\DocumentReferenceTypeController;
use App\Http\Controllers\DocumentSignatureController;
use App\Http\Controllers\DocumentSignaturePositionController;
use App\Http\Controllers\DocumentTypeController;
use App\Http\Controllers\DocumentVerificationController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseLimitController;
use App\Http\Controllers\FolderController;
use App\Http\Controllers\LeaveDocumentController;
use App\Http\Controllers\LeaveSimulationController;
use App\Http\Controllers\LeaveTypeController;
use App\Http\Controllers\LeaveWorkflowController;
use App\Http\Controllers\LedgerCodeTypeController;
use App\Http\Controllers\MissionAllowanceController;
use App\Http\Controllers\MissionController;
use App\Http\Controllers\MissionDocumentController;
use App\Http\Controllers\MissionExpenseController;
use App\Http\Controllers\MissionFinancialReportController;
use App\Http\Controllers\MissionFinancialSummaryController;
use App\Http\Controllers\MissionReceiptController;
use App\Http\Controllers\PaymentTermController;
use App\Http\Controllers\PaymentTriggerController;
use App\Http\Controllers\PublicHolidayController;
use App\Http\Controllers\PurchaseReceiptController;
use App\Http\Controllers\PurchaseRequestApprovalReadinessController;
use App\Http\Controllers\PurchaseRequestController;
use App\Http\Controllers\PurchaseRequestItemController;
use App\Http\Controllers\PurchaseRequestStatusController;
use App\Http\Controllers\PurchaseSupplierQuoteController;
use App\Http\Controllers\PurchaseSupplierQuotePaymentTermController;
use App\Http\Controllers\RegularizationItemController;
use App\Http\Controllers\RegularizationReceiptController;
use App\Http\Controllers\RequestOrderController;
use App\Http\Controllers\RequestOrderItemController;
use App\Http\Controllers\RequestOrderPaymentScheduleController;
use App\Http\Controllers\RequestOrderPdfController;
use App\Http\Controllers\RequestOrderStatusController;
use App\Http\Controllers\SettlementController;
use App\Http\Controllers\StoredFileController;
use App\Http\Controllers\SupportingDocumentSignatureController;
use App\Http\Controllers\TestThumbnailController;
use App\Http\Controllers\WorkCalendarController;
use App\Models\Misc\Document;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/




Route::prefix("documents")
    ->group(function () {


    Route::get('/verify/{verificationCode}', [
    DocumentVerificationController::class,
    'verify'
]);


Route::get(
    '{document}/purchase-orders/{requestOrder}/download',
    [RequestOrderPdfController::class, 'download']
)->name('purchase-orders.pdf');



    Route::get("/by-status", [DocumentController::class, "getByStatus"]);
Route::post('/settlements/mark-paid', [SettlementController::class, 'markAsPaid']);

 Route::get('/attachments/{id}/download', [AttachmentController::class, 'download'])
    ->name('attachments.download');

//         Route::get(
//     '/regularization-items/{path}/view',
//     [RegularizationItemController::class, 'view']
// )->where('path', '.*')->name('regularization-items.view');;


// Route::get(
//     '/regularization-items/{path}/download',
//     [RegularizationItemController::class, 'download']
// )->where('path', '.*')->name('regularization-items.download');



// Route::get(
//     '/supplier-quote-files/{path}/view',
//     [SupplierQuoteFileController::class, 'view']
// )->where('path', '.*')
//  ->name('supplier-quote-files.view');

// Route::get(
//     '/supplier-quote-files/{path}/download',
//     [SupplierQuoteFileController::class, 'download']
// )->where('path', '.*')
//  ->name('supplier-quote-files.download');



/*
|--------------------------------------------------------------------------
| Fichiers des régularisations
|--------------------------------------------------------------------------
*/

Route::get(
    '/regularization-items/{path}/view',
    [StoredFileController::class, 'view']
)->where('path', '.*')->name('regularization-items.view');

Route::get(
    '/regularization-items/{path}/download',
    [StoredFileController::class, 'download']
)->where('path', '.*')->name('regularization-items.download');



Route::get(
    '/purchase-items/{path}/view',
    [StoredFileController::class, 'view']
)->where('path', '.*')->name('purchase-items.view');

Route::get(
    '/purchase-items/{path}/download',
    [StoredFileController::class, 'download']
)->where('path', '.*')->name('purchase-items.download');


Route::get(
    '/purchase-receipts/{path}/view',
    [StoredFileController::class, 'view']
)->where('path', '.*')->name('purchase-receipts.view');

Route::get(
    '/purchase-receipts/{path}/download',
    [StoredFileController::class, 'download']
)->where('path', '.*')->name('purchase-receipts.download');



Route::get(
    '/mission-receipts/{path}/view',
    [StoredFileController::class, 'view']
)->where('path', '.*')->name('mission-receipts.view');

Route::get(
    '/mission-receipts/{path}/download',
    [StoredFileController::class, 'download']
)->where('path', '.*')->name('mission-receipts.download');


/*
|--------------------------------------------------------------------------
| Fichiers des pièces jointes des documents
|--------------------------------------------------------------------------
*/

Route::get(
    '/document-attachments/{path}/view',
    [StoredFileController::class, 'view']
)->where('path', '.*')->name('document-attachments.view');

Route::get(
    '/document-attachments/{path}/download',
    [StoredFileController::class, 'download']
)->where('path', '.*')->name('document-attachments.download');


/*
|--------------------------------------------------------------------------
| Fichiers des devis fournisseurs
|--------------------------------------------------------------------------
*/

Route::get(
    '/supplier-quote-files/{path}/view',
    [StoredFileController::class, 'view']
)->where('path', '.*')->name('supplier-quote-files.view');

Route::get(
    '/supplier-quote-files/{path}/download',
    [StoredFileController::class, 'download']
)->where('path', '.*')->name('supplier-quote-files.download');


Route::post(
    '/batch/enrich',
    [DocumentController::class, 'batchEnrich']
);


 

    });

Route::middleware("jwt.check")
    ->prefix("documents")
    ->group(function () {
        /**
         * 📌 DocumentTypeController
         */

        Route::get(
        '/{document}/capabilities',
        [DocumentCapabilitiesController::class, 'show']
    );


Route::prefix('expense-limits')->group(function () {

    // Données nécessaires au formulaire
    Route::get('/configuration-data', [
        ExpenseLimitController::class,
        'configurationData',
    ]);

    // Liste et filtres
    Route::get('/', [
        ExpenseLimitController::class,
        'index',
    ]);

    // Création individuelle
    Route::post('/', [
        ExpenseLimitController::class,
        'store',
    ]);

    // Création en masse
    Route::post('/bulk', [
        ExpenseLimitController::class,
        'bulkStore',
    ]);

    // Modification avec versionnement
    Route::put('/{expenseLimit}', [
        ExpenseLimitController::class,
        'update',
    ]);

    // Activation / désactivation
    Route::patch('/{expenseLimit}/status', [
        ExpenseLimitController::class,
        'updateStatus',
    ]);

    Route::post('/available-combinations', [
    ExpenseLimitController::class,
    'availableCombinations',
]);
});


      

        Route::post('/types-by-ids', [DocumentController::class, 'typesByIds']);
        Route::controller(DocumentTypeController::class)->group(function () {
            Route::get(
                "/document_types/allowed",
                "getDocumentTypesWithPermissions"
            );
            Route::get(
                "/document_types/allowed-by-role",
                "getDocumentTypesWithPermissionsForRoles"
            );
            Route::get(
                "/getRolesByDocumentType/{documentTypeCode}",
                "getRolesByDocumentType"
            );

            Route::get(
                "/document_types/getByRelation",
                "getDocumentTypesByRelationName"
            );

            Route::get('/documentTypes/by-ids', [DocumentTypeController::class, 'getByIds']);
        });

        Route::post("/mission-expenses/calculate", [
            MissionExpenseController::class,
            "calculate",
        ]);

        Route::post(
    '/export/excel',
    [
        DocumentExportController::class,
        'exportExcel',
    ]
);



        /**
         * 📌 FolderController
         */
        Route::controller(FolderController::class)->group(function () {
            Route::get("/folders/allowed", "getFoldersWithPermissions");
            Route::get(
                "/folders/allowed-by-role",
                "getFoldersWithPermissionsForRoles"
            );
            Route::get("/getRolesByFolders/{folderCode}", "getRolesByFolders");

            Route::get(
                "/folders/{folderId}/authorized-departments",
                "getAuthorizedDepartments"
            )->whereNumber("folderId"); // ✅ Ne matchera pas "allowed-by-role"
        });

        /**
         * 📌 DocumentController
         */
        Route::controller(DocumentController::class)->group(function () {
            // Route::get("/by-ids", "getDocumentsByIds");
            Route::post("/by-ids", "getDocumentsByIds");
            Route::get("/{id}/available-actions", "getAvailableActions");
            Route::get("/{documentId}/attachments", "getAttachments");
            Route::get("/search", "searchDocumentByReference");
            Route::get("/{id}/details", "getDetails")->name(
                "documents.details"
            );
            Route::post("/beneficiary/notify", [
                DocumentController::class,
                "notifyBeneficiary",
            ]);

            Route::post("/export-invoices", "exportInvoices");

            
        });

        Route::get('/{document}/missions/sheet', [MissionController::class, 'generateSheet']);
        // Route::post('/settlements/mark-paid', [SettlementController::class, 'markAsPaid']);

        Route::controller(DocumentPaymentController::class)->group(function () {
            Route::get("/{document}/payment-status", "paymentStatus");
            Route::post("/{document}/register-payment", "registerPayment");
        });



Route::get('/{document}/leave-requests/pdf',[AbsenceRequestController::class,'pdf'])->name('leave-requests.pdf');

Route::post('/leave/generate',[LeaveDocumentController::class,'generate'])->name('leave-requests.generate');


Route::get(
        '/payment-terms',
        [PaymentTermController::class, 'index']
    )->name('payment-terms.index');

Route::post(
    '/absence/simulate',
    [
        LeaveSimulationController::class,
        'simulate'
    ]
);

Route::prefix('leave-types/all')->group(function () {

    Route::get('/', [LeaveTypeController::class, 'index']);

});

Route::prefix('leave-balances')->group(function () {

    Route::post(
        '/deduct',
        [LeaveWorkflowController::class, 'deductFromWorkflow']
    );

});

Route::patch(
    '/purchase-orders/{purchaseOrder}/payment-mode',
    [RequestOrderController::class, 'updatePaymentMode']
);


Route::get(
    '/purchase-orders/{purchaseOrder}/payment-configuration',
    [RequestOrderController::class, 'paymentConfiguration']
);

/* -------------------------------------------------------------------------- */
/*                           Work Calendars                                   */
/* -------------------------------------------------------------------------- */

Route::prefix('calendar/work-calendars')->group(function () {

    Route::get('/', [WorkCalendarController::class, 'index']);

    Route::get('/{workCalendar}', [WorkCalendarController::class, 'show']);

    Route::post('/', [WorkCalendarController::class, 'store']);

    Route::put('/{workCalendar}', [WorkCalendarController::class, 'update']);

    Route::delete('/{workCalendar}', [WorkCalendarController::class, 'destroy']);
});


/* -------------------------------------------------------------------------- */
/*                           Public Holidays                                  */
/* -------------------------------------------------------------------------- */

Route::prefix('calendar/public-holidays')->group(function () {

    /**
     * Liste des jours fériés
     *
     * Filtres possibles :
     * ?work_calendar_id=1
     * ?year=2026
     */
    Route::get('/', [PublicHolidayController::class, 'index']);

    /**
     * Détail d'un jour férié
     */
    Route::get('/{publicHoliday}', [PublicHolidayController::class, 'show']);

    /**
     * Création
     */
    Route::post('/', [PublicHolidayController::class, 'store']);

    /**
     * Modification
     */
    Route::put('/{publicHoliday}', [PublicHolidayController::class, 'update']);

    /**
     * Suppression
     */
    Route::delete('/{publicHoliday}', [PublicHolidayController::class, 'destroy']);
});


Route::post(
    '/{documentUuid}/signature-position-status',
    [DocumentSignaturePositionController::class, 'status']
);

Route::post(
    '/{documentUuid}/supplier-quote-signature-position-status',
    [
        DocumentSignaturePositionController::class,
        'supplierQuoteStatus',
    ]
);

// Route::post(
//     '/{documentUuid}/supplier-quote-signature-position-status',
//     [
//         DocumentSignaturePositionController::class,
//         'supplierQuoteStatus',
//     ]
// );


Route::post(
    '{documentUuid}/regularization/supporting-documents/apply-signatures',
    [
        SupportingDocumentSignatureController::class,
        'apply',
    ]);
        Route::prefix('/{documentUuid}/files/{fileId}')
    ->group(function () {

        Route::get(
            'signature-positions',
            [DocumentSignaturePositionController::class, 'index']
        );

        Route::post(
            'signature-positions',
            [DocumentSignaturePositionController::class, 'store']
        );

        Route::put(
            'signature-positions',
            [DocumentSignaturePositionController::class, 'update']
        );

        Route::delete(
            'signature-positions/{positionId}',
            [DocumentSignaturePositionController::class, 'destroy']
        );
    });

    

    /*
|--------------------------------------------------------------------------
| SUPPLIER QUOTE SIGNATURE POSITIONS
|--------------------------------------------------------------------------
*/

Route::prefix('/{documentUuid}/supplier-quote-signature-positions')
    ->group(function () {
        Route::get(
            '/',
            [DocumentSignaturePositionController::class, 'supplierQuoteIndex']
        );

        Route::post(
            '/',
            [DocumentSignaturePositionController::class, 'supplierQuoteStore']
        );
    });


        Route::get("/expense-categories", [
            ExpenseCategoryController::class,
            "index",
        ]);

        Route::post("/{document}/mission-expenses", [
            MissionExpenseController::class,
            "store",
        ]);

          Route::get("{document}/mission-expenses", [
            MissionExpenseController::class,
            "getMissionExpenses",
        ]);

           Route::put("/{document}/mission-expenses/{missionExpense}", [
            MissionExpenseController::class,
            "update",
        ]);

          Route::delete("/{document}/mission-expenses/{missionExpense}", [
            MissionExpenseController::class,
            "destroy",
        ]);

     

         Route::get("{document}/purchase-receipts", [
            PurchaseReceiptController::class,
            "getPurchaseReceipts",
        ]);

       

    Route::post('{document}/purchase-receipts', [
        PurchaseReceiptController::class,
        'store',
    ]);



    Route::put('{document}/purchase-receipts/{receiptCode}/payment-schedules', [
        PurchaseReceiptController::class,
        'syncPaymentSchedules',
    ]);

    Route::delete('{document}/purchase-receipts/{receiptCode}', [
        PurchaseReceiptController::class,
        'destroy',
    ]);

    Route::post('{document}/purchase-receipts/confirm-physical-transmission', [
        PurchaseReceiptController::class,
        'confirmPhysicalTransmission',
    ]);

    Route::patch('purchase-receipts/{receipt}/physical-receipt', [
        PurchaseReceiptController::class,
        'updatePhysicalReceiptStatus',
    ]);


    Route::get(
    '/{document}/mission-receipts',
    [MissionReceiptController::class, 'index']
);

Route::post(
    '/{document}/mission-receipts',
    [MissionReceiptController::class, 'store']
);

Route::put(
    '/{document}/mission-receipts/{receiptCode}/items',
    [MissionReceiptController::class, 'syncItems']
);

Route::delete(
    '/{document}/mission-receipts/{receiptCode}',
    [MissionReceiptController::class, 'destroy']
);
    
        //   post("/{document}/regularization-expenses", [
        //     RegularizationItemController::class,
        //     "store",
        // ]);

          Route::get("{document}/regularization-expenses", [
            RegularizationItemController::class,
            "getRegularizationItems",
        ]);

         Route::get("{document}/regularization-receipts", [
            RegularizationReceiptController::class,
            "getRegularizationReceipts",
        ]);

        Route::post("/{document}/regularization-expenses", [
            RegularizationItemController::class,
            "store",
        ]);

        Route::post("/{document}/regularization-receipts", [
            RegularizationReceiptController::class,
            "store",
        ]);

        Route::match(['put', 'post'], "/{document}/regularization-expenses/{item}", [
            RegularizationItemController::class,
            "updateItem",
        ]); 

         Route::match(['put', 'post'], "/{document}/regularization-receipts/{receipt}/items", [
            RegularizationReceiptController::class,
            "syncItems",
        ]); 

        Route::delete(
    '/{document}/regularization-receipts/{receipt}',
    [RegularizationReceiptController::class, 'destroy']
);

/**
 * Mise à jour du statut de réception physique
 * d'une pièce justificative.
 *
 * Accessible uniquement aux utilisateurs ayant
 * la responsabilité TREASURER.
 */
Route::patch(
    '/regularization-receipts/{receipt}/physical-receipt',
    [
        RegularizationReceiptController::class,
        'updatePhysicalReceiptStatus',
    ]
)->whereNumber('receipt')
 ->name('documents.regularization-receipts.physical-receipt');

 Route::get(
    '/beneficiaries/{beneficiaryId}/eligibility',
    [BeneficiaryEligibilityController::class, 'show']
);


Route::prefix('purchase-requests/{purchaseRequestId}/purchase-orders')
    ->group(function () {
        Route::get('/', [RequestOrderController::class, 'index']);
        Route::post('/', [RequestOrderController::class, 'store']);
        Route::get('/{purchaseOrderId}', [RequestOrderController::class, 'show']);
        Route::put('/{purchaseOrderId}', [RequestOrderController::class, 'update']);


     



    });

    Route::get(
    '/request-orders/{requestOrder}/request-order-payment-schedules',
    [RequestOrderPaymentScheduleController::class, 'index']
);

      Route::post(
    '/request-orders/{requestOrder}/status/recalculate',
    [RequestOrderStatusController::class, 'recalculate']
);

    Route::patch(
    'request-order-payment-schedules/{requestOrderPaymentSchedule}',
    [RequestOrderPaymentScheduleController::class, 'update']
);

Route::get(
    '/purchase-orders/{requestOrder}/items',
    [RequestOrderItemController::class, 'index']
);

Route::get(
    '/purchase-orders/by-quote/{supplierQuoteId}',
    [RequestOrderController::class, 'showBySupplierQuote']
);

Route::post(
    '/purchase-orders/{requestOrder}/items',
    [RequestOrderItemController::class, 'store']
);

Route::patch(
    '/purchase-orders/{requestOrder}/items/{item}',
    [RequestOrderItemController::class, 'update']
);

Route::delete(
    '/purchase-orders/{requestOrder}/items/{item}',
    [RequestOrderItemController::class, 'destroy']
);


Route::post(
    '/documents/owned-or-beneficiary',
    [DocumentOwnershipController::class, 'index']
);


Route::post(
    'workflow-recipient-data',
    [DocumentController::class, 'getWorkflowRecipientData']
);

 /*
|--------------------------------------------------------------------------
| Pièces jointes des devis fournisseurs
|--------------------------------------------------------------------------
*/

Route::prefix('purchase-requests/{purchaseRequestId}/quotes/{quoteId}/files')
    ->group(function () {


   
        // Ajouter une ou plusieurs pièces jointes à un devis.
        Route::post(
            '/',
            [PurchaseSupplierQuoteController::class, 'storeFiles']
        );

        // Visualiser une pièce jointe.
        // Placees au dessus, a proteger plus tard
        Route::get(
            '/{fileId}/view',
            [PurchaseSupplierQuoteController::class, 'viewFile']
        );

        // Télécharger une pièce jointe.
        Route::get(
            '/{fileId}/download',
            [PurchaseSupplierQuoteController::class, 'downloadFile']
        ); 

        // Supprimer une pièce jointe sans supprimer le devis.
        Route::delete(
            '/{fileId}',
            [PurchaseSupplierQuoteController::class, 'destroyFile']
        );
    });

/*
|--------------------------------------------------------------------------
| Demandes d'achat
|--------------------------------------------------------------------------
|
| Ces routes doivent être déclarées avant les routes génériques
| susceptibles de capturer l'URL /documents/{document}.
|
*/

Route::prefix('{document}/purchase-request')
    ->group(function () {



   

        // Consulter la demande d'achat et ses articles
        Route::get(
            '/',
            [PurchaseRequestController::class, 'show']
        )->name('documents.purchase-request.show');

        // Modifier les informations générales de la demande
        Route::put(
            '/',
            [PurchaseRequestController::class, 'update']
        )->name('documents.purchase-request.update');

          Route::put(
            '/{purchaseRequest}',
            [PurchaseRequestController::class, 'update']
        )->name('documents.purchase-request.update');

        Route::patch(
            '/',
            [PurchaseRequestController::class, 'update']
        )->name('documents.purchase-request.patch');

        // Ajouter un article à la demande
        Route::post(
            '/items',
            [PurchaseRequestItemController::class, 'store']
        )->name('documents.purchase-request.items.store');

        // Modifier un article
        Route::put(
            '/items/{item}',
            [PurchaseRequestItemController::class, 'update']
        )->name('documents.purchase-request.items.update');

        Route::patch(
            '/items/{item}',
            [PurchaseRequestItemController::class, 'update']
        )->name('documents.purchase-request.items.patch');

        // Supprimer un article
        Route::delete(
            '/items/{item}',
            [PurchaseRequestItemController::class, 'destroy']
        )->name('documents.purchase-request.items.destroy');
    });




 /**
 * Confirme la transmission physique des justificatifs
 * d'une fiche de régularisation.
 *
 * Appelée automatiquement par le Workflow Service
 * lors de la signature du bénéficiaire.
 */
Route::post(
    '/{document}/regularization-receipts/confirm-physical-transmission',
    [
        RegularizationReceiptController::class,
        'confirmPhysicalTransmission',
    ]
)->whereNumber('document')
 ->name('documents.regularization-receipts.confirm-physical-transmission');

          Route::delete("/{document}/regularization-expenses/{item}", [
            RegularizationItemController::class,
            "deleteItem",
        ]);


        Route::patch("/{document}/mission", [
            MissionController::class,
            "update",
        ]);

        Route::get("/{document}/financial-summary", [
            MissionFinancialSummaryController::class,
            "show",
        ]);


        Route::get(
    '/{documentId}/purchase-request-approval-readiness',
    [PurchaseRequestApprovalReadinessController::class, 'show']
)->whereNumber('documentId');


/*
|--------------------------------------------------------------------------
| Catalogue des conditions de paiement
|--------------------------------------------------------------------------
*/

Route::prefix('payment-terms')->group(function () {

    Route::get('/', [
        PaymentTermController::class,
        'index',
    ]);

    Route::get('/{id}', [
        PaymentTermController::class,
        'show',
    ]);

    Route::post('/', [
        PaymentTermController::class,
        'store',
    ]);

    Route::put('/{id}', [
        PaymentTermController::class,
        'update',
    ]);

    Route::patch('/{id}/status', [
        PaymentTermController::class,
        'toggle',
    ]);
});



/*
|--------------------------------------------------------------------------
| Catalogue des triggers
|--------------------------------------------------------------------------
*/

Route::prefix('payment-triggers')->group(function () {

    Route::get('/', [
        PaymentTriggerController::class,
        'index',
    ]);

    Route::get('/{id}', [
        PaymentTriggerController::class,
        'show',
    ]);

    Route::post('/', [
        PaymentTriggerController::class,
        'store',
    ]);

    Route::put('/{id}', [
        PaymentTriggerController::class,
        'update',
    ]);

    Route::patch('/{id}/status', [
        PaymentTriggerController::class,
        'toggle',
    ]);
});


/*
|--------------------------------------------------------------------------
| Conditions de paiement des devis fournisseurs
|--------------------------------------------------------------------------
*/

Route::prefix('purchase-supplier-quotes/{quoteId}/payment-terms')
    ->group(function () {

        // Consulter les conditions du devis.
        Route::get(
            '/',
            [PurchaseSupplierQuotePaymentTermController::class, 'show']
        );

        // Utiliser une condition du catalogue.
        Route::post(
            '/catalog',
            [PurchaseSupplierQuotePaymentTermController::class, 'useCatalog']
        );

        // Définir des conditions personnalisées.
        Route::post(
            '/custom',
            [PurchaseSupplierQuotePaymentTermController::class, 'saveCustom']
        );

        // Supprimer les conditions du devis.
        Route::delete(
            '/',
            [PurchaseSupplierQuotePaymentTermController::class, 'destroy']
        );
    });
       

/*
|--------------------------------------------------------------------------
| Devis fournisseurs d'une demande d'achat
|--------------------------------------------------------------------------
*/

Route::prefix('purchase-requests/{purchaseRequestId}/quotes')
    ->group(function () {

     Route::post(
    '/{quoteId}/payment-term',
    [PurchaseSupplierQuoteController::class, 'assignPaymentTerm']
);

 Route::put(
            '/{quoteId}/payment-installments',
            [PurchaseSupplierQuoteController::class, 'updatePaymentInstallments']
        );


        // Récupérer tous les devis d'une demande d'achat.
        Route::get(
            '/',
            [PurchaseSupplierQuoteController::class, 'index']
        );

        // Ajouter un devis fournisseur.
        Route::post(
            '/',
            [PurchaseSupplierQuoteController::class, 'store']
        );

        // Consulter un devis particulier.
        Route::get(
            '/{quoteId}',
            [PurchaseSupplierQuoteController::class, 'show']
        );

        // Modifier un devis.
        Route::put(
            '/{quoteId}',
            [PurchaseSupplierQuoteController::class, 'update']
        );

        // Supprimer un devis.
        Route::delete(
            '/{quoteId}',
            [PurchaseSupplierQuoteController::class, 'destroy']
        );

        // Désigner le devis retenu.
        Route::put(
            '/{quoteId}/select',
            [PurchaseSupplierQuoteController::class, 'select']
        );
    });

        Route::post(
    '/purchase-requests/{purchaseRequestId}/status/recalculate',
    [PurchaseRequestStatusController::class, 'recalculate']
);




        Route::get(
    '/{document}/financial-report',
    [MissionFinancialReportController::class, 'show']
);

Route::get(
    '/{document}/financial-report/export',
    [MissionFinancialReportController::class, 'export']
);

      

     

        Route::get("/countByDepartment/{departmentId}", [
            DepartmentDocumentTypeController::class,
            "countByDepartment",
        ]);

        Route::prefix("missions")->group(function () {
            Route::post("/generate", [
                MissionDocumentController::class,
                "generate",
            ]);

  

            Route::get("/{mission}/generate-mission-letter", [
                MissionDocumentController::class,
                "generateMissionLetter",
            ]);

            Route::get("/{mission}/generate-mission-order", [
                MissionDocumentController::class,
                "generateMissionOrder",
            ]);

            Route::get("/{mission}/generate-regularization-sheet", [
                MissionDocumentController::class,
                "generateRegularizationSheet",
            ]);
        });

        Route::get("/{document}/mission-allowances", [
            MissionAllowanceController::class,
            "index",
        ]);

   

Route::post(
    '/{documentIdentifier}/mission-allowances',
    [MissionAllowanceController::class, 'store']
);

Route::post(
    '/mission-allowances/calculate',
    [MissionAllowanceController::class, 'calculate']
);


Route::put(
    '/{document}/mission-allowances/{missionAllowance}',
    [MissionAllowanceController::class, 'update']
);

Route::get(
    '/mission-allowance-types',
    [AllowanceTypeController::class, 'index']
);

        Route::get("mission-expenses/categories-limits", [
            MissionExpenseController::class,
            "categoriesLimits",
        ]);

        /**
         * 📌 AttachmentTypeController
         */
        Route::get("/attachment-types/{category}", [
            AttachmentTypeController::class,
            "index",
        ]);
        Route::get("/attachment-types/by-id/{attachmentType}", [
            AttachmentTypeController::class,
            "show",
        ]);

        Route::get("/get-attachment-types", [
            AttachmentTypeController::class,
            "get_attachment_types",
        ]);

        Route::post("/{documentId}/missing-attachment-types", [
            AttachmentTypeController::class,
            "missingForDocument",
        ]);

        Route::post("/{documentId}/missing-reference-types", [
            DocumentReferenceTypeController::class,
            "missingForDocument",
        ]);

        Route::post("/{documentId}/missing-signature-types", [
            DocumentSignatureController::class,
            "missingForDocument",
        ]);

        /**
         * 📌 LedgerCodeTypeController
         */
        Route::get("/ledger-code-types", [
            LedgerCodeTypeController::class,
            "index",
        ]);

        /**
         * 📌 AttachmentController
         */
        Route::post("{document}/attachments", [AttachmentController::class, "store"]);
        Route::put("{document}/attachments/{attachment}", [AttachmentController::class, "update"]);
        Route::post("/document-references", [DocumentReferenceController::class, "store"]);
        Route::put("/document-references/{documentReference}", [DocumentReferenceController::class, "update"]);

        /**
         * 📌 API Resources
         */
        Route::apiResource(
            "/attachment-type-categories",
            AttachmentTypeCategoryController::class
        );
        Route::apiResource("/documentTypes", DocumentTypeController::class);
        Route::apiResource("/folders", FolderController::class);

        // Documents CRUD
        Route::apiResource("/", DocumentController::class)->parameters([
            "" => "document",
        ]);
    });

/**
 * 📌 Public / hors middleware
 */

Route::get("/documents/{id}/download", [
    DocumentController::class,
    "download",
])->name("documents.download");

Route::get("/documents/{doc}/download-document", [
    DocumentController::class,
    "download_document",
])->name("documents.download_document");

// Génération de thumbnail
Route::get("documents/{document}/generate-thumbnail", [
    TestThumbnailController::class,
    "handle",
]);

// Affichage des pièces jointes
Route::get("documents/attachments/{attachment}", [
    AttachmentController::class,
    "show",
]);
Route::get("documents/main_attachment/{document}", [
    AttachmentController::class,
    "getMainAttachment",
]);

// Thumbnail direct
Route::get("documents/{document}/thumbnail", function (Document $document) {
    $file = $document->attachment->thumbnail->file;

    if (!$file) {
        return response()->json(["message" => "Thumbnail not found"], 404);
    }

    return response()->file(
        storage_path("app/public/thumbnails/" . $file->path)
    );
});
