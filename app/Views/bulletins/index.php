<?php require __DIR__ . '/../partials/app_header.php'; ?>
<?php
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$formatNumber = static fn ($value, int $decimals = 1): string => is_numeric($value)
    ? number_format((float) $value, $decimals, ',', ' ')
    : '—';
$scoreCell = static function (?array $item) use ($formatNumber): string {
    if ($item === null || !array_key_exists('score', $item) || $item['score'] === null) {
        return '—';
    }

    return $formatNumber($item['score']) . '<small>/' . $formatNumber($item['maximum'] ?? null, 0) . '</small>';
};
$schoolName = (string) ($school['nom_etablissement'] ?? 'Établissement scolaire');
$yearLabel = (string) ($selectedYear['nom_annee'] ?? $selectedYear['annee'] ?? '—');
$classLabel = trim((string) ($selectedClass['nom_classe'] ?? ''));
$sectionLabel = trim((string) ($selectedClass['nom_section'] ?? ''));
$optionLabel = trim((string) ($selectedClass['nom_option'] ?? ''));
$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? BASE_URL . '/bulletins'), PHP_URL_PATH)
    ?: BASE_URL . '/bulletins';
$reportsToRender = $reportCards;
if (!$printAll && $studentId > 0 && isset($reportCards[$studentId])) {
    $reportsToRender = [$studentId => $reportCards[$studentId]];
}
$evaluationSlots = [];
foreach ($periods as $period) {
    $periodId = (int) $period['id'];
    $evaluationSlots[$periodId] = 3;
    foreach ($reportsToRender as $report) {
        foreach ($report['courses'] as $courseReport) {
            $items = $courseReport['periods'][$periodId]['evaluation_items'] ?? [];
            $evaluationSlots[$periodId] = max($evaluationSlots[$periodId], count($items));
        }
    }
}
$renderedReportCount = count($reportsToRender);
?>

