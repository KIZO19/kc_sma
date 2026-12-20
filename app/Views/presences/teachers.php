<?php
require __DIR__ . '/../partials/app_header.php';
$e = static fn ($value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
$presentCount = count(array_filter($teachers, static fn (array $teacher): bool => ($teacher['statut_presence'] ?? '') === 'Présent'));
$absentCount = count(array_filter($teachers, static fn (array $teacher): bool => ($teacher['statut_presence'] ?? '') === 'Absent'));
$weeklyDayOffCount = count(array_filter($teachers, static fn (array $teacher): bool => !empty($teacher['est_jour_hebdomadaire'])));
$pendingCount = count(array_filter($teachers, static fn (array $teacher): bool => empty($teacher['statut_presence']) && empty($teacher['est_jour_hebdomadaire'])));
$today = date('Y-m-d');
$weekdays = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];
$selectedWeekday = $weekdays[(int) date('N', strtotime($date))] ?? '';
?>
<style>
  .staff-attendance { --attendance-radius: 1rem; }
  .staff-attendance .attendance-hero,
  .staff-attendance .attendance-panel,
  .staff-attendance .attendance-summary {
    border: 1px solid var(--border);
    border-radius: var(--attendance-radius);
    background: var(--card);
    color: var(--text);
    box-shadow: 0 .25rem 1rem rgba(15, 23, 42, .04);
  }
  .staff-attendance .attendance-hero {
    background: linear-gradient(120deg, var(--card), var(--surface-muted));
  }
  .staff-attendance .attendance-hero-icon,
  .staff-attendance .attendance-summary-icon {
    display: inline-grid;
    place-items: center;
    width: 2.75rem;
    height: 2.75rem;
    flex: 0 0 auto;
    border-radius: .85rem;
    background: rgba(60, 141, 188, .12);
    color: #2874a6;
    font-size: 1.25rem;
  }
  .staff-attendance .attendance-summary { min-height: 7rem; }
  .staff-attendance .attendance-count { color: var(--text); font-size: 1.65rem; font-weight: 750; line-height: 1.1; }
  .staff-attendance .attendance-panel h2,
  .staff-attendance .form-label { color: var(--text); }
  .staff-attendance .form-control,
  .staff-attendance .form-select { color: var(--text); background-color: var(--surface); border-color: var(--border); }
  .staff-attendance .form-control::placeholder { color: var(--text-muted); opacity: .8; }
  .staff-attendance .attendance-table thead th {
    position: sticky;
    top: 0;
    z-index: 1;
    background: var(--surface-muted);
    color: var(--text-muted);
    font-size: .72rem;
    font-weight: 700;
    letter-spacing: .04em;
    text-transform: uppercase;
    white-space: nowrap;
  }
  .staff-attendance .attendance-table tbody td { vertical-align: middle; color: var(--text); background-color: var(--card); }
  .staff-attendance .attendance-table tbody tr:hover > * { --bs-table-bg: var(--surface-muted); }
  .staff-attendance .attendance-avatar {
    display: inline-grid;
    place-items: center;
    width: 2.35rem;
    height: 2.35rem;
    border-radius: 50%;
    background: var(--surface-muted);
    color: var(--text);
    font-size: .75rem;
    font-weight: 700;
  }
  .staff-attendance .attendance-toolbar { background: var(--surface-muted); border-bottom: 1px solid var(--border); }
  @media (max-width: 575.98px) {
    .staff-attendance .attendance-table { min-width: 760px; }
    .staff-attendance .attendance-count { font-size: 1.45rem; }
  }
</style>
<section class="content-header">
  <div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
      <div>
        <h1>Présences des enseignants</h1>
        <p class="text-muted mb-0">Un registre clair pour suivre, justifier et enregistrer les présences de l’équipe.</p>
      </div>
      <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/dashboard">Tableau de bord</a></li>
        <li class="breadcrumb-item active">Présences des enseignants</li>
      </ol>
    </div>
  </div>
