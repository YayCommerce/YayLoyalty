<?php
namespace YayLoyalty\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * One row per slice a negative ledger row (redeem, expire, adjust, correction, refund_earn) took from
 * a lot, or a refund_redeem row put back into the lot its redemption spent, so every lot traces back to the
 * rows that moved it. `points` is unsigned: the ledger row's type says which way. Append-only, written with the lot's change by Services\LotService under LedgerService.
 */
final class LotAllocationsTable extends AbstractTableSchema {

    public function slug(): string {
        return 'lot_allocations';
    }

    public function definition(): string {
        $table = $this->table_name();

        return "CREATE TABLE {$table} (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            lot_id bigint unsigned NOT NULL,
            ledger_id bigint unsigned NOT NULL,
            points bigint unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY lot_id (lot_id),
            KEY ledger_id (ledger_id)
        ) {$this->charset_collate()} ENGINE=InnoDB";
    }

    public function expected_columns(): array {
        return [ 'id', 'lot_id', 'ledger_id', 'points', 'created_at' ];
    }

    public function expected_indexes(): array {
        return [ 'PRIMARY', 'lot_id', 'ledger_id' ];
    }
}
