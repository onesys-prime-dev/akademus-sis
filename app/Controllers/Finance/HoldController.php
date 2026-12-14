<?php

namespace App\Controllers\Finance;

use App\Controllers\BaseController;
use App\Libraries\FinancePortal;
use App\Models\AuditLogModel;
use App\Models\FinancialHoldModel;
use App\Models\NotificationModel;
use App\Models\PromissoryNoteModel;
use App\Models\StudentModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Financial hold placement/release — the only thing that gates enrollment/
 * drop (EnrollmentModel) and, together with an outstanding balance,
 * document release (GeneratedDocumentModel). No cron in this codebase —
 * delinquency flagging is a deliberate staff action from this dashboard,
 * not an automatic background job.
 */
class HoldController extends BaseController
{
    public function index()
    {
        $holds = (new FinancialHoldModel())->queue();

        $oldestDays = $holds === [] ? null : (int) floor((time() - strtotime($holds[0]['placed_at'])) / 86400);

        return view('finance/holds/index', [
            'pageTitle'       => 'Financial Holds',
            'holds'           => $holds,
            'holdCount'       => count($holds),
            'uniqueStudents'  => count(array_unique(array_column($holds, 'student_id'))),
            'oldestDays'      => $oldestDays,
        ] + FinancePortal::shell('holds'));
    }

    public function searchStudents()
    {
        $query = trim((string) $this->request->getGet('q'));

        if ($query === '') {
            return $this->response->setJSON(['ok' => true, 'results' => []]);
        }

        $results = db_connect()->table('students s')
            ->select('s.student_id, s.student_number, u.id AS user_id, u.username, u.photo_mime, p.program_name')
            ->join('users u', 'u.id = s.user_id')
            ->join('programs p', 'p.program_id = s.program_id', 'left')
            ->groupStart()
                ->like('u.username', $query)
                ->orLike('s.student_number', $query)
            ->groupEnd()
            ->limit(20)
            ->get()
            ->getResultArray();

        return $this->response->setJSON(['ok' => true, 'results' => $results]);
    }

    public function studentHolds($studentId)
    {
        $student = (new StudentModel())->findDetailed((int) $studentId);

        if ($student === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return view('finance/holds/student', [
            'pageTitle'       => 'Holds — ' . $student['student_number'],
            'student'         => $student,
            'holds'           => (new FinancialHoldModel())->forStudent((int) $studentId),
            'promissoryNotes' => (new PromissoryNoteModel())->forStudent((int) $studentId),
        ] + FinancePortal::shell('holds'));
    }

    /**
     * Records a formal promise-to-pay — see PromissoryNoteModel's own
     * docblock for the one hold type ('unpaid_balance') this is scoped to
     * deferring.
     */
    public function recordPromissoryNote($studentId)
    {
        $rules = [
            'amount'        => 'required|decimal|greater_than[0]',
            'promised_date' => 'required|valid_date',
            'reason'        => 'required|min_length[5]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->with('errors', $this->validator->getErrors());
        }

        $student = (new StudentModel())->find((int) $studentId);

        if ($student === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $result = (new PromissoryNoteModel())->create(
            (int) $studentId,
            (float) $this->request->getPost('amount'),
            (string) $this->request->getPost('promised_date'),
            (string) $this->request->getPost('reason'),
            (int) auth()->id()
        );

        if (! $result['ok']) {
            return redirect()->back()->with('errors', [$result['error']]);
        }

        (new AuditLogModel())->record(
            'promissory_note.recorded',
            'promissory_note',
            $result['id'] ?? null,
            null,
            ['student_id' => (int) $studentId, 'amount' => (float) $this->request->getPost('amount'), 'promised_date' => (string) $this->request->getPost('promised_date')],
            (string) $this->request->getPost('reason'),
            (int) auth()->id(),
            'finance'
        );

        return redirect()->to('/finance/holds/student/' . $studentId)->with('message', 'Promissory note recorded.');
    }

    /**
     * Manually marks a promissory note fulfilled (payment came through) or
     * defaulted (it didn't) — no cron in this codebase, same convention
     * noted on this controller's own class docblock.
     */
    public function resolvePromissoryNote($studentId, $noteId)
    {
        $status = (string) $this->request->getPost('resolution');
        $result = (new PromissoryNoteModel())->resolve((int) $noteId, $status, (int) auth()->id());

        if (! $result['ok']) {
            return redirect()->back()->with('errors', [$result['error']]);
        }

        (new AuditLogModel())->record(
            'promissory_note.resolved',
            'promissory_note',
            (int) $noteId,
            null,
            ['resolution' => $status],
            null,
            (int) auth()->id(),
            'finance'
        );

        return redirect()->to('/finance/holds/student/' . $studentId)->with('message', 'Promissory note updated.');
    }

    public function place($studentId)
    {
        $rules = [
            'hold_type' => 'required|in_list[' . implode(',', FinancialHoldModel::TYPES) . ']',
            'reason'    => 'required|min_length[5]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->with('errors', $this->validator->getErrors());
        }

        $student = (new StudentModel())->find((int) $studentId);

        if ($student === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $result = (new FinancialHoldModel())->place(
            (int) $studentId,
            (string) $this->request->getPost('hold_type'),
            (string) $this->request->getPost('reason'),
            (int) auth()->id()
        );

        if (! $result['ok']) {
            return redirect()->back()->with('errors', [$result['error']]);
        }

        (new AuditLogModel())->record(
            'financial_hold.placed',
            'financial_hold',
            $result['id'],
            null,
            ['student_id' => (int) $studentId, 'hold_type' => (string) $this->request->getPost('hold_type')],
            (string) $this->request->getPost('reason'),
            (int) auth()->id(),
            'finance'
        );

        (new NotificationModel())->notify(
            (int) $student['user_id'],
            'hold_placed',
            'A financial hold has been placed on your account: ' . (string) $this->request->getPost('reason') . '. This may block enrollment, dropping, or document requests until it is resolved.',
            site_url('student/tuition')
        );

        return redirect()->to('/finance/holds/student/' . $studentId)->with('message', 'Hold placed.');
    }

    public function release($id)
    {
        $holds = new FinancialHoldModel();
        $hold  = $holds->find($id);

        if ($hold === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $result = $holds->release((int) $id, (int) auth()->id());

        if (! $result['ok']) {
            return redirect()->back()->with('errors', [$result['error']]);
        }

        (new AuditLogModel())->record(
            'financial_hold.released',
            'financial_hold',
            (int) $id,
            ['status' => 'active'],
            ['status' => 'released'],
            null,
            (int) auth()->id(),
            'finance'
        );

        $student = (new StudentModel())->find((int) $hold['student_id']);

        if ($student !== null) {
            (new NotificationModel())->notify(
                (int) $student['user_id'],
                'hold_released',
                'A financial hold on your account has been lifted.',
                site_url('student/tuition')
            );
        }

        return redirect()->to('/finance/holds/student/' . $hold['student_id'])->with('message', 'Hold released.');
    }
}
