<?php

namespace App\Models;

use App\Core\Database;
use PDO;

class Ecole
{
    private static bool $subscriptionDetailsEnsured = false;
    private static bool $planQuotaDetailsEnsured = false;
    private static bool $schoolCalendarColumnsEnsured = false;

    public static function ensureSchoolCalendarColumns(): void
    {
        if (self::$schoolCalendarColumnsEnsured) {
            return;
        }

        $db = Database::getConnection();
        foreach ([
            'annee_scolaire_debut' => 'DATE NULL',
            'annee_scolaire_fin' => 'DATE NULL',
        ] as $name => $definition) {
            $column = $db->query(
                'SHOW COLUMNS FROM ecoles LIKE ' . $db->quote($name)
            )->fetch(PDO::FETCH_ASSOC);
            if ($column === false) {
                $db->exec('ALTER TABLE ecoles ADD COLUMN ' . $name . ' ' . $definition);
            }
        }

        self::$schoolCalendarColumnsEnsured = true;
    }

    public static function updateSchoolCalendar(int $id, string $startDate, string $endDate): bool
    {
        self::ensureSchoolCalendarColumns();
        $stmt = Database::getConnection()->prepare(
            'UPDATE ecoles SET annee_scolaire_debut = :start_date, annee_scolaire_fin = :end_date WHERE id = :id'
        );

        return $stmt->execute([
            ':start_date' => $startDate,
            ':end_date' => $endDate,
            ':id' => $id,
        ]);
    }

