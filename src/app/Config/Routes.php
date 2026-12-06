<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// ── Health Check & PWA Manifest Staf (public) ─────
$routes->get('health', 'HealthController::index');
$routes->get('manifest-staff.webmanifest', 'PwaController::staffManifest');
$routes->get('admin/backup-restore-status/(:segment)', 'Admin\BackupController::jobStatus/$1');

// ── Auth Routes (public) ────────────────────────────
$routes->get('login', 'Auth\AuthController::login');
$routes->post('login', 'Auth\AuthController::attemptLogin');
$routes->post('logout', 'Auth\AuthController::logout');
$routes->post('auth/access-request', 'Auth\AuthController::submitAccessRequest');
$routes->get('auth/access-request-status', 'Auth\AuthController::checkAccessRequestStatus');
$routes->get('queue', 'Auth\QueueController::index');
$routes->post('queue/ping', 'Auth\QueueController::ping');
$routes->get('maintenance', 'Auth\AuthController::maintenance');
$routes->match(['get', 'head'], 'seb/config.seb', 'Api\SebController::config');
$routes->match(['get', 'head'], 'safeexambrowser/SEBClientSettings.seb', 'Api\SebController::clientSettings');
$routes->match(['get', 'head'], '.well-known/SEBClientSettings.seb', 'Api\SebController::clientSettings');
$routes->get('seb/quit/(:segment)', 'Api\SebController::quit/$1');

$routes->group('api', ['filter' => 'auth'], static function ($routes) {
    // @todo remove: legacy endpoint, controller no longer exists
    // $routes->get('test-scan', 'Api\TestCheatController::test');
    $routes->post('keep-alive', 'Api\SyncController::keepAlive');
    $routes->post('seb/verify', 'Api\SebController::verify');
    
    // Static Exam API
    // init dipanggil GET oleh bundle kiosk (exam.php) dan POST oleh web
    // desktop (static_exam_template.php) — controller membaca getPost ?? getGet.
    $routes->get('exam/init', 'Api\ExamApiController::init');
    $routes->post('exam/init', 'Api\ExamApiController::init');
    $routes->post('exam/start', 'Api\ExamApiController::start');
    $routes->post('exam/autosave', 'Api\ExamApiController::autosave');
    $routes->post('exam/auto-sync', 'Api\ExamApiController::autoSync');
    $routes->get('exam/status/(:num)', 'Api\ExamStatusController::show/$1');
    $routes->post('exam/finish', 'Api\ExamApiController::finish');
    $routes->post('exam/check-score', 'Api\ExamApiController::checkScore');
    $routes->post('exam/report-cheat', 'Api\ExamApiController::reportCheat');
    $routes->post('exam/device-status', 'Api\ExamApiController::deviceStatus');
    $routes->get('exam/stream/(:num)', 'Api\ExamApiController::stream/$1');
    $routes->get('student/exams', 'Api\StudentApiController::exams');
    $routes->get('student/results', 'Api\StudentApiController::results');
    $routes->get('student/review', 'Api\StudentApiController::review');
});

// ── Kiosk & Intruder Routes (public, token/rate guarded) ──────────
$routes->group('api', static function ($routes) {
    $routes->get('kiosk/config', 'Api\KioskController::config');
    $routes->post('kiosk/verify-exit', 'Api\KioskController::verifyExit');
    $routes->post('kiosk/login-exit-token', 'Api\KioskController::loginExitToken');
    $routes->post('kiosk/can-exit', 'Api\KioskController::canExit');
    $routes->post('kiosk/offline-exit-log', 'Api\KioskController::offlineExitLog');
    $routes->post('intruder/report', 'Api\IntruderReportController::report');
});

// ── CORS Preflight (catch-all OPTIONS) ──────────────
// Preflight CORS: CorsApiFilter menangani header; rute ini memastikan
// OPTIONS ke path mana pun (login, api/*, dll) tidak 404 sebelum filter jalan.
$routes->options('(:any)', static function () {
    return \Config\Services::response()->setStatusCode(200);
});

