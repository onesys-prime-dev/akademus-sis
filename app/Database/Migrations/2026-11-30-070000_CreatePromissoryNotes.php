<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * A formal promise to pay a specific amount by a specific date — see
 * PromissoryNoteModel::hasActiveDeferral(), the one thing
 * FinancialHoldModel::isOnHold() checks before honoring an 'unpaid_balance'
 * hold. Deliberately scoped to that one hold type only: a promissory note
 * is about money owed, not about a disciplinary/manual hold, which this
 * table has no business deferring.
 */
class CreatePromissoryNotes extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'auto_increment' => true,
            ],
            'student_id' => [
                'type' => 'INT',
            ],
            'amount' => [
                'type'       => 'DECIMAL',
                'constraint' => '12,2',
            ],
            'promised_date' => [
                'type' => 'DATE',
            ],
            'reason' => [
                'type' => 'TEXT',
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['active', 'fulfilled', 'defaulted'],
                'default'    => 'active',
            ],
            'created_by' => [
                'type' => 'INT',
            ],
            'resolved_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'resolved_by' => [
                'type' => 'INT',
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey(['student_id', 'status']);

        $this->forge->addForeignKey('student_id', 'students', 'student_id', 'CASCADE', 'CASCADE');

        $this->forge->createTable('promissory_notes');
    }

    public function down()
    {
        $this->forge->dropTable('promissory_notes');
    }
}
