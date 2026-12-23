<?php 

namespace App\Services\Purchase;

class PurchaseOrderLockService
{
    public function canRegenerate($order): bool
    {
        return in_array($order->status, [
            'DRAFT',
            'PREPARED',
            'RETURNED',
        ]) && !$order->is_locked;
    }

    public function lock($order): void
    {
        $order->update([
            'is_locked' => true,
        ]);
    }

    public function unlock($order): void
    {
        if (!in_array($order->status, [
            'RETURNED',
            'DRAFT',
            'PREPARED',
        ])) {
            throw new \Exception(
                "Ce bon de commande ne peut plus être déverrouillé."
            );
        }

        $order->update([
            'is_locked' => false,
        ]);
    }
}