// ── Admin Routes (role-protected) ───────────────────
$routes->group('admin', ['filter' => 'role:admin,guru'], static function ($routes) {
    $routes->get('/', 'Admin\DashboardController::index');
    $routes->get('dashboard', 'Admin\DashboardController::index');
    $routes->get('imports/status/(:segment)', 'Admin\ImportController::status/$1');
    $routes->get('imports/request/(:segment)', 'Admin\ImportController::lookup/$1');

    // ── Admin-Only Routes ───────────────────────────────
    $routes->group('', ['filter' => 'role:admin'], static function ($routes) {
        // User Management
        $routes->get('users', 'Admin\UserController::index');
        $routes->get('users/create', 'Admin\UserController::create');
        $routes->post('users/store', 'Admin\UserController::store');
        $routes->get('users/edit/(:num)', 'Admin\UserController::edit/$1');
        $routes->post('users/update/(:num)', 'Admin\UserController::update/$1');
        $routes->delete('users/delete/(:num)', 'Admin\UserController::delete/$1');
        $routes->post('users/bulk-delete', 'Admin\UserController::bulkDelete');
        $routes->post('users/bulk-assign-group', 'Admin\UserController::bulkAssignGroup');
        $routes->post('users/unlock/(:num)', 'Admin\UserController::unlock/$1');
        $routes->get('users/template', 'Admin\UserController::template');
        $routes->post('users/import', 'Admin\UserController::import');
        $routes->post('users/import-batch', 'Admin\UserController::importBatch');
        
        $routes->get('users/print-cards', 'Admin\UserController::printCardsIndex');
        $routes->post('users/print-cards/process', 'Admin\UserController::printCardsProcess');
        $routes->post('users/quick-reset-password/(:num)', 'Admin\UserController::quickResetPassword/$1');
        $routes->post('users/bulk-generate-passwords', 'Admin\UserController::bulkGeneratePasswords');
        $routes->get('users/credential-export/(:segment)', 'Admin\UserController::downloadCredentialExport/$1');

        // Groups
        $routes->get('groups', 'Admin\GroupController::index');
        $routes->get('groups/create', 'Admin\GroupController::create');
        $routes->post('groups/store', 'Admin\GroupController::store');
        $routes->post('groups/quick-store', 'Admin\GroupController::quickStore');
        $routes->get('groups/edit/(:num)', 'Admin\GroupController::edit/$1');
        $routes->post('groups/update/(:num)', 'Admin\GroupController::update/$1');
        $routes->delete('groups/delete/(:num)', 'Admin\GroupController::delete/$1');

        // Settings (sub-pages per section + legacy fallback)
        $routes->get('settings', 'Admin\SettingController::index');
        $routes->get('settings/system-info', 'Admin\SettingController::getSystemInfo');
        $routes->get('settings/log-consolidation-stats', 'Admin\SettingController::getLogConsolidationStats');
        $routes->post('settings/run-log-consolidation', 'Admin\SettingController::runLogConsolidation');
        $routes->post('settings/clear-cache', 'Admin\SettingController::clearCache');
        $routes->post('settings/reset', 'Admin\SettingController::resetSettings');
        $routes->post('settings/update', 'Admin\SettingController::update');
        $routes->get('settings/(website|appearance|exam|security|system)', 'Admin\SettingController::index/$1');
        $routes->post('settings/(website|appearance|exam|security|system)', 'Admin\SettingController::update/$1');

        // TMF / TCExam Migration Wizard (Admin-Only)
        $routes->get('settings/tmf-migration', 'Admin\TmfMigrationController::index');
        $routes->post('settings/tmf-migration/upload-chunk', 'Admin\TmfMigrationController::uploadChunk');
        $routes->post('settings/tmf-migration/enqueue', 'Admin\TmfMigrationController::enqueue');

        // Database Backup & Restore Vault (Admin-Only + Step-Up Password Re-Auth)
        $routes->get('settings/backup', 'Admin\BackupController::index');
        $routes->post('settings/backup/unlock', 'Admin\BackupController::unlock');
        $routes->post('settings/backup/lock', 'Admin\BackupController::lock');
        $routes->post('settings/backup/export', 'Admin\BackupController::export');
        $routes->post('settings/backup/upload-chunk', 'Admin\BackupController::uploadChunk');
        $routes->post('settings/backup/restore', 'Admin\BackupController::startRestore');
        $routes->get('settings/backup/rollback/(:segment)', 'Admin\BackupController::downloadRollback/$1');
        $routes->post('settings/backup/rollback/delete', 'Admin\BackupController::deleteRollback');

        // Kiosk App Management (Independent Page)
        $routes->get('kiosk', 'Admin\KioskSettingsController::index');
        $routes->post('kiosk/update', 'Admin\KioskSettingsController::update');
        $routes->get('kiosk/download-apk', 'Admin\KioskSettingsController::downloadApk');
        $routes->get('kiosk/download-bundle', 'Admin\KioskSettingsController::downloadBundle');
        $routes->post('kiosk/rebuild-bundle', 'Admin\KioskSettingsController::rebuildBundle');
        $routes->get('kiosk/apk-builder/status', 'Admin\KioskSettingsController::apkBuilderStatus');
        $routes->post('kiosk/apk-builder/build', 'Admin\KioskSettingsController::startApkBuild');
        $routes->get('kiosk/apk-builder/jobs/(:segment)', 'Admin\KioskSettingsController::apkBuildJob/$1');

        // Kiosk Live Monitoring
        $routes->get('kiosk/live', 'Admin\KioskLiveController::index');
        $routes->get('kiosk/live-data', 'Admin\KioskLiveController::data');
        $routes->post('kiosk/live/action', 'Admin\KioskLiveController::action');

        // Perangkat yang diblokir dari menjalankan aplikasi ujian
        $routes->get('kiosk/devices', 'Admin\KioskDeviceController::index');
        $routes->post('kiosk/devices/unlock', 'Admin\KioskDeviceController::unlock');

        // Analytics
        $routes->get('analytics', 'Admin\AnalyticsController::index');
        $routes->get('analytics/data', 'Admin\AnalyticsController::getData');

        // Logging / Aktivitas
        $routes->get('logging', 'Admin\LoggingController::index');
        $routes->post('logging/export', 'Admin\LoggingController::export');
        $routes->get('logging/intruders', 'Admin\LoggingController::intruders');

        // Suspend & Lock
        $routes->get('suspend', 'Admin\SuspendController::index');
        $routes->post('suspend/bulk-action', 'Admin\SuspendController::bulkAction');
        $routes->post('suspend/release/(:num)', 'Admin\SuspendController::release/$1');
        $routes->post('suspend/ban/(:num)', 'Admin\SuspendController::ban/$1');
        $routes->post('suspend/reset/(:num)', 'Admin\SuspendController::reset/$1');
        $routes->post('suspend/reset-strikes/(:num)', 'Admin\SuspendController::resetStrikes/$1');
        $routes->post('suspend/reset-login/(:num)', 'Admin\SuspendController::resetLogin/$1');
        $routes->post('suspend/unblock-ip', 'Admin\SuspendController::unblockIp');
        $routes->get('suspend/user-attempts/(:num)', 'Admin\SuspendController::getUserAttempts/$1');
        $routes->post('suspend/reset-attempt/(:num)', 'Admin\SuspendController::resetAttempt/$1');
        $routes->post('suspend/reset-attempt-strikes/(:num)', 'Admin\SuspendController::resetAttemptStrikes/$1');
    });

    // Proctor Report & Student Access Request Notifications (admin & guru terisolasi A8)
    $routes->get('notifications/proctor-reports', 'Admin\NotificationController::proctorReports');
    $routes->post('notifications/resolve-request', 'Admin\NotificationController::resolveRequest');

    // Modules
    $routes->get('modules', 'Admin\ModuleController::index');
    $routes->get('modules/create', 'Admin\ModuleController::create');
    $routes->post('modules/store', 'Admin\ModuleController::store');
    $routes->get('modules/edit/(:num)', 'Admin\ModuleController::edit/$1');
    $routes->post('modules/update/(:num)', 'Admin\ModuleController::update/$1');
    $routes->post('modules/archive/(:num)', 'Admin\ModuleController::archive/$1');
    $routes->post('modules/unarchive/(:num)', 'Admin\ModuleController::unarchive/$1');
    $routes->delete('modules/delete/(:num)', 'Admin\ModuleController::delete/$1');

    // Subjects
    $routes->get('subjects', 'Admin\SubjectController::index');
    $routes->get('subjects/create', 'Admin\SubjectController::create');
    $routes->post('subjects/store', 'Admin\SubjectController::store');
    $routes->get('subjects/edit/(:num)', 'Admin\SubjectController::edit/$1');
    $routes->post('subjects/update/(:num)', 'Admin\SubjectController::update/$1');
    $routes->delete('subjects/delete/(:num)', 'Admin\SubjectController::delete/$1');

    // Questions (Bank Soal)
    $routes->get('questions', 'Admin\QuestionController::index');
    $routes->get('questions/topics', 'Admin\QuestionController::topicsBySubject');
    $routes->get('questions/create', 'Admin\QuestionController::create');
    $routes->post('questions/store', 'Admin\QuestionController::store');
    $routes->get('questions/edit/(:num)', 'Admin\QuestionController::edit/$1');
    $routes->post('questions/update/(:num)', 'Admin\QuestionController::update/$1');
    $routes->delete('questions/delete/(:num)', 'Admin\QuestionController::delete/$1');
    $routes->get('questions/word-import', 'Admin\WordImportController::index');
    $routes->get('questions/word-import/template', 'Admin\WordImportController::downloadTemplate');
    $routes->post('questions/word-import/process', 'Admin\WordImportController::process');
    $routes->get('questions/preview/(:num)', 'Admin\QuestionController::preview/$1');
    $routes->post('questions/bulk-delete', 'Admin\QuestionController::bulkDelete');
    $routes->post('questions/upload-image', 'Admin\QuestionController::uploadImage');

    $routes->get('tests', 'Admin\TestController::index');
    $routes->get('tests/create', 'Admin\TestController::create');
    $routes->post('tests/store', 'Admin\TestController::store');
    $routes->get('tests/edit/(:num)', 'Admin\TestController::edit/$1');
    $routes->post('tests/update/(:num)', 'Admin\TestController::update/$1');
    $routes->post('tests/extend-time/(:num)', 'Admin\TestController::extendTime/$1');
    $routes->post('tests/reset-attempts/(:num)', 'Admin\TestController::resetAttempts/$1');
    $routes->post('tests/archive/(:num)', 'Admin\TestController::archive/$1');
    $routes->post('tests/unarchive/(:num)', 'Admin\TestController::unarchive/$1');
    $routes->delete('tests/delete/(:num)', 'Admin\TestController::delete/$1');
    
    // Test Configurations (Peserta & Set Soal)
    $routes->get('tests/config/(:num)', 'Admin\TestController::config/$1');
    $routes->post('tests/config/(:num)/groups', 'Admin\TestController::updateGroups/$1');
    $routes->post('tests/config/(:num)/subjects', 'Admin\TestController::addSubjectSet/$1');
    $routes->delete('tests/config/subjects/(:num)', 'Admin\TestController::deleteSubjectSet/$1');

    // Static Exam Generation
    $routes->post('tests/static/generate/(:num)', 'Admin\StaticExamController::generate/$1');
    $routes->post('tests/static/delete/(:num)', 'Admin\StaticExamController::delete/$1');

    // Export Reports
    $routes->get('reports', 'Admin\ReportController::index');
    $routes->post('reports/export', 'Admin\ReportController::export');

    // Results / Laporan Ujian
    $routes->get('results', 'Admin\ResultController::index');
    $routes->get('results/view/(:num)', 'Admin\ResultController::view/$1');
    $routes->get('results/detail/(:num)', 'Admin\ResultController::detail/$1');
    $routes->post('results/update-score', 'Admin\ResultController::updateManualScore');
    $routes->post('results/delete-attempt/(:num)', 'Admin\ResultController::deleteAttempt/$1');

    // Koreksi cepat: satu soal esai dinilai lintas siswa dalam satu layar.
    $routes->get('results/grade/(:num)', 'Admin\ResultController::gradeRedirect/$1');
    $routes->get('results/grade/(:num)/(:num)', 'Admin\ResultController::grade/$1/$2');
    $routes->get('results/grade-data/(:num)/(:num)', 'Admin\ResultController::gradeData/$1/$2');
    $routes->post('results/grade-save', 'Admin\ResultController::gradeSave');

    // Analisis butir soal: tingkat kesukaran, daya beda, pengecoh, reliabilitas.
    // Ketiganya hanya membaca — tidak ada penulisan di jalur ini.
    $routes->get('results/analysis/(:num)', 'Admin\ItemAnalysisController::show/$1');
    $routes->get('results/analysis-data/(:num)', 'Admin\ItemAnalysisController::data/$1');
    $routes->get('results/analysis-export/(:num)', 'Admin\ItemAnalysisController::export/$1');

    // Analitik hasil ujian: distribusi nilai, kuartil/box-plot, simulasi KKM,
    // perbandingan kelas, dan sinyal proctoring. Hanya membaca (SELECT).
    $routes->get('results/analytics/(:num)', 'Admin\ResultAnalyticsController::show/$1');
    $routes->get('results/analytics-data/(:num)', 'Admin\ResultAnalyticsController::data/$1');

    // Modul Pembelajaran (Opt-In: enable_learning_module)
    $routes->get('announcements', 'Admin\AnnouncementController::index');
    $routes->get('announcements/create', 'Admin\AnnouncementController::create');
    $routes->post('announcements/store', 'Admin\AnnouncementController::store');
    $routes->get('announcements/edit/(:num)', 'Admin\AnnouncementController::edit/$1');
    $routes->post('announcements/update/(:num)', 'Admin\AnnouncementController::update/$1');
    $routes->post('announcements/delete/(:num)', 'Admin\AnnouncementController::delete/$1');

    $routes->get('materials', 'Admin\MaterialController::index');
    $routes->get('materials/create', 'Admin\MaterialController::create');
    $routes->post('materials/store', 'Admin\MaterialController::store');
    $routes->get('materials/edit/(:num)', 'Admin\MaterialController::edit/$1');
    $routes->post('materials/update/(:num)', 'Admin\MaterialController::update/$1');
    $routes->post('materials/delete/(:num)', 'Admin\MaterialController::delete/$1');
    $routes->get('materials/download/(:num)', 'Admin\MaterialController::download/$1');

    $routes->get('assignments', 'Admin\AssignmentController::index');
    $routes->get('assignments/create', 'Admin\AssignmentController::create');
    $routes->post('assignments/store', 'Admin\AssignmentController::store');
    $routes->get('assignments/edit/(:num)', 'Admin\AssignmentController::edit/$1');
    $routes->post('assignments/update/(:num)', 'Admin\AssignmentController::update/$1');
    $routes->post('assignments/delete/(:num)', 'Admin\AssignmentController::delete/$1');
    $routes->get('assignments/download/(:num)', 'Admin\AssignmentController::downloadAttachment/$1');
    $routes->get('assignments/submissions/(:num)', 'Admin\AssignmentController::submissions/$1');
    $routes->post('assignments/grade/(:num)', 'Admin\AssignmentController::grade/$1');
    $routes->get('assignments/submission-download/(:num)', 'Admin\AssignmentController::downloadSubmission/$1');
});

