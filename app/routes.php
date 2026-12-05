<?php

declare(strict_types=1);

/*
 * Every URL of the application, in one place.
 *
 * - URLs are Albanian without diacritics; controllers are English.
 * - Access is decided here, on route GROUPS, so a new page cannot forget it:
 *     auth              signed in
 *     password.changed  no longer using the school-issued temporary password
 *     role:…            the right role (anything else → 403)
 * - All POST routes are CSRF-protected automatically by the router.
 */

use App\Controllers\Account\NotificationController;
use App\Controllers\Account\ProfileController;
use App\Controllers\AssistantController;
use App\Controllers\CronController;
use App\Controllers\HealthController;
use App\Controllers\Admin\ActivityController as AdminActivity;
use App\Controllers\Admin\AnnouncementController as AdminAnnouncements;
use App\Controllers\Admin\AssignmentController as AdminAssignments;
use App\Controllers\Admin\BellScheduleController as AdminBells;
use App\Controllers\Admin\CategoryController as AdminCategories;
use App\Controllers\Admin\ClassController as AdminClasses;
use App\Controllers\Admin\DashboardController as AdminDashboard;
use App\Controllers\Admin\DutyController as AdminDuty;
use App\Controllers\Admin\GradeController as AdminGrades;
use App\Controllers\Admin\MarkController as AdminMarks;
use App\Controllers\Admin\MessageController as AdminMessages;
use App\Controllers\Admin\PostController as AdminPosts;
use App\Controllers\Admin\RoomController as AdminRooms;
use App\Controllers\Admin\ScheduleController as AdminSchedule;
use App\Controllers\Admin\ScheduleSheetController as AdminScheduleSheet;
use App\Controllers\Admin\SettingsController as AdminSettings;
use App\Controllers\Admin\SiteContentController as AdminSite;
use App\Controllers\Admin\SlipController as AdminSlips;
use App\Controllers\Admin\StatisticsController as AdminStatistics;
use App\Controllers\Admin\StudentController as AdminStudents;
use App\Controllers\Admin\SubjectController as AdminSubjects;
use App\Controllers\Admin\TeacherController as AdminTeachers;
use App\Controllers\Admin\UserController as AdminUsers;
use App\Controllers\Admin\YearController as AdminYears;
use App\Controllers\Auth\LoginController;
use App\Controllers\Auth\PasswordController;
use App\Controllers\Dev\StyleGuideController;
use App\Controllers\Dev\SystemController;
use App\Controllers\FileController;
use App\Controllers\Site\ContactController;
use App\Controllers\Site\HomeController;
use App\Controllers\Site\NewsController;
use App\Controllers\Site\SchoolController;
use App\Controllers\Student\AnnouncementController as StudentAnnouncements;
use App\Controllers\Student\AssessmentController as StudentAssessments;
use App\Controllers\Student\AssignmentController as StudentAssignments;
use App\Controllers\Student\DashboardController as StudentDashboard;
use App\Controllers\Student\GradeController as StudentGrades;
use App\Controllers\Student\ScheduleController as StudentSchedule;
use App\Controllers\Student\SubjectController as StudentSubjects;
use App\Controllers\Teacher\AnnouncementController as TeacherAnnouncements;
use App\Controllers\Teacher\AssessmentController as TeacherAssessments;
use App\Controllers\Teacher\AssignmentController as TeacherAssignments;
use App\Controllers\Teacher\ClassController as TeacherClasses;
use App\Controllers\Teacher\DashboardController as TeacherDashboard;
use App\Controllers\Teacher\GradeBookController as TeacherGradeBook;
use App\Controllers\Teacher\MarkController as TeacherMarks;
use App\Controllers\Teacher\ScheduleController as TeacherSchedule;
use App\Controllers\Teacher\SubmissionController as TeacherSubmissions;
use App\Core\Router;

/** @var Router $router */

