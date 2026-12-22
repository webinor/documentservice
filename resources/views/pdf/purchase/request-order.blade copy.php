<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">

    <title>Bon de commande {{ $order->order_number }}</title>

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

        .header {
            width: 100%;
            border-bottom: 2px solid #1c3655;
            padding-bottom: 12px;
            margin-bottom: 18px;
        }

        .header-table {
            width: 100%;
        }

        .logo {
            max-width: 110px;
            max-height: 65px;
        }

        .company-name {
            font-size: 17px;
            font-weight: bold;
            color: #1c3655;
        }

        .company-info {
            font-size: 8px;
            color: #666;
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
            margin-top: 5px;
        }

        .section-title {
            background: #1c3655;
            color: white;
            padding: 6px 8px;
            font-weight: bold;
            font-size: 10px;
            margin-top: 14px;
            margin-bottom: 8px;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
        }

        .info-table td {
            width: 50%;
            padding: 5px 7px;
            vertical-align: top;
        }

        .label {
            color: #777;
            font-size: 8px;
            text-transform: uppercase;
        }

        .value {
            font-weight: bold;
            font-size: 10px;
        }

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
            font-size: 9px;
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

        .amount-words {
            margin-top: 12px;
            border: 1px solid #cbd2da;
            padding: 10px;
            background: #f7f9fb;
        }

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
        }

        .notes {
            border: 1px solid #ddd;
            padding: 9px;
            min-height: 35px;
        }

        .signature-table {
            width: 100%;
            margin-top: 35px;
        }

        .signature-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            height: 90px;
        }

        .signature-title {
            font-weight: bold;
            color: #1c3655;
        }

        .signature-space {
            margin-top: 55px;
            border-top: 1px solid #aaa;
            width: 75%;
            margin-left: auto;
            margin-right: auto;
        }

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

        .no-data {
            text-align: center;
            padding: 10px;
            color: #777;
        }

        .supplier-header {
    margin-top: 12px;
    text-align: right;
    font-size: 9px;
    line-height: 1.6;
}

.supplier-header-title {
    color: #1c3655;
    font-weight: bold;
    font-size: 9px;
    border-bottom: 1px solid #cbd2da;
    padding-bottom: 3px;
    margin-bottom: 4px;
}
    </style>
</head>

<body>

    {{-- EN-TÊTE --}}
    <div class="header">
        <table class="header-table">
            <tr>
                <td width="45%">
                    @if($logoPath)
                        <img src="{{ $logoPath }}" class="logo">
                    @else
                        <div class="company-name">CAS</div>
                    @endif

                    <div class="company-info">
                        Cameroun Assistance Sanitaire
                    </div>
                </td>

                {{-- <td width="55%">
                    <div class="document-title">
                        BON DE COMMANDE
                    </div>

                    <div class="document-reference">
                        <strong>Référence :</strong>
                        {{ $order->order_number ?: 'BC-' . $order->id }}
                        <br>

                        <strong>Date :</strong>
                        {{ $order->order_date
                            ? $order->order_date->format('d/m/Y')
                            : '-' }}
                    </div>
                </td> --}}

                <td width="55%" style="vertical-align: top;">
    <div class="document-title">
        BON DE COMMANDE
    </div>

    <div class="document-reference">
        <strong>Référence :</strong>
        {{ $order->order_number ?: 'BC-' . $order->id }}
        <br>

        <strong>Date :</strong>
        {{ $order->order_date
            ? $order->order_date->format('d/m/Y')
            : '-' }}
    </div>

    <div class="supplier-header">
        <div class="supplier-header-title">FOURNISSEUR / PRESTATAIRE</div>

        <div><strong>{{ $order->supplier_name ?: '-' }}</strong></div>

        <div>
            <strong>Identifiant :</strong>
            {{ $order->supplier_id ?: '-' }}
        </div>

        <div>
            <strong>Référence :</strong>
            {{ $order->supplier_reference ?: '-' }}
        </div>

        <div>
            <strong>Livraison prévue :</strong>
            {{ $order->expected_delivery_date
                ? $order->expected_delivery_date->format('d/m/Y')
                : '-' }}
        </div>
    </div>