// ── Student Routes (role-protected: siswa, admin, guru) ───────────
$routes->group('student', ['filter' => 'role:siswa,admin,guru'], static function ($routes) {
    $routes->get('/', 'Student\DashboardController::index');
    $routes->get('dashboard', 'Student\DashboardController::index');
    
    // Exam taking flows will go here
    $routes->get('exam/prepare/(:num)', 'Student\ExamController::prepare/$1');
    $routes->post('exam/start/(:num)', 'Student\ExamController::start/$1');
    $routes->group('exam', static function ($routes) {
        $routes->get('take/(:num)', 'Student\ExamController::take/$1');
        // @todo remove: legacy SSE endpoint, controller no longer exists
        // $routes->get('stream/(:num)', 'Student\SseController::stream/$1');
        $routes->post('autosave', 'Student\ExamController::saveAnswer');
        $routes->post('auto-sync', 'Student\ExamController::autoSync');
    });
    $routes->post('exam/report-cheat', 'Student\ExamController::reportCheat');

    $routes->post('exam/check-score', 'Student\ExamController::checkCurrentScore');
    $routes->post('exam/finish/(:num)', 'Student\ExamController::finish/$1');
    
    // Results / Feedback
    $routes->get('results/view/(:num)', 'Student\ResultController::view/$1');
    $routes->get('results/review/(:num)', 'Student\ResultController::review/$1');

    // Modul Pembelajaran Siswa (Opt-In: enable_learning_module)
    $routes->get('announcements', 'Student\LearningController::announcements');
    $routes->get('materials', 'Student\LearningController::materials');
    $routes->get('materials/(:num)', 'Student\LearningController::materialDetail/$1');
    $routes->get('materials/download/(:num)', 'Student\LearningController::downloadMaterial/$1');
    $routes->get('assignments', 'Student\LearningController::assignments');
    $routes->get('assignments/(:num)', 'Student\LearningController::assignmentDetail/$1');
    $routes->post('assignments/submit/(:num)', 'Student\LearningController::submitAssignment/$1');
    $routes->get('assignments/download/(:num)', 'Student\LearningController::downloadAssignment/$1');
    $routes->get('assignments/my-file/(:num)', 'Student\LearningController::downloadMySubmission/$1');
});

