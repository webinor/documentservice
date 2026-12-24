<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">

    <title>
        Bon de commande {{ $order->order_number ?: 'BC-' . $order->id }}
    </title>

    <style>

        @page {
            margin: 25px 35px 105px 35px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #222;
            line-height: 1.5;
        }

       /* =====================================================
   EN-TÊTE CAS
===================================================== */

.header {
    width: 100%;
    margin-bottom: 15px;
}

.header-table {
    width: 100%;
    border-collapse: collapse;
}

.header-table td {
    vertical-align: middle;
}

/* Bloc supérieur : logo + description */

.header-brand {
    width: 100%;
    padding-bottom: 12px;
}

.header-logo-cell {
    width: 145px;
    vertical-align: middle;
}

.header-logo {
    height: 65px;
    width: auto;
    display: block;
}

.header-description-cell {
    vertical-align: middle;
    /* padding-left: 12px; */
}

.header-description {
    font-size: 10px;
    /* font-weight: bold; */
    /* color: #1c3655; */
    line-height: 1.6;
    text-align: left;
}

/* Bloc inférieur : bon de commande + fournisseur */

.header-document {
    width: 100%;
    border-top: 1px solid #cbd2da;
    padding-top: 10px;
    text-align: center;
}

.document-title {
    font-size: 12px;
    font-weight: bold;
    color: #1c3655;
    text-transform: uppercase;
    text-align: center;
    text-decoration: underline
}

.document-reference {
    font-size: 10px;
    margin-top: 3px;
    text-align: center;
}

.supplier-header {
    margin-top: 5px;
    text-align: center;
    font-size: 9px;
    line-height: 1.5;
    color: #444;
}

.supplier-name {
    font-size: 10px;
    font-weight: bold;
    color: #1c3655;
    margin-bottom: 3px;
}

.supplier-info {
    font-size: 9px;
}

        /* =====================================================
           TITRES DES SECTIONS
        ===================================================== */

        .section-title {
            background: #1c3655;
            color: white;
            padding: 6px 8px;
            font-weight: bold;
            font-size: 10px;
            margin-top: 14px;
            margin-bottom: 8px;
        }

        /* =====================================================
           TABLEAU DES ARTICLES
        ===================================================== */

        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }

        .items-table th {
            background: #e9edf2;
            color: #1c3655;
            border: 1px solid #cbd2da;
            padding: 6px 5px;
            text-align: center;
            font-size: 9px;
        }

        .items-table td {
            border: 1px solid #d8dde3;
            padding: 3px 5px;
            font-size: 10px;
        }

        .text-left {
            text-align: left;
        }

        .text-center {
            text-align: center;
        }

        .text-right {
            text-align: right;
        }

        .no-data {
            text-align: center;
            padding: 10px;
            color: #777;
        }

        /* =====================================================
           RÉCAPITULATIF FINANCIER
        ===================================================== */

        .totals-container {
            width: 100%;
            margin-top: 12px;
        }

        .totals-table {
            width: 48%;
            margin-left: auto;
            border-collapse: collapse;
        }

        .totals-table td {
            padding: 6px 7px;
            border-bottom: 1px solid #ddd;
        }

        .totals-table .total {
            background: #1c3655;
            color: white;
            font-weight: bold;
            font-size: 12px;
        }

        /* =====================================================
           MONTANT EN LETTRES
        ===================================================== */

        .amount-words {
            margin-top: 12px;
            border: 1px solid #cbd2da;
            padding: 10px;
            background: #f7f9fb;
            text-align: justify;
        }

        /* =====================================================
           NOTE CONTRACTUELLE
        ===================================================== */

        .contract-note {
            margin-top: 12px;
            padding: 5px 10px;
            border: 1px solid #cbd2da;
            background: #f7f9fb;
            font-size: 9px;
            line-height: 1.6;
            text-align: justify;
        }

        .contract-note-title {
            color: #1c3655;
            font-weight: bold;
            margin-bottom: 2px;
        }

        /* =====================================================
           ÉCHÉANCIER
        ===================================================== */

        .payment-table {
            width: 100%;
            border-collapse: collapse;
        }

        .payment-table th,
        .payment-table td {
            border: 1px solid #d8dde3;
            padding: 6px;
        }

        .payment-table th {
            background: #e9edf2;
            color: #1c3655;
            font-size: 9px;
        }

        .payment-table td {
            font-size: 10px;
        }

        /* =====================================================
           NOTES
        ===================================================== */

        .notes {
            border: 1px solid #ddd;
            padding: 9px;
            min-height: 35px;
        }

        /* =====================================================
           SIGNATURE
        ===================================================== */

        /* .signature-table {
            width: 100%;
            margin-top: 35px;
            border-collapse: collapse;
        }

        .signature-table td {
            width: 100%;
            text-align: center;
            vertical-align: top;
            height: 90px;
        }

        .signature-title {
            font-weight: bold;
            color: #1c3655;
            text-decoration: underline;
        }

        .signature-space {
            margin-top: 55px;
            border-top: 1px solid #aaa;
            width: 75%;
            margin-left: auto;
            margin-right: auto;
        } */

        /* =====================================================
   SIGNATURE DU DIRECTEUR DES OPÉRATIONS
===================================================== */

