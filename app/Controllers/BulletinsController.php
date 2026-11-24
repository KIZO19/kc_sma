<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\AnneeScolaire;
use App\Models\Bulletin;
use App\Models\Ecole;
use App\Models\TeacherAssignment;
use App\Models\User;

class BulletinsController extends Controller
{
    public function index(): void
    {
        Auth::requireAuth();
        Auth::requireRoles([
            'super_admin',
            'ecole_admin',
            'préfet_école',
            'DE_école',
            'DD_école',
            'DP_école',
            'DA_école',
            'sec_école',
            'enseignant_école',
            'eleve_ecole',
            'eleve_école',
            'parent_ecole',
            'parent_école',
        ]);

        $user = Auth::refresh() ?: Auth::user();
        $role = $user['role'] ?? 'default';
        $studentRole = \in_array($role, ['eleve_ecole', 'eleve_école'], true);
        $parentRole = \in_array($role, ['parent_ecole', 'parent_école'], true);
        $teacherRole = $role === 'enseignant_école';
        if (!\in_array($role, ['super_admin', 'enseignant_école', 'eleve_ecole', 'eleve_école', 'parent_ecole', 'parent_école'], true)) {
            $this->requireAdministrationModuleAccess($user, 'notes');
        }

        $schools = $role === 'super_admin' ? Ecole::getAll() : [];
        $schoolId = (int) ($user['ecole_id'] ?? 0);
        if ($role === 'super_admin') {
            $requestedSchoolId = (int) ($_GET['ecole_id'] ?? 0);
            $schoolIds = array_map(static fn (array $school): int => (int) $school['id'], $schools);
            $schoolId = \in_array($requestedSchoolId, $schoolIds, true) ? $requestedSchoolId : 0;
        }

        $school = $schoolId > 0 ? Ecole::findById($schoolId) : null;
        $years = $schoolId > 0 ? AnneeScolaire::getAllBySchool($schoolId) : [];
        $activeYear = $schoolId > 0 ? AnneeScolaire::getActiveBySchool($schoolId) : null;
        if ($teacherRole || $studentRole || $parentRole) {
            $years = $activeYear ? [$activeYear] : [];
        }

        $requestedYearId = (int) ($_GET['annee_scolaire_id'] ?? ($activeYear['id'] ?? 0));
        $selectedYear = null;
        foreach ($years as $year) {
            if ((int) $year['id'] === $requestedYearId) {
                $selectedYear = $year;
                break;
            }
        }
        $yearId = (int) ($selectedYear['id'] ?? 0);
        $sectionScope = $role === 'super_admin' ? null : $this->getSectionScopeForUser($user);
        $classes = $schoolId > 0 && $yearId > 0
            ? Bulletin::getClassesForSchoolYear($schoolId, $yearId, $sectionScope)
            : [];
        if ($teacherRole && $schoolId > 0 && $yearId > 0) {
            $assignedClasses = TeacherAssignment::getClasses($schoolId, (int) ($user['reference_id'] ?? 0));
            $assignedClassIds = array_fill_keys(
                array_map(static fn (array $class): int => (int) $class['id'], $assignedClasses),
                true
            );
            $classes = array_values(array_filter(
                $classes,
                static fn (array $class): bool => isset($assignedClassIds[(int) $class['id']])
            ));
        }

        $selectedClassId = (int) ($_GET['classe_id'] ?? 0);
        $classById = [];
        foreach ($classes as $class) {
            $classById[(int) $class['id']] = $class;
        }
        if (!isset($classById[$selectedClassId])) {
            $selectedClassId = 0;
        }

        $students = [];
        $classStudents = [];
        if ($schoolId > 0 && $yearId > 0 && $selectedClassId > 0 && !$studentRole && !$parentRole) {
            $classStudents = Bulletin::getStudentsForClass($schoolId, $selectedClassId, $yearId);
            $students = $classStudents;
        } elseif ($parentRole && $schoolId > 0 && $yearId > 0) {
            $students = Bulletin::getStudentsForParent($schoolId, (int) ($user['reference_id'] ?? 0), $yearId);
        } elseif ($studentRole && $schoolId > 0 && $yearId > 0) {
            $student = Bulletin::getStudentForSchoolYear(
                $schoolId,
                (int) ($user['reference_id'] ?? 0),
                $yearId
            );
            $students = $student ? [$student] : [];
        }

        $studentById = [];
        foreach ($students as $student) {
            $studentById[(int) $student['id']] = $student;
        }
        $requestedStudent = trim((string) ($_GET['eleve_id'] ?? ''));
        $selectedStudentId = 0;
        $printAll = !$studentRole && !$parentRole && $selectedClassId > 0 && $requestedStudent === 'tous';
        if ($studentRole && $students !== []) {
            $selectedStudentId = (int) $students[0]['id'];
        } elseif ($requestedStudent !== '' && ctype_digit($requestedStudent)) {
            $candidateId = (int) $requestedStudent;
            if (isset($studentById[$candidateId])) {
                $selectedStudentId = $candidateId;
            }
        }

        $selectedClass = $classById[$selectedClassId] ?? null;
        if (($parentRole || $studentRole) && $selectedStudentId > 0) {
            $selectedStudent = $studentById[$selectedStudentId];
            $selectedClass = [
                'id' => (int) $selectedStudent['classe_id'],
                'nom_classe' => $selectedStudent['nom_classe'],
                'nom_section' => $selectedStudent['nom_section'],
                'nom_option' => $selectedStudent['nom_option'],
            ];
            $selectedClassId = (int) $selectedClass['id'];
            $classStudents = Bulletin::getStudentsForClass($schoolId, $selectedClassId, $yearId);
        }

        $periods = $yearId > 0 ? Bulletin::getPeriods($yearId) : [];
        $reportCards = [];
        if ($selectedClass !== null && $classStudents !== []) {
            $courses = Bulletin::getCoursesForClass($schoolId, $selectedClassId, $yearId);
            $assessments = Bulletin::getAssessmentsForClass($schoolId, $selectedClassId, $yearId);
            $classReports = $this->buildReportCards($classStudents, $courses, $assessments, $periods);

            if ($parentRole || $studentRole) {
                $reportCards = isset($classReports[$selectedStudentId])
                    ? [$selectedStudentId => $classReports[$selectedStudentId]]
                    : [];
            } elseif ($printAll) {
                $reportCards = $classReports;
            } elseif (isset($classReports[$selectedStudentId])) {
                $reportCards = [$selectedStudentId => $classReports[$selectedStudentId]];
            }
        }

        $logoUrl = '';
        if (!empty($school['logo_url'])) {
            $logoUrl = strpos((string) $school['logo_url'], 'http') === 0
                ? (string) $school['logo_url']
                : BASE_URL . '/' . ltrim((string) $school['logo_url'], '/');
        }

        $this->view('bulletins/index', [
            'title' => ($school['nom_etablissement'] ?? APP_NAME) . ' - Bulletins',
            'user' => $user,
            'role' => $role,
            'roleLabel' => User::getRoleLabel($role),
            'modules' => $this->getModulesForRole($role),
            'schools' => $schools,
            'school' => $school,
            'schoolId' => $schoolId,
            'logoUrl' => $logoUrl,
            'years' => $years,
            'selectedYear' => $selectedYear,
            'yearId' => $yearId,
            'classes' => $classes,
            'selectedClass' => $selectedClass,
            'classId' => $selectedClassId,
            'students' => $students,
            'studentId' => $selectedStudentId,
            'studentRole' => $studentRole,
            'parentRole' => $parentRole,
            'printAll' => $printAll,
            'periods' => $periods,
            'reportCards' => $reportCards,
        ]);
    }

