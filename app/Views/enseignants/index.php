<?php
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<div class="content">
  <div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
      <div>
        <h1 class="h3 mb-1">Suivi des enseignants</h1>
        <p class="text-muted mb-0">
          <?= $escape($sectionName) ?>
          <?php if ($yearLabel !== ''): ?> · Année scolaire <?= $escape($yearLabel) ?><?php endif; ?>
        </p>
      </div>
      <div class="d-flex gap-2">
        <a class="btn btn-outline-primary" href="<?= BASE_URL ?>/horaires">
          <i class="bi bi-calendar-week me-1" aria-hidden="true"></i>Charges horaires
        </a>
        <a class="btn btn-outline-primary" href="<?= BASE_URL ?>/presences?mode=enseignants">
          <i class="bi bi-person-check me-1" aria-hidden="true"></i>Présences
        </a>
      </div>
    </div>

    <?php if (empty($year)): ?>
      <div class="alert alert-warning">Aucune année scolaire active n’est configurée pour cet établissement.</div>
    <?php elseif (empty($teachers)): ?>
      <div class="alert alert-info">Aucun compte enseignant admissible n’est disponible dans votre périmètre.</div>
    <?php else: ?>
      <div class="card">
        <div class="card-header">
          <h2 class="h5 mb-0">Enseignants de votre périmètre</h2>
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th scope="col">Enseignant</th>
                <th scope="col">Charge hebdomadaire</th>
                <th scope="col">Cotation</th>
                <th scope="col">Présence · <?= $escape(date('d/m/Y', strtotime($today))) ?></th>
                <th scope="col">Classes et suivi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($teachers as $teacher): ?>
                <?php
                  $workload = $teacher['workload'];
                  $weeklyHours = (int) ($workload['volume_total'] ?? 0);
                  $isFullTime = $workload !== null && $weeklyHours > (int) $fullTimeThreshold;
                  $progress = $teacher['score_progress'];
                  $scoresEntered = (int) ($progress['notes_saisies'] ?? 0);
                  $scoresExpected = (int) ($progress['notes_attendues'] ?? 0);
                  $attendance = $teacher['attendance'];
                ?>
                <tr>
                  <th scope="row"><?= $escape(\App\Core\PersonName::format($teacher)) ?></th>
                  <td>
                    <?php if ($workload === null): ?>
                      <span class="text-muted">Aucun cours attribué</span>
                    <?php else: ?>
                      <?= $weeklyHours ?> h · <?= $isFullTime ? 'temps plein' : 'temps partiel' ?>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($progress === null || (int) ($progress['evaluations_total'] ?? 0) === 0): ?>
                      <span class="text-muted">Aucune évaluation saisie</span>
                    <?php else: ?>
                      <?= $scoresEntered ?> / <?= $scoresExpected ?> notes
                      <span class="d-block small text-muted">
                        <?= (int) $progress['evaluations_total'] ?> évaluation(s)
                      </span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($attendance === null): ?>
                      <span class="text-muted">Non concerné aujourd’hui</span>
                    <?php elseif (!empty($attendance['est_jour_hebdomadaire'])): ?>
                      <span class="badge text-bg-info">Journée hebdomadaire</span>
                    <?php elseif (empty($attendance['statut_presence'])): ?>
                      <span class="badge text-bg-warning">À pointer</span>
                    <?php else: ?>
                      <?= $escape($attendance['statut_presence']) ?>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if (empty($teacher['classes'])): ?>
                      <span class="text-muted">Aucune classe attribuée</span>
                    <?php else: ?>
                      <?php foreach ($teacher['classes'] as $class): ?>
                        <a class="btn btn-sm btn-outline-secondary me-1 mb-1"
                           href="<?= BASE_URL ?>/bulletins?classe_id=<?= (int) $class['id'] ?>">
                          Cotations · <?= $escape($class['name']) ?>
                        </a>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="card-footer small text-muted">
          Les notes affichées correspondent aux évaluations créées pour les cours attribués. La liste est limitée aux enseignants autorisés pour votre section.
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>