.signature-table {
    width: 100%;
    margin-top: 25px;
    border-collapse: collapse;
}

.signature-table td {
    width: 100%;
    text-align: center;
    vertical-align: top;
    height: 130px;
}

.signature-title {
    font-weight: bold;
    color: #1c3655;
    text-decoration: underline;
    margin-bottom: 5px;
}

.signature-image {
    display: block;
    height: 65px;
    width: auto;
    max-width: 180px;
    margin: 0 auto;
}

.signature-name {
    font-weight: bold;
    font-size: 10px;
    color: #1c3655;
    margin-top: 2px;
}

        /* =====================================================
           PIED DE PAGE CAS
        ===================================================== */

        .footer-info-fixed {
            position: fixed;
            bottom: 25px;
            left: 0;
            width: 100%;
            font-size: 7px;
            border-collapse: collapse;
            z-index: 1000;
        }

        .footer-info-fixed td {
            vertical-align: middle;
        }

        .footer-certificate {
            width: 17%;
            border: 1px solid #000;
            padding: 5px;
            font-weight: bold;
            text-align: center;
        }

        .footer-company {
            width: 83%;
            padding: 5px;
            text-align: center;
            line-height: 1.5;
        }

        /* =====================================================
           FILIGRANE BROUILLON
        ===================================================== */

        .draft-watermark {
            position: fixed;
            top: 35%;
            left: 10%;
            width: 80%;
            text-align: center;
            font-size: 70px;
            font-weight: bold;
            color: rgba(180, 0, 0, 0.13);
            transform: rotate(-15deg);
            z-index: -1000;
            letter-spacing: 8px;
        }

    </style>
</head>

<body>