    private function buildReportCards(array $students, array $courses, array $assessments, array $periods): array
    {
        $reports = [];
        foreach ($students as $student) {
            $studentId = (int) $student['id'];
            $reports[$studentId] = [
                'student' => $student,
                'courses' => [],
                'period_totals' => [],
                'annual_total' => ['score' => 0.0, 'maximum' => 0.0, 'entered' => 0],
                'rank' => null,
            ];
            foreach ($periods as $period) {
                $periodId = (int) $period['id'];
                $reports[$studentId]['period_totals'][$periodId] = [
                    'score' => 0.0,
                    'maximum' => 0.0,
                    'entered' => 0,
                    'rank' => null,
                ];
            }
            foreach ($courses as $course) {
                $attributionId = (int) $course['attribution_id'];
                $reports[$studentId]['courses'][$attributionId] = [
                    'details' => $course,
                    'periods' => [],
                ];
                foreach ($periods as $period) {
                    $reports[$studentId]['courses'][$attributionId]['periods'][(int) $period['id']] = [
                        'evaluation_items' => [],
                        'evaluation_score' => 0.0,
                        'evaluation_max' => 0.0,
                        'evaluation_count' => 0,
                        'evaluation_entered' => 0,
                        'exam_score' => 0.0,
                        'exam_max' => 0.0,
                        'exam_count' => 0,
                        'exam_entered' => 0,
                    ];
                }
            }
        }

        foreach ($assessments as $assessment) {
            $studentId = (int) $assessment['eleve_id'];
            $attributionId = (int) $assessment['attribution_id'];
            if (!isset($reports[$studentId]['courses'][$attributionId]) || empty($assessment['evaluation_id'])) {
                continue;
            }

            $periodId = (int) $assessment['periode_id'];
            if (!isset($reports[$studentId]['period_totals'][$periodId])) {
                continue;
            }
            $isExam = $assessment['type_evaluation'] === 'Examen';
            $scoreKey = $isExam ? 'exam_score' : 'evaluation_score';
            $maxKey = $isExam ? 'exam_max' : 'evaluation_max';
            $countKey = $isExam ? 'exam_count' : 'evaluation_count';
            $enteredKey = $isExam ? 'exam_entered' : 'evaluation_entered';
            $periodData = &$reports[$studentId]['courses'][$attributionId]['periods'][$periodId];
            $periodData[$maxKey] += (float) $assessment['ponderation_max'];
            $periodData[$countKey]++;
            if (!$isExam) {
                $periodData['evaluation_items'][] = [
                    'score' => $assessment['note_obtenue'] === null
                        ? null
                        : (float) $assessment['note_obtenue'],
                    'maximum' => (float) $assessment['ponderation_max'],
                ];
            }
            if ($assessment['note_obtenue'] !== null) {
                $score = (float) $assessment['note_obtenue'];
                $periodData[$scoreKey] += $score;
                $periodData[$enteredKey]++;
                $reports[$studentId]['period_totals'][$periodId]['score'] += $score;
                $reports[$studentId]['period_totals'][$periodId]['entered']++;
                $reports[$studentId]['annual_total']['score'] += $score;
                $reports[$studentId]['annual_total']['entered']++;
            }
            $reports[$studentId]['period_totals'][$periodId]['maximum']
                += (float) $assessment['ponderation_max'];
            $reports[$studentId]['annual_total']['maximum'] += (float) $assessment['ponderation_max'];
            unset($periodData);
        }

        foreach ($reports as &$report) {
            foreach ($report['period_totals'] as &$total) {
                $total['percentage'] = $total['entered'] > 0 && $total['maximum'] > 0
                    ? round($total['score'] / $total['maximum'] * 100, 1)
                    : null;
            }
            unset($total);
            $report['annual_total']['percentage'] = $report['annual_total']['entered'] > 0
                && $report['annual_total']['maximum'] > 0
                ? round($report['annual_total']['score'] / $report['annual_total']['maximum'] * 100, 1)
                : null;
        }
        unset($report);

        foreach ($periods as $period) {
            $periodId = (int) $period['id'];
            $rankedIds = array_keys($reports);
            usort($rankedIds, static function (int $leftId, int $rightId) use (&$reports, $periodId): int {
                $left = $reports[$leftId]['period_totals'][$periodId]['percentage'];
                $right = $reports[$rightId]['period_totals'][$periodId]['percentage'];
                return ($right ?? -1) <=> ($left ?? -1);
            });
            $this->assignRanks(
                $rankedIds,
                static fn (int $studentId): ?float => $reports[$studentId]['period_totals'][$periodId]['percentage'],
                static function (int $studentId, ?int $rank) use (&$reports, $periodId): void {
                    $reports[$studentId]['period_totals'][$periodId]['rank'] = $rank;
                }
            );
        }

        $rankedIds = array_keys($reports);
        usort($rankedIds, static function (int $leftId, int $rightId) use (&$reports): int {
            $left = $reports[$leftId]['annual_total']['percentage'];
            $right = $reports[$rightId]['annual_total']['percentage'];
            return ($right ?? -1) <=> ($left ?? -1);
        });
        $this->assignRanks(
            $rankedIds,
            static fn (int $studentId): ?float => $reports[$studentId]['annual_total']['percentage'],
            static function (int $studentId, ?int $rank) use (&$reports): void {
                $reports[$studentId]['rank'] = $rank;
            }
        );

        return $reports;
    }

    private function assignRanks(array $studentIds, callable $percentageForStudent, callable $saveRank): void
    {
        $previousPercentage = null;
        $rank = null;
        foreach ($studentIds as $index => $studentId) {
            $percentage = $percentageForStudent($studentId);
            if ($percentage === null) {
                $saveRank($studentId, null);
                continue;
            }
            if ($previousPercentage === null || $percentage !== $previousPercentage) {
                $rank = $index + 1;
            }
            $saveRank($studentId, $rank);
            $previousPercentage = $percentage;
        }
    }
}
