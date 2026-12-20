<?php
$columns = $columns ?? [];
$debts = $debts ?? [];
$generatedAt = $generatedAt ?? date('d/m/Y à H:i');
$generatedByName = $generatedByName ?? '';
$generatedByRole = $generatedByRole ?? '';
$formatAmount = static fn ($amount) => number_format((float) $amount, 2, ',', ' ');
$headers = [
    'eleve' => 'Nom, postnom, prénom',
    'matricule' => 'Matricule',
    'section' => 'Section',
    'classe' => 'Classe',
    'frais' => 'Détail des frais',
    'initial' => 'Montant initial',
    'paye' => 'Montant payé',
    'exonere' => 'Montant exonéré',
    'restant' => 'Dette restante',
    'statut' => 'Statut',
    'solvabilite' => 'Solvabilité',
    'orientation' => 'Orientation',
];
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title><?= htmlspecialchars($title ?? 'Recouvrements') ?></title>
  <style>
    @page { size: A4 landscape; margin: 12px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #20252b; }
    h1 { font-size: 16px; margin: 0 0 8px; }
    table { border-collapse: collapse; table-layout: fixed; width: 100%; }
    th, td { border: 1px solid #b8c0c8; padding: 4px; text-align: left; overflow-wrap: anywhere; }
    th { background: #e9f0f7; }
    .number { text-align: right; }
    .print { margin-bottom: 12px; }
    @media print { .print { display: none; } }
  </style>
</head>
<body>
  <?php if (!empty($printFallback)): ?><div class="print"><button onclick="window.print()">Imprimer / Enregistrer en PDF</button></div><?php endif; ?>
  <h1><?= htmlspecialchars($title ?? 'Recouvrements') ?></h1>
  <p>Liste générée le <?= htmlspecialchars($generatedAt) ?><?php if ($generatedByName !== '' || $generatedByRole !== ''): ?> · Généré par : <?= htmlspecialchars($generatedByName) ?><?php if ($generatedByName !== '' && $generatedByRole !== ''): ?> — <?php endif; ?><?= htmlspecialchars($generatedByRole) ?><?php endif; ?></p>
  <table>
    <thead><tr><?php foreach ($columns as $column): ?><th><?= htmlspecialchars($headers[$column]) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
      <?php foreach ($debts as $debt): ?>
        <?php
            $formatAmounts = static function (array $amounts) use ($formatAmount): string {
              $values = [];
              foreach ($amounts as $currency => $amount) $values[] = $formatAmount($amount) . ' ' . $currency;
              return implode(' | ', $values);
            };
          $initialAmounts = $debt['initial_by_currency'] ?? [];
          $paidAmounts = $debt['paid_by_currency'] ?? [];
          $remainingAmounts = $debt['remaining_by_currency'] ?? [];
          $hasRemaining = (bool) array_filter($remainingAmounts, static fn ($amount): bool => (float) $amount > 0.005);
          $hasPaid = (bool) array_filter($paidAmounts, static fn ($amount): bool => (float) $amount > 0.005);
          $status = empty($initialAmounts) && empty($paidAmounts)
              ? 'Aucun frais applicable'
              : (!$hasRemaining ? 'Réglé' : ($hasPaid ? 'Partiel' : 'Impayé'));
          $values = [
              'eleve' => \App\Core\PersonName::format($debt),
            'matricule' => $debt['matricule'] ?? '',
            'section' => $debt['nom_section'] ?? 'Section non définie',
              'classe' => ($debt['nom_classe'] ?? 'Classe non définie') . (!empty($debt['nom_option']) ? ' · ' . $debt['nom_option'] : ''),
            'frais' => !empty($debt['frais_details_liste']) ? $debt['frais_details_liste'] : 'Aucun frais applicable',
            'initial' => $formatAmounts($initialAmounts),
            'paye' => $formatAmounts($paidAmounts) ?: '0',
            'exonere' => $formatAmounts($debt['exonerated_by_currency'] ?? []),
            'restant' => $formatAmounts($remainingAmounts),
            'statut' => $status,
            'solvabilite' => $debt['solvency_status'] ?? '',
            'orientation' => $debt['collection_status'] ?? '',
          ];
        ?>
        <tr><?php foreach ($columns as $column): ?><td class="<?= in_array($column, ['paye', 'restant'], true) ? 'number' : '' ?>"><?= htmlspecialchars($values[$column]) ?></td><?php endforeach; ?></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</body>
</html>