@php

    /*
    |--------------------------------------------------------------------------
    | NORMALISATION DU FOURNISSEUR
    |--------------------------------------------------------------------------
    */

    $supplierData = is_array($supplier)
        ? $supplier
        : (is_object($supplier) ? (array) $supplier : []);

    $primaryContact = $supplierData['primary_contact']
        ?? $supplierData['primaryContact']
        ?? null;

    if (!$primaryContact && !empty($supplierData['contacts'])) {

        foreach ($supplierData['contacts'] as $contact) {

            $contactData = is_array($contact)
                ? $contact
                : (is_object($contact) ? (array) $contact : []);

            if (!empty($contactData['is_primary'])) {
                $primaryContact = $contact;
                break;
            }
        }
    }

    $primaryContactData = is_array($primaryContact)
        ? $primaryContact
        : (is_object($primaryContact) ? (array) $primaryContact : []);

    /*
    |--------------------------------------------------------------------------
    | COORDONNÉES DU FOURNISSEUR
    |--------------------------------------------------------------------------
    */

    $supplierName = $supplierData['name'] ?? '-';

    $supplierAddress = $supplierData['address'] ?? null;

    $supplierCity = $supplierData['city'] ?? null;

    $supplierRegion = $supplierData['region'] ?? null;

    $supplierPostalCode = $supplierData['postal_code']
        ?? $supplierData['po_box']
        ?? $supplierData['bp']
        ?? null;

    $supplierNiu = $supplierData['niu'] ?? null;

    $supplierRccm = $supplierData['rccm'] ?? null;

    $supplierPhone = $primaryContactData['phone']
        ?? $primaryContactData['mobile']
        ?? $supplierData['phone']
        ?? null;

    $supplierEmail = $primaryContactData['email']
        ?? $supplierData['email']
        ?? null;

    $supplierContactName = $primaryContactData['name']
        ?? $primaryContactData['full_name']
        ?? null;

    /*
    |--------------------------------------------------------------------------
    | NUMÉRO DU BON DE COMMANDE
    |--------------------------------------------------------------------------
    */

    $rawOrderNumber = (string) ($order->order_number ?: $order->id);

    $numericOrderNumber = preg_replace('/\D/', '', $rawOrderNumber);

    $formattedOrderNumber = str_pad(
        $numericOrderNumber,
        4,
        '0',
        STR_PAD_LEFT
    );

    $orderDate = $order->order_date
        ? \Carbon\Carbon::parse($order->order_date)->format('d/m/Y')
        : '-';

    /*
    |--------------------------------------------------------------------------
    | FORMATAGE DES MONTANTS
    |--------------------------------------------------------------------------
    */

    $formatAmount = function ($value) {

        $number = (float) $value;

        if (abs($number - round($number)) < 0.000001) {

            return number_format(
                round($number),
                0,
                ',',
                ' '
            );
        }

        return number_format(
            $number,
            2,
            ',',
            ' '
        );
    };

@endphp


{{-- =========================================================
     FILIGRANE BROUILLON
========================================================= --}}

@if($order->status === 'DRAFT')

    <div class="draft-watermark">
        BROUILLON
    </div>

@endif


{{-- =========================================================
     EN-TÊTE CAS ET FOURNISSEUR
========================================================= --}}

{{-- =========================================================
     EN-TÊTE CAS
========================================================= --}}

<div class="header">

    {{-- BLOC SUPÉRIEUR : LOGO ET ACTIVITÉS CAS --}}

    <table class="header-table">

        <tr>

            <td class="header-logo-cell">

                @if(!empty($logoPath))

                    <img
                        src="{{ $logoPath }}"
                        class="header-logo"
                        alt="Logo CAS"
                    >

                @else

                    <div class="company-name">
                        CAS
                    </div>

                @endif

            </td>

            <td class="header-description-cell">

                {{-- <div class="header-description"> --}}
                    ASSISTANCE AUX PERSONNES - TRANSPORTS MEDICALISES - EVACUATIONS SANITAIRES
                {{-- </div> --}}

            </td>

        </tr>

    </table>


    {{-- BLOC INFÉRIEUR : DOCUMENT ET FOURNISSEUR --}}

    <div class="header-document">

        <div class="document-title">
            BON DE COMMANDE
        </div>

        {{-- <div class="document-reference">

            <strong>
                BDC N&deg;{{ $formattedOrderNumber }}
                DU {{ $orderDate }} -IT
            </strong>

        </div> --}}


        {{-- INFORMATIONS DU FOURNISSEUR --}}

        <div class="supplier-header">

            <div class="supplier-name">
                {{ $supplierName }}
            </div>

            @if($supplierContactName)

                <div class="supplier-info">
                    {{ $supplierContactName }}
                </div>

            @endif

            @if($supplierAddress)

                <div class="supplier-info">
                    {{ $supplierAddress }}, {{ $supplierCity }}
                </div>

            @endif

            @if($supplierPostalCode)

                <div class="supplier-info">
                    BP : {{ $supplierPostalCode }}
                </div>

            @endif

            {{-- @if($supplierCity || $supplierRegion)

                <div class="supplier-info">

                    {{ $supplierCity }}

                    @if($supplierRegion)
                        , {{ $supplierRegion }}
                    @endif

                </div>

            @endif --}}

            @if($supplierPhone)

                <div class="supplier-info">
                    TÉL : {{ $supplierPhone }}
                </div>

            @endif

            @if($supplierEmail)

                <div class="supplier-info">
                    EMAIL : {{ $supplierEmail }}
                </div>

            @endif

            @if($supplierNiu)

                <div class="supplier-info">
                    NIU : {{ $supplierNiu }}
                </div>

            @endif

            @if($supplierRccm)

                <div class="supplier-info">
                    RCCM : {{ $supplierRccm }}
                </div>

            @endif

        </div>

    </div>