// ---------------------------------------------------------------------
// Public website
// ---------------------------------------------------------------------
$router->get('/', [HomeController::class, 'index'], 'home');
$router->get('/lajme', [NewsController::class, 'index'], 'news');
$router->get('/lajme/kategoria/{slug:[a-z0-9-]+}', [NewsController::class, 'category'], 'news.category');
$router->get('/lajme/{slug:[a-z0-9-]+}', [NewsController::class, 'show'], 'news.show');
$router->get('/rreth-nesh', [SchoolController::class, 'about'], 'about');
$router->get('/programet', [SchoolController::class, 'programs'], 'programs');
$router->get('/pyetje-te-shpeshta', [SchoolController::class, 'faq'], 'faq');
// The staff and their names are for the school's own users: a visitor is asked to sign in first
$router->group(['middleware' => ['auth', 'password.changed']], function (Router $r): void {
    $r->get('/stafi', [SchoolController::class, 'staff'], 'staff');
});

// Render's health check (T26): PHP answers, with or without the database
$router->get('/gjendja', [HealthController::class, 'show'], 'health');

// The scheduler's call (T29): wakes the free service and asks the database; only with X-Cron-Secret
$router->group(['middleware' => ['cron']], function (Router $r): void {
    $r->get('/cron', [CronController::class, 'ping'], 'cron');
});

// The assistant (T25), for visitors and signed-in readers alike; its answers depend on who asks
$router->post('/asistenti', [AssistantController::class, 'ask'], 'assistant.ask');
$router->post('/asistenti/rifillo', [AssistantController::class, 'restart'], 'assistant.restart');
$router->get('/kontakti', [ContactController::class, 'show'], 'contact');
$router->post('/kontakti', [ContactController::class, 'send'], 'contact.send');

// ---------------------------------------------------------------------
// Signing in and out (there is no sign-up: accounts come from the school)
// ---------------------------------------------------------------------
$router->group(['middleware' => ['guest']], function (Router $r): void {
    $r->get('/hyr', [LoginController::class, 'show'], 'login');
    $r->post('/hyr', [LoginController::class, 'login'], 'login.submit');
});

$router->post('/dil', [LoginController::class, 'logout'], 'logout');

$router->group(['middleware' => ['auth']], function (Router $r): void {
    $r->get('/ndrysho-fjalekalimin', [PasswordController::class, 'show'], 'password.first');
    $r->post('/ndrysho-fjalekalimin', [PasswordController::class, 'update'], 'password.first.submit');
});

// ---------------------------------------------------------------------
// Portal — shared by every role
// ---------------------------------------------------------------------
$router->group(['middleware' => ['auth', 'password.changed']], function (Router $r): void {
    $r->get('/paneli', [ProfileController::class, 'home'], 'dashboard');
    $r->get('/profili', [ProfileController::class, 'show'], 'profile');
    $r->post('/profili', [ProfileController::class, 'update'], 'profile.update');
    $r->post('/profili/fjalekalimi', [ProfileController::class, 'updatePassword'], 'profile.password');

    // Private files (homework materials …), streamed after the same policy check as their page
    $r->get('/skedari/{type:[a-z]+}/{id:\d+}', [FileController::class, 'download'], 'file');

    // Notifications (the bell): the list; opening one marks it as read; all as read
    $r->get('/lajmerimet', [NotificationController::class, 'index'], 'notifications');
    $r->post('/lajmerimet/lexuar', [NotificationController::class, 'readAll'], 'notifications.read');
    $r->post('/lajmerimet/{id:\d+}', [NotificationController::class, 'open'], 'notifications.open');
});

// ---------------------------------------------------------------------
// Portal — one area per role
// ---------------------------------------------------------------------
$router->group(['prefix' => '/nxenesi', 'middleware' => ['auth', 'password.changed', 'role:student']], function (Router $r): void {
    $r->get('/', [StudentDashboard::class, 'index'], 'student.dashboard');
    $r->get('/orari', [StudentSchedule::class, 'index'], 'student.schedule');
    $r->post('/orari/lexuar', [StudentSchedule::class, 'dismiss'], 'student.schedule.dismiss');
    $r->get('/lendet', [StudentSubjects::class, 'index'], 'student.subjects');
    $r->get('/lendet/{id:\d+}', [StudentSubjects::class, 'show'], 'student.subjects.show');
    $r->get('/detyrat', [StudentAssignments::class, 'index'], 'student.assignments');
    $r->get('/detyrat/{id:\d+}', [StudentAssignments::class, 'show'], 'student.assignments.show');
    $r->post('/detyrat/{id:\d+}/dorezo', [StudentAssignments::class, 'submit'], 'student.assignments.submit');
    $r->get('/vleresimet', [StudentAssessments::class, 'index'], 'student.assessments');
    $r->get('/notat', [StudentGrades::class, 'index'], 'student.grades');
    $r->get('/njoftimet', [StudentAnnouncements::class, 'index'], 'student.announcements');
});