    public static function getAll(): array
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                "SELECT e.*, a.plan_id, CASE
                         WHEN a.id IS NULL THEN NULL
                         WHEN a.plan_id IS NULL THEN 'Essai gratuit'
                         ELSE p.nom_plan
                     END AS plan_name,
                     p.prix AS plan_prix, a.date_debut, a.date_fin, a.statut_abonnement
                 FROM ecoles e
                 LEFT JOIN abonnements_ecoles a ON a.id = (
                    SELECT id FROM abonnements_ecoles
                    WHERE ecole_id = e.id
                    ORDER BY date_debut DESC, id DESC
                    LIMIT 1
                 )
                 LEFT JOIN plans_abonnement p ON p.id = a.plan_id
                 ORDER BY e.date_creation_compte DESC"
            );
            $stmt->execute();

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function hasPlatformAccess(int $ecoleId): bool
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                "SELECT 1
                 FROM ecoles e
                 WHERE e.id = :ecole_id
                   AND e.statut_systeme = 'Actif'
                   AND EXISTS (
                       SELECT 1
                       FROM abonnements_ecoles a
                       WHERE a.ecole_id = e.id
                         AND a.statut_abonnement = 'Actif'
                         AND a.date_debut <= NOW()
                         AND a.date_fin >= CURRENT_DATE
                   )
                 LIMIT 1"
            );
            $stmt->execute([':ecole_id' => $ecoleId]);

            return (bool) $stmt->fetchColumn();
        } catch (\Throwable $e) {
            error_log('Ecole::hasPlatformAccess failed: ' . $e->getMessage());
            return false;
        }
    }

    public static function getLatestSubscription(int $ecoleId): ?array
    {
        try {
            self::ensureSubscriptionDetails();
            $db = Database::getConnection();
            $stmt = $db->prepare(
                "SELECT a.*, COALESCE(p.nom_plan, 'Essai gratuit') AS nom_plan
                 FROM abonnements_ecoles a
                 LEFT JOIN plans_abonnement p ON p.id = a.plan_id
                 WHERE a.ecole_id = :ecole_id
                 ORDER BY a.date_debut DESC, a.id DESC
                 LIMIT 1"
            );
            $stmt->execute([':ecole_id' => $ecoleId]);

            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable $e) {
            error_log('Ecole::getLatestSubscription failed: ' . $e->getMessage());
            return null;
        }
    }

    public static function getCurrentSubscription(int $ecoleId): ?array
    {
        if ($ecoleId <= 0) {
            return null;
        }

        try {
            self::ensureSubscriptionDetails();
            $stmt = Database::getConnection()->prepare(
                "SELECT a.*, COALESCE(p.nom_plan, 'Essai gratuit') AS nom_plan
                 FROM abonnements_ecoles a
                 LEFT JOIN plans_abonnement p ON p.id = a.plan_id
                 WHERE a.ecole_id = :ecole_id
                   AND a.statut_abonnement = 'Actif'
                   AND a.date_debut <= CURRENT_DATE
                   AND a.date_fin >= CURRENT_DATE
                 ORDER BY a.date_debut DESC, a.id DESC
                 LIMIT 1"
            );
            $stmt->execute([':ecole_id' => $ecoleId]);

            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable $e) {
            error_log('Ecole::getCurrentSubscription failed: ' . $e->getMessage());
            return null;
        }
    }

    public static function getSubscriptions(?int $ecoleId = null): array
    {
        try {
            self::ensureSubscriptionDetails();
            $sql = "SELECT a.*, e.nom_etablissement,
                           CASE
                               WHEN a.plan_id IS NULL THEN 'Essai gratuit'
                               ELSE p.nom_plan
                           END AS nom_plan
                    FROM abonnements_ecoles a
                    INNER JOIN ecoles e ON e.id = a.ecole_id
                    LEFT JOIN plans_abonnement p ON p.id = a.plan_id";
            if ($ecoleId !== null) {
                $sql .= ' WHERE a.ecole_id = :ecole_id';
            }
            $sql .= ' ORDER BY a.date_debut DESC, a.id DESC';

            $stmt = Database::getConnection()->prepare($sql);
            if ($ecoleId !== null) {
                $stmt->bindValue(':ecole_id', $ecoleId, PDO::PARAM_INT);
            }
            $stmt->execute();

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('Ecole::getSubscriptions failed: ' . $e->getMessage());
            return [];
        }
    }

    public static function assertSubscriptionCapacity(int $schoolId, string $resource): void
    {
        if ($schoolId <= 0) {
            return;
        }

        $columns = [
            'students' => ['max_students', 'eleves', 'Limite d’élèves'],
            'parents' => ['max_parent_accounts', 'parents', 'Limite de comptes parents'],
            'staff' => ['max_staff_accounts', 'agents', 'Limite de comptes agents'],
        ];
        if (!isset($columns[$resource])) {
            throw new \InvalidArgumentException('Type de capacité d’abonnement invalide.');
        }

        self::ensureSubscriptionDetails();
        $db = Database::getConnection();
        $activeSubscription = $db->prepare(
            "SELECT {$columns[$resource][0]}
             FROM abonnements_ecoles
             WHERE ecole_id = :ecole_id
               AND statut_abonnement = 'Actif'
               AND date_debut <= NOW()
               AND date_fin >= CURRENT_DATE
             ORDER BY date_debut DESC, id DESC
             LIMIT 1"
        );
        $activeSubscription->execute([':ecole_id' => $schoolId]);
        $limit = $activeSubscription->fetchColumn();
        if ($limit === false || (int) $limit === 0) {
            return;
        }

        if ($resource === 'students') {
            $count = $db->prepare('SELECT COUNT(*) FROM eleves WHERE ecole_id = :ecole_id');
        } elseif ($resource === 'parents') {
            $count = $db->prepare(
                "SELECT COUNT(*) FROM utilisateurs
                 WHERE ecole_id = :ecole_id AND role IN ('parent_ecole', 'parent_école')"
            );
        } else {
            $count = $db->prepare(
                "SELECT COUNT(*) FROM utilisateurs
                 WHERE ecole_id = :ecole_id
                   AND role NOT IN ('super_admin', 'eleve_ecole', 'eleve_école', 'parent_ecole', 'parent_école')"
            );
        }
        $count->execute([':ecole_id' => $schoolId]);
        if ((int) $count->fetchColumn() >= (int) $limit) {
            throw new \DomainException(
                $columns[$resource][2] . ' atteinte (' . (int) $limit
                . '). Contactez le super-administrateur pour modifier votre abonnement.'
            );
        }
    }

    public static function buildSubscriptionDescription(
        string $planName,
        ?string $planDescription,
        float $amount,
        string $dateStart,
        string $dateEnd,
        int $maxStudents,
        int $maxParentAccounts,
        int $maxStaffAccounts,
        string $additionalDetails = ''
    ): string {
        $formatDate = static function (string $date): string {
            $timestamp = strtotime($date);
            return $timestamp === false ? $date : date('d/m/Y', $timestamp);
        };
        $formatLimit = static fn (int $limit): string => $limit > 0 ? (string) $limit : 'illimité';
        $description = 'Plan : ' . $planName
            . ' · Tarif : ' . number_format($amount, 2, ',', ' ') . ' USD'
            . ' · Période : ' . $formatDate($dateStart) . ' au ' . $formatDate($dateEnd)
            . ' · Maximum : ' . $formatLimit($maxStudents) . ' élèves, '
            . $formatLimit($maxParentAccounts) . ' comptes parents et '
            . $formatLimit($maxStaffAccounts) . ' comptes agents (enseignants et administratifs).';
        $planDescription = trim((string) $planDescription);
        $additionalDetails = trim($additionalDetails);
        if ($planDescription !== '') {
            $description .= "\n" . $planDescription;
        }
        if ($additionalDetails !== '') {
            $description .= "\n" . $additionalDetails;
        }

        return $description;
    }

    public static function ensureSubscriptionDetails(): void
    {
        if (self::$subscriptionDetailsEnsured) {
            return;
        }

        $db = Database::getConnection();
        $columns = [
            'max_students' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'max_parent_accounts' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'max_staff_accounts' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'description' => 'TEXT NULL',
        ];
        foreach ($columns as $name => $definition) {
            $column = $db->query(
                "SHOW COLUMNS FROM abonnements_ecoles LIKE " . $db->quote($name)
            )->fetch(PDO::FETCH_ASSOC);
            if ($column === false) {
                $db->exec(
                    'ALTER TABLE abonnements_ecoles ADD COLUMN ' . $name . ' ' . $definition
                );
            }
        }

        self::$subscriptionDetailsEnsured = true;
    }

    public static function updateSubscription(
        int $subscriptionId,
        ?int $planId,
        string $dateDebut,
        string $dateFin,
        string $status
    ): bool {
        try {
            self::ensureSubscriptionDetails();
            $stmt = Database::getConnection()->prepare(
                'UPDATE abonnements_ecoles
                 SET plan_id = :plan_id, date_debut = :date_debut, date_fin = :date_fin,
                     statut_abonnement = :statut_abonnement
                 WHERE id = :id'
            );
            $stmt->bindValue(':plan_id', $planId, $planId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':date_debut', $dateDebut, PDO::PARAM_STR);
            $stmt->bindValue(':date_fin', $dateFin, PDO::PARAM_STR);
            $stmt->bindValue(':statut_abonnement', $status, PDO::PARAM_STR);
            $stmt->bindValue(':id', $subscriptionId, PDO::PARAM_INT);

            return $stmt->execute() && $stmt->rowCount() >= 0;
        } catch (\Throwable $e) {
            error_log('Ecole::updateSubscription failed: ' . $e->getMessage());
            return false;
        }
    }

    public static function getSubscriptionExpiryNotice(int $ecoleId, int $daysAhead = 14): ?array
    {
        $subscription = self::getLatestSubscription($ecoleId);
        $status = (string) ($subscription['statut_abonnement'] ?? '');
        if (!$subscription || $status !== 'Actif') {
            return null;
        }

        $dateDebutValue = (string) ($subscription['date_debut'] ?? '');
        $dateFinValue = (string) ($subscription['date_fin'] ?? '');
        $dateDebut = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($dateDebutValue, 0, 10));
        $dateFin = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($dateFinValue, 0, 10));
        if (!$dateDebut || !$dateFin) {
            error_log('Ecole::getSubscriptionExpiryNotice received an invalid subscription date.');
            return null;
        }

        $today = new \DateTimeImmutable('today');
        if ($dateDebut > $today) {
            return null;
        }

        if ($dateFin < $today) {
            return null;
        }

        $daysRemaining = (int) $today->diff($dateFin)->format('%r%a');
        if ($daysRemaining > max(0, $daysAhead)) {
            return null;
        }

        return [
            'subscription_id' => (int) $subscription['id'],
            'school_id' => $ecoleId,
            'plan_name' => $subscription['nom_plan'] ?? 'Abonnement',
            'date_fin' => $dateFin->format('Y-m-d'),
            'days_remaining' => $daysRemaining,
        ];
    }

    public static function getSubscriptionsExpiringWithin(int $daysAhead = 14): array
    {
        self::ensureSubscriptionDetails();
        $daysAhead = max(0, min(365, $daysAhead));
        $stmt = Database::getConnection()->query(
            "SELECT a.id AS subscription_id, a.ecole_id AS school_id,
                    e.nom_etablissement AS school_name,
                    COALESCE(p.nom_plan, 'Abonnement') AS plan_name,
                    a.date_fin,
                    DATEDIFF(a.date_fin, CURRENT_DATE) AS days_remaining
             FROM abonnements_ecoles a
             INNER JOIN ecoles e ON e.id = a.ecole_id
             LEFT JOIN plans_abonnement p ON p.id = a.plan_id
             WHERE a.statut_abonnement = 'Actif'
               AND a.date_debut <= CURRENT_DATE
               AND a.date_fin >= CURRENT_DATE
               AND a.date_fin <= DATE_ADD(CURRENT_DATE, INTERVAL {$daysAhead} DAY)
               AND NOT EXISTS (
                   SELECT 1
                   FROM abonnements_ecoles newer
                   WHERE newer.ecole_id = a.ecole_id
                     AND (
                         newer.date_debut > a.date_debut
                         OR (newer.date_debut = a.date_debut AND newer.id > a.id)
                     )
               )
             ORDER BY a.date_fin ASC, a.ecole_id ASC"
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getSchoolIdForSubscription(int $subscriptionId): ?int
    {
        if ($subscriptionId <= 0) {
            return null;
        }

        $stmt = Database::getConnection()->prepare(
            'SELECT ecole_id FROM abonnements_ecoles WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $subscriptionId]);
        $schoolId = $stmt->fetchColumn();

        return $schoolId === false ? null : (int) $schoolId;
    }

    public static function getPendingSchools(int $limit = 5): array
    {
        try {
            $db = Database::getConnection();
            if ($limit === 0) {
                $stmt = $db->prepare('SELECT * FROM ecoles WHERE statut_systeme = :status ORDER BY date_creation_compte DESC');
                $stmt->execute([':status' => 'En_Attente']);
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            }

            // For pagination use LIMIT :limit OFFSET :offset via prepared statement
            // Default offset is 0 (handled by caller building SQL)
            $stmt = $db->prepare('SELECT * FROM ecoles WHERE statut_systeme = :status ORDER BY date_creation_compte DESC LIMIT :limit OFFSET :offset');
            $stmt->bindValue(':status', 'En_Attente', PDO::PARAM_STR);
            $stmt->bindValue(':limit', (int) $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', 0, PDO::PARAM_INT);
            $stmt->execute();

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function getPendingSchoolsPaged(int $limit, int $offset): array
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare('SELECT * FROM ecoles WHERE statut_systeme = :status ORDER BY date_creation_compte DESC LIMIT :limit OFFSET :offset');
            $stmt->bindValue(':status', 'En_Attente', PDO::PARAM_STR);
            $stmt->bindValue(':limit', (int) $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', (int) $offset, PDO::PARAM_INT);
            $stmt->execute();

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function delete(int $id): bool
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare('DELETE FROM ecoles WHERE id = :id');
            return $stmt->execute([':id' => $id]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function findById(int $id): ?array
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare('SELECT * FROM ecoles WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $id]);

            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function findByMatricule(string $matricule): ?array
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare('SELECT * FROM ecoles WHERE matricule = :matricule LIMIT 1');
            $stmt->execute([':matricule' => $matricule]);

            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function generateUniqueMatricule(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $length = strlen($chars);

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $matricule = '';
            for ($i = 0; $i < 5; $i++) {
                $matricule .= $chars[random_int(0, $length - 1)];
            }

            if (!self::findByMatricule($matricule)) {
                return $matricule;
            }
        }

        return 'SCH' . substr(bin2hex(random_bytes(2)), 0, 3);
    }

    public static function identifierExists(string $identifier): bool
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT 1 FROM ecoles
             WHERE identifiant = :identifier OR email_officiel = :email
             LIMIT 1'
        );
        $stmt->execute([
            ':identifier' => trim($identifier),
            ':email' => trim($identifier),
        ]);

        return (bool) $stmt->fetchColumn();
    }

    public static function getMissingPrimaryAccountRoles(int $ecoleId): array
    {
        $stmt = Database::getConnection()->prepare(
            "SELECT DISTINCT role FROM utilisateurs
             WHERE ecole_id = :ecole_id
               AND statut = 'Actif'
               AND role IN ('promoteur_école', 'promoteur_ecole', 'ecole_admin')"
        );
        $stmt->execute([':ecole_id' => $ecoleId]);
        $roles = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $hasPromoter = in_array('promoteur_école', $roles, true)
            || in_array('promoteur_ecole', $roles, true);
        $hasAdmin = in_array('ecole_admin', $roles, true);
        $missing = [];

        if (!$hasPromoter) {
            $missing[] = 'Promoteur';
        }
        if (!$hasAdmin) {
            $missing[] = 'Administrateur de l’école';
        }

        return $missing;
    }

    public static function countBySystemStatus(string $status): int
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare('SELECT COUNT(*) AS total FROM ecoles WHERE statut_systeme = :status');
            $stmt->execute([':status' => $status]);

            return (int) ($stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function countSubscriptionByStatus(string $status): int
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare('SELECT COUNT(*) AS total FROM abonnements_ecoles WHERE statut_abonnement = :status');
            $stmt->execute([':status' => $status]);

            return (int) ($stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function getPlans(): array
    {
        try {
            self::ensurePlanQuotaDetails();
            $db = Database::getConnection();
            $stmt = $db->query('SELECT * FROM plans_abonnement ORDER BY prix ASC');

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function savePlan(array $data, ?int $planId = null): bool
    {
        try {
            self::ensurePlanQuotaDetails();
            $db = Database::getConnection();
            if ($planId !== null) {
                $stmt = $db->prepare(
                    'UPDATE plans_abonnement
                     SET nom_plan = :nom_plan, duree_mois = :duree_mois, prix = :prix, description = :description,
                         max_students = :max_students, max_parent_accounts = :max_parent_accounts,
                         max_staff_accounts = :max_staff_accounts
                     WHERE id = :id'
                );
                $stmt->bindValue(':id', $planId, PDO::PARAM_INT);
            } else {
                $stmt = $db->prepare(
                    'INSERT INTO plans_abonnement
                        (nom_plan, duree_mois, prix, description, max_students, max_parent_accounts, max_staff_accounts)
                     VALUES
                        (:nom_plan, :duree_mois, :prix, :description, :max_students, :max_parent_accounts, :max_staff_accounts)'
                );
            }
            $stmt->bindValue(':nom_plan', $data['nom_plan'], PDO::PARAM_STR);
            $stmt->bindValue(':duree_mois', (int) $data['duree_mois'], PDO::PARAM_INT);
            $stmt->bindValue(':prix', (float) $data['prix']);
            $description = $data['description'] ?? null;
            $stmt->bindValue(':description', $description, $description === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':max_students', (int) $data['max_students'], PDO::PARAM_INT);
            $stmt->bindValue(':max_parent_accounts', (int) $data['max_parent_accounts'], PDO::PARAM_INT);
            $stmt->bindValue(':max_staff_accounts', (int) $data['max_staff_accounts'], PDO::PARAM_INT);

            return $stmt->execute();
        } catch (\Throwable $e) {
            error_log('Ecole::savePlan failed: ' . $e->getMessage());
            return false;
        }
    }

    public static function ensurePlanQuotaDetails(): void
    {
        if (self::$planQuotaDetailsEnsured) {
            return;
        }

        $db = Database::getConnection();
        $columns = [
            'max_students' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'max_parent_accounts' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'max_staff_accounts' => 'INT UNSIGNED NOT NULL DEFAULT 0',
        ];
        foreach ($columns as $name => $definition) {
            $column = $db->query(
                'SHOW COLUMNS FROM plans_abonnement LIKE ' . $db->quote($name)
            )->fetch(PDO::FETCH_ASSOC);
            if ($column === false) {
                $db->exec('ALTER TABLE plans_abonnement ADD COLUMN ' . $name . ' ' . $definition);
            }
        }

        self::$planQuotaDetailsEnsured = true;
    }

    public static function getSchoolPopulationCounts(): array
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                'SELECT e.id, e.nom_etablissement, COUNT(u.id) AS total_personnels '
                . 'FROM ecoles e '
                . 'LEFT JOIN utilisateurs u ON u.ecole_id = e.id '
                . 'GROUP BY e.id, e.nom_etablissement '
                . 'ORDER BY total_personnels DESC'
            );
            $stmt->execute();

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function updateSystemStatus(int $id, string $status): bool
    {
        try {
            if ($status === 'Actif' && self::getMissingPrimaryAccountRoles($id) !== []) {
                return false;
            }

            $db = Database::getConnection();
            $stmt = $db->prepare('UPDATE ecoles SET statut_systeme = :status WHERE id = :id');
            return $stmt->execute([':status' => $status, ':id' => $id]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function create(array $data)
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                'INSERT INTO ecoles (nom_etablissement, matricule, adresse, telephone_contact, email_officiel, identifiant, logo_url, statut_systeme, date_creation_compte)
                 VALUES (:nom_etablissement, :matricule, :adresse, :telephone_contact, :email_officiel, :identifiant, :logo_url, :statut_systeme, NOW())'
            );

            $ok = $stmt->execute([
                ':nom_etablissement' => $data['nom_etablissement'] ?? '',
                ':matricule' => $data['matricule'] ?? null,
                ':adresse' => $data['adresse'] ?? null,
                ':telephone_contact' => $data['telephone_contact'] ?? ($data['telephone'] ?? ''),
                ':email_officiel' => $data['email_officiel'] ?? '',
                ':identifiant' => $data['identifiant'] ?? null,
                ':logo_url' => $data['logo_url'] ?? null,
                ':statut_systeme' => $data['statut_systeme'] ?? 'En_Attente',
            ]);

            if ($ok) {
                return (int) $db->lastInsertId();
            }

            return false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function setAdmin(int $ecoleId, int $userId): bool
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare('UPDATE ecoles SET admin_ecole_id = :user WHERE id = :id');
            return $stmt->execute([':user' => $userId, ':id' => $ecoleId]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function addSubscription(
        int $ecoleId,
        ?int $planId,
        string $dateDebut,
        string $dateFin,
        float $montant,
        int $maxStudents,
        int $maxParentAccounts,
        int $maxStaffAccounts,
        string $description
    ): bool
    {
        try {
            self::ensureSubscriptionDetails();
            $db = Database::getConnection();
            $stmt = $db->prepare(
                'INSERT INTO abonnements_ecoles
                    (ecole_id, plan_id, date_debut, date_fin, statut_abonnement, montant_paye,
                     max_students, max_parent_accounts, max_staff_accounts, description)
                 VALUES
                    (:ecole_id, :plan_id, :date_debut, :date_fin, :statut_abonnement, :montant_paye,
                     :max_students, :max_parent_accounts, :max_staff_accounts, :description)'
            );

            $stmt->bindValue(':ecole_id', $ecoleId, PDO::PARAM_INT);
            $stmt->bindValue(':plan_id', $planId, $planId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':date_debut', $dateDebut, PDO::PARAM_STR);
            $stmt->bindValue(':date_fin', $dateFin, PDO::PARAM_STR);
            $stmt->bindValue(':statut_abonnement', 'Actif', PDO::PARAM_STR);
            $stmt->bindValue(':montant_paye', $montant);
            $stmt->bindValue(':max_students', $maxStudents, PDO::PARAM_INT);
            $stmt->bindValue(':max_parent_accounts', $maxParentAccounts, PDO::PARAM_INT);
            $stmt->bindValue(':max_staff_accounts', $maxStaffAccounts, PDO::PARAM_INT);
            $stmt->bindValue(':description', $description, PDO::PARAM_STR);

            return $stmt->execute();
        } catch (\Throwable $e) {
            error_log('Ecole::addSubscription failed: ' . $e->getMessage());
            return false;
        }
    }

    public static function update(int $id, array $data): bool
    {
        try {
            if (
                ($data['statut_systeme'] ?? null) === 'Actif'
                && self::getMissingPrimaryAccountRoles($id) !== []
            ) {
                return false;
            }

            $db = Database::getConnection();
            $fields = [];
            $params = [':id' => $id];

            $mapping = [
                'nom_etablissement' => 'nom_etablissement',
                'matricule' => 'matricule',
                'adresse' => 'adresse',
                'telephone_contact' => 'telephone_contact',
                'email_officiel' => 'email_officiel',
                'identifiant' => 'identifiant',
                'logo_url' => 'logo_url',
                'statut_systeme' => 'statut_systeme',
            ];

            foreach ($mapping as $k => $col) {
                if (array_key_exists($k, $data)) {
                    $fields[] = $col . ' = :' . $k;
                    $params[':' . $k] = $data[$k];
                }
            }

            if (empty($fields)) return false;

            $sql = 'UPDATE ecoles SET ' . implode(', ', $fields) . ' WHERE id = :id';
            $stmt = $db->prepare($sql);
            return $stmt->execute($params);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function updateDefaultCurrency(int $id, string $currency): bool
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare('UPDATE ecoles SET devise_principale = :devise WHERE id = :id');
            return $stmt->execute([':devise' => strtoupper(trim($currency)), ':id' => $id]);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
