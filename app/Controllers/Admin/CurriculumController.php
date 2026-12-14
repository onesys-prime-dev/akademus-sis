<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use App\Models\AuditLogModel;
use App\Models\CurriculumModel;
use App\Models\ProgramModel;

class CurriculumController extends BaseController
{
    protected CurriculumModel $curriculumModel;
    protected ProgramModel $programModel;

    public function __construct()
    {
        $this->curriculumModel = new CurriculumModel();
        $this->programModel = new ProgramModel();
    }

    public function index()
    {
        $curriculum = $this->curriculumModel
            ->select('curriculum.*, programs.program_name')
            ->join('programs', 'programs.program_id = curriculum.program_id')
            ->findAll();

        return view('admin/curriculum/index', [
            'curriculum'  => $curriculum,
            'activeAdmin' => 'curriculum',
        ]);
    }

    public function create()
    {
        $programs = $this->programModel
            ->where('is_active', 1)
            ->findAll();

        return view('admin/curriculum/create', [
            'programs'    => $programs,
            'activeAdmin' => 'curriculum',
        ]);
    }

    public function store()
    {
        $rules = [
            'program_id'      => 'required|integer',
            'curriculum_code' => 'required|max_length[50]|is_unique[curriculum.curriculum_code]',
            'curriculum_name' => 'required|max_length[255]',
            'academic_year'   => 'required|regex_match[/^\d{4}-\d{4}$/]'
        ];

        if (! $this->validate($rules)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $newValues = [
            'program_id'      => $this->request->getPost('program_id'),
            'curriculum_code' => $this->request->getPost('curriculum_code'),
            'curriculum_name' => $this->request->getPost('curriculum_name'),
            'academic_year'   => $this->request->getPost('academic_year'),
            'description'     => $this->request->getPost('description'),
            'version_number'  => 1,
            'status'          => 'published',
            'is_current'      => 1,
        ];

        $this->curriculumModel->insert($newValues);
        $insertId = db_connect()->insertID();

        (new AuditLogModel())->record(
            'curriculum.created',
            'curriculum',
            $insertId,
            null,
            $newValues,
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->to('/admin/curriculum')
            ->with('message', 'Curriculum created successfully.');
    }

    public function edit($id)
    {
        $curriculum = $this->curriculumModel->find($id);
        $programs = $this->programModel->where('is_active', 1)->findAll();

        if (! $curriculum) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return view('admin/curriculum/edit', [
            'curriculum'  => $curriculum,
            'programs'    => $programs,
            'activeAdmin' => 'curriculum',
        ]);
    }

    public function update($id)
    {
        $rules = [
            'program_id'      => 'required|integer',
            'curriculum_code' => 'required|max_length[50]|is_unique[curriculum.curriculum_code,curriculum_id,{curriculum_id}]',
            'curriculum_name' => 'required|max_length[255]',
            'academic_year'   => 'required|regex_match[/^\d{4}-\d{4}$/]',
            'description'     => 'permit_empty',
        ];

        if (! $this->validate($rules)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $curriculum = $this->curriculumModel->find($id);

        if (! $curriculum) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $duplicate = $this->curriculumModel
            ->where('curriculum_code', $this->request->getPost('curriculum_code'))
            ->where('curriculum_id !=', $id)
            ->first();

        if ($duplicate) {
            return redirect()
                ->back()
                ->withInput()
                ->with('errors', [
                    'curriculum_code' => 'Curriculum code already exists.'
                ]);
        }

        $newValues = [
            'program_id'      => $this->request->getPost('program_id'),
            'curriculum_code' => $this->request->getPost('curriculum_code'),
            'curriculum_name' => $this->request->getPost('curriculum_name'),
            'academic_year'   => $this->request->getPost('academic_year'),
            'description'     => $this->request->getPost('description'),
        ];

        $this->curriculumModel->update($id, $newValues);

        (new AuditLogModel())->record(
            'curriculum.updated',
            'curriculum',
            $id,
            ['program_id' => $curriculum['program_id'], 'curriculum_code' => $curriculum['curriculum_code'], 'curriculum_name' => $curriculum['curriculum_name'], 'academic_year' => $curriculum['academic_year']],
            $newValues,
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->to('/admin/curriculum')
            ->with('message', 'Curriculum updated successfully.');
    }

    public function toggleStatus($id)
    {
        $curriculum = $this->curriculumModel->find($id);

        if (! $curriculum) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $newStatus = $curriculum['is_active'] ? 0 : 1;

        $this->curriculumModel->update($id, [
            'is_active' => $newStatus
        ]);

        (new AuditLogModel())->record(
            'curriculum.status_changed',
            'curriculum',
            $id,
            ['is_active' => (int) $curriculum['is_active']],
            ['is_active' => $newStatus],
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->to('/admin/curriculum')
            ->with(
                'message',
                $newStatus
                    ? 'curriculum is activated successfully'
                    : 'curriculum is deactivated successfully'
            );
    }

    /**
     * Permanently removes a curriculum. curriculum_subjects rows cascade
     * automatically (see CreateCurriculumSubjects migration); students/
     * student_curriculum_logs referencing it fall back to NULL (see
     * AddCurriculumIdToStudents / CreateStudentCurriculumLogs) rather than
     * blocking the delete at the DB level — but a student currently pinned
     * to this curriculum is still refused here, so that never happens
     * silently. Reassign (or remove) those students first.
     */
    public function delete($id)
    {
        $curriculum = $this->curriculumModel->find($id);

        if (! $curriculum) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $studentCount = db_connect()->table('students')->where('curriculum_id', $id)->countAllResults();

        if ($studentCount > 0) {
            return redirect()
                ->to('/admin/curriculum')
                ->with('errors', ["{$curriculum['curriculum_code']} has {$studentCount} student(s) assigned to it — reassign them to another curriculum first."]);
        }

        $this->curriculumModel->delete($id);

        (new AuditLogModel())->record(
            'curriculum.deleted',
            'curriculum',
            $id,
            $curriculum,
            null,
            null,
            (int) auth()->id(),
            'admin'
        );

        return redirect()
            ->to('/admin/curriculum')
            ->with('message', "{$curriculum['curriculum_code']} deleted.");
    }
}
