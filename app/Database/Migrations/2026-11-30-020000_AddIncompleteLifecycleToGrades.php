<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Proper INC (Incomplete) lifecycle support — previously grade_value could
 * not even legally hold "INC" under a numeric/percentage scale
 * (GradeScaleEvaluator::isValidValue() requires is_numeric()), so GradeModel
 * now special-cases the literal sentinel 'INC' at entry, bypassing normal
 * scale validation. These columns track that lifecycle without touching
 * grade_value/is_passing's existing meaning for every other (non-INC) row.
 *
 * inc_status is NULL for any grade that was never recorded as INC — only
 * ever set once grade_value = 'INC'. inc_deadline is set once the grade is
 * LOCKED (GradeModel::lockClass()), not at draft/submit time, mirroring how
 * locked_at is the only timestamp that already means "this is now official."
 */
class AddIncompleteLifecycleToGrades extends Migration
{
    public function up()
    {
        $this->forge->addColumn('grades', [
            'inc_status' => [
                'type'       => 'ENUM',
                'constraint' => ['pending', 'completed', 'expired'],
                'null'       => true,
                'after'      => 'is_passing',
            ],
            'inc_deadline' => [
                'type' => 'DATE',
                'null' => true,
                'after' => 'inc_status',
            ],
            'inc_completed_at' => [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'inc_deadline',
            ],
            'inc_completed_by' => [
                'type' => 'INT',
                'null' => true,
                'after' => 'inc_completed_at',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('grades', ['inc_status', 'inc_deadline', 'inc_completed_at', 'inc_completed_by']);
    }
}
