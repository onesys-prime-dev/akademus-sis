<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * A student-initiated request for an enlistment exception — either a unit
 * overload (over setting('Academic.maxStudentUnits')) or a prerequisite
 * waiver for one subject — sitting in 'pending' until a chairperson decides
 * it. Deliberately separate from enlistment_overrides/
 * enlistment_window_overrides: those two tables represent an already-GRANTED,
 * staff-initiated exception with no pending state; this table is the
 * request queue that feeds them. Approving a 'prerequisite' request inserts
 * into enlistment_overrides via the same EnlistmentOverrideModel::grant()
 * a chairperson's manual grant already uses — no second rule set. Approving
 * an 'overload' request has no equivalent existing table to feed; this
 * row's own 'approved' status is the bypass EnlistmentExceptionRequestModel
 * checks directly.
 */
class CreateEnlistmentExceptionRequests extends Migration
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
            'academic_year' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
            ],
            'type' => [
                'type'       => 'ENUM',
                'constraint' => ['overload', 'prerequisite'],
            ],
            'subject_code' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ],
            'reason' => [
                'type' => 'TEXT',
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['pending', 'approved', 'denied'],
                'default'    => 'pending',
            ],
            'decided_by' => [
                'type' => 'INT',
                'null' => true,
            ],
            'decided_by_role' => [
                'type'       => 'ENUM',
                'constraint' => ['chairperson', 'dean', 'registrar'],
                'null'       => true,
            ],
            'decided_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'decision_notes' => [
                'type' => 'TEXT',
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
        $this->forge->addKey(['student_id', 'academic_year', 'status']);
        $this->forge->addKey(['status']);

        $this->forge->addForeignKey('student_id', 'students', 'student_id', 'CASCADE', 'CASCADE');

        $this->forge->createTable('enlistment_exception_requests');
    }

    public function down()
    {
        $this->forge->dropTable('enlistment_exception_requests');
    }
}
