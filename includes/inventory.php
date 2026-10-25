<?php
/**
 * Core Inventory Movement & Balance Engine
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/numbering.php';
require_once __DIR__ . '/session.php';

/**
 * Record a stock movement atomically
 */
function record_stock_movement($params) {
    $db = get_db_connection();

    $company_id     = $params['company_id'] ?? ($_SESSION['user']['company_id'] ?? 1);
    $item_id        = (int)$params['item_id'];
    $warehouse_id   = (int)$params['warehouse_id'];
    $movement_type  = $params['movement_type'];
    $reference_type = $params['reference_type'] ?? 'Manual';
    $reference_id   = $params['reference_id'] ?? null;
    $reference_num  = $params['reference_number'] ?? null;
    $qty_in         = (float)($params['qty_in'] ?? 0);
    $qty_out        = (float)($params['qty_out'] ?? 0);
    $unit_cost      = (float)($params['unit_cost'] ?? 0);
    $batch_number   = $params['batch_number'] ?? null;
    $created_by     = $params['created_by'] ?? ($_SESSION['user']['id'] ?? null);

    if ($qty_in <= 0 && $qty_out <= 0) {
        throw new InvalidArgumentException("Stock movement must have either qty_in or qty_out greater than zero.");
    }

    $is_local_tx = !$db->inTransaction();
    if ($is_local_tx) {
        $db->beginTransaction();
    }

    try {
        // 1. Lock existing stock balance row
        $stmt = $db->prepare("
            SELECT physical_qty, avg_cost, total_value
            FROM stock_balances
            WHERE company_id = ? AND warehouse_id = ? AND item_id = ?
            FOR UPDATE
        ");
        $stmt->execute([$company_id, $warehouse_id, $item_id]);
        $curr = $stmt->fetch();

        $current_qty = $curr ? (float)$curr['physical_qty'] : 0.0;
        $current_avg_cost = $curr ? (float)$curr['avg_cost'] : 0.0;
        $current_value = $curr ? (float)$curr['total_value'] : 0.0;

        // Check negative stock policy
        $compStmt = $db->prepare("SELECT allow_negative_stock FROM companies WHERE id = ?");
        $compStmt->execute([$company_id]);
        $allow_negative = (bool)$compStmt->fetchColumn();

        $new_qty = $current_qty + $qty_in - $qty_out;
        if ($new_qty < 0 && !$allow_negative) {
            throw new Exception("Insufficient stock! Available: {$current_qty}, Requested out: {$qty_out}");
        }

        // Cost recalculation (Weighted average if inbound)
        if ($qty_in > 0) {
            $inbound_value = $qty_in * $unit_cost;
            $new_total_value = $current_value + $inbound_value;
            $new_avg_cost = ($new_qty > 0) ? ($new_total_value / $new_qty) : $unit_cost;
        } else {
            // Outbound preserves unit cost if not explicitly passed
            if ($unit_cost <= 0) {
                $unit_cost = ($current_avg_cost > 0) ? $current_avg_cost : 0.0;
            }
            $outbound_val = $qty_out * $unit_cost;
            $new_total_value = max(0, $current_value - $outbound_val);
            $new_avg_cost = ($new_qty > 0) ? ($new_total_value / $new_qty) : $current_avg_cost;
        }

        $movement_value = ($qty_in > 0) ? ($qty_in * $unit_cost) : ($qty_out * $unit_cost);

        // 2. Insert into stock_balances or update
        if (!$curr) {
            $insertBal = $db->prepare("
                INSERT INTO stock_balances (company_id, warehouse_id, item_id, physical_qty, avg_cost, total_value)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $insertBal->execute([$company_id, $warehouse_id, $item_id, $new_qty, $new_avg_cost, $new_total_value]);
        } else {
            $updateBal = $db->prepare("
                UPDATE stock_balances
                SET physical_qty = ?, avg_cost = ?, total_value = ?, updated_at = NOW()
                WHERE company_id = ? AND warehouse_id = ? AND item_id = ?
            ");
            $updateBal->execute([$new_qty, $new_avg_cost, $new_total_value, $company_id, $warehouse_id, $item_id]);
        }

        // 3. Generate movement number
        $mov_number = generate_doc_number('stock_movement', $company_id);

        // 4. Insert into stock_movements ledger
        $stmtMov = $db->prepare("
            INSERT INTO stock_movements (
                company_id, movement_number, movement_date, item_id, warehouse_id,
                movement_type, reference_type, reference_id, reference_number,
                batch_number, qty_in, qty_out, balance_after, unit_cost, total_value, created_by, created_at
            ) VALUES (?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmtMov->execute([
            $company_id, $mov_number, $item_id, $warehouse_id,
            $movement_type, $reference_type, $reference_id, $reference_num,
            $batch_number, $qty_in, $qty_out, $new_qty, $unit_cost, $movement_value, $created_by
        ]);

        $movement_id = $db->lastInsertId();

        if ($is_local_tx) {
            $db->commit();
        }

        return [
            'success'       => true,
            'movement_id'   => $movement_id,
            'movement_number' => $mov_number,
            'new_balance'   => $new_qty,
            'avg_cost'      => $new_avg_cost
        ];
    } catch (Exception $e) {
        if ($is_local_tx && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/**
 * Get physical and available stock
 */
function get_stock_balance($item_id, $warehouse_id = null, $company_id = 1) {
    $db = get_db_connection();
    if ($warehouse_id) {
        $stmt = $db->prepare("
            SELECT physical_qty, reserved_qty, quarantine_qty, avg_cost, total_value
            FROM stock_balances
            WHERE company_id = ? AND warehouse_id = ? AND item_id = ?
        ");
        $stmt->execute([$company_id, $warehouse_id, $item_id]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['physical_qty' => 0, 'reserved_qty' => 0, 'available_qty' => 0, 'avg_cost' => 0];
        }
        $avail = max(0, (float)$row['physical_qty'] - (float)$row['reserved_qty'] - (float)$row['quarantine_qty']);
        return [
            'physical_qty'  => (float)$row['physical_qty'],
            'reserved_qty'  => (float)$row['reserved_qty'],
            'quarantine_qty'=> (float)$row['quarantine_qty'],
            'available_qty' => $avail,
            'avg_cost'      => (float)$row['avg_cost']
        ];
    } else {
        $stmt = $db->prepare("
            SELECT SUM(physical_qty) as total_physical, SUM(reserved_qty) as total_reserved, SUM(quarantine_qty) as total_quarantine, AVG(avg_cost) as avg_cost
            FROM stock_balances
            WHERE company_id = ? AND item_id = ?
        ");
        $stmt->execute([$company_id, $item_id]);
        $row = $stmt->fetch();
        $phys = (float)($row['total_physical'] ?? 0);
        $res  = (float)($row['total_reserved'] ?? 0);
        $quar = (float)($row['total_quarantine'] ?? 0);
        return [
            'physical_qty'  => $phys,
            'reserved_qty'  => $res,
            'quarantine_qty'=> $quar,
            'available_qty' => max(0, $phys - $res - $quar),
            'avg_cost'      => (float)($row['avg_cost'] ?? 0)
        ];
    }
}
