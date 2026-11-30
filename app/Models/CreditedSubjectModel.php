<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Transfer/shift crediting — see the CreateCreditedSubjects migration's
 * docblock for why this is a dedicated table rather than a synthetic
 * `grades` row.
 */
class CreditedSubjectModel extends Model
{
    protected $table      = 'credited_subjects';
    protected $primaryKey = 'id';

    protected $allowedFields = [
        'student_id',
        'subject_id',
        'external_school',
        'external_course_code',
        'external_course_title',
        'external_grade',
        'units',
        'reason',
        'credited_by',
    ];

    protected $useTimestamps = true;

    /**
     * @return array{ok: bool, error?: string, id?: int}
     */
    public function credit(int $studentId, int $subjectId, array $data, int $actorId): array
    {
        $student = (new StudentModel())->find($studentId);

        if ($student === null) {
            return ['ok' => false, 'error' => 'Student not found.'];
        }

        $subject = (new SubjectModel())->find($subjectId);

        if ($subject === null) {
            return ['ok' => false, 'error' => 'Subject not found.'];
        }

        if ($this->where('student_id', $studentId)->where('subject_id', $subjectId)->countAllResults() > 0) {
            return ['ok' => false, 'error' => 'This subject has already been credited for this student.'];
        }

        $alreadyLockedPassing = db_connect()->table('grades')
            ->where('user_id', $student['user_id'])
            ->where('subject_code', $subject['subject_code'])
            ->where('status', 'locked')
            ->where('is_passing', 1)
            ->countAllResults() > 0;

        if ($alreadyLockedPassing) {
            return ['ok' => false, 'error' => 'This student already has a passing local grade for this subject — crediting is unnecessary.'];
        }

        $externalSchool = trim((string) ($data['external_school'] ?? ''));
        $externalCode   = trim((string) ($data['external_course_code'] ?? ''));
        $reason         = trim((string) ($data['reason'] ?? ''));
        $units          = (float) ($data['units'] ?? $subject['units']);

        if ($externalSchool === '' || $externalCode === '' || $reason === '') {
            return ['ok' => false, 'error' => 'External school, external course code, and a reason are all required.'];
        }

        if ($units <= 0) {
            return ['ok' => false, 'error' => 'Units must be greater than zero.'];
        }

        $this->insert([
            'student_id'             => $studentId,
            'subject_id'             => $subjectId,
            'external_school'        => $externalSchool,
            'external_course_code'   => $externalCode,
            'external_course_title'  => isset($data['external_course_title']) && trim((string) $data['external_course_title']) !== '' ? trim((string) $data['external_course_title']) : null,
            'external_grade'         => isset($data['external_grade']) && trim((string) $data['external_grade']) !== '' ? trim((string) $data['external_grade']) : null,
            'units'                  => $units,
            'reason'                 => $reason,
            'credited_by'            => $actorId,
        ]);

        $id = $this->getInsertID();

        (new AuditLogModel())->record(
            'student.subject_credited',
            'credited_subject',
            $id,
            null,
            [
                'student_id'            => $studentId,
                'subject_code'          => $subject['subject_code'],
                'external_school'       => $externalSchool,
                'external_course_code'  => $externalCode,
                'external_grade'        => $data['external_grade'] ?? null,
                'units'                 => $units,
            ],
            $reason,
            $actorId,
            null
        );

        helper('url');
        (new NotificationModel())->notify(
            (int) $student['user_id'],
            'student.subject_credited',
            "{$subject['subject_code']} was credited to your curriculum from {$externalSchool} ({$externalCode}).",
            site_url('student/curriculum')
        );

        return ['ok' => true, 'id' => $id];
    }

    /**
     * Every credited subject for a student, newest first, with the local
     * subject's own code/title joined in — for display on the Student
     * Record page's crediting panel.
     */
    public function forStudent(int $studentId): array
    {
        return $this->db->table('credited_subjects cr')
            ->select('cr.*, s.subject_code, s.subject_name')
            ->join('subjects s', 's.subject_id = cr.subject_id')
            ->where('cr.student_id', $studentId)
            ->orderBy('cr.created_at', 'DESC')
            ->get()
            ->getResultArray();
    }

    /**
     * Batched lookup for StudentProgressService — every credited subject
     * for a set of USER ids (not student ids, to match
     * lockedGradesByUser()'s own keying), keyed by subject_code.
     *
     * @param list<int> $userIds
     *
     * @return array<int, array<string, array>>
     */
    public function creditedByUser(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $rows = $this->db->table('credited_subjects cr')
            ->select('st.user_id, s.subject_code, cr.external_school, cr.external_course_code, cr.external_grade, cr.units')
            ->join('students st', 'st.student_id = cr.student_id')
            ->join('subjects s', 's.subject_id = cr.subject_id')
            ->whereIn('st.user_id', $userIds)
            ->get()
            ->getResultArray();

        $byUser = [];

        foreach ($rows as $row) {
            $byUser[(int) $row['user_id']][$row['subject_code']] = [
                'external_school'      => $row['external_school'],
                'external_course_code' => $row['external_course_code'],
                'external_grade'       => $row['external_grade'],
                'units'                => (float) $row['units'],
            ];
        }

        return $byUser;
    }
}