</div>

{{-- <p style="text-align: center;font-weight: bold;">
    BDC N°0014 DU 23/12/2026 -IT
</p> --}}
 <div class="document-reference">

            <strong>
                BDC N&deg;{{ $formattedOrderNumber }} DU {{ $orderDate }} -IT
            </strong>

        </div>
{{-- =========================================================
     DÉTAIL DES ARTICLES COMMANDÉS
========================================================= --}}

<table class="items-table">

    <thead>

        <tr>
            <th width="6%">N°</th>
            <th width="42%">DÉSIGNATION</th>
            <th width="13%">QUANTITÉ</th>
            <th width="18%">PRIX UNITAIRE</th>
            <th width="21%">MONTANT HT</th>
        </tr>

    </thead>

    <tbody>

        @foreach($items as $index => $item)

            <tr>

                <td class="text-center">
                    {{ $index + 1 }}
                </td>

                <td class="text-left">
                    {{ $item->designation }}
                </td>

                <td class="text-center">
                    {{ $formatAmount($item->quantity) }}
                </td>

                <td class="text-right">
                    {{ $formatAmount($item->unit_price) }}
                </td>

                <td class="text-right">
                    {{ $formatAmount($item->total_ht) }}
                </td>

            </tr>

        @endforeach

        @if($items->isEmpty())

            <tr>
                <td colspan="5" class="no-data">
                    Aucun article enregistré.
                </td>
            </tr>

        @endif

    </tbody>

</table>


{{-- =========================================================
     RÉCAPITULATIF FINANCIER
========================================================= --}}

<table class="totals-table">

    @if((float) $exciseRate > 0 || (float) $exciseAmount > 0)

        <tr>
            <td>
                Droits d'accises ({{ $formatAmount($exciseRate) }} %)
            </td>
            <td class="text-right">
                {{ $formatAmount($exciseAmount) }}
            </td>
        </tr>

    @endif

    <tr>
        <td>Montant HT</td>
        <td class="text-right">
            {{ $formatAmount($subtotal) }}
        </td>
    </tr>

    @if((float) $vatRate > 0 || (float) $vatAmount > 0)

        <tr>
            <td>TVA ({{ $formatAmount($vatRate) }} %)</td>
            <td class="text-right">
                {{ $formatAmount($vatAmount) }}
            </td>
        </tr>

    @endif

    <tr class="total">
        <td>MONTANT TTC</td>
        <td class="text-right">
            {{ $formatAmount($totalTtc) }} {{ $currency }}
        </td>
    </tr>

</table>


{{-- =========================================================
     MONTANT EN LETTRES
========================================================= --}}

<div class="amount-words">

    Arrêté le présent bon de commande à la somme de :

    <strong>
        {{ $amountInWords }}.
    </strong>

</div>


{{-- =========================================================
     NOTE CONTRACTUELLE
========================================================= --}}

