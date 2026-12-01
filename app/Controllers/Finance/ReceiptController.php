<?php

namespace App\Controllers\Finance;

use App\Controllers\BaseController;
use App\Models\AuditLogModel;
use App\Models\OfficialReceiptModel;
use App\Services\TuitionAssessmentService;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Official Receipt voiding — downloads go through the shared
 * StudentController::viewReceipt() (ownership-or-staff, same shape as
 * payment-proof downloads); this controller only ever flags one voided.
 *
 * Voiding goes through TuitionAssessmentService::voidPayment(), not
 * OfficialReceiptModel::void() directly — the model call alone only flips
 * the receipt's own status and leaves the student's balance/paid status
 * completely unaffected (see the service method's own docblock).
 */
class ReceiptController extends BaseController
{
    public function void($id)
    {
        if (! $this->validate(['reason' => 'required|min_length[5]'])) {
            return redirect()->back()->with('errors', $this->validator->getErrors());
        }

        $reason  = (string) $this->request->getPost('reason');
        $receipt = (new OfficialReceiptModel())->find((int) $id);

        if ($receipt === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $result = (new TuitionAssessmentService())->voidPayment((int) $receipt['payment_id'], $reason, (int) auth()->id());

        if (! $result['ok']) {
            return redirect()->back()->with('errors', [$result['error']]);
        }

        (new AuditLogModel())->record(
            'official_receipt.voided',
            'official_receipt',
            (int) $id,
            ['status' => 'issued', 'amount_paid_effect' => 0],
            ['status' => 'voided', 'amount_paid_effect' => -(float) $receipt['amount']],
            $reason,
            (int) auth()->id(),
            'finance'
        );

        return redirect()->back()->with('message', 'Receipt voided — the student\'s balance has been updated.');
    }
}
