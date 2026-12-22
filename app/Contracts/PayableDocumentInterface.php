<?php

namespace App\Contracts;

interface PayableDocumentInterface
{
    public function getSettlementActor(): array;

    public function getSettlementAmount(string $transaction_type_code ,  $isDynamicAmount = false): float;

    public function getSettlementReason(string $transaction_type_code): string;

    public function getSettlementDirection(string $transaction_type_code): string;

    public function getSettlementDetails(): array;

    public function createSettlementRecord(
        string $transactionTypeCode,
        string $transactionCode
    ): void;



}