</section>
<section class="content staff-attendance" data-staff-attendance>
  <div class="container-fluid">
    <?php if ($success !== ''): ?>
      <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-2" aria-hidden="true"></i><?= $e($success) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
      </div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
      <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle me-2" aria-hidden="true"></i><?= $e($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
      </div>
    <?php endif; ?>

    <div class="attendance-hero p-3 p-lg-4 mb-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="d-flex align-items-center gap-3">
          <span class="attendance-hero-icon" aria-hidden="true"><i class="bi bi-person-check"></i></span>
          <div>
            <div class="small text-muted text-uppercase fw-semibold">Registre du <?= $e(date('d/m/Y', strtotime($date))) ?></div>
            <h2 class="h5 mb-1">Bonjour, prêt à faire le point ?</h2>
            <p class="text-muted mb-0">Les modifications restent en brouillon jusqu’à leur enregistrement.</p>
          </div>
        </div>
        <?php if ($weeklyDayOffCount > 0): ?>
          <span class="badge rounded-pill text-bg-info px-3 py-2">
            <i class="bi bi-calendar-check me-1" aria-hidden="true"></i>
            <?= $weeklyDayOffCount ?> journée<?= $weeklyDayOffCount > 1 ? 's' : '' ?> hebdomadaire<?= $weeklyDayOffCount > 1 ? 's' : '' ?>
          </span>
        <?php endif; ?>
      </div>
    </div>

    <div class="card attendance-panel mb-3">
      <div class="card-body">
        <form method="get" action="<?= BASE_URL ?>/presences" class="row g-3 align-items-end">
          <input type="hidden" name="mode" value="enseignants">
          <div class="col-12 col-sm-6 col-lg-3">
            <label for="attendanceDate" class="form-label">Date</label>
            <input class="form-control" type="date" id="attendanceDate" name="date" value="<?= $e($date) ?>" max="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="col-12 col-sm-6 col-lg-4">
            <label for="attendanceSection" class="form-label">Section</label>
            <select class="form-select" id="attendanceSection" name="section_id">
              <?php if (($role ?? '') !== 'DE_école'): ?>
                <option value="0" <?= (int) $selectedSectionId === 0 ? 'selected' : '' ?>>Toutes les sections</option>
              <?php endif; ?>
              <?php foreach ($sections as $section): ?>
                <option value="<?= (int) $section['id'] ?>" <?= (int) $selectedSectionId === (int) $section['id'] ? 'selected' : '' ?>>
                  <?= $e($section['nom_section']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if (($role ?? '') === 'DE_école'): ?>
              <div class="form-text">Le périmètre du DE est limité au secondaire.</div>
            <?php endif; ?>
          </div>
          <div class="col-12 col-sm-6 col-lg-3">
            <button class="btn btn-primary w-100" type="submit"><i class="bi bi-calendar2-week me-2" aria-hidden="true"></i>Afficher le registre</button>
          </div>
          <div class="col-12 col-sm-6 col-lg-2">
            <a class="btn btn-outline-secondary w-100" href="<?= BASE_URL ?>/presences?mode=enseignants&amp;date=<?= $e($today) ?>&amp;section_id=<?= (int) $selectedSectionId ?>">
              <i class="bi bi-calendar-check me-2" aria-hidden="true"></i>Aujourd’hui
            </a>
          </div>
        </form>
      </div>
    </div>

    <div class="row g-3 mb-3">
      <?php foreach ([
          ['Enseignants au registre', count($teachers), 'people', 'primary'],
          ['Présents', $presentCount, 'person-check', 'success'],
          ['Absents', $absentCount, 'person-x', 'danger'],
          ['À pointer', $pendingCount, 'clock-history', 'warning'],
      ] as [$label, $value, $icon, $tone]): ?>
        <div class="col-6 col-xl-3">
          <div class="attendance-summary p-3 h-100 d-flex align-items-center gap-3">
            <span class="attendance-summary-icon text-<?= $e($tone) ?>" aria-hidden="true"><i class="bi bi-<?= $e($icon) ?>"></i></span>
            <div>
              <div class="small text-muted"><?= $e($label) ?></div>
              <div class="attendance-count" data-summary="<?= $e($label) ?>"><?= (int) $value ?></div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <form method="post" action="<?= BASE_URL ?>/presences?mode=enseignants" data-attendance-form>
      <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
      <input type="hidden" name="mode" value="enseignants">
      <input type="hidden" name="date_jour" value="<?= $e($date) ?>">
      <input type="hidden" name="section_id" value="<?= (int) $selectedSectionId ?>">
      <div class="card attendance-panel">
        <div class="card-header bg-transparent d-flex flex-wrap justify-content-between align-items-center gap-3">
          <div class="me-auto">
            <h2 class="h5 mb-1">Registre journalier</h2>
            <span class="small text-muted"><?= $e($selectedWeekday) ?> <?= $e(date('d/m/Y', strtotime($date))) ?></span>
          </div>
          <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="small text-muted" data-visible-count aria-live="polite"></span>
            <button class="btn btn-primary" type="submit" data-save-attendance <?= $teachers === [] ? 'disabled' : '' ?>>
              <i class="bi bi-check2-square me-2" aria-hidden="true"></i>Enregistrer
            </button>
          </div>
        </div>
        <div class="attendance-toolbar px-3 py-3">
          <div class="row g-2 align-items-end">
            <div class="col-12 col-md-5">
              <label class="form-label small fw-semibold mb-1" for="teacherSearch">Rechercher un enseignant</label>
              <div class="input-group">
                <span class="input-group-text bg-transparent"><i class="bi bi-search" aria-hidden="true"></i></span>
                <input class="form-control" type="search" id="teacherSearch" placeholder="Nom ou section" autocomplete="off" data-teacher-search>
              </div>
            </div>
            <div class="col-12 col-sm-6 col-md-3">
              <label class="form-label small fw-semibold mb-1" for="teacherStatusFilter">Filtrer par statut</label>
              <select class="form-select" id="teacherStatusFilter" data-status-filter>
                <option value="all">Tous les enseignants</option>
                <option value="pending">À pointer</option>
                <option value="Présent">Présents</option>
                <option value="Absent">Absents</option>
                <option value="other">Autres statuts</option>
                <option value="weekly-off">Journée hebdomadaire</option>
              </select>
            </div>
            <div class="col-12 col-sm-6 col-md-4 d-flex flex-wrap gap-2">
              <button class="btn btn-sm btn-outline-success" type="button" data-bulk-status="Présent" <?= $pendingCount === 0 ? 'disabled' : '' ?>>
                <i class="bi bi-check2-all me-1" aria-hidden="true"></i>Pointer les attentes comme présents
              </button>
            </div>
          </div>
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
            <span class="small text-muted">L’action rapide ne concerne que les enseignants encore à pointer. « À pointer » efface une saisie existante après enregistrement.</span>
            <span class="small fw-semibold text-primary" data-draft-notice aria-live="polite"></span>
          </div>
        </div>
        <div class="card-body p-0">
          <?php if ($teachers === []): ?>
            <div class="text-center py-5 px-3">
              <i class="bi bi-people fs-1 text-muted d-block mb-2" aria-hidden="true"></i>
              <h3 class="h6">Aucun enseignant à afficher</h3>
              <p class="text-muted mb-0">Aucun utilisateur de cette école n’a le rôle Enseignant<?= (int) $selectedSectionId > 0 ? ' dans cette section' : '' ?>.</p>
            </div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-hover attendance-table mb-0">
                <thead>
                  <tr><th class="ps-3">N°</th><th>Enseignant</th><th>Section(s)</th><th>Statut de présence</th><th class="pe-3">Justification / remarque</th></tr>
                </thead>
                <tbody>
                  <?php foreach ($teachers as $index => $teacher): ?>
                    <?php $fullName = trim((string) ($teacher['nom_complet'] ?? '')) ?: \App\Core\PersonName::format($teacher); ?>
                    <?php
                    $nameParts = preg_split('/\s+/u', $fullName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                    $initials = mb_substr($fullName, 0, 1, 'UTF-8');
                    if (count($nameParts) > 1) {
                        $initials .= mb_substr($nameParts[count($nameParts) - 1], 0, 1, 'UTF-8');
                    }
                    ?>
                    <tr data-attendance-row data-weekly-off="<?= !empty($teacher['est_jour_hebdomadaire']) ? '1' : '0' ?>">
                      <td class="ps-3 text-muted"><?= $index + 1 ?></td>
                      <td>
                        <div class="d-flex align-items-center gap-2">
                          <span class="attendance-avatar" aria-hidden="true"><?= $e(mb_strtoupper($initials, 'UTF-8')) ?></span>
                          <div>
                            <div class="fw-semibold"><?= $e($fullName ?: '—') ?></div>
                            <?php if (!empty($teacher['est_jour_hebdomadaire'])): ?>
                              <span class="badge text-bg-info mt-1">Journée hebdomadaire · <?= $e($teacher['jour_hebdomadaire_nom'] ?? '') ?></span>
                            <?php else: ?>
                              <span class="small text-muted">Enseignant</span>
                            <?php endif; ?>
                          </div>
                        </div>
                      </td>
                      <td><span class="badge text-bg-light border"><?= $e($teacher['sections'] ?? 'Section non attribuée') ?></span></td>
                      <td>
                        <select class="form-select form-select-sm" name="attendance[<?= (int) $teacher['id'] ?>]" aria-label="Présence de <?= $e($fullName) ?>" data-attendance-status>
                          <option value="" <?= empty($teacher['statut_presence']) ? 'selected' : '' ?>>À pointer</option>
                          <?php foreach (['Présent', 'Absent', 'Journée Pédagogique', 'Congé'] as $status): ?>
                            <option value="<?= $e($status) ?>" <?= ($teacher['statut_presence'] ?? '') === $status ? 'selected' : '' ?>><?= $e($status) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </td>
                      <td class="pe-3"><input class="form-control form-control-sm" name="justification[<?= (int) $teacher['id'] ?>]" value="<?= $e($teacher['justification'] ?? '') ?>" maxlength="2000" placeholder="Ajouter une remarque (facultatif)" aria-label="Justification de <?= $e($fullName) ?>" data-attendance-note></td>
                    </tr>
                  <?php endforeach; ?>
                  <tr data-empty-filter class="d-none">
                    <td colspan="5" class="text-center text-muted py-4">Aucun enseignant ne correspond à cette recherche.</td>
                  </tr>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </form>
  </div>
</section>
<script>
  (() => {
    const root = document.querySelector('[data-staff-attendance]');
    if (!root) return;

    const rows = Array.from(root.querySelectorAll('[data-attendance-row]'));
    const search = root.querySelector('[data-teacher-search]');
    const statusFilter = root.querySelector('[data-status-filter]');
    const visibleCount = root.querySelector('[data-visible-count]');
    const emptyFilter = root.querySelector('[data-empty-filter]');
    const draftNotice = root.querySelector('[data-draft-notice]');
    const saveButton = root.querySelector('[data-save-attendance]');
    const summaryNodes = Array.from(root.querySelectorAll('[data-summary]'));

    const statusFor = (row) => row.querySelector('[data-attendance-status]').value;

    function refreshSummaries() {
      const counts = { 'Enseignants au registre': rows.length, 'Présents': 0, 'Absents': 0, 'À pointer': 0 };
      rows.forEach((row) => {
        const status = statusFor(row);
        if (status === 'Présent') counts['Présents'] += 1;
        if (status === 'Absent') counts['Absents'] += 1;
        if (status === '' && row.dataset.weeklyOff !== '1') counts['À pointer'] += 1;
      });
      summaryNodes.forEach((node) => {
        const key = node.dataset.summary;
        if (Object.prototype.hasOwnProperty.call(counts, key)) node.textContent = counts[key];
      });
      root.querySelectorAll('[data-bulk-status]').forEach((button) => {
        button.disabled = counts['À pointer'] === 0;
      });
    }

    function matchesStatus(row, filter) {
      const status = statusFor(row);
      if (filter === 'all') return true;
      if (filter === 'pending') return status === '' && row.dataset.weeklyOff !== '1';
      if (filter === 'weekly-off') return row.dataset.weeklyOff === '1';
      if (filter === 'other') return status !== '' && status !== 'Présent' && status !== 'Absent';
      return status === filter;
    }

    function applyFilters() {
      const query = (search ? search.value : '').trim().toLocaleLowerCase();
      const filter = statusFilter ? statusFilter.value : 'all';
      let shown = 0;
      rows.forEach((row) => {
        const rowText = (row.textContent || '').toLocaleLowerCase();
        const isVisible = rowText.includes(query) && matchesStatus(row, filter);
        row.classList.toggle('d-none', !isVisible);
        if (isVisible) shown += 1;
      });
      if (emptyFilter) emptyFilter.classList.toggle('d-none', shown > 0 || rows.length === 0);
      if (visibleCount) visibleCount.textContent = `${shown} / ${rows.length} enseignant(s)`;
    }

    function markDraft() {
      if (draftNotice) draftNotice.textContent = 'Modifications non enregistrées';
    }

    rows.forEach((row) => {
      row.querySelector('[data-attendance-status]').addEventListener('change', () => {
        refreshSummaries();
        applyFilters();
        markDraft();
      });
      row.querySelector('[data-attendance-note]').addEventListener('input', markDraft);
    });

    if (search) search.addEventListener('input', applyFilters);
    if (statusFilter) statusFilter.addEventListener('change', applyFilters);

    root.querySelectorAll('[data-bulk-status]').forEach((button) => {
      button.addEventListener('click', () => {
        const status = button.dataset.bulkStatus;
        let changed = 0;
        rows.forEach((row) => {
          const select = row.querySelector('[data-attendance-status]');
          if (row.dataset.weeklyOff === '1' || select.value !== '') return;
          select.value = status;
          select.dispatchEvent(new Event('change', { bubbles: true }));
          changed += 1;
        });
        if (draftNotice && changed > 0) {
          draftNotice.textContent = `${changed} enseignant(s) marqué(s) « ${status} » — enregistrez pour confirmer.`;
        }
      });
    });

    const form = root.querySelector('[data-attendance-form]');
    if (form && saveButton) {
      form.addEventListener('submit', () => {
        saveButton.disabled = true;
        saveButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Enregistrement…';
      });
    }

    refreshSummaries();
    applyFilters();
  })();
</script>
<?php require __DIR__ . '/../partials/app_footer.php'; ?>