# Universal Manufacturing Management ERP System (UMS ERP)

**Architecture:** Non-MVC Modular Core PHP  
**Frontend:** HTML5, CSS3 Mobile-First Responsive, Vanilla JavaScript, AJAX / Fetch API  
**Database:** MySQL (InnoDB with Foreign Keys & Transactions)  
**Security:** Server-side RBAC authorization, Prepared Statements (PDO), CSRF protection, password hashing, session regeneration, and comprehensive audit trail logging.

---

## 1. Quick Start & Credentials

- **Local URL:** `http://localhost/UMS/`
- **Default Company:** Apex Universal Manufacturing Industries Ltd
- **Administrator Login:**
  - **Username:** `admin`
  - **Password:** `Admin@123`

---

## 2. Implemented Core Modules

1. **Authentication & Authorization Engine (`includes/auth.php`, `includes/permissions.php`):**
   - 18 default manufacturing roles with granular module-level permissions
   - Server-side role and permission enforcement
   - Session fixation protection & CSRF verification

2. **Universal Item Master (`modules/items/`):**
   - Multi-industry item types (Raw Material, WIP, Finished Goods, Consumables, Packaging, Scrap, etc.)
   - Units of Measurement & unit conversions
   - Standard cost, selling price, reorder alerts, and physical stock tracking

3. **Warehouse & Inventory Ledger (`modules/inventory/`):**
   - Multi-warehouse support (Raw Materials, WIP Shopfloor, Finished Goods, Quarantine, Scrap Yard)
   - Real-time stock availability formula: `Eligible Physical - Reserved - Quarantine`
   - Atomic inter-warehouse transfers (`transfer_out` + `transfer_in`)
   - Auditable physical count stock adjustments with mandatory reasons
   - Chronological stock ledger with running balances

4. **Bill of Materials (BOM) (`modules/bom/`):**
   - Multi-component manufacturing formulations with expected wastage %
   - Overhead estimation (Direct Labour, Machine/Power, Factory Overheads)
   - Step-by-step routing & shopfloor instructions

5. **Production & Shopfloor Execution (`modules/production/`):**
   - Manufacturing Orders scheduled from active BOMs
   - Material Issue Vouchers (deducts raw material stock, moves to WIP, generates double-entry accounting)
   - Production Completion Entries (records good output, scrap, receipts finished goods into FG warehouse, relieves WIP)

6. **Purchasing & Sales (`modules/purchases/`, `modules/sales/`):**
   - Supplier purchase orders
   - Customer sales contracts with credit limit validation

7. **Double-Entry Accounting System (`modules/accounts/`, `includes/accounting.php`):**
   - Standard Chart of Accounts (Assets, Liabilities, Equity, Revenue, COGS, Expenses)
   - Balanced Journal Entries (validates debits = credits)
   - Real-time account ledger tracking

8. **Operational Dashboard & Reports (`dashboard.php`, `modules/reports/`):**
   - Mobile-first responsive KPI cards (Raw Material Stock Value, WIP Value, FG Stock Value, Active MOs)
   - Category-wise inventory valuation
   - Production fulfillment and scrap rate analytics

---

## 3. Database Structure

- Schema definitions: `database/schema.sql`
- Seed & default records: `database/seed.sql`

All tables use MySQL InnoDB with strict foreign key constraints, indexes on codes and dates, and decimal precision for currency and quantities.
