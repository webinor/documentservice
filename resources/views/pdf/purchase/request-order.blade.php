<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">

    <title>
        Bon de commande {{ $order->order_number ?: 'BC-' . $order->id }}
    </title>

    <style>
        @page {
            margin: 25px 35px 45px 35px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #222;
            line-height: 1.5;
        }

        /* =====================================================
           EN-TÊTE
        ===================================================== */

        .header {
            width: 100%;
            border-bottom: 2px solid #1c3655;
            padding-bottom: 12px;
            margin-bottom: 5px;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
        }

        .header-table td {
            vertical-align: top;
        }

        .logo {
            max-width: 180px;
            min-width: 180px;
        }

        .company-name {
            font-size: 30px;
            font-weight: bold;
            color: #1c3655;
        }

        .document-title {
            text-align: right;
            font-size: 20px;
            font-weight: bold;
            color: #1c3655;
        }

        .document-reference {
            text-align: right;
            font-size: 10px;
            margin-top: 3px;
        }

        .supplier-header {
            margin-top: 3px;
            text-align: right;
            font-size: 9px;
            line-height: 1.5;
            color: #444;
        }

        .supplier-name {
            font-size: 11px;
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
            padding: 8px 5px;
            text-align: center;
            font-size: 9px;
        }

        .items-table td {
            border: 1px solid #d8dde3;
            padding: 7px 5px;
            font-size: 11px;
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
            padding: 9px 10px;
            border: 1px solid #cbd2da;
            background: #f7f9fb;
            font-size: 9px;
            line-height: 1.6;
            text-align: justify;
        }

        .contract-note-title {
            color: #1c3655;
            font-weight: bold;
            margin-bottom: 4px;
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

        .signature-table {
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
        }

        /* =====================================================
           PIED DE PAGE
        ===================================================== */

        .footer {
            position: fixed;
            bottom: -28px;
            left: 0;
            right: 0;
            border-top: 1px solid #ccc;
            padding-top: 5px;
            font-size: 8px;
            color: #777;
            text-align: center;
        }

        .muted {
            color: #777;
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
    |
    | SupplierServiceClient peut retourner un tableau ou un objet.
    | On normalise les informations pour faciliter leur utilisation.
    |
    */

    $supplierData = is_array($supplier)
        ? $supplier
        : (is_object($supplier) ? (array) $supplier : []);

    /*
    |--------------------------------------------------------------------------
    | CONTACT PRINCIPAL
    |--------------------------------------------------------------------------
    |
    | On privilégie primary_contact / primaryContact.
    | Si la relation n'est pas directement fournie, on recherche
    | un contact marqué is_primary dans contacts.
    |
    */

    $primaryContact = $supplierData['primary_contact']
        ?? $supplierData['primaryContact']
        ?? null;

    if (!$primaryContact && !empty($supplierData['contacts'])) {

        $contacts = $supplierData['contacts'];

        foreach ($contacts as $contact) {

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

    $supplierCountry = $supplierData['country'] ?? null;

    $supplierPostalCode = $supplierData['postal_code']
        ?? $supplierData['po_box']
        ?? $supplierData['bp']
        ?? null;

    $supplierNiu = $supplierData['niu'] ?? null;

    $supplierRccm = $supplierData['rccm'] ?? null;

    /*
     * Les coordonnées du contact principal sont prioritaires.
     * Les coordonnées générales du fournisseur servent de secours.
     */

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
    |
    | Format demandé par le client :
    | BDC N°0022 DU 26/08/2025 -IT
    |
    | On conserve les chiffres du numéro existant et on complète
    | avec des zéros à gauche si nécessaire.
    |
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
    |
    | 1 315 000,00 devient 1 315 000.
    | 253 137,50 reste 253 137,50.
    |
    | Aucun recalcul fiscal n'est effectué ici.
    |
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
     EN-TÊTE DU BON DE COMMANDE
========================================================= --}}

<div class="header">

    <table class="header-table">

        <tr>

            {{-- LOGO CAS --}}

            <td width="45%">

                @if($logoPath)

                    <img src="{{ $logoPath }}" class="logo">

                @else

                    <div class="company-name">
                        CAS
                    </div>

                @endif

            </td>


            {{-- RÉFÉRENCE ET FOURNISSEUR --}}

            <td width="55%">

                <div class="document-title">
                    BON DE COMMANDE
                </div>

                <div class="document-reference">

                    <strong>
                        BDC N&deg;{{ $formattedOrderNumber }}
                        DU {{ $orderDate }} -IT
                    </strong>

                </div>


                {{-- INFORMATIONS DU PRESTATAIRE --}}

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
                            {{ $supplierAddress }}
                        </div>

                    @endif

                    @if($supplierPostalCode)

                        <div class="supplier-info">
                            BP : {{ $supplierPostalCode }}
                        </div>

                    @endif

                    @if($supplierCity || $supplierRegion)

                        <div class="supplier-info">

                            {{ $supplierCity }}

                            @if($supplierRegion)
                                , {{ $supplierRegion }}
                            @endif

                        </div>

                    @endif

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

            </td>

        </tr>

    </table>

</div>


{{-- =========================================================
     DÉTAIL DES ARTICLES COMMANDÉS
========================================================= --}}

<div class="section-title" style="display: none;">
    DÉTAIL DES ARTICLES COMMANDÉS
</div>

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
     Les montants fiscaux sont exclusivement issus des snapshots.
========================================================= --}}

