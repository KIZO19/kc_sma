<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\Classe;
use App\Models\Option;
use App\Models\Section;
use App\Models\User;

class ClassesController extends Controller
{
    private const CREATION_ROLES = [
        'promoteur_école',
        'préfet_école',
        'DP_école',
        'sec_école',
    ];

    private const PRIMARY_ROLES = [
        'promoteur_école',
        'préfet_école',
        'DE_école',
        'DP_école',
        'DA_école',
        'sec_école',
    ];

    private const MANAGEMENT_ROLES = [
        'promoteur_école',
        'préfet_école',
        'DE_école',
        'DP_école',
        'DA_école',
        'sec_école',
    ];

    public function index(): void
    {
        Auth::requireAuth();
        Auth::requireRoles(array_merge(self::CREATION_ROLES, self::PRIMARY_ROLES, ['super_admin', 'ecole_admin']));

        $user = Auth::refresh() ?: Auth::user();
        $role = $user['role'] ?? 'default';
        $modules = $this->getModulesForRole($role);
        $ecoleId = (int) ($user['ecole_id'] ?? 0);
        $sectionScopeId = $this->getSectionScopeForUser($user);
        $classes = [];

        if ($ecoleId > 0) {
            $classes = Classe::getAllBySchool($ecoleId, $sectionScopeId);
        }

        $this->view('classes/index', [
            'title' => APP_NAME . ' - Classes',
            'user' => $user,
            'role' => $role,
            'roleLabel' => User::getRoleLabel($role),
            'modules' => $modules,
            'classes' => $classes,
            'canManage' => in_array($role, self::MANAGEMENT_ROLES, true),
        ]);
    }

    public function create(): void
    {
        Auth::requireAuth();
        Auth::requireRoles(array_merge(self::CREATION_ROLES, self::PRIMARY_ROLES));

        $user = Auth::refresh() ?: Auth::user();
        $role = $user['role'] ?? 'default';
        $modules = $this->getModulesForRole($role);
        $ecoleId = (int) ($user['ecole_id'] ?? 0);
        $sectionScopeId = $this->getSectionScopeForUser($user);
        $sections = $sectionScopeId === null
            ? Section::getAll()
            : array_values(array_filter(
                Section::getAllForSchool($ecoleId),
                static fn (array $section): bool => (int) $section['id'] === $sectionScopeId
            ));
        $options = $ecoleId > 0
            ? ($sectionScopeId === null
                ? Option::getAllForSchool($ecoleId)
                : Option::getAllForSchoolAndSection($ecoleId, $sectionScopeId))
            : [];
        $oldInput = $_SESSION['class_old'] ?? [];
        unset($_SESSION['class_old']);

        $this->view('classes/create', [
            'title' => APP_NAME . ' - Nouvelle classe',
            'user' => $user,
            'role' => $role,
            'roleLabel' => User::getRoleLabel($role),
            'modules' => $modules,
            'sections' => $sections,
            'options' => $options,
            'oldInput' => $oldInput,
            'isEditing' => false,
            'classe' => [],
        ]);
    }

    public function submit(): void
    {
        Auth::requireAuth();
        Auth::requireRoles(array_merge(self::CREATION_ROLES, self::PRIMARY_ROLES));

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/classes');
            return;
        }

        $user = Auth::refresh() ?: Auth::user();
        $role = $user['role'] ?? 'default';
        $ecoleId = (int) ($user['ecole_id'] ?? 0);
        $nomClasse = trim((string) ($_POST['nom_classe'] ?? ''));
        $sectionId = (int) ($_POST['section_id'] ?? 0);
        $optionId = (int) ($_POST['option_id'] ?? 0);
        $errors = $this->validateClassData(
            $ecoleId,
            $role,
            $nomClasse,
            $sectionId,
            $optionId,
            $this->getSectionScopeForUser($user)
        );

        if (empty($errors) && Classe::nameExists($ecoleId, $sectionId, $optionId, $nomClasse)) {
            $errors[] = 'Une classe portant ce nom existe déjà dans cette section et cette option.';
        }

        if (!empty($errors)) {
            $_SESSION['classes_errors'] = $errors;
            $_SESSION['class_old'] = $_POST;
            $this->redirect('/classes/create');
            return;
        }

        try {
            if (!Classe::create([
                'ecole_id' => $ecoleId,
                'nom_classe' => $nomClasse,
                'section_id' => $sectionId,
                'option_id' => $optionId > 0 ? $optionId : null,
            ])) {
                throw new \RuntimeException('Database refused class creation.');
            }
        } catch (\Throwable $e) {
            error_log('ClassesController::submit failed: ' . $e->getMessage());
            $_SESSION['classes_errors'] = ['La création de la classe a échoué. Vérifiez les informations et réessayez.'];
            $_SESSION['class_old'] = $_POST;
            $this->redirect('/classes/create');
            return;
        }

