<?php

return [
    'tax' => [
     

          /*
         * Taux d'accise actuellement configuré.
         */
        'excise_duty_rate' => env(
            'PURCHASE_EXCISE_DUTY_RATE',
            2.0000
        ),

        /*
         * Taux de TVA standard.
         * Le taux effectif est déterminé par le régime fiscal
         * du fournisseur récupéré depuis le Supplier Service.
         */
        'vat_rate' => env(
            'PURCHASE_VAT_RATE',
            19.2500
        ),
    ],

      'pdf' => [
        'currency' => 'FCFA',
        'logo' => 'assets/img/LOGO_CAMEROUN_ASSIST.png',
    ],
];