$router->group(['prefix' => '/mesimdhenesi', 'middleware' => ['auth', 'password.changed', 'role:teacher']], function (Router $r): void {
    $r->get('/', [TeacherDashboard::class, 'index'], 'teacher.dashboard');
    $r->get('/orari', [TeacherSchedule::class, 'index'], 'teacher.schedule');
    $r->get('/klasat', [TeacherClasses::class, 'index'], 'teacher.classes');
    $r->get('/klasat/{id:\d+}', [TeacherClasses::class, 'show'], 'teacher.classes.show');

    // Homework and projects: drafts, publishing, materials
    $r->get('/detyrat', [TeacherAssignments::class, 'index'], 'teacher.assignments');
    $r->get('/detyrat/krijo', [TeacherAssignments::class, 'create'], 'teacher.assignments.create');
    $r->post('/detyrat/krijo', [TeacherAssignments::class, 'store'], 'teacher.assignments.store');
    $r->get('/detyrat/{id:\d+}', [TeacherAssignments::class, 'show'], 'teacher.assignments.show');
    $r->get('/detyrat/{id:\d+}/ndrysho', [TeacherAssignments::class, 'edit'], 'teacher.assignments.edit');
    $r->post('/detyrat/{id:\d+}/ndrysho', [TeacherAssignments::class, 'update'], 'teacher.assignments.update');
    $r->post('/detyrat/{id:\d+}/publiko', [TeacherAssignments::class, 'publish'], 'teacher.assignments.publish');
    $r->post('/detyrat/{id:\d+}/skice', [TeacherAssignments::class, 'unpublish'], 'teacher.assignments.unpublish');
    $r->post('/detyrat/{id:\d+}/fshij', [TeacherAssignments::class, 'destroy'], 'teacher.assignments.destroy');

    // What one student handed in, and the teacher's review: a mark with a comment, or back for revision
    $r->get('/dorezimet/{id:\d+}', [TeacherSubmissions::class, 'show'], 'teacher.submissions.show');
    $r->post('/dorezimet/{id:\d+}/vlereso', [TeacherSubmissions::class, 'review'], 'teacher.submissions.review');

    // Tests and other assessments of the whole class: announced ahead, results in one grid
    $r->get('/vleresimet', [TeacherAssessments::class, 'index'], 'teacher.assessments');
    $r->get('/vleresimet/krijo', [TeacherAssessments::class, 'create'], 'teacher.assessments.create');
    $r->post('/vleresimet/krijo', [TeacherAssessments::class, 'store'], 'teacher.assessments.store');
    $r->get('/vleresimet/{id:\d+}', [TeacherAssessments::class, 'show'], 'teacher.assessments.show');
    $r->get('/vleresimet/{id:\d+}/ndrysho', [TeacherAssessments::class, 'edit'], 'teacher.assessments.edit');
    $r->post('/vleresimet/{id:\d+}/ndrysho', [TeacherAssessments::class, 'update'], 'teacher.assessments.update');
    $r->post('/vleresimet/{id:\d+}/fshij', [TeacherAssessments::class, 'destroy'], 'teacher.assessments.destroy');
    $r->post('/vleresimet/{id:\d+}/rezultatet', [TeacherAssessments::class, 'results'], 'teacher.assessments.results');

    // The grade book of a class-subject: marks per term, averages, term grades; one student's marks
    $r->get('/klasat/{id:\d+}/ditari', [TeacherGradeBook::class, 'show'], 'teacher.gradebook');
    $r->post('/klasat/{id:\d+}/ditari/nota', [TeacherGradeBook::class, 'storeMark'], 'teacher.gradebook.mark');
    $r->post('/klasat/{id:\d+}/ditari/gjysmevjetori', [TeacherGradeBook::class, 'saveTermGrades'], 'teacher.gradebook.term');
    $r->get('/klasat/{id:\d+}/nxenesit/{studentId:\d+}', [TeacherGradeBook::class, 'student'], 'teacher.gradebook.student');

    // A mark entered by hand: change or delete it
    $r->get('/notat/{id:\d+}', [TeacherMarks::class, 'edit'], 'teacher.marks.edit');
    $r->post('/notat/{id:\d+}', [TeacherMarks::class, 'update'], 'teacher.marks.update');
    $r->post('/notat/{id:\d+}/fshij', [TeacherMarks::class, 'destroy'], 'teacher.marks.destroy');

    // Announcements: what is for them, and their own for the classes they teach or lead
    $r->get('/njoftimet', [TeacherAnnouncements::class, 'index'], 'teacher.announcements');
    $r->get('/njoftimet/krijo', [TeacherAnnouncements::class, 'create'], 'teacher.announcements.create');
    $r->post('/njoftimet/krijo', [TeacherAnnouncements::class, 'store'], 'teacher.announcements.store');
    $r->get('/njoftimet/{id:\d+}/ndrysho', [TeacherAnnouncements::class, 'edit'], 'teacher.announcements.edit');
    $r->post('/njoftimet/{id:\d+}/ndrysho', [TeacherAnnouncements::class, 'update'], 'teacher.announcements.update');
    $r->post('/njoftimet/{id:\d+}/fshij', [TeacherAnnouncements::class, 'destroy'], 'teacher.announcements.destroy');
});

