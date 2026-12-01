<?php

namespace App\Controllers\Dean;

use App\Controllers\BaseController;
use App\Libraries\DeanPortal;
use App\Libraries\SchedulingAuthorization;
use App\Models\CollegeModel;
use App\Models\GradeModel;
use CodeIgniter\Shield\Entities\User;

/**
 * Dean's dashboard + profile — the thin entry points, mirroring
 * ChairpersonController's equivalent methods and Registrar\ProfileController.
 */
class DeanController extends BaseController
{
    public function index()
    {
        $collegeIds = (new SchedulingAuthorization())->authorizedDepartmentIds((int) auth()->id());

        $collegeNames = $collegeIds === []
            ? []
            : array_column(
                db_connect()->table('colleges')->whereIn('college_id', $collegeIds)->orderBy('name')->get()->getResultArray(),
                'name'
            );

        $programs   = self::programsOfColleges($collegeIds);
        $gradeModel = new GradeModel();
        $db         = db_connect();

        $deptCount = $collegeIds === [] ? 0 : $db->table('departments')->whereIn('college_id', $collegeIds)->countAllResults();

        $facultyCount = $collegeIds === [] ? 0 : $db->table('users u')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', 'faculty')
            ->whereIn('u.department_id', $collegeIds)
            ->where('u.deleted_at', null)
            ->countAllResults();

        $studentCount = $collegeIds === [] ? 0 : $db->table('users u')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', 'student')
            ->whereIn('u.department_id', $collegeIds)
            ->where('u.deleted_at', null)
            ->countAllResults();

        return view('dean/dashboard', [
            'pageTitle'         => 'Dean Dashboard',
            'collegeName'       => count($collegeNames) === 1 ? $collegeNames[0] : (($collegeNames === []) ? null : implode(', ', $collegeNames)),
            'collegeLinkId'     => count($collegeIds) === 1 ? $collegeIds[0] : null,
            'deptCount'         => $deptCount,
            'facultyCount'      => $facultyCount,
            'studentCount'      => $studentCount,
            'awaitingNoteCount' => $programs === [] ? 0 : count($gradeModel->recommendedForDean($programs)),
            'notedCount'        => $programs === [] ? 0 : count($gradeModel->notedClasses($programs)),
        ] + DeanPortal::shell('dashboard'));
    }

    public function profile()
    {
        $account   = auth()->user();
        $photoMime = db_connect()->table('users')->select('photo_mime')->where('id', (int) auth()->id())->get()->getRowArray()['photo_mime'] ?? null;

        return view('dean/profile', [
            'pageTitle' => 'Profile',
            'account'   => [
                'id'         => (int) auth()->id(),
                'username'   => $account->username ?? '',
                'email'      => $account->getEmail() ?? '',
                'photo_mime' => $photoMime,
            ],
        ] + DeanPortal::shell('profile'));
    }

    /** Same contract as StudentController::uploadPhoto() — generic users.photo_blob/photo_mime storage. */
    public function uploadPhoto()
    {
        $userId = (int) auth()->id();

        $rules = [
            'photo' => 'uploaded[photo]|max_size[photo,2048]|ext_in[photo,jpg,jpeg,png,webp]|mime_in[photo,image/jpeg,image/png,image/webp]|is_image[photo]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->to('/dean/profile')->with('errors', $this->validator->getErrors());
        }

        $file = $this->request->getFile('photo');

        if ($file === null || ! $file->isValid()) {
            return redirect()->to('/dean/profile')->with('errors', ['Upload failed. Please try again.']);
        }

        db_connect()->table('users')->where('id', $userId)->update([
            'photo_blob' => file_get_contents($file->getTempName()),
            'photo_mime' => $file->getClientMimeType(),
        ]);

        return redirect()->to('/dean/profile')->with('message', 'Profile photo updated.');
    }

    /** Same contract as StudentController::removePhoto(). */
    public function removePhoto()
    {
        db_connect()->table('users')->where('id', (int) auth()->id())->update([
            'photo_blob' => null,
            'photo_mime' => null,
        ]);

        return redirect()->to('/dean/profile')->with('message', 'Profile photo removed.');
    }

    public function updateProfile()
    {
        $username = trim((string) $this->request->getPost('username'));

        if ($username === '' || mb_strlen($username) > 100) {
            return redirect()->back()->with('errors', ['Name is required (max 100 characters).']);
        }

        if (preg_match('/[<>"`\\\\]/', $username) === 1) {
            return redirect()->back()->with('errors', ['Name cannot contain < > " ` or \ characters.']);
        }

        $users = auth()->getProvider();
        $user  = auth()->user();
        $user->username = $username;
        $users->save($user);

        return redirect()->to('/dean/profile')->with('message', 'Profile updated.');
    }

    public function updatePassword()
    {
        $current = (string) $this->request->getPost('current_password');
        $new     = (string) $this->request->getPost('new_password');
        $confirm = (string) $this->request->getPost('confirm_password');

        if ($current === '' || $new === '' || $confirm === '') {
            return redirect()->back()->with('errors', ['All password fields are required.']);
        }

        if ($new !== $confirm) {
            return redirect()->back()->with('errors', ['New password and confirmation do not match.']);
        }

        /** @var User $account */
        $account = auth()->user();

        if (! auth()->check(['email' => $account->getEmail(), 'password' => $current])->isOK()) {
            return redirect()->back()->with('errors', ['Current password is incorrect.']);
        }

        $account->password = $new;

        try {
            auth()->getProvider()->save($account);
        } catch (\Throwable $e) {
            log_message('error', 'Dean\DeanController::updatePassword: failed to save account {id} — {message}', [
                'id'      => (int) auth()->id(),
                'message' => $e->getMessage(),
            ]);

            return redirect()->back()->with('errors', ['That password was rejected. Use at least 8 characters that are not easy to guess.']);
        }

        return redirect()->to('/dean/profile')->with('message', 'Password changed.');
    }

    /**
     * Program display names across every college this dean is authorized
     * for — dean's counterpart to Chairperson\GradeApprovalController's
     * ownProgram() resolution, one level up the hierarchy (college ->
     * sub-departments -> programs, rather than sub-department -> programs
     * directly).
     *
     * @return list<string>
     */
    public static function programsOfColleges(array $collegeIds): array
    {
        if ($collegeIds === []) {
            return [];
        }

        $subDeptIds = array_column(
            db_connect()->table('departments')->select('dept_id')->whereIn('college_id', $collegeIds)->get()->getResultArray(),
            'dept_id'
        );

        if ($subDeptIds === []) {
            return [];
        }

        $deptModel = new CollegeModel();
        $programs  = [];

        foreach ($subDeptIds as $subDeptId) {
            $programs = array_merge($programs, $deptModel->programsOfSubDept((int) $subDeptId));
        }

        return array_values(array_unique($programs));
    }
}
