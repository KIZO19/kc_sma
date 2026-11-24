<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\PlatformContact;
use App\Models\User;

class ContactController extends Controller
{
    public function index(): void
    {
        Auth::requireAuth();
        $user = Auth::refresh() ?: Auth::user();
        $isSuperAdmin = ($user['role'] ?? '') === 'super_admin';
        $schoolId = (int) ($user['ecole_id'] ?? 0);

        if (empty($_SESSION['kc_sma_contact_csrf'])) {
            $_SESSION['kc_sma_contact_csrf'] = bin2hex(random_bytes(32));
        }

        $role = (string) ($user['role'] ?? 'default');
        $messageId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $messages = $isSuperAdmin
            ? PlatformContact::getInbox()
            : PlatformContact::getForSchool($schoolId);
        $thread = $messageId !== false && $messageId !== null && $messageId > 0
            ? PlatformContact::getThread((int) $messageId, $isSuperAdmin ? null : $schoolId)
            : null;
        $this->view('contact/index', [
            'title' => APP_NAME . ($isSuperAdmin ? ' - Messages des écoles' : ' - Contacter KC_SMA'),
            'user' => $user,
            'role' => $role,
            'roleLabel' => User::getRoleLabel($role),
            'modules' => $this->getModulesForRole($role),
            'isSuperAdmin' => $isSuperAdmin,
            'defaultSubject' => !$isSuperAdmin && ($_GET['demande'] ?? '') === 'renouvellement'
                ? 'Renouvellement d’abonnement'
                : '',
            'messages' => $messages,
            'thread' => $thread,
            'csrfToken' => $_SESSION['kc_sma_contact_csrf'],
            'success' => $_SESSION['kc_sma_contact_success'] ?? null,
            'error' => $_SESSION['kc_sma_contact_error'] ?? null,
        ]);
        unset($_SESSION['kc_sma_contact_success'], $_SESSION['kc_sma_contact_error']);
    }

    public function send(): void
    {
        Auth::requireAuth();
        $user = Auth::refresh() ?: Auth::user();
        if (($user['role'] ?? '') === 'super_admin') {
            $this->redirect('/contact');
            return;
        }

        $token = (string) ($_POST['csrf_token'] ?? '');
        if (
            $_SERVER['REQUEST_METHOD'] !== 'POST'
            || $token === ''
            || !hash_equals((string) ($_SESSION['kc_sma_contact_csrf'] ?? ''), $token)
        ) {
            $_SESSION['kc_sma_contact_error'] = 'Le formulaire a expiré. Rechargez la page puis réessayez.';
            $this->redirect('/contact');
            return;
        }

        $subject = trim((string) ($_POST['subject'] ?? ''));
        $body = trim((string) ($_POST['body'] ?? ''));
        if (
            $subject === ''
            || mb_strlen($subject, 'UTF-8') > 160
            || $body === ''
            || mb_strlen($body, 'UTF-8') > 5000
        ) {
            $_SESSION['kc_sma_contact_error'] = 'Saisissez un objet et un message de 5 000 caractères maximum.';
            $this->redirect('/contact');
            return;
        }

        try {
            PlatformContact::send($user, $subject, $body);
            $_SESSION['kc_sma_contact_success'] = 'Votre message a été transmis à KC_SMA.';
            $_SESSION['kc_sma_contact_csrf'] = bin2hex(random_bytes(32));
        } catch (\DomainException $exception) {
            $_SESSION['kc_sma_contact_error'] = $exception->getMessage();
        } catch (\Throwable $exception) {
            error_log('ContactController::send failed: ' . $exception->getMessage());
            $_SESSION['kc_sma_contact_error'] = 'Votre message n’a pas pu être envoyé. Réessayez.';
        }

        $this->redirect('/contact');
    }

    public function reply(): void
    {
        Auth::requireAuth();
        $user = Auth::refresh() ?: Auth::user();
        $token = (string) ($_POST['csrf_token'] ?? '');
        $messageId = filter_var($_POST['message_id'] ?? null, FILTER_VALIDATE_INT);
        $body = trim((string) ($_POST['body'] ?? ''));
        if (
            ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || $token === ''
            || !hash_equals((string) ($_SESSION['kc_sma_contact_csrf'] ?? ''), $token)
            || $messageId === false
            || $messageId <= 0
            || $body === ''
            || mb_strlen($body, 'UTF-8') > 5000
        ) {
            $_SESSION['kc_sma_contact_error'] = 'Le message est invalide ou le formulaire a expiré.';
            $this->redirect('/contact');
            return;
        }

        try {
            if (!PlatformContact::reply((int) $messageId, $user, $body)) {
                $_SESSION['kc_sma_contact_error'] = 'Cet échange n’est pas accessible à votre compte.';
                $this->redirect('/contact');
                return;
            }
            $_SESSION['kc_sma_contact_success'] = 'Votre réponse a été envoyée.';
            $_SESSION['kc_sma_contact_csrf'] = bin2hex(random_bytes(32));
        } catch (\DomainException $exception) {
            $_SESSION['kc_sma_contact_error'] = $exception->getMessage();
        } catch (\Throwable $exception) {
            error_log('ContactController::reply failed: ' . $exception->getMessage());
            $_SESSION['kc_sma_contact_error'] = 'La réponse n’a pas pu être envoyée. Réessayez.';
        }

        $this->redirect('/contact?id=' . (int) $messageId . '#conversation');
    }
}