$router->group(['prefix' => '/admin', 'middleware' => ['auth', 'password.changed', 'role:admin']], function (Router $r): void {
    $r->get('/', [AdminDashboard::class, 'index'], 'admin.dashboard');

    // Classes: add/edit, their students, and who teaches each subject
    $r->get('/klasat', [AdminClasses::class, 'index'], 'admin.classes');
    $r->get('/klasat/shto', [AdminClasses::class, 'create'], 'admin.classes.create');
    $r->post('/klasat/shto', [AdminClasses::class, 'store'], 'admin.classes.store');
    $r->get('/klasat/{id:\d+}', [AdminClasses::class, 'show'], 'admin.classes.show');
    $r->get('/klasat/{id:\d+}/ndrysho', [AdminClasses::class, 'edit'], 'admin.classes.edit');
    $r->post('/klasat/{id:\d+}/ndrysho', [AdminClasses::class, 'update'], 'admin.classes.update');
    $r->post('/klasat/{id:\d+}/fshij', [AdminClasses::class, 'destroy'], 'admin.classes.destroy');
    $r->post('/klasat/{id:\d+}/lendet', [AdminClasses::class, 'saveSubjects'], 'admin.classes.subjects');
    $r->post('/klasat/{id:\d+}/lendet/shto', [AdminClasses::class, 'addSubject'], 'admin.classes.subjects.add');
    $r->post('/klasat/{id:\d+}/lendet/hiq', [AdminClasses::class, 'removeSubject'], 'admin.classes.subjects.remove');

    // Timetable: the whole school per shift, one class's week, the bell schedule
    $r->get('/orari', [AdminSchedule::class, 'index'], 'admin.schedule');
    $r->get('/orari/klasa/{id:\d+}', [AdminSchedule::class, 'edit'], 'admin.schedule.class');
    $r->post('/orari/klasa/{id:\d+}', [AdminSchedule::class, 'update'], 'admin.schedule.class.update');
    $r->get('/orari/mesimdhenesi/{id:\d+}', [AdminSchedule::class, 'teacher'], 'admin.schedule.teacher');
    // The timetable in numbers, as the school prints it
    $r->get('/orari/numrat', [AdminScheduleSheet::class, 'index'], 'admin.schedule.sheet');
    $r->post('/orari/numrat/{shift:\d+}', [AdminScheduleSheet::class, 'update'], 'admin.schedule.sheet.update');
    $r->post('/orari/numrat/{shift:\d+}/apliko', [AdminScheduleSheet::class, 'apply'], 'admin.schedule.sheet.apply');
    $r->get('/orari/oret', [AdminBells::class, 'edit'], 'admin.bells');
    $r->post('/orari/oret/{shift:\d+}', [AdminBells::class, 'update'], 'admin.bells.update');

    // Daily duty (kujdestaria e ditës): who keeps watch in the hall and on each floor
    $r->get('/kujdestaria', [AdminDuty::class, 'index'], 'admin.duty');
    $r->post('/kujdestaria/vendet/shto', [AdminDuty::class, 'storePost'], 'admin.duty.posts.store');
    $r->post('/kujdestaria/vendet/{id:\d+}', [AdminDuty::class, 'updatePost'], 'admin.duty.posts.update');
    $r->post('/kujdestaria/vendet/{id:\d+}/fshij', [AdminDuty::class, 'destroyPost'], 'admin.duty.posts.destroy');
    $r->post('/kujdestaria/{shift:\d+}', [AdminDuty::class, 'update'], 'admin.duty.update');

    // Curriculum: grades and the subjects they study
    $r->get('/plani-mesimor', [AdminGrades::class, 'index'], 'admin.grades');
    $r->post('/plani-mesimor/shto', [AdminGrades::class, 'store'], 'admin.grades.store');
    $r->get('/plani-mesimor/{level:\d+}', [AdminGrades::class, 'edit'], 'admin.grades.edit');
    $r->post('/plani-mesimor/{level:\d+}', [AdminGrades::class, 'update'], 'admin.grades.update');
    $r->post('/plani-mesimor/{level:\d+}/fshij', [AdminGrades::class, 'destroy'], 'admin.grades.destroy');

    // Subjects
    $r->get('/lendet', [AdminSubjects::class, 'index'], 'admin.subjects');
    $r->get('/lendet/shto', [AdminSubjects::class, 'create'], 'admin.subjects.create');
    $r->post('/lendet/shto', [AdminSubjects::class, 'store'], 'admin.subjects.store');
    $r->get('/lendet/{id:\d+}/ndrysho', [AdminSubjects::class, 'edit'], 'admin.subjects.edit');
    $r->post('/lendet/{id:\d+}/ndrysho', [AdminSubjects::class, 'update'], 'admin.subjects.update');
    $r->post('/lendet/{id:\d+}/fshij', [AdminSubjects::class, 'destroy'], 'admin.subjects.destroy');

    // Rooms
    $r->get('/sallat', [AdminRooms::class, 'index'], 'admin.rooms');
    $r->post('/sallat/shto', [AdminRooms::class, 'store'], 'admin.rooms.store');
    $r->get('/sallat/{id:\d+}/ndrysho', [AdminRooms::class, 'edit'], 'admin.rooms.edit');
    $r->post('/sallat/{id:\d+}/ndrysho', [AdminRooms::class, 'update'], 'admin.rooms.update');
    $r->post('/sallat/{id:\d+}/fshij', [AdminRooms::class, 'destroy'], 'admin.rooms.destroy');

    // School years and semesters
    $r->get('/vitet-shkollore', [AdminYears::class, 'index'], 'admin.years');
    $r->post('/vitet-shkollore/shto', [AdminYears::class, 'store'], 'admin.years.store');
    $r->get('/vitet-shkollore/{id:\d+}/ndrysho', [AdminYears::class, 'edit'], 'admin.years.edit');
    $r->post('/vitet-shkollore/{id:\d+}/ndrysho', [AdminYears::class, 'update'], 'admin.years.update');
    $r->post('/vitet-shkollore/{id:\d+}/aktual', [AdminYears::class, 'makeCurrent'], 'admin.years.current');
    // The end of the school year (W8): the classes move one grade up into this year
    $r->get('/vitet-shkollore/{id:\d+}/kalimi', [AdminYears::class, 'rollover'], 'admin.years.rollover');
    $r->post('/vitet-shkollore/{id:\d+}/kalimi', [AdminYears::class, 'runRollover'], 'admin.years.rollover.run');

    // Students
    $r->get('/nxenesit', [AdminStudents::class, 'index'], 'admin.students');
    $r->get('/nxenesit/shto', [AdminStudents::class, 'create'], 'admin.students.create');
    $r->post('/nxenesit/shto', [AdminStudents::class, 'store'], 'admin.students.store');
    $r->post('/nxenesit/fletet', [AdminStudents::class, 'issueForClass'], 'admin.students.slips');

    // Teachers
    $r->get('/mesimdhenesit', [AdminTeachers::class, 'index'], 'admin.teachers');
    $r->get('/mesimdhenesit/shto', [AdminTeachers::class, 'create'], 'admin.teachers.create');
    $r->post('/mesimdhenesit/shto', [AdminTeachers::class, 'store'], 'admin.teachers.store');
    $r->post('/mesimdhenesit/fletet', [AdminTeachers::class, 'issueMissing'], 'admin.teachers.slips');

    // Every account; administrators; the shared edit page
    $r->get('/perdoruesit', [AdminUsers::class, 'index'], 'admin.users');
    $r->get('/perdoruesit/shto', [AdminUsers::class, 'create'], 'admin.users.create');
    $r->post('/perdoruesit/shto', [AdminUsers::class, 'store'], 'admin.users.store');
    $r->get('/perdoruesit/{id:\d+}/ndrysho', [AdminUsers::class, 'edit'], 'admin.users.edit');
    $r->post('/perdoruesit/{id:\d+}/ndrysho', [AdminUsers::class, 'update'], 'admin.users.update');
    $r->post('/perdoruesit/{id:\d+}/fleta', [AdminUsers::class, 'issue'], 'admin.users.slip');
    $r->post('/perdoruesit/{id:\d+}/statusi', [AdminUsers::class, 'status'], 'admin.users.status');

    // Marks across the school, and corrections with a reason (logged)
    $r->get('/notat', [AdminMarks::class, 'index'], 'admin.marks');
    $r->get('/notat/{id:\d+}', [AdminMarks::class, 'edit'], 'admin.marks.edit');
    $r->post('/notat/{id:\d+}', [AdminMarks::class, 'correct'], 'admin.marks.correct');
    $r->get('/notat/gjysmevjetori/{id:\d+}', [AdminMarks::class, 'editTermGrade'], 'admin.marks.term');
    $r->post('/notat/gjysmevjetori/{id:\d+}', [AdminMarks::class, 'correctTermGrade'], 'admin.marks.term.correct');

    // Announcements for everyone, the students, the teachers or one class; any of them changed or deleted
    $r->get('/njoftimet', [AdminAnnouncements::class, 'index'], 'admin.announcements');
    $r->get('/njoftimet/shto', [AdminAnnouncements::class, 'create'], 'admin.announcements.create');
    $r->post('/njoftimet/shto', [AdminAnnouncements::class, 'store'], 'admin.announcements.store');
    $r->get('/njoftimet/{id:\d+}/ndrysho', [AdminAnnouncements::class, 'edit'], 'admin.announcements.edit');
    $r->post('/njoftimet/{id:\d+}/ndrysho', [AdminAnnouncements::class, 'update'], 'admin.announcements.update');
    $r->post('/njoftimet/{id:\d+}/fshij', [AdminAnnouncements::class, 'destroy'], 'admin.announcements.destroy');

    // News for the public site: drafts, publishing, covers; and the sections they belong to
    $r->get('/lajmet', [AdminPosts::class, 'index'], 'admin.posts');
    $r->get('/lajmet/shto', [AdminPosts::class, 'create'], 'admin.posts.create');
    $r->post('/lajmet/shto', [AdminPosts::class, 'store'], 'admin.posts.store');
    $r->get('/lajmet/{id:\d+}', [AdminPosts::class, 'show'], 'admin.posts.show');
    $r->get('/lajmet/{id:\d+}/ndrysho', [AdminPosts::class, 'edit'], 'admin.posts.edit');
    $r->post('/lajmet/{id:\d+}/ndrysho', [AdminPosts::class, 'update'], 'admin.posts.update');
    $r->post('/lajmet/{id:\d+}/publiko', [AdminPosts::class, 'publish'], 'admin.posts.publish');
    $r->post('/lajmet/{id:\d+}/skice', [AdminPosts::class, 'unpublish'], 'admin.posts.unpublish');
    $r->post('/lajmet/{id:\d+}/fshij', [AdminPosts::class, 'destroy'], 'admin.posts.destroy');
    $r->get('/kategorite', [AdminCategories::class, 'index'], 'admin.categories');
    $r->post('/kategorite/shto', [AdminCategories::class, 'store'], 'admin.categories.store');
    $r->post('/kategorite/{id:\d+}', [AdminCategories::class, 'update'], 'admin.categories.update');
    $r->post('/kategorite/{id:\d+}/fshij', [AdminCategories::class, 'destroy'], 'admin.categories.destroy');

    // Homework oversight: every assignment of the year, read-only
    $r->get('/detyrat', [AdminAssignments::class, 'index'], 'admin.assignments');
    $r->get('/detyrat/{id:\d+}', [AdminAssignments::class, 'show'], 'admin.assignments.show');
    $r->get('/dorezimet/{id:\d+}', [AdminAssignments::class, 'submission'], 'admin.submissions.show');

    // The contact form's inbox
    $r->get('/mesazhet', [AdminMessages::class, 'index'], 'admin.messages');
    $r->get('/mesazhet/{id:\d+}', [AdminMessages::class, 'show'], 'admin.messages.show');
    $r->post('/mesazhet/{id:\d+}/hap', [AdminMessages::class, 'open'], 'admin.messages.open');
    $r->post('/mesazhet/{id:\d+}/palexuar', [AdminMessages::class, 'unread'], 'admin.messages.unread');
    $r->post('/mesazhet/{id:\d+}/fshij', [AdminMessages::class, 'destroy'], 'admin.messages.destroy');

    // The public site's content: the school's details, the questions, the links
    $r->get('/faqja', [AdminSite::class, 'info'], 'admin.site');
    $r->post('/faqja', [AdminSite::class, 'saveInfo'], 'admin.site.save');
    $r->get('/faqja/pyetjet', [AdminSite::class, 'faqs'], 'admin.site.faqs');
    $r->post('/faqja/pyetjet/shto', [AdminSite::class, 'storeFaq'], 'admin.site.faqs.store');
    $r->post('/faqja/pyetjet/{id:\d+}', [AdminSite::class, 'updateFaq'], 'admin.site.faqs.update');
    $r->post('/faqja/pyetjet/{id:\d+}/fshij', [AdminSite::class, 'destroyFaq'], 'admin.site.faqs.destroy');
    $r->get('/faqja/lidhjet', [AdminSite::class, 'links'], 'admin.site.links');
    $r->post('/faqja/lidhjet/shto', [AdminSite::class, 'storeLink'], 'admin.site.links.store');
    $r->post('/faqja/lidhjet/{id:\d+}', [AdminSite::class, 'updateLink'], 'admin.site.links.update');
    $r->post('/faqja/lidhjet/{id:\d+}/fshij', [AdminSite::class, 'destroyLink'], 'admin.site.links.destroy');

    // How the platform works; the year in figures; who did what
    $r->get('/cilesimet', [AdminSettings::class, 'edit'], 'admin.settings');
    $r->post('/cilesimet', [AdminSettings::class, 'update'], 'admin.settings.update');
    $r->get('/statistikat', [AdminStatistics::class, 'index'], 'admin.statistics');
    $r->get('/aktiviteti', [AdminActivity::class, 'index'], 'admin.activity');

    // Printable login slips (this admin's session only)
    $r->get('/fletet-e-hyrjes/{batch:[a-f0-9]+}', [AdminSlips::class, 'show'], 'admin.slips');
    $r->post('/fletet-e-hyrjes/{batch:[a-f0-9]+}/mbaro', [AdminSlips::class, 'finish'], 'admin.slips.finish');
});

// ---------------------------------------------------------------------
// Development tools — never registered in production
// ---------------------------------------------------------------------
if (config('app.env') === 'development') {
    $router->get('/_sistemi', [SystemController::class, 'index'], 'dev.system');
    $router->post('/_sistemi/csrf', [SystemController::class, 'csrfCheck'], 'dev.csrf');

    $router->get('/_stilet', [StyleGuideController::class, 'index'], 'dev.styleguide');
    $router->get('/_stilet/portali', [StyleGuideController::class, 'portal'], 'dev.portal');
}
