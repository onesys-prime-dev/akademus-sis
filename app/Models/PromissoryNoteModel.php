<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Formal promise-to-pay — see CreatePromissoryNotes migration's docblock
 * for its one deliberate limitation (defers 'unpaid_balance' holds only).
 */
class PromissoryNoteModel extends Model
{
    protected $table      = 'promissory_notes';
    protected $primaryKey = 'id';

    protected $allowedFields = ['student_id', 'amount', 'promised_date', 'reason', 'status', 'created_by', 'resolved_at', 'resolved_by'];

    protected $useTimestamps = true;

    public const STATUSES = ['active', 'fulfilled', 'defaulted'];

    /**
     * @return array{ok: bool, error?: string, id?: int}
     */
    public function create(int $studentId, float $amount, string $promisedDate, string $reason, int $actorId): array
    {
        $student = (new StudentModel())->find($studentId);

        if ($student === null) {
            return ['ok' => false, 'error' => 'Student not found.'];
        }

        if ($amount <= 0) {
            return ['ok' => false, 'error' => 'Amount must be greater than zero.'];
        }

        if (trim($reason) === '') {
            return ['ok' => false, 'error' => 'A reason is required.'];
        }

        if (strtotime($promisedDate) === false || $promisedDate < date('Y-m-d')) {
            return ['ok' => false, 'error' => 'The promised date must be a valid date in the future.'];
        }

        $this->insert([
            'student_id'    => $studentId,
            'amount'        => $amount,
            'promised_date' => $promisedDate,
            'reason'        => trim($reason),
            'status'        => 'active',
            'created_by'    => $actorId,
        ]);

        $id = $this->getInsertID();

        (new AuditLogModel())->record(
            'finance.promissory_note_created',
            'promissory_note',
            $id,
            null,
            ['student_id' => $studentId, 'amount' => $amount, 'promised_date' => $promisedDate],
            trim($reason),
            $actorId,
            'finance'
        );

        helper('url');
        (new NotificationModel())->notify(
            (int) $student['user_id'],
            'finance.promissory_note_created',
            'A promissory note for ' . number_format($amount, 2) . ' due ' . $promisedDate . ' has been recorded on your account, temporarily deferring your balance hold.',
            site_url('student/tuition')
        );

        return ['ok' => true, 'id' => $id];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function resolve(int $id, string $status, int $actorId): array
    {
        if (! in_array($status, ['fulfilled', 'defaulted'], true)) {
            return ['ok' => false, 'error' => 'Invalid resolution status.'];
        }

        $note = $this->find($id);

        if ($note === null || $note['status'] !== 'active') {
            return ['ok' => false, 'error' => 'This promissory note is not active.'];
        }

        $this->update($id, ['status' => $status, 'resolved_at' => date('Y-m-d H:i:s'), 'resolved_by' => $actorId]);

        (new AuditLogModel())->record(
            'finance.promissory_note_' . $status,
            'promissory_note',
            $id,
            ['status' => 'active'],
            ['status' => $status],
            null,
            $actorId,
            'finance'
        );

        return ['ok' => true];
    }

    /**
     * Whether this student currently has an active, not-yet-due promissory
     * note — the ONE thing FinancialHoldModel::isOnHold() checks before
     * honoring an 'unpaid_balance' hold. Once the promised date passes
     * without being marked fulfilled, this naturally stops returning true
     * (no cron needed) and the underlying hold starts blocking again.
     */
    public function hasActiveDeferral(int $studentId): bool
    {
        return $this->where('student_id', $studentId)
            ->where('status', 'active')
            ->where('promised_date >=', date('Y-m-d'))
            ->countAllResults() > 0;
    }

    public function forStudent(int $studentId): array
    {
        return $this->where('student_id', $studentId)->orderBy('created_at', 'DESC')->findAll();
    }
}
