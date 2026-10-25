<?php
/**
 * Global Constants & Enums for Universal Manufacturing ERP
 */

// Warehouse Types
const WAREHOUSE_TYPES = [
    'raw_material'   => 'Raw Material Store',
    'wip'            => 'WIP Shopfloor Store',
    'finished_goods' => 'Finished Goods Warehouse',
    'quarantine'     => 'Quarantine Inspection Bay',
    'scrap'          => 'Scrap Yard',
    'subcontractor'  => 'Subcontractor Facility',
    'general'        => 'General Warehouse'
];

// Production Order Statuses
const MO_STATUSES = [
    'draft'               => 'Draft',
    'approved'            => 'Approved',
    'in_progress'         => 'In Progress',
    'partially_completed' => 'Partially Completed',
    'completed'           => 'Completed',
    'cancelled'           => 'Cancelled'
];

// Stock Movement Types
const STOCK_MOVEMENT_TYPES = [
    'opening_stock'      => 'Opening Stock',
    'purchase_receipt'   => 'Purchase Receipt (GRN)',
    'purchase_return'    => 'Purchase Return',
    'material_issue'     => 'Material Issue to MO',
    'material_return'    => 'Material Return from MO',
    'production_receipt' => 'Production Output Receipt',
    'sales_dispatch'     => 'Sales Dispatch',
    'sales_return'       => 'Sales Return',
    'transfer_out'       => 'Warehouse Transfer Out',
    'transfer_in'        => 'Warehouse Transfer In',
    'adjustment_in'      => 'Stock Adjustment In',
    'adjustment_out'     => 'Stock Adjustment Out',
    'scrap_receipt'      => 'Production Scrap Receipt',
    'scrap_disposal'     => 'Scrap Disposal'
];

// Account Types
const ACCOUNT_TYPES = [
    'asset'     => 'Asset',
    'liability' => 'Liability',
    'equity'    => 'Equity',
    'revenue'   => 'Revenue',
    'expense'   => 'Expense'
];
