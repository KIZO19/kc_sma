<?php

namespace App\Models;

use App\Core\Database;
use PDO;

class PlatformContact
{
    private static bool $tableEnsured = false;

    public static function send(array $sender, string $subject, string $body): int
    {
        self::ensureTable();
        UserMessage::ensureTable();
        $senderId = (int) ($sender['id'] ?? 0);
        if ($senderId <= 0) {
            throw new \DomainException('Votre session a expiré. Reconnectez-vous puis réessayez.');
        }

        $db = Database::getConnection();
        $administrators = $db->query(
            "SELECT id FROM utilisateurs WHERE role = 'super_admin' AND statut = 'Actif' ORDER BY id"
        )->fetchAll(PDO::FETCH_COLUMN);
        if ($administrators === []) {
            throw new \DomainException('Aucun administrateur KC_SMA actif ne peut recevoir votre message.');
        }

        $schoolId = (int) ($sender['ecole_id'] ?? 0);
        $senderName = trim((string) ($sender['nom_complet'] ?? 'Utilisateur'));
        $senderRole = User::getRoleLabel((string) ($sender['role'] ?? ''));
        $school = $schoolId > 0 ? Ecole::findById($schoolId) : null;
        $senderDetails = $senderName . ' — ' . $senderRole;
        if (!empty($school['nom_etablissement'])) {
            $senderDetails .= ' — ' . (string) $school['nom_etablissement'];
        }

        $db->beginTransaction();
        try {
            $insert = $db->prepare(
                'INSERT INTO kc_sma_contact_messages
                    (sender_user_id, school_id, sender_name, sender_role, subject, body)
                 VALUES (:sender_user_id, :school_id, :sender_name, :sender_role, :subject, :body)'
            );
            $insert->execute([
                ':sender_user_id' => $senderId,
                ':school_id' => $schoolId > 0 ? $schoolId : null,
                ':sender_name' => $senderName,
                ':sender_role' => $senderRole,
                ':subject' => $subject,
                ':body' => $body,
            ]);
            $contactMessageId = (int) $db->lastInsertId();
            if ($contactMessageId <= 0) {
                throw new \RuntimeException('Impossible d’enregistrer le message pour KC_SMA.');
            }

            UserMessage::notifyPlatformAdministrators(
                array_map('intval', $administrators),
                $contactMessageId,
                $senderDetails,
                $subject,
                $body
            );
            $db->commit();

            return count($administrators);
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    public static function getInbox(): array
    {
        self::ensureTable();
        $stmt = Database::getConnection()->query(
            'SELECT m.*, e.nom_etablissement
             FROM kc_sma_contact_messages m
             LEFT JOIN ecoles e ON e.id = m.school_id
             ORDER BY m.created_at DESC, m.id DESC'
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getForSchool(int $schoolId): array
    {
        self::ensureTable();
        if ($schoolId <= 0) {
            return [];
        }

        $stmt = Database::getConnection()->prepare(
            'SELECT m.*, e.nom_etablissement
             FROM kc_sma_contact_messages m
             LEFT JOIN ecoles e ON e.id = m.school_id
             WHERE m.school_id = :school_id
             ORDER BY m.created_at DESC, m.id DESC'
        );
        $stmt->execute([':school_id' => $schoolId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getThread(int $messageId, ?int $schoolId = null): ?array
    {
        self::ensureTable();
        if ($messageId <= 0) {
            return null;
        }

        $sql = 'SELECT m.*, e.nom_etablissement
                FROM kc_sma_contact_messages m
                LEFT JOIN ecoles e ON e.id = m.school_id
                WHERE m.id = :id';
        $parameters = [':id' => $messageId];
        if ($schoolId !== null) {
            if ($schoolId <= 0) {
                return null;
            }
            $sql .= ' AND m.school_id = :school_id';
            $parameters[':school_id'] = $schoolId;
        }

        $stmt = Database::getConnection()->prepare($sql);
        $stmt->execute($parameters);
        $thread = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$thread) {
            return null;
        }

        $replies = Database::getConnection()->prepare(
            'SELECT id, sender_user_id, sender_name, sender_role, body, created_at
             FROM kc_sma_contact_replies
             WHERE contact_message_id = :message_id
             ORDER BY created_at ASC, id ASC'
        );
        $replies->execute([':message_id' => $messageId]);
        $thread['replies'] = $replies->fetchAll(PDO::FETCH_ASSOC);

        return $thread;
    }

    public static function getMessageIdForReply(int $replyId): ?int
    {
        self::ensureTable();
        $stmt = Database::getConnection()->prepare(
            'SELECT contact_message_id
             FROM kc_sma_contact_replies
             WHERE id = :id'
        );
        $stmt->execute([':id' => $replyId]);
        $messageId = $stmt->fetchColumn();

        return $messageId === false ? null : (int) $messageId;
    }

    public static function reply(int $messageId, array $sender, string $body): bool
    {
        self::ensureTable();
        UserMessage::ensureTable();
        $senderId = (int) ($sender['id'] ?? 0);
        $schoolId = (int) ($sender['ecole_id'] ?? 0);
        $isPlatformAdministrator = ($sender['role'] ?? '') === 'super_admin';
        if ($senderId <= 0 || (!$isPlatformAdministrator && $schoolId <= 0)) {
            throw new \DomainException('Votre session ne permet pas de répondre à cet échange.');
        }

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $messageQuery = $db->prepare(
                'SELECT id, school_id, sender_user_id, sender_name, subject
                 FROM kc_sma_contact_messages
                 WHERE id = :id
                 FOR UPDATE'
            );
            $messageQuery->execute([':id' => $messageId]);
            $message = $messageQuery->fetch(PDO::FETCH_ASSOC);
            if (!$message || (!$isPlatformAdministrator && (int) $message['school_id'] !== $schoolId)) {
                $db->rollBack();
                return false;
            }

            $senderName = trim((string) ($sender['nom_complet'] ?? 'Utilisateur'));
            $senderRole = User::getRoleLabel((string) ($sender['role'] ?? ''));
            $insert = $db->prepare(
                'INSERT INTO kc_sma_contact_replies
                    (contact_message_id, sender_user_id, sender_name, sender_role, body)
                 VALUES (:message_id, :sender_user_id, :sender_name, :sender_role, :body)'
            );
            $insert->execute([
                ':message_id' => $messageId,
                ':sender_user_id' => $senderId,
                ':sender_name' => $senderName,
                ':sender_role' => $senderRole,
                ':body' => $body,
            ]);
            $replyId = (int) $db->lastInsertId();
            if ($replyId <= 0) {
                throw new \RuntimeException('Impossible d’enregistrer la réponse.');
            }

            if ($isPlatformAdministrator) {
                $recipientQuery = $db->prepare(
                    "SELECT id FROM utilisateurs
                     WHERE ecole_id = :ecole_id
                       AND (id = :sender_user_id OR (statut = 'Actif' AND role IN ('ecole_admin', 'promoteur_école')))"
                );
                $recipientQuery->execute([
                    ':ecole_id' => (int) $message['school_id'],
                    ':sender_user_id' => (int) $message['sender_user_id'],
                ]);
                $recipients = array_map('intval', $recipientQuery->fetchAll(PDO::FETCH_COLUMN));
                UserMessage::notifyContactReply(
                    $recipients,
                    $replyId,
                    $senderName,
                    (string) $message['subject'],
                    $body
                );
            } else {
                $administratorIds = $db->query(
                    "SELECT id FROM utilisateurs
                     WHERE role = 'super_admin' AND statut = 'Actif'"
                )->fetchAll(PDO::FETCH_COLUMN);
                if ($administratorIds === []) {
                    throw new \DomainException('Aucun administrateur KC_SMA actif ne peut recevoir votre réponse.');
                }
                UserMessage::notifyContactReply(
                    array_map('intval', $administratorIds),
                    $replyId,
                    $senderName . ' — ' . $senderRole . ' — ' . (string) ($message['sender_name'] ?? 'École'),
                    (string) $message['subject'],
                    $body
                );
            }

            $db->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private static function ensureTable(): void
    {
        if (self::$tableEnsured) {
            return;
        }

        Database::getConnection()->exec(
            'CREATE TABLE IF NOT EXISTS kc_sma_contact_messages (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                sender_user_id INT NOT NULL,
                school_id INT NULL,
                sender_name VARCHAR(160) NOT NULL,
                sender_role VARCHAR(100) NOT NULL,
                subject VARCHAR(160) NOT NULL,
                body TEXT NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_kc_sma_contact_sender (sender_user_id, created_at),
                KEY idx_kc_sma_contact_school (school_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        Database::getConnection()->exec(
            'CREATE TABLE IF NOT EXISTS kc_sma_contact_replies (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                contact_message_id INT UNSIGNED NOT NULL,
                sender_user_id INT NOT NULL,
                sender_name VARCHAR(160) NOT NULL,
                sender_role VARCHAR(100) NOT NULL,
                body TEXT NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_kc_sma_contact_replies_message (contact_message_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        self::$tableEnsured = true;
    }
}
