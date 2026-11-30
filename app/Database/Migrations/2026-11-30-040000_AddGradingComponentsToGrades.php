<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Optional Prelim/Midterm/Final component values, purely additive —
 * grade_value stays the single official/final value every existing locked
 * record and every reader (StudentProgressService, GradeChangeRequestModel,
 * reports) already keys off. A faculty who still enters grade_value
 * directly (no components) is entirely unaffected; GradeModel::saveOne()
 * only computes grade_value FROM these three when all three are present
 * and the active scale is numeric (see its own docblock for why letter
 * scales are excluded).
 */
class AddGradingComponentsToGrades extends Migration
{
    public function up()
    {
        $this->forge->addColumn('grades', [
            'prelim_value' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'null'       => true,
                'after'      => 'grade_value',
            ],
            'midterm_value' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'null'       => true,
                'after'      => 'prelim_value',
            ],
            'final_value' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'null'       => true,
                'after'      => 'midterm_value',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('grades', ['prelim_value', 'midterm_value', 'final_value']);
    }
}
