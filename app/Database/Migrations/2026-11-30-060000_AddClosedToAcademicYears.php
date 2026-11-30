<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Marks a term as formally CLOSED during a guided rollover
 * (TermRolloverService::closeTerm()) — distinct from is_active, which only
 * ever means "the one currently being taught/scheduled." A term can be
 * inactive (superseded by a newer active one) without ever having been
 * formally closed, e.g. every historical row before this feature existed.
 * closed_at/closed_by exist purely as an audit trail; nothing else in the
 * codebase reads them as a gate.
 */
class AddClosedToAcademicYears extends Migration
{
    public function up()
    {
        $this->forge->addColumn('academic_years', [
            'closed_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'closed_by' => [
                'type' => 'INT',
                'null' => true,
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('academic_years', ['closed_at', 'closed_by']);
    }
}
