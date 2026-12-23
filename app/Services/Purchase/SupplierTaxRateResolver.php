<?php

namespace App\Services\Purchase;

use InvalidArgumentException;

class SupplierTaxRateResolver
{
    /**
     * Détermine le taux de TVA selon le régime fiscal du fournisseur.
     *
     * STANDARD    : TVA 19.25 %
     * NON_SUBJECT : TVA 0 %
     * EXEMPT      : TVA 0 %
     */
    public function resolveVatRate(array $supplier)
    {
        $taxRegime = strtoupper(
            trim((string) ($supplier['tax_regime'] ?? ''))
        );

        switch ($taxRegime) {
            case 'STANDARD':
                return '19.2500';

            case 'NON_SUBJECT':
            case 'EXEMPT':
                return '0.0000';

            default:
                throw new InvalidArgumentException(
                    'Le régime fiscal du fournisseur est absent ou invalide.'
                );
        }
    }

    /**
     * Vérifie que le fournisseur peut faire l'objet d'un BC.
     */
    public function assertSupplierIsActive(array $supplier)
    {
        $status = strtoupper(
            trim((string) ($supplier['status'] ?? ''))
        );

        if ($status !== 'ACTIVE') {
            throw new InvalidArgumentException(
                'Impossible de créer le bon de commande : le fournisseur est inactif.'
            );
        }

        if (empty($supplier['id'])) {
            throw new InvalidArgumentException(
                'Les informations du fournisseur sont invalides.'
            );
        }
    }
}