<div class="contract-note">

    <div class="contract-note-title">
        NB — CONDITIONS DE FACTURATION ET DE RÈGLEMENT
    </div>

    Votre facture définitive doit comporter le numéro du présent
    bon de commande (  <strong> {{ $numericOrderNumber }}</strong> ) et être déposée avec une copie de la commande
    ainsi qu'un bon de livraison signé par Cameroun Assistance
    Sanitaire (CAS).

    <br>

    <strong>Modalités de règlement :</strong>

    @foreach($paymentSchedules as $index => $schedule)

        @if($index > 0)
            {{ $index === $paymentSchedules->count() - 1 ? ' et ' : ', ' }}
        @endif

        {{ $formatAmount($schedule->percentage) }} %

        {{ $schedule->label ?: 'Échéance ' . $schedule->sequence }}

    @endforeach

</div>


{{-- =========================================================
     ÉCHÉANCIER DE PAIEMENT
========================================================= --}}

@if($paymentSchedules->isNotEmpty() && false)

    <div class="section-title">
        ÉCHÉANCIER DE PAIEMENT
    </div>

    <table class="payment-table">

        <thead>
            <tr>
                <th width="10%">N°</th>
                <th width="45%">Échéance</th>
                <th width="20%">Pourcentage</th>
                <th width="25%">Montant TTC</th>
            </tr>
        </thead>

        <tbody>

            @foreach($paymentSchedules as $schedule)

                <tr>

                    <td class="text-center">
                        {{ $schedule->sequence }}
                    </td>

                    <td>
                        {{ $schedule->label ?: '-' }}
                    </td>

                    <td class="text-right">
                        {{ $formatAmount($schedule->percentage) }} %
                    </td>

                    <td class="text-right">
                        {{ $formatAmount($schedule->amount) }}
                        {{ $currency }}
                    </td>

                </tr>

            @endforeach

        </tbody>

    </table>

@endif


{{-- =========================================================
     INSTRUCTIONS / OBSERVATIONS
========================================================= --}}

@if($order->notes)

    <div class="section-title">
        INSTRUCTIONS / OBSERVATIONS
    </div>

    <div class="notes">
        {{ $order->notes }}
    </div>

@endif


{{-- =========================================================
     SIGNATURE
========================================================= --}}

{{-- <table class="signature-table">

    <tr>

        <td>

            <div class="signature-title">
                La Direction
            </div>

            <div class="signature-space"></div>

        </td>

    </tr>

</table> --}}

{{-- =========================================================
     SIGNATURE DU DIRECTEUR DES OPÉRATIONS
========================================================= --}}

<table class="signature-table">

    <tr>

        <td>

            <div class="signature-title">
                La Direction
            </div>

            @if(!empty($signatoryUrl))

                <img
                    src="{{ $signatoryUrl }}"
                    class="signature-image"
                    alt="Signature du Directeur des opérations"
                >

            @else

                <div style="height: 65px;"></div>

            @endif

            <div class="signature-name">
                {{ $signatoryName ?? '' }}
            </div>

        </td>

    </tr>

</table>


{{-- =========================================================
     PIED DE PAGE OFFICIEL CAS
========================================================= --}}

<table class="footer-info-fixed">

    <tr>

       

        <td class="footer-company">

            BP : 2265 DOUALA CAMEROUN, 645 RUE BERTAUT BALI

            <br>

            Tél. H24 : (237) 233 42 14 14 • 233 42 15 15 •
            233 42 20 20 • 233 42 48 91 • 233 43 91 91

            <br>

            Fax : (237) 233 42 00 79 • 233 43 30 30 •
            Email : administration@cas-assistance.com •
            commercial@cas-asistance.com

            <br>

            www.cas-assistance.com

            <br>

            S.A. au capital de <strong>100 000 000 FCFA</strong>
            – RC/DLA/1987/B/04790 – N° Empl.5613301 A –
            NIU : M128800000469U

            <br>

            Autorisation Arrêté Ministériel N°
            <strong>1982/A/MINSANTE/SG/DOSTS/SDSSP</strong>
            du 07 juin 2010

        </td>

    </tr>

</table>

</body>
</html>