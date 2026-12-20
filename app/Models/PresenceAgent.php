<?php

namespace App\Models;

use App\Core\Database;
use PDO;

class PresenceAgent
{
    public static function getTeachersForDate(int $schoolId, ?int $sectionId, string $date): array
    {
        if ($schoolId <= 0) {
            return [];
        }

        SchoolTimetable::ensureTables();
        $params = [':ecole_id' => $schoolId, ':date_presence' => $date];
        $sectionFilter = '';
        if ($sectionId !== null) {
            $sectionFilter = ' AND (account_section.id = :account_section_id OR assigned_section.id = :assigned_section_id)';
            $params[':account_section_id'] = $sectionId;
            $params[':assigned_section_id'] = $sectionId;
        }

        $stmt = Database::getConnection()->prepare(
            'SELECT ag.id, u.id AS utilisateur_id, u.nom_complet,
                    ag.nom, ag.postnom, ag.prenom,
                    GROUP_CONCAT(
                        DISTINCT COALESCE(assigned_section.nom_section, account_section.nom_section, \'Section non attribuée\')
                        ORDER BY COALESCE(assigned_section.nom_section, account_section.nom_section, \'Section non attribuée\')
                        SEPARATOR \', \'
                    ) AS sections,
                    p.statut AS statut_presence, p.justification,
                    j.jour_id AS jour_hebdomadaire, js.nom_jour AS jour_hebdomadaire_nom
             FROM utilisateurs u
             INNER JOIN agents ag ON ag.id = u.reference_id AND ag.ecole_id = u.ecole_id
             LEFT JOIN annees_scolaires an ON an.ecole_id = u.ecole_id AND an.est_active = 1
             LEFT JOIN presences_agents p ON p.agent_id = ag.id AND p.date_presence = :date_presence
             LEFT JOIN jours_libres_enseignants j
               ON j.ecole_id = ag.ecole_id AND j.annee_scolaire_id = an.id AND j.agent_id = ag.id
              AND NOT EXISTS (
                  SELECT 1
                  FROM attribution_cours primary_ac
                  INNER JOIN classes primary_c
                    ON primary_c.id = primary_ac.classe_id AND primary_c.ecole_id = primary_ac.ecole_id
                  INNER JOIN sections primary_s ON primary_s.id = primary_c.section_id
                  WHERE primary_ac.ecole_id = ag.ecole_id
                    AND primary_ac.annee_scolaire_id = an.id
                    AND primary_ac.agent_id = ag.id
                    AND LOWER(TRIM(primary_s.nom_section)) = \'primaire\'
              )
             LEFT JOIN jours_semaine js ON js.id = j.jour_id
             LEFT JOIN sections account_section ON account_section.id = u.section_id
             LEFT JOIN attribution_cours ac
               ON ac.agent_id = ag.id AND ac.ecole_id = ag.ecole_id AND ac.annee_scolaire_id = an.id
             LEFT JOIN classes assigned_class
               ON assigned_class.id = ac.classe_id AND assigned_class.ecole_id = ac.ecole_id
             LEFT JOIN sections assigned_section ON assigned_section.id = assigned_class.section_id
             WHERE u.ecole_id = :ecole_id AND u.role = \'enseignant_école\'
               ' . $sectionFilter . '
             GROUP BY u.id, u.nom_complet, ag.id, ag.nom, ag.postnom, ag.prenom,
                      p.statut, p.justification, j.jour_id, js.nom_jour
             ORDER BY u.nom_complet ASC'
        );
        $stmt->execute($params);

        $teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $selectedDay = (int) (new \DateTimeImmutable($date))->format('N');
        foreach ($teachers as &$teacher) {
            $teacher['est_jour_hebdomadaire'] = (int) ($teacher['jour_hebdomadaire'] ?? 0) === $selectedDay;
        }
        unset($teacher);

        return $teachers;
    }

    public static function getSummary(int $schoolId, ?int $sectionId, string $date): array
    {
        $teachers = self::getTeachersForDate($schoolId, $sectionId, $date);
        $summary = ['total' => count($teachers), 'present' => 0, 'absent' => 0, 'recorded' => 0, 'pending' => 0, 'weekly_off' => 0];

        foreach ($teachers as $teacher) {
            if (!empty($teacher['est_jour_hebdomadaire'])) {
                $summary['weekly_off']++;
            }
            $status = (string) ($teacher['statut_presence'] ?? '');
            if ($status === '') {
                if (empty($teacher['est_jour_hebdomadaire'])) {
                    $summary['pending']++;
                }
                continue;
            }

            $summary['recorded']++;
            if ($status === 'Présent') {
                $summary['present']++;
            } elseif ($status === 'Absent') {
                $summary['absent']++;
            }
        }

        return $summary;
    }

    public static function saveForDate(int $schoolId, ?int $sectionId, string $date, array $statuses, array $justifications): int
    {
        $teachers = self::getTeachersForDate($schoolId, $sectionId, $date);
        $allowedTeachers = array_fill_keys(array_map(static fn (array $teacher): int => (int) $teacher['id'], $teachers), true);
        $allowedStatuses = ['Présent', 'Absent', 'Journée Pédagogique', 'Congé'];
        $db = Database::getConnection();
        $stmt = $db->prepare(
            'INSERT INTO presences_agents (agent_id, date_presence, statut, justification)
             VALUES (:agent_id, :date_presence, :statut, :justification)
             ON DUPLICATE KEY UPDATE statut = :updated_statut, justification = :updated_justification'
        );
        $deleteStmt = $db->prepare(
            'DELETE FROM presences_agents WHERE agent_id = :agent_id AND date_presence = :date_presence'
        );
        $saved = 0;

        $db->beginTransaction();
        try {
            foreach ($statuses as $agentId => $status) {
                $agentId = (int) $agentId;
                $status = (string) $status;
                if (!isset($allowedTeachers[$agentId])) {
                    continue;
                }

                if ($status === '') {
                    $deleteStmt->execute([
                        ':agent_id' => $agentId,
                        ':date_presence' => $date,
                    ]);
                    $saved += $deleteStmt->rowCount() > 0 ? 1 : 0;
                    continue;
                }

                if (!in_array($status, $allowedStatuses, true)) {
                    continue;
                }

                $justification = trim((string) ($justifications[$agentId] ?? ''));
                $stmt->execute([
                    ':agent_id' => $agentId,
                    ':date_presence' => $date,
                    ':statut' => $status,
                    ':justification' => $justification !== '' ? $justification : null,
                    ':updated_statut' => $status,
                    ':updated_justification' => $justification !== '' ? $justification : null,
                ]);
                $saved++;
            }
            $db->commit();
        } catch (\Throwable $exception) {
            $db->rollBack();
            throw $exception;
        }

        return $saved;
    }
}