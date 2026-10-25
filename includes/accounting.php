<?php
/**
 * Double-Entry Accounting Core Engine
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/numbering.php';
require_once __DIR__ . '/session.php';

/**
 * Post a balanced journal entry
 * 
 * $lines = [
 *   ['account_id' => 1, 'debit' => 1000.00, 'credit' => 0.00, 'narration' => 'Cash received'],
 *   ['account_id' => 3, 'debit' => 0.00, 'credit' => 1000.00, 'narration' => 'Receivable cleared']
 * ];
 */
function post_journal_entry($params) {
    $db = get_db_connection();

    $company_id   = $params['company_id'] ?? ($_SESSION['user']['company_id'] ?? 1);
    $entry_date   = $params['entry_date'] ?? date('Y-m-d');
    $ref_type     = $params['reference_type'] ?? 'General';
    $ref_id       = $params['reference_id'] ?? null;
    $ref_num      = $params['reference_number'] ?? null;
    $narration    = $params['narration'] ?? '';
    $lines        = $params['lines'] ?? [];
    $created_by   = $params['created_by'] ?? ($_SESSION['user']['id'] ?? null);

    if (empty($lines) || count($lines) < 2) {
        throw new InvalidArgumentException("Journal entry requires at least 2 lines (debit and credit).");
    }

    $total_debit = 0.0;
    $total_credit = 0.0;

    foreach ($lines as $line) {
        $debit = round((float)($line['debit'] ?? 0), 2);
        $credit = round((float)($line['credit'] ?? 0), 2);
        $total_debit += $debit;
        $total_credit += $credit;
    }

    $total_debit = round($total_debit, 2);
    $total_credit = round($total_credit, 2);

    if (abs($total_debit - $total_credit) > 0.001) {
        throw new Exception("Unbalanced Journal Entry! Total Debits (" . number_format($total_debit, 2) . ") must equal Total Credits (" . number_format($total_credit, 2) . ").");
    }

    if ($total_debit <= 0) {
        throw new Exception("Journal Entry amount must be greater than zero.");
    }

    $is_local_tx = !$db->inTransaction();
    if ($is_local_tx) {
        $db->beginTransaction();
    }

    try {
        $entry_number = generate_doc_number('journal_entry', $company_id);

        $stmt = $db->prepare("
            INSERT INTO journal_entries (
                company_id, entry_number, entry_date, reference_type, reference_id,
                reference_number, total_debit, total_credit, narration, status, created_by, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'posted', ?, NOW())
        ");
        $stmt->execute([
            $company_id, $entry_number, $entry_date, $ref_type, $ref_id,
            $ref_num, $total_debit, $total_credit, $narration, $created_by
        ]);
        $entry_id = $db->lastInsertId();

        $lineStmt = $db->prepare("
            INSERT INTO journal_entry_lines (journal_entry_id, account_id, debit, credit, line_narration)
            VALUES (?, ?, ?, ?, ?)
        ");

        $accUpdate = $db->prepare("
            UPDATE accounts
            SET current_balance = current_balance + ? - ?, is_reconciled = 1
            WHERE id = ? AND company_id = ?
        ");

        foreach ($lines as $l) {
            $acc_id = (int)$l['account_id'];
            $deb = (float)($l['debit'] ?? 0);
            $crd = (float)($l['credit'] ?? 0);
            $ln_narr = $l['narration'] ?? $narration;

            $lineStmt->execute([$entry_id, $acc_id, $deb, $crd, $ln_narr]);

            // Update running balance of account
            // In general ledger: for Assets & Expenses, debit increases balance. For Liabilities, Equity, Revenue, credit increases balance.
            // In accounts table, we record standard arithmetic balance change or raw debit - credit
            $accUpdate->execute([$deb, $crd, $acc_id, $company_id]);
        }

        if ($is_local_tx) {
            $db->commit();
        }

        return [
            'success'      => true,
            'entry_id'     => $entry_id,
            'entry_number' => $entry_number,
            'total_amount' => $total_debit
        ];
    } catch (Exception $e) {
        if ($is_local_tx && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
