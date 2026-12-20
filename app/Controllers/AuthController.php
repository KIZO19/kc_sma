<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Models\Ecole;
use App\Models\PasswordReset;
use App\Models\UserMessage;
use App\Models\UserPresence;
use App\Models\User;
use App\Services\PasswordResetMailer;

class AuthController extends Controller
{
    public function login(): void
    {
        Auth::requireGuest();
        $identifiant = trim((string) ($_GET['identifiant'] ?? ''));
        $portal = trim((string) ($_GET['portal'] ?? 'parent'));
        if (!in_array($portal, ['parent', 'eleve', 'personnel'], true)) {
            $portal = 'parent';
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $identifiant = trim($_POST['identifiant'] ?? '');
            $motDePasse = $_POST['mot_de_passe'] ?? '';
            $portal = trim((string) ($_POST['portal'] ?? ''));
            if (!in_array($portal, ['parent', 'eleve', 'personnel'], true)) {
                $portal = 'parent';
            }

            $user = User::authenticate($identifiant, $motDePasse, $portal);
            $isPendingUnassignedAgent = $user && ($user['role'] ?? '') === 'agent_ecole' && (($user['statut'] ?? 'Actif') === 'Inactif') && (empty($user['ecole_id']) || (int) $user['ecole_id'] === 0);

            if ($user && ($user['statut'] === 'Actif' || $isPendingUnassignedAgent)) {
                if (($user['role'] ?? '') !== 'super_admin' && empty($user['ecole_id']) && !$isPendingUnassignedAgent) {
                    $error = 'Votre compte n’est pas encore affecté à une école. Contactez l’administration.';
                } else {
                    Auth::login($user);
                    if (($user['role'] ?? '') !== 'super_admin' && !empty($user['ecole_id'])) {
                        $_SESSION['location_consent_nonce'] = bin2hex(random_bytes(16));
                    }
                    UserPresence::recordLogin($user);
                    $this->redirect(
                        !empty($user['must_change_password'])
                            ? '/auth/changeInitialPassword'
                            : '/dashboard'
                    );
                    return;
                }
            }

            $error = $error ?? 'Identifiant ou mot de passe incorrect.';
            if ($user && $user['statut'] !== 'Actif' && !$isPendingUnassignedAgent) {
                $error = 'Votre compte est actuellement ' . htmlspecialchars($user['statut']) . '. Contactez l’administrateur.';
            }
            if ($isPendingUnassignedAgent) {
                $error = 'Votre compte est en attente de validation par l’administrateur de l’école.';
            }

            $this->view('auth/login', [
                'error' => $error,
                'identifiant' => $identifiant,
                'portal' => $portal,
                'title' => APP_NAME,
            ]);
            return;
        }

        $this->view('auth/login', [
            'title' => APP_NAME,
            'identifiant' => $identifiant,
            'portal' => $portal,
        ]);
    }

    public function changeInitialPassword(): void
    {
        Auth::requireAuth();
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');

        $user = Auth::refresh() ?: Auth::user();
        if (!in_array($user['role'] ?? '', ['eleve_ecole', 'eleve_école', 'parent_ecole', 'parent_école'], true)) {
            $this->redirect('/dashboard');
        }
        if (empty($user['must_change_password'])) {
            $this->redirect('/dashboard');
        }

        if (empty($_SESSION['initial_password_change_csrf'])) {
            $_SESSION['initial_password_change_csrf'] = bin2hex(random_bytes(32));
        }

        $errors = [];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $postedToken = (string) ($_POST['csrf_token'] ?? '');
            if (
                $postedToken === ''
                || !hash_equals((string) $_SESSION['initial_password_change_csrf'], $postedToken)
            ) {
                $errors[] = 'Le formulaire a expiré. Rechargez la page et réessayez.';
            } else {
                $password = (string) ($_POST['mot_de_passe'] ?? '');
                $passwordConfirm = (string) ($_POST['mot_de_passe_confirm'] ?? '');
                if (strlen($password) < 8 || strlen($password) > 72) {
                    $errors[] = 'Le mot de passe doit contenir entre 8 et 72 caractères.';
                }
                if ($password !== $passwordConfirm) {
                    $errors[] = 'Les mots de passe ne correspondent pas.';
                }
                if (!$errors) {
                    try {
                        if (!User::changeTemporaryPassword((int) $user['id'], $password)) {
                            $errors[] = 'Le mot de passe temporaire a déjà été modifié. Reconnectez-vous.';
                        } else {
                            unset($_SESSION['initial_password_change_csrf']);
                            Auth::refresh();
                            $this->redirect('/dashboard');
                        }
                    } catch (\PDOException $exception) {
                        error_log('AuthController::changeInitialPassword database error: ' . $exception->getMessage());
                        $errors[] = 'Le changement du mot de passe a échoué. Réessayez.';
                    } catch (\DomainException|\InvalidArgumentException|\RuntimeException $exception) {
                        $errors[] = $exception->getMessage();
                    }
                }
            }
        }

