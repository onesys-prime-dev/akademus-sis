<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Persists the last registrarApprove() conversion's per-subject failures
 * (JSON: list<{subject_code, error}>) so a partial conversion — some cart
 * items became real enrollments, others didn't — stays visible on the
 * Enlistment page itself, not just in a one-time notification and the
 * audit log. NULL when every item converted cleanly.
 */
class AddConversionFailuresToStudentEnlistments extends Migration
{
    public function up()
    {
        $this->forge->addColumn('student_enlistments', [
            'conversion_failures' => [
                'type' => 'TEXT',
                'null' => true,
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('student_enlistments', ['conversion_failures']);
    }
}
