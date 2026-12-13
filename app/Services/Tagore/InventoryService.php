<?php

namespace App\Services\Tagore;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function moveStock(int $institutionId, int $itemId, float $quantity, string $type, int $userId, ?string $notes = null): int
    {
        if (!in_array($type, ['in', 'out', 'issue', 'return', 'adjust'], true) || $quantity < 0
            || (in_array($type, ['in', 'out', 'issue', 'return'], true) && $quantity <= 0)) {
            throw ValidationException::withMessages(['stock' => 'Invalid stock movement.']);
        }

        return DB::transaction(function () use ($institutionId, $itemId, $quantity, $type, $userId, $notes) {
            $item = DB::table('tagore_inventory_items')->where('id', $itemId)
                ->where('institution_id', $institutionId)->lockForUpdate()->first();
            if (!$item) throw ValidationException::withMessages(['item' => 'Inventory item not found.']);

            $before = (float) $item->quantity;
            $after = match ($type) {
                'in', 'return' => $before + $quantity,
                'out', 'issue' => $before - $quantity,
                'adjust' => $quantity,
            };
            if ($after < 0) throw ValidationException::withMessages(['stock' => 'Insufficient stock.']);
            $movementQuantity = $type === 'adjust' ? abs($after - $before) : $quantity;
            if ($movementQuantity <= 0) throw ValidationException::withMessages(['stock' => 'The requested adjustment does not change stock.']);

            DB::table('tagore_inventory_items')->where('id', $itemId)->update([
                'quantity' => round($after, 3),
                'updated_at' => now(),
            ]);
            $movementNotes = $type === 'adjust'
                ? 'Quantity adjusted from '.number_format($before, 3, '.', '').' to '.number_format($after, 3, '.', '').'. '.($notes ?? '')
                : $notes;
            $movementId = DB::table('tagore_inventory_movements')->insertGetId([
                'institution_id' => $institutionId,
                'inventory_item_id' => $itemId,
                'movement_type' => $type,
                'value_direction' => $after > $before ? 'increase' : 'decrease',
                'quantity' => round($movementQuantity, 3),
                'unit_cost' => (float) $item->unit_cost,
                'performed_by' => $userId,
                'notes' => $movementNotes,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return (int) $movementId;
        }, 3);
    }

    public function approveExpense(int $expenseId, int $institutionId, int $userId, string $status, ?string $notes = null): void
    {
        if (!in_array($status, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => 'Invalid expense decision.']);
        }
        DB::transaction(function () use ($expenseId, $institutionId, $userId, $status, $notes) {
            $expense = DB::table('tagore_expense_claims')->where('id', $expenseId)
                ->where('institution_id', $institutionId)->lockForUpdate()->first();
            if (!$expense || $expense->status !== 'pending') {
                throw ValidationException::withMessages(['expense' => 'Only pending expenses can be decided.']);
            }
            abort_if((int) $expense->submitted_by === $userId, 403, 'An employee cannot approve their own expense claim.');
            DB::table('tagore_expense_claims')->where('id', $expenseId)->update([
                'status' => $status, 'approved_by' => $userId, 'approval_notes' => $notes,
                'approved_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function receivePurchaseOrder(int $poId, int $institutionId, int $userId, array $lines, ?string $clientReference = null, ?string $notes = null): int
    {
        if ($lines === [] || count($lines) > 100) {
            throw ValidationException::withMessages(['lines' => 'A goods receipt must contain between 1 and 100 purchase order lines.']);
        }
        $clientReference = trim((string) $clientReference) ?: (string) Str::uuid();
        if (strlen($clientReference) > 100) {
            throw ValidationException::withMessages(['client_reference' => 'Receipt reference must be 100 characters or fewer.']);
        }

        return DB::transaction(function () use ($poId, $institutionId, $userId, $lines, $clientReference, $notes) {
            $existingReceipt = DB::table('tagore_inventory_goods_receipts')
                ->where('institution_id', $institutionId)->where('client_reference', $clientReference)->first();
            if ($existingReceipt) {
                if ((int) $existingReceipt->purchase_order_id !== $poId) {
                    throw ValidationException::withMessages(['client_reference' => 'This receipt reference is already used for another purchase order.']);
                }
                return (int) $existingReceipt->id;
            }

            $po = DB::table('tagore_inventory_purchase_orders')->where('id', $poId)
                ->where('institution_id', $institutionId)->lockForUpdate()->first();
            if (!$po || !in_array($po->status, ['approved', 'partial'], true)) {
                throw ValidationException::withMessages(['purchase_order' => 'Purchase order is not ready for receipt.']);
            }

            $lineIds = array_map(fn ($line) => (int) ($line['purchase_order_item_id'] ?? 0), $lines);
            if (in_array(0, $lineIds, true) || count($lineIds) !== count(array_unique($lineIds))) {
                throw ValidationException::withMessages(['lines' => 'Each purchase order line must be selected once.']);
            }

            $grnId = DB::table('tagore_inventory_goods_receipts')->insertGetId([
                'institution_id' => $institutionId,
                'purchase_order_id' => $poId,
                'grn_no' => 'GRN-'.$po->po_no.'-'.now()->format('YmdHis').'-'.strtoupper(Str::random(4)),
                'client_reference' => $clientReference,
                'received_by' => $userId,
                'received_at' => now(),
                'total_amount' => 0,
                'notes' => $notes,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $receiptTotal = 0.0;
            foreach ($lines as $input) {
                $poLine = DB::table('tagore_inventory_purchase_order_items')->where('id', (int) $input['purchase_order_item_id'])
                    ->where('purchase_order_id', $poId)->lockForUpdate()->first();
                if (!$poLine) throw ValidationException::withMessages(['lines' => 'A selected line does not belong to this purchase order.']);

                $received = round((float) ($input['received_quantity'] ?? 0), 3);
                $remaining = round((float) $poLine->ordered_quantity - (float) $poLine->received_quantity, 3);
                if ($received <= 0 || $received > $remaining) {
                    throw ValidationException::withMessages(['lines' => 'Received quantity must be positive and cannot exceed the outstanding quantity.']);
                }
                $unitCost = round((float) ($input['unit_cost'] ?? $poLine->unit_cost), 2);
                if ($unitCost < 0) throw ValidationException::withMessages(['lines' => 'Unit cost cannot be negative.']);

                $inventory = DB::table('tagore_inventory_items')->where('id', $poLine->inventory_item_id)
                    ->where('institution_id', $institutionId)->lockForUpdate()->first();
                if (!$inventory) throw ValidationException::withMessages(['purchase_order' => 'An inventory item is missing from the selected institution.']);

                $oldQuantity = (float) $inventory->quantity;
                $newQuantity = round($oldQuantity + $received, 3);
                $newValue = ($oldQuantity * (float) $inventory->unit_cost) + ($received * $unitCost);
                $weightedAverageCost = $newQuantity > 0 ? round($newValue / $newQuantity, 2) : $unitCost;
                $lineTotal = round($received * $unitCost, 2);
                $receiptTotal += $lineTotal;

                DB::table('tagore_inventory_items')->where('id', $inventory->id)->update([
                    'quantity' => $newQuantity,
                    'unit_cost' => $weightedAverageCost,
                    'updated_at' => now(),
                ]);
                DB::table('tagore_inventory_movements')->insert([
                    'institution_id' => $institutionId,
                    'inventory_item_id' => $inventory->id,
                    'movement_type' => 'in',
                    'quantity' => $received,
                    'unit_cost' => $unitCost,
                    'reference_type' => 'goods_receipt',
                    'reference_id' => $grnId,
                    'performed_by' => $userId,
                    'notes' => 'GRN '.$grnId.($notes ? ': '.$notes : ''),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('tagore_inventory_goods_receipt_lines')->insert([
                    'goods_receipt_id' => $grnId,
                    'purchase_order_item_id' => $poLine->id,
                    'inventory_item_id' => $inventory->id,
                    'received_quantity' => $received,
                    'unit_cost' => $unitCost,
                    'line_total' => $lineTotal,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('tagore_inventory_purchase_order_items')->where('id', $poLine->id)->update([
                    'received_quantity' => round((float) $poLine->received_quantity + $received, 3),
                    'updated_at' => now(),
                ]);
            }

            $outstanding = DB::table('tagore_inventory_purchase_order_items')->where('purchase_order_id', $poId)
                ->whereRaw('received_quantity < ordered_quantity')->exists();
            DB::table('tagore_inventory_purchase_orders')->where('id', $poId)->update([
                'status' => $outstanding ? 'partial' : 'received',
                'received_at' => $outstanding ? null : now(),
                'updated_at' => now(),
            ]);
            DB::table('tagore_inventory_goods_receipts')->where('id', $grnId)->update([
                'total_amount' => round($receiptTotal, 2),
                'updated_at' => now(),
            ]);

            return $grnId;
        }, 3);
    }
}