        $this->view('auth/change_initial_password', [
            'title' => APP_NAME . ' - Changer le mot de passe',
            'csrfToken' => (string) $_SESSION['initial_password_change_csrf'],
            'errors' => $errors,
        ]);
    }

    public function register(): void
    {
        Auth::requireGuest();

        if (empty($_SESSION['register_csrf'])) {
            $_SESSION['register_csrf'] = bin2hex(random_bytes(32));
        }
        $csrfToken = (string) $_SESSION['register_csrf'];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (
                ($_POST['role'] ?? '') === 'ecole_admin'
                && (
                    empty($_POST['csrf_token'])
                    || !hash_equals($csrfToken, (string) $_POST['csrf_token'])
                )
            ) {
                $this->view('auth/register', [
                    'errors' => ['Le formulaire a expiré. Rechargez la page et réessayez.'],
                    'title' => APP_NAME,
                    'csrfToken' => $csrfToken,
                    'old' => ['role' => 'ecole_admin'],
                ]);
                return;
            }

            if (($_POST['role'] ?? '') === 'ecole_admin') {
                $this->registerSchool($csrfToken);
                return;
            }

            $nomComplet = trim($_POST['nom_complet'] ?? '');
            $identifiant = trim($_POST['identifiant'] ?? '');
            $motDePasse = $_POST['mot_de_passe'] ?? '';
            $motDePasseConfirm = $_POST['mot_de_passe_confirm'] ?? '';
            $role = $_POST['role'] ?? 'eleve_ecole';
            $ecoleId = isset($_POST['ecole_id']) ? (int) $_POST['ecole_id'] : 0;

            $errors = [];

            if ($nomComplet === '') {
                $errors[] = 'Le nom complet est requis.';
            }
            if ($identifiant === '') {
                $errors[] = 'L’identifiant est requis.';
            }
            if ($motDePasse === '' || $motDePasseConfirm === '') {
                $errors[] = 'Le mot de passe et la confirmation sont requis.';
            }
            if ($motDePasse !== $motDePasseConfirm) {
                $errors[] = 'Les mots de passe ne correspondent pas.';
            }
            if (User::existsByIdentifiant($identifiant)) {
                $errors[] = 'Cet identifiant est déjà utilisé.';
            }

            $isPendingAgentRegistration = $role === 'agent_ecole';
            if (!$isPendingAgentRegistration && !User::isEligibleForRegistration($role, $identifiant)) {
                $errors[] = User::getRegistrationEligibilityError($role, $identifiant);
            }
            if ($isPendingAgentRegistration && User::existsByIdentifiant($identifiant)) {
                $errors[] = 'Cet identifiant est déjà utilisé.';
            }

            if (!$isPendingAgentRegistration && in_array($role, ['ecole_admin', 'agent_ecole', 'parent_ecole', 'eleve_ecole'], true)) {
                $resolvedSchoolId = $ecoleId > 0 ? $ecoleId : User::resolveSchoolIdForRole($role, $identifiant);
                if ($resolvedSchoolId <= 0) {
                    $errors[] = 'Veuillez sélectionner une école valide pour ce compte.';
                }
            }

            if (empty($errors)) {
                try {
                    $userData = [
                        'nom_complet' => $nomComplet,
                        'identifiant' => $identifiant,
                        'mot_de_passe' => password_hash($motDePasse, PASSWORD_DEFAULT),
                        'role' => $role,
                        'statut' => 'Inactif',
                    ];

                    if ($ecoleId > 0) {
                        $userData['ecole_id'] = $ecoleId;
                    } elseif (!$isPendingAgentRegistration) {
                        $userData['ecole_id'] = User::resolveSchoolIdForRole($role, $identifiant);
                    }

                    $user = User::create($userData);

                    if (empty($user['id'] ?? null)) {
                        $errors[] = 'Le compte n’a pas pu être créé avec l’école sélectionnée.';
                    }
                } catch (\DomainException $e) {
                    $errors[] = $e->getMessage();
                } catch (\Throwable $e) {
                    error_log('AuthController::register account creation failed: ' . $e->getMessage());
                    $errors[] = 'Le compte n’a pas pu être créé avec l’école sélectionnée.';
                }
            }

            if (!empty($errors)) {
                $this->view('auth/register', [
                    'errors' => $errors,
                    'title' => APP_NAME,
                    'csrfToken' => $csrfToken,
                    'old' => [
                        'nom_complet' => $nomComplet,
                        'identifiant' => $identifiant,
                        'role' => $role,
                        'ecole_id' => $ecoleId,
                    ],
                ]);
                return;
            }

            $message = match ($role) {
                'ecole_admin' => 'Votre compte a été créé. Il est en attente de validation par le super-administrateur.',
                'agent_ecole' => 'Votre compte a été créé. Il est en attente d’affectation et de validation par l’administrateur de l’école.',
                default => 'Votre compte a été créé. Il est en attente de validation par l’administration de votre école.',
            };
            $this->view('auth/register', [
                'errors' => [],
                'message' => $message,
                'title' => APP_NAME,
                'csrfToken' => $csrfToken,
                'old' => [
                    'nom_complet' => $nomComplet,
                    'identifiant' => $identifiant,
                    'role' => $role,
                    'ecole_id' => $ecoleId,
                ],
            ]);
            return;
        }

        $message = $_SESSION['register_message'] ?? null;
        $old = $_SESSION['register_old'] ?? [];
        unset($_SESSION['register_message'], $_SESSION['register_old']);
        if ($message !== null) {
            header('Cache-Control: no-store, private');
            header('Referrer-Policy: no-referrer');
        }

        $this->view('auth/register', [
            'title' => APP_NAME,
            'csrfToken' => $csrfToken,
            'message' => $message,
            'old' => $old,
        ]);
    }

    private function registerSchool(string $csrfToken): void
    {
        $schoolName = trim((string) ($_POST['school_name'] ?? ''));
        $schoolEmail = trim((string) ($_POST['school_email'] ?? ''));
        $schoolPhone = trim((string) ($_POST['school_phone'] ?? ''));
        $schoolAddress = trim((string) ($_POST['school_address'] ?? ''));
        $promoterName = trim((string) ($_POST['promoter_name'] ?? ''));
        $promoterIdentifier = trim((string) ($_POST['promoter_identifier'] ?? ''));
        $promoterPassword = (string) ($_POST['promoter_password'] ?? '');
        $adminName = trim((string) ($_POST['admin_name'] ?? ''));
        $adminIdentifier = trim((string) ($_POST['admin_identifier'] ?? ''));
        $adminPassword = (string) ($_POST['admin_password'] ?? '');
        $errors = [];

        if ($schoolName === '' || mb_strlen($schoolName, 'UTF-8') > 150) {
            $errors[] = 'Le nom de l’établissement est requis (150 caractères maximum).';
        }
        if (!filter_var($schoolEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($schoolEmail, 'UTF-8') > 100) {
            $errors[] = 'Saisissez une adresse e-mail officielle valide (100 caractères maximum).';
        } elseif (Ecole::identifierExists($schoolEmail)) {
            $errors[] = 'Cette adresse e-mail est déjà associée à une école.';
        }
        if ($promoterName === '' || mb_strlen($promoterName, 'UTF-8') > 150) {
            $errors[] = 'Le nom du promoteur est requis (150 caractères maximum).';
        }
        if ($promoterIdentifier === '' || mb_strlen($promoterIdentifier, 'UTF-8') > 100) {
            $errors[] = 'L’identifiant du promoteur est requis (100 caractères maximum).';
        } elseif (User::existsByIdentifiant($promoterIdentifier)) {
            $errors[] = 'L’identifiant du promoteur est déjà utilisé.';
        }
        if ($adminName === '' || mb_strlen($adminName, 'UTF-8') > 150) {
            $errors[] = 'Le nom de l’administrateur de l’école est requis (150 caractères maximum).';
        }
        if ($adminIdentifier === '' || mb_strlen($adminIdentifier, 'UTF-8') > 100) {
            $errors[] = 'L’identifiant de l’administrateur de l’école est requis (100 caractères maximum).';
        } elseif (User::existsByIdentifiant($adminIdentifier)) {
            $errors[] = 'L’identifiant de l’administrateur de l’école est déjà utilisé.';
        }
        if ($promoterIdentifier !== '' && $promoterIdentifier === $adminIdentifier) {
            $errors[] = 'Le promoteur et l’administrateur doivent avoir des identifiants différents.';
        }
        foreach ([
            'promoteur' => $promoterPassword,
            'administrateur' => $adminPassword,
        ] as $label => $password) {
            if ($password !== '' && (strlen($password) < 8 || strlen($password) > 72)) {
                $errors[] = 'Le mot de passe du ' . $label . ' doit contenir entre 8 et 72 caractères.';
            }
        }

        $old = [
            'role' => 'ecole_admin',
            'school_name' => $schoolName,
            'school_email' => $schoolEmail,
            'school_phone' => $schoolPhone,
            'school_address' => $schoolAddress,
            'promoter_name' => $promoterName,
            'promoter_identifier' => $promoterIdentifier,
            'admin_name' => $adminName,
            'admin_identifier' => $adminIdentifier,
        ];

        if ($errors === []) {
            $db = Database::getConnection();
            try {
                Ecole::ensureSubscriptionDetails();
                $db->beginTransaction();
                $schoolId = Ecole::create([
                    'nom_etablissement' => $schoolName,
                    'email_officiel' => $schoolEmail,
                    'identifiant' => $schoolEmail,
                    'matricule' => Ecole::generateUniqueMatricule(),
                    'telephone_contact' => $schoolPhone,
                    'adresse' => $schoolAddress,
                    'statut_systeme' => 'En_Attente',
                ]);
                if (!is_numeric($schoolId) || (int) $schoolId <= 0) {
                    throw new \RuntimeException('Impossible de créer l’école.');
                }

                $generatedPromoterPassword = $promoterPassword === '';
                if ($generatedPromoterPassword) {
                    $promoterPassword = bin2hex(random_bytes(8));
                }
                $promoter = User::create([
                    'nom_complet' => $promoterName,
                    'identifiant' => $promoterIdentifier,
                    'mot_de_passe' => password_hash($promoterPassword, PASSWORD_DEFAULT),
                    'role' => 'promoteur_école',
                    'statut' => 'Actif',
                    'ecole_id' => (int) $schoolId,
                ]);
                $promoterId = (int) ($promoter['id'] ?? 0);
                if ($promoterId <= 0) {
                    throw new \RuntimeException('Impossible de créer le compte promoteur.');
                }

                $generatedAdminPassword = $adminPassword === '';
                if ($generatedAdminPassword) {
                    $adminPassword = bin2hex(random_bytes(8));
                }
                $admin = User::create([
                    'nom_complet' => $adminName,
                    'identifiant' => $adminIdentifier,
                    'mot_de_passe' => password_hash($adminPassword, PASSWORD_DEFAULT),
                    'role' => 'ecole_admin',
                    'statut' => 'Actif',
                    'ecole_id' => (int) $schoolId,
                ]);
                $adminId = (int) ($admin['id'] ?? 0);
                if ($adminId <= 0 || !Ecole::setAdmin((int) $schoolId, $adminId)) {
                    throw new \RuntimeException('Impossible de créer ou d’associer le compte administrateur.');
                }

                $db->commit();
                $notificationWarning = '';
                try {
                    UserMessage::notifyAdministratorsOfSchoolRegistration(
                        (int) $schoolId,
                        $schoolName,
                        $promoterName,
                        $promoterIdentifier,
                        $adminName,
                        $adminIdentifier
                    );
                } catch (\Throwable $notificationException) {
                    error_log('AuthController::registerSchool notification failed: ' . $notificationException->getMessage());
                    $notificationWarning = ' La demande est enregistrée, mais la notification à l’administration n’a pas pu être envoyée. Veuillez contacter KC_SMA.';
                }

                $temporaryCredentials = [];
                if ($generatedPromoterPassword) {
                    $temporaryCredentials[] = 'Promoteur (' . $promoterIdentifier . ') : ' . $promoterPassword;
                }
                if ($generatedAdminPassword) {
                    $temporaryCredentials[] = 'Administrateur (' . $adminIdentifier . ') : ' . $adminPassword;
                }
                $_SESSION['register_message'] = 'Votre demande de création d’école a été envoyée. L’école restera en attente de validation par le super-administrateur.'
                    . ($temporaryCredentials === [] ? '' : ' Mots de passe temporaires à conserver : ' . implode(' · ', $temporaryCredentials))
                    . $notificationWarning;
                $_SESSION['register_csrf'] = bin2hex(random_bytes(32));
                $_SESSION['register_old'] = ['role' => 'ecole_admin'];
                $this->redirect('/register');
                return;
            } catch (\Throwable $exception) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('AuthController::registerSchool failed: ' . $exception->getMessage());
                $errors[] = 'La demande n’a pas pu être créée. Vérifiez les informations et réessayez.';
            }
        }

        $this->view('auth/register', [
            'errors' => $errors,
            'title' => APP_NAME,
            'csrfToken' => $csrfToken,
            'old' => $old,
        ]);
    }

    public function forgotPassword(): void
    {
        Auth::requireGuest();
        $csrfToken = $this->getPasswordResetCsrfToken();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $postedToken = (string) ($_POST['csrf_token'] ?? '');
            if ($postedToken === '' || !hash_equals($csrfToken, $postedToken)) {
                $this->view('auth/forgot', [
                    'title' => APP_NAME,
                    'error' => 'Le formulaire a expiré. Rechargez la page et réessayez.',
                    'csrfToken' => $csrfToken,
                ]);
                return;
            }

            $identifiant = trim((string) ($_POST['identifiant'] ?? ''));
            $message = 'Si un compte correspond aux coordonnées fournies, un lien de réinitialisation sera envoyé à son adresse courriel.';
            $error = null;

            try {
                if (!PasswordResetMailer::isConfigured()) {
                    $error = 'Le service de récupération est momentanément indisponible. Veuillez réessayer plus tard.';
                } else {
                    $account = $this->isRecoveryIdentifier($identifiant)
                        ? PasswordReset::findAccountByRecoveryIdentifier($identifiant)
                        : null;
                    $remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

                    if (PasswordReset::recordRequest($remoteAddress, isset($account['id']) ? (int) $account['id'] : null) && $account !== null) {
                        $email = trim((string) ($account['recovery_email'] ?? ''));
                        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            $token = PasswordReset::createToken((int) $account['id']);
                            try {
                                PasswordResetMailer::sendResetLink($email, (string) $account['nom_complet'], $token);
                            } catch (\RuntimeException $exception) {
                                PasswordReset::revokeToken($token);
                                error_log('Password reset email delivery failed: ' . $exception->getMessage());
                                $error = 'Le service de récupération est momentanément indisponible. Veuillez réessayer plus tard.';
                            }
                        }
                    }
                }
            } catch (\PDOException|\RuntimeException $exception) {
                error_log('Password reset request failed: ' . $exception->getMessage());
                $error = 'Le service de récupération est momentanément indisponible. Veuillez réessayer plus tard.';
            }

            $this->view('auth/forgot', [
                'title' => APP_NAME,
                'message' => $error === null ? $message : '',
                'error' => $error,
                'identifiant' => $identifiant,
                'csrfToken' => $this->rotatePasswordResetCsrfToken(),
            ]);
            return;
        }

        $this->view('auth/forgot', ['title' => APP_NAME, 'csrfToken' => $csrfToken]);
    }

    public function resetPassword(): void
    {
        Auth::requireGuest();
        header('Cache-Control: no-store, private');
        header('Referrer-Policy: no-referrer');
        $csrfToken = $this->getPasswordResetCsrfToken();
        $token = trim((string) ($_POST['token'] ?? $_GET['token'] ?? ''));
        $tokenAccount = $token !== '' ? PasswordReset::findAccountForToken($token) : null;
        $errors = [];
        $message = null;
        $loginUrl = null;
        $studentMatricule = '';
        $isStudentAccount = $tokenAccount !== null
            && in_array($tokenAccount['role'], ['eleve_ecole', 'eleve_école'], true);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $postedToken = (string) ($_POST['csrf_token'] ?? '');
            if ($postedToken === '' || !hash_equals($csrfToken, $postedToken)) {
                $errors[] = 'Le formulaire a expiré. Rechargez la page et réessayez.';
            } else {
                $password = (string) ($_POST['mot_de_passe'] ?? '');
                $passwordConfirm = (string) ($_POST['mot_de_passe_confirm'] ?? '');

                if (strlen($password) < 8) {
                    $errors[] = 'Le mot de passe doit contenir au moins 8 caractères.';
                }
                if ($password !== $passwordConfirm) {
                    $errors[] = 'Les mots de passe ne correspondent pas.';
                }
                if ($isStudentAccount) {
                    $studentMatricule = trim((string) ($_POST['matricule'] ?? ''));
                    if ($studentMatricule === '') {
                        $errors[] = 'Le matricule de l’élève est requis.';
                    } elseif (!hash_equals((string) ($tokenAccount['matricule'] ?? ''), $studentMatricule)) {
                        $errors[] = 'Le matricule ne correspond pas à ce compte.';
                    }
                }
                if (
                    !$errors
                    && !PasswordReset::resetPassword(
                        $token,
                        password_hash($password, PASSWORD_DEFAULT),
                        $isStudentAccount ? $studentMatricule : null
                    )
                ) {
                    $errors[] = 'Ce lien est invalide ou a expiré. Demandez un nouveau lien de réinitialisation.';
                    $token = '';
                }
                if (!$errors) {
                    $message = 'Votre mot de passe a été modifié. Vous pouvez maintenant vous connecter.';
                    $loginPortal = $isStudentAccount
                        ? 'eleve'
                        : (in_array($tokenAccount['role'] ?? '', ['parent_ecole', 'parent_école'], true)
                            ? 'parent'
                            : 'personnel');
                    $loginUrl = BASE_URL . '/login?portal=' . $loginPortal
                        . '&identifiant=' . rawurlencode((string) $tokenAccount['identifiant']);
                    $token = '';
                }
            }
        } elseif ($tokenAccount === null) {
            $errors[] = 'Ce lien est invalide ou a expiré. Demandez un nouveau lien de réinitialisation.';
            $token = '';
        }

        $this->view('auth/reset_password', [
            'title' => APP_NAME,
            'csrfToken' => $this->rotatePasswordResetCsrfToken(),
            'token' => $token,
            'errors' => $errors,
            'message' => $message,
            'isStudentAccount' => $isStudentAccount,
            'studentMatricule' => $studentMatricule,
            'loginUrl' => $loginUrl,
        ]);
    }

    private function getPasswordResetCsrfToken(): string
    {
        if (empty($_SESSION['password_reset_csrf'])) {
            $_SESSION['password_reset_csrf'] = bin2hex(random_bytes(32));
        }

        return (string) $_SESSION['password_reset_csrf'];
    }

    private function rotatePasswordResetCsrfToken(): string
    {
        $_SESSION['password_reset_csrf'] = bin2hex(random_bytes(32));
        return (string) $_SESSION['password_reset_csrf'];
    }

    private function isRecoveryIdentifier(string $identifier): bool
    {
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            return true;
        }

        return (bool) preg_match('/^\+?[0-9][0-9\s().-]{5,24}$/', $identifier);
    }

    public function logout(): void
    {
        Auth::logout();
        $this->redirect('/Ecole/landing');
    }
}
