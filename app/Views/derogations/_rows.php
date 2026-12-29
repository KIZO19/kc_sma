<?php
$today = new DateTimeImmutable('today');
$soonDate = $today->modify('+7 days');
$formatFinancial = static function (array $financial, string $key): string {
    $amounts = [];
    foreach ($financial as $currency => $values) {
        $amounts[] = number_format((float) ($values[$key] ?? 0), 2, ',', ' ')
            . ' ' . strtoupper((string) $currency);
    }

    return $amounts
        ? implode('<br>', array_map(
            static fn (string $amount): string => htmlspecialchars($amount, ENT_QUOTES, 'UTF-8'),
            $amounts
        ))
        : '<span class="text-muted">—</span>';
};
?>
<?php foreach ($requests as $request): ?>
  <?php
    $status = (string) ($request['statut'] ?? 'En_attente');
    $dateFin = (string) ($request['date_fin'] ?? '');
    $endDate = new DateTimeImmutable($dateFin);
    $daysRemaining = (int) $today->diff($endDate)->format('%r%a');
    $expiryState = $status === 'Approuvee'
        ? ($daysRemaining < 0 ? 'expired' : ($endDate <= $soonDate ? 'soon' : 'active'))
        : 'none';
    $rowClass = $expiryState === 'expired' ? 'table-danger' : ($expiryState === 'soon' ? 'table-warning' : '');
  ?>
  <tr id="derogation-<?= (int) $request['id'] ?>"
      data-status="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>"
      data-expiry="<?= $expiryState ?>"
      data-date="<?= htmlspecialchars($dateFin, ENT_QUOTES, 'UTF-8') ?>"
      class="<?= $rowClass ?>">
    <td><strong><?= htmlspecialchars($request['eleve_nom'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong><br><small class="text-muted"><?= htmlspecialchars($request['matricule'] ?? '', ENT_QUOTES, 'UTF-8') ?></small></td>
    <td><?= htmlspecialchars($request['demandeur_nom'] ?? 'Compte indisponible', ENT_QUOTES, 'UTF-8') ?></td>
    <td><?= htmlspecialchars($endDate->format('d/m/Y'), ENT_QUOTES, 'UTF-8') ?></td>
    <td class="text-center">
      <?php if ($expiryState === 'expired'): ?>
        <span class="badge bg-danger">Expirée depuis <?= abs($daysRemaining) ?> j</span>
      <?php elseif ($expiryState === 'soon'): ?>
        <span class="badge bg-warning text-dark"><?= $daysRemaining === 0 ? 'Expire aujourd’hui' : 'Expire dans ' . $daysRemaining . ' j' ?></span>
      <?php elseif ($expiryState === 'active'): ?>
        <span class="badge bg-success">Active</span>
      <?php elseif ($status === 'En_attente'): ?>
        <span class="badge bg-secondary">Après validation</span>
      <?php else: ?>
        <span class="text-muted">—</span>
      <?php endif; ?>
    </td>
    <td class="text-end text-nowrap"><?= $formatFinancial($request['financial_summary'] ?? [], 'paid') ?></td>
    <td class="text-end text-nowrap"><?= $formatFinancial($request['financial_summary'] ?? [], 'exonerated') ?></td>
    <td class="text-end text-nowrap fw-semibold text-danger"><?= $formatFinancial($request['financial_summary'] ?? [], 'remaining') ?></td>
    <td><?= htmlspecialchars($request['motif'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
    <td><span class="badge <?= $status === 'Approuvee' ? 'bg-success' : ($status === 'Refusee' ? 'bg-danger' : 'bg-warning text-dark') ?>"><?= htmlspecialchars(str_replace('_', ' ', $status), ENT_QUOTES, 'UTF-8') ?></span></td>
    <?php if (!empty($canValidate)): ?>
      <td>
        <?php if ($status === 'En_attente'): ?>
          <form method="post" action="<?= BASE_URL ?>/derogations/decide" class="d-flex gap-1">
            <input type="hidden" name="id" value="<?= (int) $request['id'] ?>">
            <button class="btn btn-sm btn-success" name="decision" value="Approuvee" type="submit">Approuver</button>
            <button class="btn btn-sm btn-outline-danger" name="decision" value="Refusee" type="submit">Refuser</button>
          </form>
        <?php else: ?>
          <small class="text-muted"><?= htmlspecialchars($request['commentaire'] ?? '', ENT_QUOTES, 'UTF-8') ?></small>
        <?php endif; ?>
      </td>
    <?php endif; ?>
  </tr>
<?php endforeach; ?>
