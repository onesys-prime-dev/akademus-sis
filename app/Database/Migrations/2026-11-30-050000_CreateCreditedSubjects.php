<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Transfer/shift crediting: a registrar/admin records that a student
 * satisfied one of their CURRENT curriculum's required subjects through
 * prior coursework elsewhere (a transferee's old school) or under a prior
 * program (a shiftee) — never through an actual local enrollment/grade.
 * Deliberately a separate, lightweight table rather than a synthetic
 * `grades` row: a credited subject has no enrollment_id, no faculty of
 * record, no local grading_scale_id, and is never meant to look like a
 * locally-taught class in any grade-approval chain. StudentProgressService
 * is the only place that reads this table for curriculum-completion
 * purposes, treating a credited subject as satisfied without feeding its
 * external grade into any local GWA — the external grade is for the
 * record, not for averaging into a scale nobody configured to understand it.
 */
class CreateCreditedSubjects extends Migration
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
            'subject_id' => [
                'type' => 'INT',
            ],
            'external_school' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
            ],
            'external_course_code' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
            ],
            'external_course_title' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'null'       => true,
            ],
            'external_grade' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ],
            'units' => [
                'type'       => 'DECIMAL',
                'constraint' => '4,1',
            ],
            'reason' => [
                'type' => 'TEXT',
            ],
            'credited_by' => [
                'type' => 'INT',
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
        $this->forge->addKey(['student_id', 'subject_id']);

        $this->forge->addForeignKey('student_id', 'students', 'student_id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('subject_id', 'subjects', 'subject_id', '', 'RESTRICT');

        $this->forge->createTable('credited_subjects');
    }

    public function down()
    {
        $this->forge->dropTable('credited_subjects');
    }
}
