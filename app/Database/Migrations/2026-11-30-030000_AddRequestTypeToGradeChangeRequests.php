<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Distinguishes an INC-completion submission from an ordinary locked-grade
 * correction — both now travel through the exact same 5-step chair/dean/
 * registrar chain (GradeChangeRequestModel), so no second approval
 * mechanism needed to be built; this column only changes which audit
 * action/notification copy a row gets and lets requestIncCompletion()
 * self-initiate at the 'faculty_submitted' step instead of waiting for the
 * registrar's issueForm() — an INC completion is routine, not a rare
 * registrar-opened correction window.
 */
class AddRequestTypeToGradeChangeRequests extends Migration
{
    public function up()
    {
        $this->forge->addColumn('grade_change_requests', [
            'request_type' => [
                'type'       => 'ENUM',
                'constraint' => ['correction', 'inc_completion'],
                'default'    => 'correction',
                'after'      => 'grade_id',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('grade_change_requests', ['request_type']);
    }
}