// ── Proctor Routes (role-protected: guru, admin, proctor) ───
$routes->group('proctor', ['filter' => 'role:guru,admin,proctor'], static function ($routes) {
    $routes->get('/', 'Proctor\DashboardController::index');
    $routes->get('dashboard', 'Proctor\DashboardController::index');
    $routes->get('live/(:num)', 'Proctor\LiveController::monitor/$1');
    $routes->get('live/(:num)/snapshot', 'Proctor\LiveController::snapshot/$1');
    $routes->post('live/eject-student', 'Proctor\LiveController::ejectStudent');
    $routes->post('live/unban-student', 'Proctor\LiveController::unbanStudent');
    $routes->post('live/force-finish', 'Proctor\LiveController::forceFinishStudent');
    $routes->post('live/undo-force-finish', 'Proctor\LiveController::undoForceFinishStudent');
    $routes->post('live/report-student', 'Proctor\LiveController::reportStudent');

    // Delegasi Keamanan Pengawas (toggleable di /admin/settings/security & ter-scope ruang/grup)
    $routes->get('suspend', 'Admin\SuspendController::index');
    $routes->post('suspend/bulk-action', 'Admin\SuspendController::bulkAction');
    $routes->post('suspend/release/(:num)', 'Admin\SuspendController::release/$1');
    $routes->post('suspend/ban/(:num)', 'Admin\SuspendController::ban/$1');
    $routes->post('suspend/reset/(:num)', 'Admin\SuspendController::reset/$1');
    $routes->post('suspend/reset-strikes/(:num)', 'Admin\SuspendController::resetStrikes/$1');
    $routes->post('suspend/reset-login/(:num)', 'Admin\SuspendController::resetLogin/$1');
    $routes->post('suspend/unblock-ip', 'Admin\SuspendController::unblockIp');
    $routes->get('suspend/user-attempts/(:num)', 'Admin\SuspendController::getUserAttempts/$1');
    $routes->post('suspend/reset-attempt/(:num)', 'Admin\SuspendController::resetAttempt/$1');
    $routes->post('suspend/reset-attempt-strikes/(:num)', 'Admin\SuspendController::resetAttemptStrikes/$1');

    $routes->get('kiosk/devices', 'Admin\KioskDeviceController::index');
    $routes->post('kiosk/devices/unlock', 'Admin\KioskDeviceController::unlock');
});

// ── Default Route ───────────────────────────────────
$routes->get('static/(:any)', 'Student\StaticAssetController::serve/$1', ['filter' => 'auth']);
$routes->get('/', 'Home::index');
$routes->get('lang/(:segment)', 'LanguageController::switchLanguage/$1');
