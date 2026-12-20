<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\AnneeScolaire;
use App\Models\PresenceAgent;
use App\Models\SchoolTimetable;
use App\Models\Section;
use App\Models\TeacherAssignment;
use App\Models\User;

class EnseignantsController extends Controller
{
    public function index(): void
    {
        Auth::requireAuth();
        Auth::requireRoles(['DE_école']);

        $user = Auth::refresh() ?: Auth::user();
        $schoolId = (int) ($user['ecole_id'] ?? 0);
        $sectionId = $this->getSectionScopeForUser($user);
        if ($schoolId <= 0 || $sectionId === null || $sectionId <= 0) {
            $this->redirect('/error/accessDenied');
            return;
        }

        $year = AnneeScolaire::getActiveBySchool($schoolId);
        $yearId = (int) ($year['id'] ?? 0);
        $resources = SchoolTimetable::getAssignmentResources($schoolId, $sectionId, $yearId);
        $workloads = $yearId > 0
            ? SchoolTimetable::getTeacherWorkloads($schoolId, $yearId, $sectionId)
            : [];
        $assignments = $yearId > 0
            ? SchoolTimetable::getAssignments($schoolId, $yearId, $sectionId)
            : [];
        $scoreProgress = $yearId > 0
            ? TeacherAssignment::getScoreProgressByTeacher($schoolId, $yearId, $sectionId)
            : [];
        $attendance = PresenceAgent::getTeachersForDate($schoolId, $sectionId, date('Y-m-d'));

        $workloadByTeacher = [];
        foreach ($workloads as $workload) {
            $workloadByTeacher[(int) $workload['agent_id']] = $workload;
        }
        $attendanceByTeacher = [];
        foreach ($attendance as $teacherAttendance) {
            $attendanceByTeacher[(int) $teacherAttendance['id']] = $teacherAttendance;
        }
        $classesByTeacher = [];
        foreach ($assignments as $assignment) {
            $agentId = (int) $assignment['agent_id'];
            $classId = (int) $assignment['classe_id'];
            $classesByTeacher[$agentId][$classId] = [
                'id' => $classId,
                'name' => (string) $assignment['nom_classe'],
            ];
        }

        $teachers = [];
        foreach ($resources['teachers'] as $teacher) {
            $agentId = (int) $teacher['id'];
            $teachers[] = [
                'id' => $agentId,
                'nom' => $teacher['nom'] ?? '',
                'postnom' => $teacher['postnom'] ?? '',
                'prenom' => $teacher['prenom'] ?? '',
                'workload' => $workloadByTeacher[$agentId] ?? null,
                'score_progress' => $scoreProgress[$agentId] ?? null,
                'attendance' => $attendanceByTeacher[$agentId] ?? null,
                'classes' => array_values($classesByTeacher[$agentId] ?? []),
            ];
        }

        $this->view('enseignants/index', [
            'title' => APP_NAME . ' - Suivi des enseignants',
            'user' => $user,
            'role' => 'DE_école',
            'roleLabel' => User::getRoleLabel('DE_école'),
            'modules' => $this->getModulesForRole('DE_école'),
            'teachers' => $teachers,
            'year' => $year,
            'yearLabel' => (string) ($year['annee'] ?? ''),
            'sectionName' => (string) (Section::findById($sectionId)['nom_section'] ?? 'Section'),
            'fullTimeThreshold' => SchoolTimetable::getFullTimeThreshold($schoolId, $sectionId),
            'today' => date('Y-m-d'),
        ]);
    }
}
