<?php

namespace App\Models;

use App\Core\Database;
use PDO;

class Bulletin
{
    public static function getClassesForSchoolYear(int $schoolId, int $yearId, ?int $sectionId = null): array
    {
        $sql =
            'SELECT c.id, c.nom_classe, c.section_id, s.nom_section, c.option_id, o.nom_option,
                    COUNT(DISTINCT i.eleve_id) AS student_count
             FROM classes c
             INNER JOIN inscriptions i ON i.classe_id = c.id AND i.annee_scolaire_id = :year_id
             LEFT JOIN sections s ON s.id = c.section_id
             LEFT JOIN options o ON o.id = c.option_id
             WHERE c.ecole_id = :school_id';
        $params = [':year_id' => $yearId, ':school_id' => $schoolId];
        if ($sectionId !== null) {
            $sql .= ' AND c.section_id = :section_id';
            $params[':section_id'] = $sectionId;
        }

        $stmt = Database::getConnection()->prepare(
            $sql . ' GROUP BY c.id, c.nom_classe, c.section_id, s.nom_section, c.option_id, o.nom_option'
                . ' ORDER BY c.nom_classe, o.nom_option'
        );
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getStudentsForClass(int $schoolId, int $classId, int $yearId): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT e.id, e.matricule, e.nom, e.postnom, e.prenom, e.genre, e.date_naissance,
                    e.lieu_naissance, e.num_permanent, i.decision_finale,
                    c.id AS classe_id, c.nom_classe, s.nom_section, o.nom_option
             FROM inscriptions i
             INNER JOIN classes c ON c.id = i.classe_id AND c.ecole_id = :school_id
             INNER JOIN eleves e ON e.id = i.eleve_id
             LEFT JOIN sections s ON s.id = c.section_id
             LEFT JOIN options o ON o.id = c.option_id
             WHERE i.classe_id = :class_id AND i.annee_scolaire_id = :year_id
               AND e.statut_eleve = :student_status
             ORDER BY e.nom, e.postnom, e.prenom, e.id'
        );
        $stmt->execute([
            ':school_id' => $schoolId,
            ':class_id' => $classId,
            ':year_id' => $yearId,
            ':student_status' => 'actif',
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getStudentsForParent(int $schoolId, int $parentId, int $yearId): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT e.id, e.matricule, e.nom, e.postnom, e.prenom, e.genre, e.date_naissance,
                    e.lieu_naissance, e.num_permanent, i.decision_finale,
                    c.id AS classe_id, c.nom_classe, s.nom_section, o.nom_option
             FROM eleves e
             INNER JOIN inscriptions i ON i.eleve_id = e.id AND i.annee_scolaire_id = :year_id
             INNER JOIN classes c ON c.id = i.classe_id AND c.ecole_id = :school_id
             LEFT JOIN sections s ON s.id = c.section_id
             LEFT JOIN options o ON o.id = c.option_id
             WHERE e.parent_id = :parent_id AND e.statut_eleve = :student_status
             ORDER BY e.nom, e.postnom, e.prenom, e.id'
        );
        $stmt->execute([
            ':year_id' => $yearId,
            ':school_id' => $schoolId,
            ':parent_id' => $parentId,
            ':student_status' => 'actif',
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getStudentForSchoolYear(int $schoolId, int $studentId, int $yearId): ?array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT e.id, e.matricule, e.nom, e.postnom, e.prenom, e.genre, e.date_naissance,
                    e.lieu_naissance, e.num_permanent, i.decision_finale,
                    c.id AS classe_id, c.nom_classe, s.nom_section, o.nom_option
             FROM inscriptions i
             INNER JOIN classes c ON c.id = i.classe_id AND c.ecole_id = :school_id
             INNER JOIN eleves e ON e.id = i.eleve_id
             LEFT JOIN sections s ON s.id = c.section_id
             LEFT JOIN options o ON o.id = c.option_id
             WHERE i.eleve_id = :student_id AND i.annee_scolaire_id = :year_id
               AND e.statut_eleve = :student_status
             LIMIT 1'
        );
        $stmt->execute([
            ':school_id' => $schoolId,
            ':student_id' => $studentId,
            ':year_id' => $yearId,
            ':student_status' => 'actif',
        ]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        return $student ?: null;
    }

    public static function getPeriods(int $yearId): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT id, nom_periode, cloturee
             FROM periodes
             WHERE annee_scolaire_id = :year_id
             ORDER BY id'
        );
        $stmt->execute([':year_id' => $yearId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getCoursesForClass(int $schoolId, int $classId, int $yearId): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT ac.id AS attribution_id, ac.cours_id, ac.volume_horaire_hebdo,
                    ac.max_evaluation, ac.max_examen, co.nom_cours, co.code_cours,
                    GROUP_CONCAT(
                        DISTINCT NULLIF(TRIM(CONCAT_WS(\' \', ag.nom, ag.postnom, ag.prenom)), \'\')
                        ORDER BY ag.nom, ag.postnom, ag.prenom
                        SEPARATOR \', \'
                    ) AS enseignants
             FROM attribution_cours ac
             INNER JOIN cours co ON co.id = ac.cours_id AND co.ecole_id = ac.ecole_id
             LEFT JOIN agents ag ON ag.id = ac.agent_id AND ag.ecole_id = ac.ecole_id
             WHERE ac.ecole_id = :school_id
               AND ac.classe_id = :class_id
               AND ac.annee_scolaire_id = :year_id
             GROUP BY ac.id, ac.cours_id, ac.volume_horaire_hebdo, ac.max_evaluation,
                      ac.max_examen, co.nom_cours, co.code_cours
             ORDER BY co.nom_cours, ac.id'
        );
        $stmt->execute([
            ':school_id' => $schoolId,
            ':class_id' => $classId,
            ':year_id' => $yearId,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getAssessmentsForClass(int $schoolId, int $classId, int $yearId): array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT i.eleve_id, ac.id AS attribution_id, ev.id AS evaluation_id,
                    ev.periode_id, ev.type_evaluation, ev.ponderation_max, n.note_obtenue
             FROM inscriptions i
             INNER JOIN classes c ON c.id = i.classe_id AND c.ecole_id = :school_id
             INNER JOIN attribution_cours ac
                 ON ac.ecole_id = c.ecole_id
                AND ac.classe_id = c.id
                AND ac.annee_scolaire_id = i.annee_scolaire_id
             LEFT JOIN evaluations ev ON ev.attribution_cours_id = ac.id
             LEFT JOIN periodes p
                 ON p.id = ev.periode_id
                AND p.annee_scolaire_id = i.annee_scolaire_id
             LEFT JOIN notes n
                 ON n.evaluation_id = ev.id
                AND n.eleve_id = i.eleve_id
             WHERE i.classe_id = :class_id
               AND i.annee_scolaire_id = :year_id
               AND (ev.id IS NULL OR p.id IS NOT NULL)
             ORDER BY i.eleve_id, ac.id, ev.periode_id, ev.id'
        );
        $stmt->execute([
            ':school_id' => $schoolId,
            ':class_id' => $classId,
            ':year_id' => $yearId,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
