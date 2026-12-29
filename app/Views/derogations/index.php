<?php require __DIR__ . '/../partials/app_header.php'; ?>
<?php
$formatMoney = static fn ($amount): string => number_format((float) $amount, 2, ',', ' ');
$formatFinancialText = static function (array $financial, string $key) use ($formatMoney): string {
  $amounts = [];
  foreach ($financial as $currency => $values) {
    $amounts[] = $formatMoney($values[$key] ?? 0) . ' ' . $currency;
  }
  return $amounts ? implode(' · ', $amounts) : '0,00';
};
?>
<section class="content-header">
  <div class="container-fluid">
    <h1>Dérogations</h1>
    <p class="text-muted mb-0">
      <?php if (!empty($isParent)): ?>
        Vous pouvez demander une protection temporaire pour votre enfant. La dérogation ne prend effet qu’après validation du comptable.
      <?php else: ?>
        Les autorités de section peuvent demander une protection temporaire; elle ne prend effet qu’après validation du comptable.
      <?php endif; ?>
    </p>
  </div>
</section>
<section class="content">
  <div class="container-fluid">
    <?php if (!empty($_SESSION['derogations_success'])): ?>
      <div class="alert alert-success"><?= htmlspecialchars($_SESSION['derogations_success']) ?></div>
      <?php unset($_SESSION['derogations_success']); ?>
    <?php endif; ?>
    <?php if (!empty($_SESSION['derogations_errors'])): ?>
      <div class="alert alert-danger">
        <?php foreach ((array) $_SESSION['derogations_errors'] as $error): ?><div><?= htmlspecialchars($error) ?></div><?php endforeach; ?>
      </div>
      <?php unset($_SESSION['derogations_errors']); ?>
    <?php endif; ?>

    <?php if (!empty($canRequest)): ?>
      <div class="card card-outline card-primary mb-4">
        <div class="card-header"><h3 class="card-title"><?= !empty($isParent) ? 'Demander une dérogation pour mon enfant' : 'Nouvelle demande' ?></h3></div>
        <div class="card-body">
          <form method="post" action="<?= BASE_URL ?>/derogations/request" class="row g-3">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($requestCsrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <div class="col-12 col-lg-4">
              <label class="form-label" for="derogationEleve">Élève à protéger</label>
              <select class="form-select" id="derogationEleve" name="eleve_id" required>
                <option value="">Sélectionner un élève</option>
                <?php foreach (($students ?? []) as $student): ?>
                  <?php $studentFinancial = $financialSummary[(int) $student['id']] ?? []; ?>
                  <option value="<?= (int) $student['id'] ?>" data-paid="<?= htmlspecialchars($formatFinancialText($studentFinancial, 'paid'), ENT_QUOTES, 'UTF-8') ?>" data-exonerated="<?= htmlspecialchars($formatFinancialText($studentFinancial, 'exonerated'), ENT_QUOTES, 'UTF-8') ?>" data-remaining="<?= htmlspecialchars($formatFinancialText($studentFinancial, 'remaining'), ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars(\App\Core\PersonName::format($student)) ?> (<?= htmlspecialchars($student['matricule'] ?? 'sans matricule') ?>)
                  </option>
                <?php endforeach; ?>
              </select>
              <div id="derogationFinancialSummary" class="form-text mt-2" aria-live="polite">Sélectionnez un élève pour consulter les montants déjà payés et le solde dû.</div>
            </div>
            <div class="col-12 col-lg-4">
              <label class="form-label" for="derogationDateFin">Protégé jusqu’au</label>
              <input class="form-control" id="derogationDateFin" name="date_fin" type="date" min="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-12">
              <label class="form-label" for="derogationMotif">Motif</label>
              <textarea class="form-control" id="derogationMotif" name="motif" rows="2" maxlength="500" required></textarea>
            </div>
            <div class="col-12 text-end"><button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i><?= !empty($isParent) ? 'Envoyer ma demande' : 'Demander la dérogation' ?></button></div>
          </form>
        </div>
      </div>
    <?php endif; ?>

    <div class="card card-outline card-secondary" id="derogationHistory"
         data-poll-url="<?= htmlspecialchars(BASE_URL . '/derogations/poll', ENT_QUOTES, 'UTF-8') ?>">
      <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h3 class="card-title">Historique des demandes</h3>
        <span id="derogationRefreshStatus" class="small text-muted" role="status" aria-live="polite">Actualisation automatique toutes les 30 secondes</span>
      </div>
      <div class="card-body">
        <div class="row g-2 mb-3">
          <div class="col-12 col-lg-4">
            <label class="form-label" for="derogationSearch">Rechercher</label>
            <input id="derogationSearch" class="form-control" type="search" placeholder="Élève, demandeur ou motif">
          </div>
          <div class="col-12 col-md-6 col-lg-2">
            <label class="form-label" for="derogationStatusFilter">Statut</label>
            <select id="derogationStatusFilter" class="form-select">
              <option value="">Tous les statuts</option>
              <option value="En_attente">En attente</option>
              <option value="Approuvee">Approuvée</option>
              <option value="Refusee">Refusée</option>
            </select>
          </div>
          <div class="col-12 col-md-6 col-lg-2">
            <label class="form-label" for="derogationExpiryFilter">Échéance</label>
            <select id="derogationExpiryFilter" class="form-select">
              <option value="">Toutes</option>
              <option value="soon">Expire sous 7 jours</option>
              <option value="expired">Expirées</option>
              <option value="active">Actives, plus de 7 jours</option>
            </select>
          </div>
          <div class="col-6 col-lg-2">
            <label class="form-label" for="derogationDateFrom">Échéance après</label>
            <input id="derogationDateFrom" class="form-control" type="date">
          </div>
          <div class="col-6 col-lg-2">
            <label class="form-label" for="derogationDateTo">Échéance avant</label>
            <input id="derogationDateTo" class="form-control" type="date">
          </div>
        </div>
        <p id="derogationResultCount" class="small text-muted" aria-live="polite"></p>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light"><tr><th>Élève</th><th>Demandeur</th><th>Protégé jusqu’au</th><th>Échéance</th><th class="text-end">Déjà payé</th><th class="text-end">Exonéré</th><th class="text-end">Reste dû</th><th>Motif</th><th>Statut</th><?php if (!empty($canValidate)): ?><th>Décision</th><?php endif; ?></tr></thead>
            <tbody id="derogationRequestsTableBody">
              <?php require __DIR__ . '/_rows.php'; ?>
            </tbody>
          </table>
          <div id="derogationNoResults" class="p-4 text-center text-muted" hidden></div>
        </div>
      </div>
    </div>
  </div>
</section>
<script>
  (() => {
    const studentSelect = document.getElementById('derogationEleve');
    const financialSummary = document.getElementById('derogationFinancialSummary');
    if (!studentSelect || !financialSummary) return;

    const updateFinancialSummary = () => {
      const selected = studentSelect.selectedOptions[0];
      if (!selected || !selected.value) {
        financialSummary.textContent = 'Sélectionnez un élève pour consulter les montants déjà payés et le solde dû.';
        return;
      }
      financialSummary.textContent = `Déjà payé : ${selected.dataset.paid || '0,00'} · Exonéré : ${selected.dataset.exonerated || '0,00'} · Reste dû : ${selected.dataset.remaining || '0,00'}`;
    };

    studentSelect.addEventListener('change', updateFinancialSummary);
    updateFinancialSummary();
  })();
</script>
<script>
  (() => {
    const history = document.getElementById('derogationHistory');
    const tableBody = document.getElementById('derogationRequestsTableBody');
    if (!history || !tableBody) return;

    const search = document.getElementById('derogationSearch');
    const statusFilter = document.getElementById('derogationStatusFilter');
    const expiryFilter = document.getElementById('derogationExpiryFilter');
    const dateFrom = document.getElementById('derogationDateFrom');
    const dateTo = document.getElementById('derogationDateTo');
    const resultCount = document.getElementById('derogationResultCount');
    const noResults = document.getElementById('derogationNoResults');
    const refreshStatus = document.getElementById('derogationRefreshStatus');
    let polling = false;

    const applyFilters = () => {
      const query = search.value.trim().toLocaleLowerCase('fr');
      const selectedStatus = statusFilter.value;
      const selectedExpiry = expiryFilter.value;
      const startDate = dateFrom.value;
      const endDate = dateTo.value;
      const rows = Array.from(tableBody.rows);
      let visibleCount = 0;

      rows.forEach(row => {
        const matches = (!query || row.textContent.toLocaleLowerCase('fr').includes(query))
          && (!selectedStatus || row.dataset.status === selectedStatus)
          && (!selectedExpiry || row.dataset.expiry === selectedExpiry)
          && (!startDate || row.dataset.date >= startDate)
          && (!endDate || row.dataset.date <= endDate);
        row.hidden = !matches;
        if (matches) visibleCount++;
      });

      resultCount.textContent = `${visibleCount} demande${visibleCount === 1 ? '' : 's'} affichée${visibleCount === 1 ? '' : 's'} sur ${rows.length}.`;
      noResults.hidden = visibleCount > 0;
      noResults.textContent = rows.length === 0
        ? 'Aucune demande de dérogation enregistrée.'
        : 'Aucune demande ne correspond aux filtres sélectionnés.';
    };

    [search, statusFilter, expiryFilter, dateFrom, dateTo].forEach(control => {
      control.addEventListener(control === search ? 'input' : 'change', applyFilters);
    });

    const refreshRequests = async () => {
      if (polling || document.visibilityState === 'hidden') return;
      polling = true;
      try {
        const response = await fetch(history.dataset.pollUrl, {
          credentials: 'same-origin',
          cache: 'no-store',
          headers: { Accept: 'application/json' }
        });
        if (!response.ok) throw new Error('Échec de l’actualisation');
        const result = await response.json();
        if (typeof result.html !== 'string') throw new Error('Réponse invalide');
        if (tableBody.innerHTML !== result.html) {
          tableBody.innerHTML = result.html;
        }
        applyFilters();
        refreshStatus.textContent = `Mis à jour à ${new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit' }).format(new Date())}`;
      } catch (error) {
        refreshStatus.textContent = 'Actualisation impossible. Nouvelle tentative automatique.';
      } finally {
        polling = false;
      }
    };

    applyFilters();
    window.setInterval(refreshRequests, 30000);
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') refreshRequests();
    });
  })();
</script>
<?php require __DIR__ . '/../partials/app_footer.php'; ?>