<div class="container-fluid py-4 bulletin-page">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4 screen-only">
    <div>
      <h1 class="h3 mb-1">Bulletins scolaires</h1>
      <p class="text-muted mb-0">Consultez et imprimez le bulletin officiel de la classe ou de l’élève choisi.</p>
    </div>
    <button type="button" class="btn btn-primary" onclick="window.print()">
      <i class="bi bi-printer" aria-hidden="true"></i> Imprimer le bulletin
    </button>
  </div>

  <form class="row g-3 align-items-end bulletin-filters screen-only" method="get" action="<?= $escape($requestPath) ?>">
    <?php if (!empty($schools)): ?>
      <div class="col-md-3">
        <label class="form-label" for="schoolSelect">École</label>
        <select class="form-select" id="schoolSelect" name="ecole_id" onchange="this.form.submit()">
          <option value="">Sélectionner une école</option>
          <?php foreach ($schools as $schoolOption): ?>
            <option value="<?= (int) $schoolOption['id'] ?>" <?= (int) $schoolOption['id'] === (int) $schoolId ? 'selected' : '' ?>>
              <?= $escape($schoolOption['nom_etablissement'] ?? 'École') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <?php if (!empty($years)): ?>
      <div class="col-md-3">
        <label class="form-label" for="yearSelect">Année scolaire</label>
        <select class="form-select" id="yearSelect" name="annee_scolaire_id" onchange="this.form.submit()">
          <?php foreach ($years as $yearOption): ?>
            <option value="<?= (int) $yearOption['id'] ?>" <?= (int) $yearOption['id'] === (int) $yearId ? 'selected' : '' ?>>
              <?= $escape($yearOption['nom_annee'] ?? $yearOption['annee'] ?? 'Année scolaire') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <?php if (!empty($classes)): ?>
      <div class="col-md-3">
        <label class="form-label" for="classSelect">Classe</label>
        <select class="form-select" id="classSelect" name="classe_id" onchange="this.form.submit()">
          <option value="">Choisir une classe</option>
          <?php foreach ($classes as $classOption): ?>
            <option value="<?= (int) $classOption['id'] ?>" <?= (int) $classOption['id'] === (int) $classId ? 'selected' : '' ?>>
              <?= $escape($classOption['nom_classe'] ?? 'Classe') ?>
              <?= !empty($classOption['nom_option']) ? ' · ' . $escape($classOption['nom_option']) : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <?php if (!empty($students)): ?>
      <div class="col-md-3">
        <label class="form-label" for="studentSelect">Élève</label>
        <select class="form-select" id="studentSelect" name="eleve_id" onchange="this.form.submit()">
          <?php if (!$studentRole && !$parentRole): ?>
            <option value="" <?= !$printAll && $studentId <= 0 ? 'selected' : '' ?>>Choisir un élève</option>
            <option value="tous" <?= $printAll ? 'selected' : '' ?>>Toute la classe</option>
          <?php endif; ?>
          <?php foreach ($students as $studentOption): ?>
            <?php $studentOptionName = trim((string) ($studentOption['prenom'] ?? '') . ' ' . (string) ($studentOption['postnom'] ?? '') . ' ' . (string) ($studentOption['nom'] ?? '')); ?>
            <option value="<?= (int) $studentOption['id'] ?>" <?= (int) $studentOption['id'] === (int) $studentId ? 'selected' : '' ?>>
              <?= $escape($studentOptionName) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
  </form>

  <?php if ($renderedReportCount === 0): ?>
    <div class="alert alert-info mt-4 screen-only" role="status">
      <?php if ($schoolId <= 0): ?>
        Sélectionnez une école pour afficher ses bulletins.
      <?php elseif ($yearId <= 0): ?>
        Aucune année scolaire n’est disponible pour cette école.
      <?php elseif ($classId <= 0 && !$studentRole && !$parentRole): ?>
        Sélectionnez une classe pour afficher ses élèves et leurs bulletins.
      <?php elseif (empty($students)): ?>
        Aucun élève actif n’est inscrit dans cette classe pour l’année choisie.
      <?php else: ?>
        Choisissez un élève ou « Toute la classe » pour afficher les bulletins.
      <?php endif; ?>
    </div>
  <?php else: ?>
    <?php foreach ($reportsToRender as $report): ?>
      <?php
      $student = $report['student'];
      $studentName = trim((string) ($student['prenom'] ?? '') . ' ' . (string) ($student['postnom'] ?? '') . ' ' . (string) ($student['nom'] ?? ''));
      $studentClass = trim((string) ($student['nom_classe'] ?? $classLabel));
      $studentSection = trim((string) ($student['nom_section'] ?? $sectionLabel));
      $studentOption = trim((string) ($student['nom_option'] ?? $optionLabel));
      $studentPlace = trim((string) ($student['lieu_naissance'] ?? ''));
      $birthDate = !empty($student['date_naissance']) ? formatDate((string) $student['date_naissance']) : '';
      $birthInfo = trim($studentPlace . ($studentPlace !== '' && $birthDate !== '' ? ' · ' : '') . $birthDate);
      $annual = $report['annual_total'];
      $annualPercentage = $annual['percentage'] ?? null;
      $annualAverage = $annualPercentage === null ? null : (float) $annualPercentage / 5;
      ?>
      <article class="bulletin-sheet">
        <header class="bulletin-header">
          <div class="country-flag" aria-label="Drapeau de la République démocratique du Congo">
            <svg viewBox="0 0 300 200" role="img" aria-hidden="true">
              <rect width="300" height="200" fill="#00a3e0"/>
              <path d="M-25 190 265 -10" fill="none" stroke="#f7d618" stroke-width="48"/>
              <path d="M-25 190 265 -10" fill="none" stroke="#ce1028" stroke-width="27"/>
              <path d="m55 23 8 18 20 1-15 13 5 20-18-11-18 11 5-20-15-13 20-1z" fill="#f7d618"/>
            </svg>
          </div>
          <div class="ministry-heading">
            <div>RÉPUBLIQUE DÉMOCRATIQUE DU CONGO</div>
            <div>MINISTÈRE DE L'ENSEIGNEMENT PRIMAIRE, SECONDAIRE</div>
            <div>ET TECHNIQUE</div>
            <div class="school-name"><?= $escape($schoolName) ?></div>
          </div>
          <div class="school-mark">
            <?php if (!empty($logoUrl)): ?>
              <img src="<?= $escape($logoUrl) ?>" alt="<?= $escape($schoolName) ?>">
            <?php else: ?>
              <span><?= $escape($schoolName) ?></span>
            <?php endif; ?>
          </div>
        </header>

        <div class="bulletin-meta">
          <div class="meta-field"><span>N° ID</span><strong><?= $escape($student['matricule'] ?? '—') ?></strong></div>
          <div class="meta-field meta-wide"><span>PROVINCE ÉDUCATIONNELLE</span><strong><?= $escape($school['province'] ?? '—') ?></strong></div>
          <div class="meta-field meta-wide"><span>SOUS-DIVISION / VILLE</span><strong><?= $escape($school['ville'] ?? $school['commune'] ?? '—') ?></strong></div>
          <div class="meta-field meta-wide"><span>ÉCOLE</span><strong><?= $escape($schoolName) ?></strong></div>
          <div class="meta-field"><span>CODE</span><strong><?= $escape($school['code_ecole'] ?? $school['code'] ?? '—') ?></strong></div>
          <div class="meta-field meta-wide"><span>ÉLÈVE</span><strong><?= $escape($studentName !== '' ? $studentName : '—') ?></strong></div>
          <div class="meta-field"><span>SEXE</span><strong><?= $escape($student['genre'] ?? '—') ?></strong></div>
          <div class="meta-field meta-wide"><span>NÉ(E) À / LE</span><strong><?= $escape($birthInfo !== '' ? $birthInfo : '—') ?></strong></div>
          <div class="meta-field"><span>CLASSE</span><strong><?= $escape($studentClass !== '' ? $studentClass : '—') ?></strong></div>
          <div class="meta-field"><span>N° PERMANENT</span><strong><?= $escape($student['num_permanent'] ?? '—') ?></strong></div>
          <?php if ($studentSection !== '' || $studentOption !== ''): ?>
            <div class="meta-field meta-wide"><span>SECTION / OPTION</span><strong><?= $escape(trim($studentSection . ($studentSection !== '' && $studentOption !== '' ? ' · ' : '') . $studentOption)) ?></strong></div>
          <?php endif; ?>
        </div>

        <div class="bulletin-title-line">
          <strong>BULLETIN DE <?= $escape($studentClass !== '' ? $studentClass : 'LA CLASSE') ?><?= $studentOption !== '' ? ' — ' . $escape($studentOption) : '' ?></strong>
          <span>ANNÉE SCOLAIRE <?= $escape($yearLabel) ?></span>
        </div>

        <div class="table-wrap">
          <table class="marks-table">
            <thead>
              <tr>
                <th rowspan="2" class="subject-col">BRANCHES</th>
                <?php foreach ($periods as $period): ?>
                  <?php $periodId = (int) $period['id']; ?>
                  <th colspan="<?= (int) ($evaluationSlots[$periodId] + 2) ?>"><?= $escape($period['nom_periode'] ?? 'PÉRIODE') ?></th>
                <?php endforeach; ?>
                <th rowspan="2" class="annual-col">TOTAL<br>GÉNÉRAL</th>
                <th rowspan="2" class="repeat-col">EXAMEN DE<br>REPÊCHAGE</th>
              </tr>
              <tr>
                <?php foreach ($periods as $period): ?>
                  <?php $periodId = (int) $period['id']; ?>
                  <?php for ($slot = 1; $slot <= $evaluationSlots[$periodId]; $slot++): ?>
                    <th class="score-heading">T.J. <?= $slot ?></th>
                  <?php endfor; ?>
                  <th class="score-heading">EXAM.</th>
                  <th class="score-heading">TOTAL</th>
                <?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($report['courses'])): ?>
                <tr><td colspan="<?= 3 + array_sum($evaluationSlots) + 2 * count($periods) ?>" class="empty-course">Aucune matière n’est attribuée à cette classe.</td></tr>
              <?php else: ?>
                <?php foreach ($report['courses'] as $courseReport): ?>
                  <?php
                  $courseScore = 0.0;
                  $courseMaximum = 0.0;
                  $courseEntered = 0;
                  foreach ($periods as $period) {
                      $periodData = $courseReport['periods'][(int) $period['id']] ?? [];
                      $courseScore += (float) ($periodData['evaluation_score'] ?? 0)
                          + (float) ($periodData['exam_score'] ?? 0);
                      $courseMaximum += (float) ($periodData['evaluation_max'] ?? 0)
                          + (float) ($periodData['exam_max'] ?? 0);
                      $courseEntered += (int) ($periodData['evaluation_entered'] ?? 0)
                          + (int) ($periodData['exam_entered'] ?? 0);
                  }
                  $courseAverage = $courseEntered > 0 && $courseMaximum > 0
                      ? $courseScore / $courseMaximum * 20
                      : null;
                  ?>
                  <tr>
                    <td class="subject-col"><?= $escape($courseReport['details']['nom_cours'] ?? '—') ?></td>
                    <?php foreach ($periods as $period): ?>
                      <?php
                      $periodId = (int) $period['id'];
                      $periodData = $courseReport['periods'][$periodId] ?? [];
                      $evaluationItems = $periodData['evaluation_items'] ?? [];
                      ?>
                      <?php for ($slot = 0; $slot < $evaluationSlots[$periodId]; $slot++): ?>
                        <td class="score-cell"><?= $scoreCell($evaluationItems[$slot] ?? null) ?></td>
                      <?php endfor; ?>
                      <td class="score-cell">
                        <?= (int) ($periodData['exam_entered'] ?? 0) > 0
                          ? $scoreCell(['score' => $periodData['exam_score'], 'maximum' => $periodData['exam_max']])
                          : '—' ?>
                      </td>
                      <td class="score-cell">
                        <?php if ((int) ($periodData['evaluation_entered'] ?? 0) + (int) ($periodData['exam_entered'] ?? 0) > 0): ?>
                          <?= $formatNumber((float) ($periodData['evaluation_score'] ?? 0) + (float) ($periodData['exam_score'] ?? 0)) ?>
                          <small>/<?= $formatNumber((float) ($periodData['evaluation_max'] ?? 0) + (float) ($periodData['exam_max'] ?? 0), 0) ?></small>
                        <?php else: ?>
                          —
                        <?php endif; ?>
                      </td>
                    <?php endforeach; ?>
                    <td class="score-cell annual-col">
                      <?php if ($courseAverage !== null): ?>
                        <?= $formatNumber($courseScore) ?><small>/<?= $formatNumber($courseMaximum, 0) ?></small>
                        <b><?= $formatNumber($courseAverage) ?>/20</b>
                      <?php else: ?>
                        —
                      <?php endif; ?>
                    </td>
                    <td class="score-cell"></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
            <tfoot>
              <tr>
                <th class="subject-col">TOTAL</th>
                <?php foreach ($periods as $period): ?>
                  <?php $periodTotal = $report['period_totals'][(int) $period['id']] ?? []; ?>
                  <td class="total-cell" colspan="<?= (int) ($evaluationSlots[(int) $period['id']] + 2) ?>">
                    <?php if ((int) ($periodTotal['entered'] ?? 0) > 0): ?>
                      <?= $formatNumber($periodTotal['score'] ?? null) ?><small>/<?= $formatNumber($periodTotal['maximum'] ?? null, 0) ?></small>
                      <?php if (isset($periodTotal['rank'])): ?><b>Rang <?= (int) $periodTotal['rank'] ?></b><?php endif; ?>
                    <?php else: ?>
                      —
                    <?php endif; ?>
                  </td>
                <?php endforeach; ?>
                <td class="total-cell">
                  <?php if ((int) ($annual['entered'] ?? 0) > 0): ?>
                    <?= $formatNumber($annual['score'] ?? null) ?><small>/<?= $formatNumber($annual['maximum'] ?? null, 0) ?></small>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
                <td class="total-cell"></td>
              </tr>
            </tfoot>
          </table>
        </div>

        <div class="bulletin-summary">
          <div><span>MOYENNE GÉNÉRALE</span><strong><?= $annualAverage === null ? '—' : $formatNumber($annualAverage) . ' / 20' ?></strong></div>
          <div><span>POURCENTAGE</span><strong><?= $annualPercentage === null ? '—' : $formatNumber($annualPercentage) . ' %' ?></strong></div>
          <div><span>CLASSEMENT</span><strong><?= isset($report['rank']) ? (int) $report['rank'] : '—' ?></strong></div>
          <div><span>DÉCISION FINALE</span><strong><?= $escape($student['decision_finale'] ?? '—') ?></strong></div>
        </div>

        <footer class="bulletin-signatures">
          <div class="signature"><span>Signature de l'élève</span></div>
          <div class="signature"><span>Sceau de l'école</span></div>
          <div class="signature"><span>Le Chef d'établissement<br>Nom et signature</span></div>
        </footer>
        <p class="bulletin-footnote">Le présent bulletin est délivré pour servir et valoir ce que de droit.</p>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<style>
  .bulletin-page { background: #f3f5f8; min-height: 100vh; color: #17212b; }
  .bulletin-filters { margin: 0 0 1.25rem; padding: 1rem; border: 1px solid #dfe4ea; border-radius: .6rem; background: #fff; }
  .bulletin-sheet { box-sizing: border-box; max-width: 1000px; margin: 1.25rem auto; padding: 12px; background: #fff; border: 1px solid #303943; color: #111; font-family: Arial, Helvetica, sans-serif; }
  .bulletin-header { display: grid; grid-template-columns: 90px 1fr 76px; gap: 8px; align-items: center; min-height: 66px; padding: 4px 6px; border: 1px solid #333; }
  .country-flag { width: 76px; border: 1px solid #333; }
  .country-flag svg { display: block; width: 100%; }
  .ministry-heading { text-align: center; font-family: Georgia, 'Times New Roman', serif; font-size: 11px; font-weight: 700; line-height: 1.2; }
  .school-name { margin-top: 5px; font-family: Arial, Helvetica, sans-serif; font-size: 10px; text-transform: uppercase; }
  .school-mark { display: flex; min-height: 54px; align-items: center; justify-content: center; text-align: center; font-size: 8px; font-weight: 700; }
  .school-mark img { max-width: 66px; max-height: 54px; object-fit: contain; }
  .bulletin-meta { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0; border-right: 1px solid #333; border-bottom: 1px solid #333; }
  .meta-field { min-height: 34px; padding: 3px 5px; border-top: 1px solid #333; border-left: 1px solid #333; }
  .meta-field span, .bulletin-summary span { display: block; font-size: 7px; font-weight: 700; text-transform: uppercase; }
  .meta-field strong { display: block; min-height: 15px; padding-top: 2px; border-bottom: 1px dotted #555; font-size: 9px; font-weight: 400; }
  .meta-wide { grid-column: span 2; }
  .bulletin-title-line { display: flex; justify-content: space-between; gap: 8px; padding: 5px 6px; border: 1px solid #333; border-top: 0; font-family: Georgia, 'Times New Roman', serif; font-size: 9px; text-align: center; }
  .table-wrap { overflow-x: auto; }
  .marks-table { width: 100%; margin-top: 5px; border-collapse: collapse; table-layout: fixed; }
  .marks-table th, .marks-table td { border: 1px solid #333; padding: 3px 2px; text-align: center; vertical-align: middle; font-size: 8px; line-height: 1.15; }
  .marks-table thead th { background: #f1f3f5; font-size: 7px; font-weight: 700; }
  .marks-table .subject-col { width: 22%; text-align: left; }
  .marks-table .score-heading { min-width: 30px; }
  .marks-table .annual-col { width: 10%; }
  .marks-table .repeat-col { width: 8%; }
  .score-cell small, .total-cell small { display: block; font-size: 6px; color: #444; }
  .score-cell b, .total-cell b { display: block; margin-top: 2px; }
  .empty-course { padding: 14px !important; color: #555; }
  .marks-table tfoot th, .marks-table tfoot td { background: #f5f5f5; font-weight: 700; }
  .bulletin-summary { display: grid; grid-template-columns: repeat(4, 1fr); margin-top: 8px; border-top: 1px solid #333; border-left: 1px solid #333; }
  .bulletin-summary > div { min-height: 43px; padding: 5px; border-right: 1px solid #333; border-bottom: 1px solid #333; }
  .bulletin-summary strong { display: block; margin-top: 5px; font-size: 10px; }
  .bulletin-signatures { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-top: 28px; }
  .signature { min-height: 48px; border-top: 1px solid #333; text-align: center; font-size: 8px; font-weight: 700; }
  .signature span { display: inline-block; padding: 4px 8px 0; background: #fff; transform: translateY(-1px); }
  .bulletin-footnote { margin: 8px 0 0; font-size: 7px; font-style: italic; text-align: center; }
  @media (max-width: 767.98px) {
    .bulletin-page { padding-left: .5rem; padding-right: .5rem; }
    .bulletin-sheet { padding: 7px; }
    .bulletin-header { grid-template-columns: 58px 1fr 48px; gap: 4px; }
    .country-flag { width: 52px; }
    .ministry-heading { font-size: 8px; }
    .school-mark img { max-width: 44px; }
    .bulletin-meta { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .bulletin-title-line { flex-direction: column; font-size: 8px; }
    .bulletin-summary { grid-template-columns: repeat(2, 1fr); }
    .marks-table th, .marks-table td { padding: 2px 1px; font-size: 7px; }
  }
  @page { size: A4 portrait; margin: 6mm; }
  @media print {
    body, .bulletin-page { background: #fff !important; }
    .screen-only, .app-header, .app-sidebar, .main-footer, .content-header, .ai-chat, .live-notification-toasts { display: none !important; }
    .app-wrapper, .content-wrapper { display: block !important; width: 100% !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; }
    .bulletin-page { min-height: 0; padding: 0 !important; }
    .bulletin-sheet { width: 100%; max-width: none; margin: 0; padding: 0; border: 0; box-shadow: none; break-after: page; page-break-after: always; }
    .bulletin-sheet:last-child { break-after: auto; page-break-after: auto; }
    .table-wrap { overflow: visible; }
    .marks-table th, .marks-table td { padding: 2px 1px; font-size: 6.5pt; }
    .marks-table thead th, .meta-field span, .bulletin-footnote { font-size: 6pt; }
    .meta-field { min-height: 30px; }
    .meta-field strong { font-size: 8pt; }
    .bulletin-header { min-height: 58px; }
    .bulletin-summary strong { font-size: 9pt; }
    .bulletin-signatures { margin-top: 25px; }
  }
</style>

<?php require __DIR__ . '/../partials/app_footer.php'; ?>