</td>

            </tr>
        </table>
    </div>


    {{-- INFORMATIONS FOURNISSEUR --}}
    <div class="section-title">
        FOURNISSEUR / PRESTATAIRE
    </div>

    <table class="info-table">
        <tr>
            <td>
                <div class="label">Nom du fournisseur</div>
                <div class="value">
                    {{ $order->supplier_name ?: '-' }}
                </div>
            </td>

            <td>
                <div class="label">Identifiant fournisseur</div>
                <div class="value">
                    {{ $order->supplier_id ?: '-' }}
                </div>
            </td>
        </tr>

        <tr>
            <td>
                <div class="label">Référence fournisseur</div>
                <div class="value">
                    {{ $order->supplier_reference ?: '-' }}
                </div>
            </td>

            <td>
                <div class="label">Date de livraison prévue</div>
                <div class="value">
                    {{ $order->expected_delivery_date
                        ? $order->expected_delivery_date->format('d/m/Y')
                        : '-' }}
                </div>
            </td>
        </tr>
    </table>


    {{-- ARTICLES --}}
    <div class="section-title">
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
                        {{ number_format((float) $item->quantity, 3, ',', ' ') }}
                    </td>

                    <td class="text-right">
                        {{ number_format((float) $item->unit_price, 2, ',', ' ') }}
                    </td>

                    <td class="text-right">
                        {{ number_format((float) $item->total_amount, 2, ',', ' ') }}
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


    {{-- RÉCAPITULATIF FINANCIER --}}
    <div class="section-title">
        RÉCAPITULATIF FINANCIER
    </div>

    <table class="totals-table">
        <tr>
            <td>Montant HT</td>
            <td class="text-right">
                {{ number_format($subtotal, 2, ',', ' ') }}
            </td>
        </tr>

        <tr>
            <td>Remise</td>
            <td class="text-right">
                - {{ number_format($discount, 2, ',', ' ') }}
            </td>
        </tr>

        <tr>
            <td>Base taxable</td>
            <td class="text-right">
                {{ number_format($taxableAmount, 2, ',', ' ') }}
            </td>
        </tr>

        <tr>
            <td>
                Droits d'accises ({{ number_format($exciseRate, 2, ',', ' ') }} %)
            </td>
            <td class="text-right">
                {{ number_format($exciseAmount, 2, ',', ' ') }}
            </td>
        </tr>

        <tr>
            <td>
                TVA ({{ number_format($vatRate, 2, ',', ' ') }} %)
            </td>
            <td class="text-right">
                {{ number_format($vatAmount, 2, ',', ' ') }}
            </td>
        </tr>

        <tr>
            <td>Frais de livraison</td>
            <td class="text-right">
                {{ number_format($shipping, 2, ',', ' ') }}
            </td>
        </tr>

        <tr class="total">
            <td>MONTANT TOTAL TTC</td>
            <td class="text-right">
                {{ number_format($totalTtc, 2, ',', ' ') }}
                {{ $currency }}
            </td>
        </tr>
    </table>


    {{-- MONTANT EN LETTRES --}}
    <div class="amount-words">
        <strong>Arrêté le présent bon de commande à la somme de :</strong>
        <br>
        {{ $amountInWords }}.
    </div>


    {{-- MODALITÉS DE PAIEMENT --}}
    {{-- <div class="section-title">
        MODALITÉS DE RÈGLEMENT
    </div>

    <table class="info-table">
        <tr>
            <td>
                <div class="label">Mode de règlement</div>
                <div class="value">
                    {{ $order->payment_mode_snapshot
                        ?: $order->payment_mode
                        ?: '-' }}
                </div>
            </td>

            <td>
                <div class="label">Condition de paiement</div>
                <div class="value">
                    {{ $order->payment_term_name_snapshot ?: '-' }}
                </div>
            </td>
        </tr>

        @if($order->payment_term_description_snapshot)
            <tr>
                <td colspan="2">
                    <div class="label">Description</div>
                    <div>
                        {{ $order->payment_term_description_snapshot }}
                    </div>
                </td>
            </tr>
        @endif
    </table> --}}


    {{-- ÉCHÉANCIER --}}
    @if($paymentSchedules->isNotEmpty())
        <div class="section-title">
            ÉCHÉANCIER DE PAIEMENT
        </div>

        <table class="payment-table">
            <thead>
                <tr>
                    <th>N°</th>
                    <th>Échéance</th>
                    <th>Déclencheur</th>
                    <th>Pourcentage</th>
                    <th>Montant HT</th>
                    <th>Date prévue</th>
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

                        <td>
                            {{ $schedule->trigger_type ?: '-' }}
                        </td>

                        <td class="text-right">
                            {{ number_format((float) $schedule->percentage, 2, ',', ' ') }} %
                        </td>

                        <td class="text-right">
                            {{ number_format((float) $schedule->amount, 2, ',', ' ') }}
                            {{ $currency }}
                        </td>

                        <td class="text-center">
                            {{ $schedule->due_date
                                ? $schedule->due_date->format('d/m/Y')
                                : '-' }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif


    {{-- NOTES --}}
    @if($order->notes)
        <div class="section-title">
            INSTRUCTIONS / OBSERVATIONS
        </div>

        <div class="notes">
            {{ $order->notes }}
        </div>
    @endif


    {{-- SIGNATURES --}}
    <table class="signature-table">
        <tr>
            <td>
                <div class="signature-title">
                    LE FOURNISSEUR
                </div>

                <div class="signature-space"></div>

                <span class="muted">Nom, signature et cachet</span>
            </td>

            <td>
                <div class="signature-title">
                    POUR CAS
                </div>

                <div class="signature-space"></div>

                <span class="muted">Nom, signature et cachet</span>
            </td>
        </tr>
    </table>


    {{-- PIED DE PAGE --}}
    <div class="footer">
        CAMEROUN ASSISTANCE SANITAIRE
        &nbsp; | &nbsp;
        BON DE COMMANDE :
        {{ $order->order_number ?: 'BC-' . $order->id }}
        &nbsp; | &nbsp;
        Document généré électroniquement
    </div>

</body>
</html>