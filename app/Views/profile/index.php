<?php require __DIR__ . '/../partials/app_header.php'; ?>
      <section class="content-header">
        <div class="container-fluid">
          <div class="row mb-2">
            <div class="col-sm-6">
              <h1 class="mb-0">Mon profil</h1>
            </div>
            <div class="col-sm-6">
              <ol class="breadcrumb float-sm-end">
                <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/dashboard">Dashboard</a></li>
                <li class="breadcrumb-item active">Profil</li>
              </ol>
            </div>
          </div>
        </div>
      </section>

      <section class="content">
        <div class="container-fluid">
          <?php if (!empty($_SESSION['access_error'])): ?>
            <div class="alert alert-warning"><?= htmlspecialchars($_SESSION['access_error']) ?></div>
            <?php unset($_SESSION['access_error']); ?>
          <?php endif; ?>
          <?php if (!empty($success)): ?>
            <div class="alert alert-success">
              <?= $success === 'agent' ? 'Agent affecté à l’école avec succès.' : 'Profil mis à jour avec succès.' ?>
            </div>
          <?php endif; ?>
          <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
              <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                  <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>

          <div class="row">
            <div class="col-lg-8">
              <div class="card">
                <div class="card-header">
                  <h3 class="card-title">Informations personnelles</h3>
                </div>
                <div class="card-body">
                  <p class="text-muted">Les informations enregistrées ici mettent à jour votre compte utilisateur dans la base de données.</p>
                  <form method="post" action="<?= BASE_URL ?>/profile/update" enctype="multipart/form-data">
                    <div class="mb-3">
                      <label class="form-label">Photo de profil (avatar)</label>
                      <input type="file" name="avatar" accept="image/png,image/jpeg" class="form-control">
                      <div class="mt-2" data-photo-camera>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-camera-start>Prendre une photo</button>
                        <div class="mt-2" data-camera-panel hidden>
                          <video class="d-block mb-2" data-camera-video autoplay playsinline muted
                                 aria-label="Aperçu de la caméra" style="max-width:100%;width:320px"></video>
                          <button type="button" class="btn btn-primary btn-sm" data-camera-capture>Capturer</button>
                          <button type="button" class="btn btn-outline-secondary btn-sm" data-camera-stop>Annuler</button>
                        </div>
                        <p class="form-text mb-0" data-camera-status role="status" aria-live="polite"></p>
                        <img class="mt-2" data-camera-preview alt="Aperçu de la photo capturée"
                             hidden style="max-width:160px;max-height:160px;object-fit:cover">
                      </div>
                      <div class="form-text">Formats autorisés: PNG, JPEG. Taille max: 250 KB.</div>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">Nom complet</label>
                      <input type="text" name="nom_complet" class="form-control" maxlength="150" value="<?= htmlspecialchars($user['nom_complet'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">Identifiant</label>
                      <input type="text" name="identifiant" class="form-control" maxlength="100" value="<?= htmlspecialchars(($role ?? '') === 'eleve_ecole' || ($role ?? '') === 'eleve_école' ? ($student['matricule'] ?? $user['identifiant'] ?? '') : ($user['identifiant'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" <?= in_array($role ?? '', ['eleve_ecole', 'eleve_école'], true) ? 'readonly' : 'required' ?>>
                      <?php if (in_array($role ?? '', ['eleve_ecole', 'eleve_école'], true)): ?>
                        <div class="form-text">Votre matricule sert d’identifiant de connexion et ne peut pas être modifié.</div>
                      <?php endif; ?>
                    </div>
                    <?php if (($role ?? '') === 'super_admin'): ?>
                      <div class="mb-3">
                        <label class="form-label" for="super-admin-phone">Téléphone de contact KC_SMA</label>
                        <input class="form-control" id="super-admin-phone" name="telephone_contact" type="tel"
                               maxlength="30" value="<?= htmlspecialchars((string) ($user['telephone_contact'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                      </div>
                      <div class="mb-3">
                        <label class="form-label" for="super-admin-email">Courriel de contact KC_SMA</label>
                        <input class="form-control" id="super-admin-email" name="email_contact" type="email"
                               maxlength="255" value="<?= htmlspecialchars((string) ($user['email_contact'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                        <div class="form-text">Ces coordonnées communes seront affichées aux écoles dont l’accès est suspendu.</div>
                      </div>
                    <?php endif; ?>
                    <div class="mb-3">
                      <label class="form-label">Rôle</label>
                      <input type="text" class="form-control" value="<?= htmlspecialchars($roleLabel) ?>" disabled>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">Nouveau mot de passe</label>
                      <input type="password" name="mot_de_passe" class="form-control" autocomplete="new-password">
                    </div>
                    <div class="mb-3">
                      <label class="form-label">Confirmer le mot de passe</label>
                      <input type="password" name="mot_de_passe_confirm" class="form-control" autocomplete="new-password">
                    </div>
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                  </form>
                </div>
              </div>
            </div>
          </div>

          <?php if (!empty($student)): ?>
            <?php
              $studentDetails = [
                  'Matricule' => $student['matricule'] ?? null,
                  'Nom' => $student['nom'] ?? null,
                  'Postnom' => $student['postnom'] ?? null,
                  'Prénom' => $student['prenom'] ?? null,
                  'Genre' => ($student['genre'] ?? '') === 'M'
                      ? 'Masculin'
                      : ((($student['genre'] ?? '') === 'F') ? 'Féminin' : null),
                  'Date de naissance' => !empty($student['date_naissance'])
                      ? formatDate($student['date_naissance'])
                      : null,
                  'Lieu de naissance' => $student['lieu_naissance'] ?? null,
                  'Nationalité' => $student['nationalite'] ?? null,
                  'Adresse' => $student['adresse'] ?? null,
                  'Nom du père' => $student['nom_pere'] ?? null,
                  'Nom de la mère' => $student['nom_mere'] ?? null,
                  'Province d’origine' => $student['province_origine'] ?? null,
                  'Territoire' => $student['territoire'] ?? null,
                  'Secteur' => $student['secteur'] ?? null,
                  'Groupement' => $student['groupement'] ?? null,
                  'Village' => $student['village'] ?? null,
                  'Numéro permanent' => $student['num_permanent'] ?? null,
                  'Statut scolaire' => $student['statut_eleve'] ?? null,
                  'Année scolaire active' => $studentClass['annee'] ?? null,
                  'Section' => $studentClass['nom_section'] ?? null,
                  'Option' => $studentClass['nom_option'] ?? null,
                  'Classe' => $studentClass['nom_classe'] ?? null,
                  'Date d’inscription' => !empty($studentClass['date_inscription'])
                      ? formatDate($studentClass['date_inscription'])
                      : null,
              ];
            ?>
            <div class="row mt-4">
              <div class="col-lg-8">
                <div class="card">
                  <div class="card-header">
                    <h3 class="card-title">Détails de l’élève et inscription actuelle</h3>
                  </div>
                  <div class="card-body">
                    <dl class="row mb-0">
                      <?php foreach ($studentDetails as $label => $value): ?>
                        <dt class="col-sm-4"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></dt>
                        <dd class="col-sm-8"><?= nl2br(htmlspecialchars(trim((string) ($value ?? '')) !== '' ? (string) $value : 'Non renseigné', ENT_QUOTES, 'UTF-8')) ?></dd>
                      <?php endforeach; ?>
                    </dl>
                    <?php if (empty($studentClass)): ?>
                      <p class="text-muted mb-0">Aucune inscription n’est enregistrée pour l’année scolaire active.</p>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </div>
          <?php endif; ?>

          <?php if (($role ?? '') === 'super_admin'): ?>
            <div class="row mt-4">
              <div class="col-lg-8">
                <div class="card">
                  <div class="card-header">
                    <h3 class="card-title">Affecter les agents aux écoles</h3>
                  </div>
                  <div class="card-body">
                    <?php if (empty($agents)): ?>
                      <div class="alert alert-info mb-0">Aucun compte agent disponible.</div>
                    <?php elseif (empty($schools)): ?>
                      <div class="alert alert-warning mb-0">Aucune école disponible.</div>
                    <?php else: ?>
                      <div class="table-responsive">
                        <table class="table table-striped align-middle mb-0">
                          <thead>
                            <tr>
                              <th>Agent</th>
                              <th>École actuelle</th>
                              <th>Affecter à</th>
                            </tr>
                          </thead>
                          <tbody>
                            <?php foreach ($agents as $agent): ?>
                              <tr>
                                <td>
                                  <div><?= htmlspecialchars($agent['nom_complet'] ?? '') ?></div>
                                  <small class="text-muted"><?= htmlspecialchars($agent['identifiant'] ?? '') ?></small>
                                </td>
                                <td>
                                  <?php
                                    $currentSchoolName = 'Non affecté';
                                    foreach ($schools as $school) {
                                        if ((int) ($school['id'] ?? 0) === (int) ($agent['ecole_id'] ?? 0)) {
                                            $currentSchoolName = $school['nom_etablissement'] ?? 'École';
                                            break;
                                        }
                                    }
                                  ?>
                                  <?= htmlspecialchars($currentSchoolName) ?>
                                </td>
                                <td>
                                  <form method="post" action="<?= BASE_URL ?>/profile/assign-agent" class="d-flex gap-2">
                                    <input type="hidden" name="agent_id" value="<?= (int) $agent['id'] ?>">
                                    <select name="ecole_id" class="form-select form-select-sm" required>
                                      <option value="">Choisir une école</option>
                                      <?php foreach ($schools as $school): ?>
                                        <option value="<?= (int) $school['id'] ?>" <?= (int) ($agent['ecole_id'] ?? 0) === (int) ($school['id'] ?? 0) ? 'selected' : '' ?>><?= htmlspecialchars($school['nom_etablissement'] ?? 'École') ?></option>
                                      <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-primary">Affecter</button>
                                  </form>
                                </td>
                              </tr>
                            <?php endforeach; ?>
                          </tbody>
                        </table>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </section>
<?php require __DIR__ . '/../partials/app_footer.php'; ?>