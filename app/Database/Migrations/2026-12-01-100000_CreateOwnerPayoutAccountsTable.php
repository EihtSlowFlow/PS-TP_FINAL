<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Bank account where each owner receives their settlements (HU-35): the owner loads it in "Mi perfil" and the
 * administrator sees it when recording the transfer of a settlement (HU-20).
 *
 * It is a separate table, one row per owner at most, so `users` (shared by the four roles) does not carry bank
 * columns. The database also rejects a CBU that is not exactly 22 digits and an alias with an invalid format, so no
 * other caller can store an account the screen would reject.
 */
class CreateOwnerPayoutAccountsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'user_id'        => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'bank_name'      => ['type' => 'VARCHAR', 'constraint' => 100],
            'account_holder' => ['type' => 'VARCHAR', 'constraint' => 150],
            'cbu'            => ['type' => 'CHAR', 'constraint' => 22],
            'alias'          => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);

        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('user_id', 'uq_owner_payout_accounts_user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'RESTRICT', 'RESTRICT', 'fk_owner_payout_accounts_user_id');

        $this->forge->createTable('owner_payout_accounts', false, ['ENGINE' => 'InnoDB']);

        $table = $this->db->prefixTable('owner_payout_accounts');

        $this->db->query(
            "ALTER TABLE `{$table}`
                ADD CONSTRAINT `chk_owner_payout_accounts_cbu` CHECK (`cbu` REGEXP '^[0-9]{22}$'),
                ADD CONSTRAINT `chk_owner_payout_accounts_alias`
                    CHECK (`alias` IS NULL OR `alias` REGEXP '^[A-Za-z0-9.-]{6,20}$'),
                ADD CONSTRAINT `chk_owner_payout_accounts_bank_name` CHECK (CHAR_LENGTH(TRIM(`bank_name`)) > 0),
                ADD CONSTRAINT `chk_owner_payout_accounts_holder` CHECK (CHAR_LENGTH(TRIM(`account_holder`)) > 0)"
        );
    }

    public function down(): void
    {
        $this->forge->dropTable('owner_payout_accounts', true);
    }
}
