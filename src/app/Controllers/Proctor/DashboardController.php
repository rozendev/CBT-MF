<?php

namespace App\Controllers\Proctor;

use App\Controllers\BaseController;
use App\Libraries\RolePolicy;
use App\Models\TestModel;

class DashboardController extends BaseController
{
    protected TestModel $testModel;

    public function __construct()
    {
        $this->testModel = new TestModel();
    }

    public function index()
    {
        $session = session();
        $role    = (string) ($session->get('role') ?? '');

        $query = $this->testModel->where('is_enabled', 1);
        if (RolePolicy::isTestOwnerScoped($role)) {
            $query->where('user_id', $this->actorUserId());
        }
        $activeExams = $query->orderBy('begin_time', 'DESC')->findAll();

        $now = time();
        foreach ($activeExams as $exam) {
            if (is_object($exam)) {
                $exam->schedule_state = LiveController::resolveScheduleState($exam, $now);
            }
        }

        $userName = trim((string) ($session->get('firstname') ?? '') . ' ' . (string) ($session->get('lastname') ?? ''));
        if ($userName === '') {
            $userName = (string) ($session->get('username') ?? 'Pengawas');
        }

        $data = [
            'title'       => 'Proctor Dashboard',
            'userRole'    => $role,
            'userName'    => $userName,
            'activeExams' => $activeExams,
        ];

        return view('proctor/dashboard', $data);
    }
}
