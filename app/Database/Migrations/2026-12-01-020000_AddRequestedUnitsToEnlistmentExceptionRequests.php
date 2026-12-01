<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * An 'overload' request now states exactly how many extra units the
 * student is asking for — approving it grants that specific amount (summed
 * across every approved overload row for the term), not an unlimited
 * bypass of the unit cap. NULL for 'prerequisite'-type rows, which have no
 * unit amount of their own.
 */
class AddRequestedUnitsToEnlistmentExceptionRequests extends Migration
{
    public function up()
    {
        $this->forge->addColumn('enlistment_exception_requests', [
            'requested_units' => [
                'type'       => 'DECIMAL',
                'constraint' => '4,1',
                'null'       => true,
                'after'      => 'subject_code',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('enlistment_exception_requests', ['requested_units']);
    }
}
