<?php
/**
 * Atomic Document Number Generator
 */

require_once __DIR__ . '/../config/database.php';

function generate_doc_number($doc_type, $company_id = 1) {
    $db = get_db_connection();

    // Ensure we are inside transaction or execute safely with FOR UPDATE
    $is_local_transaction = !$db->inTransaction();
    if ($is_local_transaction) {
        $db->beginTransaction();
    }

    try {
        $stmt = $db->prepare("
            SELECT prefix, next_number, padding
            FROM document_sequences
            WHERE company_id = ? AND doc_type = ?
            FOR UPDATE
        ");
        $stmt->execute([$company_id, $doc_type]);
        $seq = $stmt->fetch();

        if (!$seq) {
            // Default fallback
            $prefix = strtoupper(substr($doc_type, 0, 3)) . '-';
            $next = 1001;
            $padding = 5;

            $insert = $db->prepare("
                INSERT INTO document_sequences (company_id, doc_type, prefix, next_number, padding)
                VALUES (?, ?, ?, ?, ?)
            ");
            $insert->execute([$company_id, $doc_type, $prefix, $next + 1, $padding]);
            $num_str = $prefix . str_pad($next, $padding, '0', STR_PAD_LEFT);
        } else {
            $num_str = $seq['prefix'] . str_pad($seq['next_number'], $seq['padding'], '0', STR_PAD_LEFT);
            $update = $db->prepare("
                UPDATE document_sequences
                SET next_number = next_number + 1
                WHERE company_id = ? AND doc_type = ?
            ");
            $update->execute([$company_id, $doc_type]);
        }

        if ($is_local_transaction) {
            $db->commit();
        }

        return $num_str;
    } catch (Exception $e) {
        if ($is_local_transaction && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
