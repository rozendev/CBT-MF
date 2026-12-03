<?php

namespace App\Controllers\Proctor;

use App\Controllers\BaseController;
use App\Libraries\ProctorScope;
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
        $actorId = $this->actorUserId();

        $query = $this->testModel->where('is_enabled', 1);
        if (RolePolicy::isTestOwnerScoped($role)) {
            $query->where('user_id', $actorId);
        }
        $activeExams = $query->orderBy('begin_time', 'DESC')->findAll();

        // Filter ujian khusus ruang/grup yang ditugaskan kepada Proktor (bila ada di user_groups).
        $scopeGroupNames = ProctorScope::assignedGroupNames($role, $actorId);
        if ($scopeGroupNames !== [] && $activeExams !== []) {
            $allTestIds = array_values(array_filter(array_map(
                static fn ($exam): int => is_object($exam) ? (int) ($exam->id ?? 0) : 0,
                $activeExams
            )));
            $allowedTestIds = ProctorScope::filterTestIds($role, $actorId, $allTestIds);
            if ($allowedTestIds !== null) {
                $allowedSet  = array_flip($allowedTestIds);
                $activeExams = array_values(array_filter(
                    $activeExams,
                    static fn ($exam): bool => is_object($exam) && isset($allowedSet[(int) ($exam->id ?? 0)])
                ));
            }
        }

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
            'title'           => 'Proctor Dashboard',
            'userRole'        => $role,
            'userName'        => $userName,
            'activeExams'     => $activeExams,
            'scopeGroupNames' => $scopeGroupNames,
        ];

        return view('proctor/dashboard', $data);
    }
}