<div class="section-title" style="display: none;">
    RÉCAPITULATIF FINANCIER
</div>

<table class="totals-table">


    {{-- DROITS D'ACCISES --}}

    @if((float) $exciseRate > 0 || (float) $exciseAmount > 0)

        <tr>

            <td>
                Droits d'accises
                ({{ $formatAmount($exciseRate) }} %)
            </td>

            <td class="text-right">
                {{ $formatAmount($exciseAmount) }}
            </td>

        </tr>

    @endif


    {{-- MONTANT HT --}}

    <tr>

        <td>
            Montant HT
        </td>

        <td class="text-right">
            {{ $formatAmount($subtotal) }}
        </td>

    </tr>


    {{-- TVA
         La ligne est simplement masquée lorsque les snapshots
         indiquent un taux et un montant nuls.
         Aucun texte "TVA non applicable" n'est affiché.
    --}}

    @if((float) $vatRate > 0 || (float) $vatAmount > 0)

        <tr>

            <td>
                TVA ({{ $formatAmount($vatRate) }} %)
            </td>

            <td class="text-right">
                {{ $formatAmount($vatAmount) }}
            </td>

        </tr>

    @endif


    {{-- MONTANT TTC --}}

    <tr class="total">

        <td>
            MONTANT TTC
        </td>

        <td class="text-right">
            {{ $formatAmount($totalTtc) }}
            {{ $currency }}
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
     NOTE CONTRACTUELLE DU CLIENT
========================================================= --}}

<div class="contract-note">

    <div class="contract-note-title">
        IMPORTANT — CONDITIONS DE FACTURATION ET DE RÈGLEMENT
    </div>

    Votre facture définitive doit comporter le numéro du présent
    bon de commande et être déposée avec une copie de la commande
    ainsi qu'un bon de livraison signé par Cameroun Assistance Sanitaire (CAS).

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
     MODALITÉS DE PAIEMENT COMPLÉMENTAIRES
========================================================= --}}

{{--
<div class="section-title">
    MODALITÉS DE RÈGLEMENT
</div>

<table class="info-table">

    <tr>

        <td>

            <div class="label">
                Mode de règlement
            </div>

            <div class="value">
                {{ $order->payment_mode_snapshot
                    ?: $order->payment_mode
                    ?: '-' }}
            </div>

        </td>

        <td>

            <div class="label">
                Condition de paiement
            </div>

            <div class="value">
                {{ $order->payment_term_name_snapshot ?: '-' }}
            </div>

        </td>

    </tr>

    @if($order->payment_term_description_snapshot)

        <tr>

            <td colspan="2">

                <div class="label">
                    Description
                </div>

                <div>
                    {{ $order->payment_term_description_snapshot }}
                </div>

            </td>

        </tr>

    @endif

</table>
--}}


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

                <th width="10%">
                    N°
                </th>

                <th width="45%">
                    Échéance
                </th>

                <th width="20%">
                    Pourcentage
                </th>

                <th width="25%">
                    Montant TTC
                </th>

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

<table class="signature-table">

    <tr>

        <td>

            <div class="signature-title">
                La Direction
            </div>

            <div class="signature-space"></div>

        </td>

    </tr>

</table>


{{-- =========================================================
     PIED DE PAGE
========================================================= --}}

<div class="footer">

    CAMEROUN ASSISTANCE SANITAIRE

    &nbsp; | &nbsp;

    BON DE COMMANDE :

    BDC N&deg;{{ $formattedOrderNumber }}

    &nbsp; | &nbsp;

    Document généré électroniquement

</div>

</body>
</html>