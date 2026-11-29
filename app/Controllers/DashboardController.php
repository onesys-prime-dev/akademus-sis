<?php

namespace App\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

class DashboardController extends BaseController
{
    public function index()
    {
        if (! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        $user = auth()->user();

        if ($user->inGroup('superadmin')) {
            return redirect()->to('/admin/dashboard');
        }
        
        if ($user->inGroup('admin')) {
            return redirect()->to('/admin/dashboard');
        }

        if ($user->inGroup('registrar')) {
            return redirect()->to('/registrar/dashboard');
        }

        if ($user->inGroup('finance')) {
            return redirect()->to('/finance/dashboard');
        }

        // Leadership groups take priority over 'faculty' — a dean or
        // chairperson who also teaches (see ChairpersonController
        // ::addFacultyAccess() / Dean\CollegeController::addFacultyAccess())
        // still lands on their leadership portal first; they reach their
        // teaching view through the portal switcher in the user menu
        // instead (see layouts/admin_console.php).
        if ($user->inGroup('dean')) {
            return redirect()->to('/dean/dashboard');
        }

        if ($user->inGroup('chairperson')) {
            return redirect()->to('/chairperson/overview');
        }

        if ($user->inGroup('faculty')) {
            return redirect()->to('/faculty/dashboard');
        }

        if ($user->inGroup('student')) {
            return redirect()->to('/student/dashboard');
        }

        return redirect()->to('/');
    }
}
