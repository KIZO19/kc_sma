<!DOCTYPE html>
<html lang="fr">
<?php
$title = $title ?? APP_NAME;
$errors = $errors ?? [];
$old = $old ?? [];
$isSchoolRegistration = ($old['role'] ?? '') === 'ecole_admin';
?>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Créer un compte - <?= htmlspecialchars($title) ?></title>
  <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/adminlte.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.css" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/responsive.css">
  <style>
    body { background: #f4f7fb; }
    .login-box { width: 420px; margin: 4% auto; }
    .card { border-radius: 1rem; }
  </style>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/theme.css?v=blue-sidebar-20261105">
</head>
<body class="hold-transition login-page">
<div class="login-box">
  <div class="card card-outline card-primary">
    <div class="card-header text-center">
      <a href="<?= BASE_URL ?>" class="h1"><b>KC</b>_SMA</a>
    </div>
    <div class="card-body">
      <p class="login-box-msg">Créez votre compte</p>
      <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
          <ul class="mb-0">
            <?php foreach ($errors as $error): ?>
              <li><?= htmlspecialchars($error) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php elseif (!empty($message)): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
      <?php endif; ?>
      <form action="<?= BASE_URL ?>/register" method="post">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
        <div class="input-group mb-3">
          <select id="register-role" name="role" class="form-select" required>
            <?php foreach (App\Models\User::getEligibleRoles() as $value => $label): ?>
              <option value="<?= $value ?>" <?= ($old['role'] ?? '') === $value ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="input-group-append"><div class="input-group-text"><span class="bi bi-person-badge"></span></div></div>
        </div>

        <fieldset id="existing-account-fields" class="border-0 p-0" <?= $isSchoolRegistration ? 'disabled hidden' : '' ?>>
          <div class="input-group mb-3">
            <input type="text" name="nom_complet" class="form-control" placeholder="Nom complet" value="<?= htmlspecialchars((string) ($old['nom_complet'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
            <div class="input-group-append"><div class="input-group-text"><span class="bi bi-person"></span></div></div>
          </div>
          <div class="input-group mb-3">
            <select name="ecole_id" class="form-select" required>
              <option value="">-- Sélectionner une école --</option>
              <?php foreach (App\Models\Ecole::getAll() as $school): ?>
                <?php $schoolId = (int) ($school['id'] ?? 0); ?>
                <?php if ($schoolId <= 0) continue; ?>
                <option value="<?= $schoolId ?>" <?= ((int) ($old['ecole_id'] ?? 0) === $schoolId) ? 'selected' : '' ?>><?= htmlspecialchars($school['nom_etablissement'] ?? 'École') ?></option>
              <?php endforeach; ?>
            </select>
            <div class="input-group-append"><div class="input-group-text"><span class="bi bi-building"></span></div></div>
          </div>
          <div class="input-group mb-3">
            <input type="text" name="identifiant" class="form-control" placeholder="Email ou téléphone" value="<?= htmlspecialchars((string) ($old['identifiant'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
            <div class="input-group-append"><div class="input-group-text"><span class="bi bi-envelope"></span></div></div>
          </div>
          <div class="input-group mb-3">
            <input type="password" name="mot_de_passe" class="form-control" placeholder="Mot de passe" required>
            <div class="input-group-append"><div class="input-group-text"><span class="bi bi-lock"></span></div></div>
          </div>
          <div class="input-group mb-3">
            <input type="password" name="mot_de_passe_confirm" class="form-control" placeholder="Confirmez le mot de passe" required>
            <div class="input-group-append"><div class="input-group-text"><span class="bi bi-lock"></span></div></div>
          </div>
        </fieldset>

        <fieldset id="school-registration-fields" <?= $isSchoolRegistration ? '' : 'disabled hidden' ?>>
          <legend class="h5">Informations de l’école</legend>
          <p class="text-muted small">Le compte école sera activé après vérification par le super-administrateur.</p>
          <div class="mb-3">
            <label class="form-label" for="school-name">Nom de l’établissement</label>
            <input id="school-name" type="text" name="school_name" class="form-control" maxlength="150" value="<?= htmlspecialchars((string) ($old['school_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="school-email">E-mail officiel de l’école</label>
            <input id="school-email" type="email" name="school_email" class="form-control" maxlength="100" value="<?= htmlspecialchars((string) ($old['school_email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="school-phone">Téléphone de l’école <span class="text-muted">(facultatif)</span></label>
            <input id="school-phone" type="tel" name="school_phone" class="form-control" value="<?= htmlspecialchars((string) ($old['school_phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
          </div>
          <div class="mb-3">
            <label class="form-label" for="school-address">Adresse <span class="text-muted">(facultatif)</span></label>
            <input id="school-address" type="text" name="school_address" class="form-control" value="<?= htmlspecialchars((string) ($old['school_address'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
          </div>

          <h2 class="h5 mt-4">Promoteur de l’école</h2>
          <div class="mb-3">
            <label class="form-label" for="promoter-name">Nom complet</label>
            <input id="promoter-name" type="text" name="promoter_name" class="form-control" maxlength="150" value="<?= htmlspecialchars((string) ($old['promoter_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="promoter-identifier">Identifiant de connexion</label>
            <input id="promoter-identifier" type="text" name="promoter_identifier" class="form-control" maxlength="100" value="<?= htmlspecialchars((string) ($old['promoter_identifier'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="promoter-password">Mot de passe <span class="text-muted">(facultatif)</span></label>
            <input id="promoter-password" type="password" name="promoter_password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password">
            <div class="form-text">S’il est laissé vide, un mot de passe temporaire sera généré et affiché une seule fois.</div>
          </div>

          <h2 class="h5 mt-4">Administrateur de l’école</h2>
          <div class="mb-3">
            <label class="form-label" for="admin-name">Nom complet</label>
            <input id="admin-name" type="text" name="admin_name" class="form-control" maxlength="150" value="<?= htmlspecialchars((string) ($old['admin_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="admin-identifier">Identifiant de connexion</label>
            <input id="admin-identifier" type="text" name="admin_identifier" class="form-control" maxlength="100" value="<?= htmlspecialchars((string) ($old['admin_identifier'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="admin-password">Mot de passe <span class="text-muted">(facultatif)</span></label>
            <input id="admin-password" type="password" name="admin_password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password">
            <div class="form-text">S’il est laissé vide, un mot de passe temporaire sera généré et affiché une seule fois.</div>
          </div>
        </fieldset>

        <div class="alert alert-info py-2" role="status" id="school-registration-notice" <?= $isSchoolRegistration ? '' : 'hidden' ?>>
          Le compte École doit comporter un Promoteur et un Administrateur avant validation.
        </div>
        <?php if (CLOUDFLARE_TURNSTILE_ENABLED): ?>
          <div class="mb-3">
            <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars(CLOUDFLARE_TURNSTILE_SITE_KEY, ENT_QUOTES, 'UTF-8') ?>"></div>
          </div>
        <?php endif; ?>
        <div class="row">
          <div class="col-8">
            <a href="<?= BASE_URL ?>/login" class="text-center">J’ai déjà un compte</a>
          </div>
          <div class="col-4">
            <button id="register-submit" type="submit" class="btn btn-primary btn-block"><?= $isSchoolRegistration ? 'Envoyer la demande' : 'Créer mon compte' ?></button>
          </div>
        </div>
      </form>
      <div class="text-center my-3"><span class="text-muted small">ou</span></div>
      <form action="<?= BASE_URL ?>/auth/google" method="post">
        <?php if (CLOUDFLARE_TURNSTILE_ENABLED): ?>
          <div class="mb-3">
            <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars(CLOUDFLARE_TURNSTILE_SITE_KEY, ENT_QUOTES, 'UTF-8') ?>"></div>
          </div>
        <?php endif; ?>
        <button type="submit" class="btn btn-outline-secondary w-100">
          <i class="bi bi-google me-2" aria-hidden="true"></i>Se connecter avec Google
        </button>
      </form>
    </div>
  </div>
</div>
<script>
  (() => {
    const roleSelect = document.getElementById('register-role');
    const accountFields = document.getElementById('existing-account-fields');
    const schoolFields = document.getElementById('school-registration-fields');
    const schoolNotice = document.getElementById('school-registration-notice');
    const submitButton = document.getElementById('register-submit');

    const updateRegistrationFields = () => {
      const schoolRegistration = roleSelect.value === 'ecole_admin';
      accountFields.hidden = schoolRegistration;
      accountFields.disabled = schoolRegistration;
      schoolFields.hidden = !schoolRegistration;
      schoolFields.disabled = !schoolRegistration;
      schoolNotice.hidden = !schoolRegistration;
      submitButton.textContent = schoolRegistration ? 'Envoyer la demande' : 'Créer mon compte';
    };

    roleSelect.addEventListener('change', updateRegistrationFields);
    updateRegistrationFields();
  })();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous" defer></script>
<script src="<?= BASE_URL ?>/assets/adminlte.min.js" defer></script>
<?php if (CLOUDFLARE_TURNSTILE_ENABLED): ?>
  <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
<?php endif; ?>
</body>
</html>
