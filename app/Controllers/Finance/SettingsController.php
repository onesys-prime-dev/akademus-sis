<?php

namespace App\Controllers\Finance;

use App\Controllers\BaseController;
use App\Libraries\FinancePortal;
use App\Models\AuditLogModel;

class SettingsController extends BaseController
{
    public function index()
    {
        return view('finance/settings/index', [
            'allowEnlistmentWithBalance' => (bool) (setting('Finance.allowEnlistmentWithBalance') ?? true),
        ] + FinancePortal::shell('settings'));
    }

    public function update()
    {
        $before = (bool) (setting('Finance.allowEnlistmentWithBalance') ?? true);
        $allow  = $this->request->getPost('allow_enlistment_with_balance') === '1';

        setting('Finance.allowEnlistmentWithBalance', $allow);

        // System-wide and affects every student with a balance — logged
        // for the same reason Admin\AcademicYearController::setActive() is:
        // a high-blast-radius flip should leave a trace of who/when, not
        // just whatever setting() itself persists.
        (new AuditLogModel())->record(
            'finance_settings.allow_enlistment_with_balance_changed',
            'finance_settings',
            null,
            ['allow_enlistment_with_balance' => $before],
            ['allow_enlistment_with_balance' => $allow],
            null,
            (int) auth()->id(),
            'finance'
        );

        return redirect()
            ->to('/finance/settings')
            ->with('message', 'Finance settings updated.');
    }
}