        $_SESSION['classes_success'] = 'Classe créée avec succès.';
        $this->redirect('/classes');
    }

    public function edit(): void
    {
        Auth::requireAuth();
        Auth::requireRoles(self::MANAGEMENT_ROLES);

        $user = Auth::refresh() ?: Auth::user();
        $ecoleId = (int) ($user['ecole_id'] ?? 0);
        $sectionScopeId = $this->getSectionScopeForUser($user);
        $id = (int) ($_GET['id'] ?? 0);
        $classe = $id > 0 && $ecoleId > 0
            ? Classe::findByIdForSchool($id, $ecoleId, $sectionScopeId)
            : null;
        if (!$classe) {
            $_SESSION['classes_errors'] = ['Classe introuvable ou non rattachée à votre école.'];
            $this->redirect('/classes');
            return;
        }

        $role = $user['role'] ?? 'default';
        $oldInput = $_SESSION['class_old'] ?? [];
        unset($_SESSION['class_old']);
        $this->view('classes/create', [
            'title' => APP_NAME . ' - Modifier une classe',
            'user' => $user,
            'role' => $role,
            'roleLabel' => User::getRoleLabel($role),
            'modules' => $this->getModulesForRole($role),
            'sections' => $sectionScopeId === null
                ? Section::getAll()
                : array_values(array_filter(
                    Section::getAllForSchool($ecoleId),
                    static fn (array $section): bool => (int) $section['id'] === $sectionScopeId
                )),
            'options' => $sectionScopeId === null
                ? Option::getAllForSchool($ecoleId)
                : Option::getAllForSchoolAndSection($ecoleId, $sectionScopeId),
            'oldInput' => $oldInput,
            'isEditing' => true,
            'classe' => $classe,
        ]);
    }

    public function update(): void
    {
        Auth::requireAuth();
        Auth::requireRoles(self::MANAGEMENT_ROLES);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/classes');
            return;
        }

        $user = Auth::refresh() ?: Auth::user();
        $ecoleId = (int) ($user['ecole_id'] ?? 0);
        $sectionScopeId = $this->getSectionScopeForUser($user);
        $id = (int) ($_POST['id'] ?? 0);
        $classe = $id > 0 && $ecoleId > 0
            ? Classe::findByIdForSchool($id, $ecoleId, $sectionScopeId)
            : null;
        if (!$classe) {
            $_SESSION['classes_errors'] = ['Classe introuvable ou non rattachée à votre école.'];
            $this->redirect('/classes');
            return;
        }

        $nomClasse = trim((string) ($_POST['nom_classe'] ?? ''));
        $sectionId = (int) ($_POST['section_id'] ?? 0);
        $optionId = (int) ($_POST['option_id'] ?? 0);
        $errors = $this->validateClassData(
            $ecoleId,
            (string) ($user['role'] ?? ''),
            $nomClasse,
            $sectionId,
            $optionId,
            $sectionScopeId
        );
        if (Classe::nameExists($ecoleId, $sectionId, $optionId, $nomClasse, $id)) {
            $errors[] = 'Une classe portant ce nom existe déjà dans cette section et cette option.';
        }

        $usage = Classe::getUsage($id);
        $hasHistory = array_sum(array_map('intval', $usage)) > 0;
        $oldOptionId = (int) ($classe['option_id'] ?? 0);
        if ($hasHistory && (
            (int) $classe['section_id'] !== $sectionId
            || $oldOptionId !== $optionId
        )) {
            $details = Classe::getUsageDetails($id);
            $errors[] = 'Impossible de modifier la section ou l’option de la classe « '
                . (string) $classe['nom_classe']
                . ' ». Elle est liée aux éléments suivants :';
            foreach ([
                'inscriptions' => 'Élèves inscrits',
                'frais' => 'Frais scolaires',
                'attributions' => 'Cours attribués',
            ] as $type => $label) {
                $count = (int) ($usage[$type] ?? 0);
                if ($count <= 0) {
                    continue;
                }

                $entries = array_map(
                    static function (array $detail): string {
                        $parts = array_filter([
                            trim((string) ($detail['label'] ?? '')),
                            trim((string) ($detail['detail'] ?? '')),
                            trim((string) ($detail['school_year'] ?? '')),
                        ], static fn (string $part): bool => $part !== '');

                        return implode(' — ', $parts);
                    },
                    $details[$type] ?? []
                );
                $listedCount = count($entries);
                if ($listedCount < $count) {
                    $entries[] = 'et ' . ($count - $listedCount) . ' autre(s)';
                }
                $errors[] = $label . ' (' . $count . ') : '
                    . ($entries !== [] ? implode('; ', $entries) : 'détails indisponibles');
            }
        }

        if (!empty($errors)) {
            $_SESSION['classes_errors'] = $errors;
            $_SESSION['class_old'] = $_POST;
            $this->redirect('/classes/edit?id=' . $id);
            return;
        }

        try {
            if (!Classe::update($id, [
                'ecole_id' => $ecoleId,
                'nom_classe' => $nomClasse,
                'section_id' => $sectionId,
                'option_id' => $optionId > 0 ? $optionId : null,
            ])) {
                throw new \RuntimeException('Database refused class update.');
            }
        } catch (\Throwable $e) {
            error_log('ClassesController::update failed for class ID ' . $id . ': ' . $e->getMessage());
            $_SESSION['classes_errors'] = ['La modification de la classe a échoué.'];
            $_SESSION['class_old'] = $_POST;
            $this->redirect('/classes/edit?id=' . $id);
            return;
        }

        $_SESSION['classes_success'] = 'Classe modifiée avec succès.';
        $this->redirect('/classes');
    }

    public function destroy(): void
    {
        Auth::requireAuth();
        Auth::requireRoles(self::MANAGEMENT_ROLES);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/classes');
            return;
        }

        $user = Auth::refresh() ?: Auth::user();
        $ecoleId = (int) ($user['ecole_id'] ?? 0);
        $sectionScopeId = $this->getSectionScopeForUser($user);
        $id = (int) ($_POST['id'] ?? 0);
        $classe = $id > 0 && $ecoleId > 0
            ? Classe::findByIdForSchool($id, $ecoleId, $sectionScopeId)
            : null;
        if (!$classe) {
            $_SESSION['classes_errors'] = ['Classe introuvable ou non rattachée à votre école.'];
            $this->redirect('/classes');
            return;
        }

        $usage = Classe::getUsage($id);
        if (array_sum(array_map('intval', $usage)) > 0) {
            $_SESSION['classes_errors'] = ['Cette classe ne peut pas être supprimée car elle possède des inscriptions, des frais ou des cours attribués.'];
            $this->redirect('/classes');
            return;
        }

        try {
            if (!Classe::delete($id, $ecoleId)) {
                throw new \RuntimeException('Database refused class deletion.');
            }
        } catch (\Throwable $e) {
            error_log('ClassesController::destroy failed for class ID ' . $id . ': ' . $e->getMessage());
            $_SESSION['classes_errors'] = ['La suppression de la classe a échoué.'];
            $this->redirect('/classes');
            return;
        }

        $_SESSION['classes_success'] = 'Classe supprimée avec succès.';
        $this->redirect('/classes');
    }

    private function validateClassData(
        int $ecoleId,
        string $role,
        string $nomClasse,
        int $sectionId,
        int $optionId,
        ?int $sectionScopeId = null
    ): array
    {
        $errors = [];
        if ($ecoleId <= 0) {
            $errors[] = 'École introuvable pour cet utilisateur.';
        }
        if ($nomClasse === '') {
            $errors[] = 'Le nom de la classe est requis.';
        } elseif (mb_strlen($nomClasse, 'UTF-8') > 100) {
            $errors[] = 'Le nom de la classe ne peut pas dépasser 100 caractères.';
        }
        $section = $sectionId > 0 ? Section::findById($sectionId) : null;
        if (!$section) {
            $errors[] = 'La section sélectionnée est invalide.';
        } elseif (!$this->isAllowedClassLevel($nomClasse, $sectionId)) {
            $errors[] = 'Le niveau doit respecter la section : maternelle 1 à 3, primaire 1 à 6, secondaire 7e, 8e ou 1e à 4e.';
        }
        if ($sectionScopeId !== null && $sectionId !== $sectionScopeId) {
            $errors[] = 'Vous n’êtes pas autorisé à gérer des classes hors de votre section.';
        }
        if (!in_array($role, self::PRIMARY_ROLES, true) && $sectionId !== 1 && $sectionId !== 2) {
            $errors[] = 'Vous n’êtes pas autorisé à créer une classe hors primaire ou maternelle.';
        }
        $isSecondary = $section !== null
            && mb_strtolower(trim((string) $section['nom_section']), 'UTF-8') === 'secondaire';
        if ($isSecondary && $optionId <= 0) {
            $errors[] = 'Toute classe du secondaire doit être rattachée à une option.';
        }
        if ($optionId > 0) {
            $option = $ecoleId > 0 ? Option::findByIdForSchool($optionId, $ecoleId) : null;
            if (!$option || (int) ($option['section_id'] ?? 0) !== $sectionId) {
                $errors[] = 'L’option sélectionnée est invalide ou ne correspond pas à cette section.';
            }
        }

        return $errors;
    }

    private function isAllowedClassLevel(string $className, int $sectionId): bool
    {
        if (!preg_match('/^\s*(\d+)\s*(?:e|er|ère|ere|ème|eme|ième|ieme)?/iu', trim($className), $matches)) {
            return false;
        }

        $level = (int) $matches[1];
        return match ($sectionId) {
            1 => $level >= 1 && $level <= 3,
            2 => $level >= 1 && $level <= 6,
            3 => $level === 7 || $level === 8 || ($level >= 1 && $level <= 4),
            default => false,
        };
    }
}
