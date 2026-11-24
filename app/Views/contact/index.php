<?php require __DIR__ . '/../partials/app_header.php'; ?>
<?php
$isSuperAdmin = !empty($isSuperAdmin);
$pageTitle = $isSuperAdmin ? 'Messages des écoles' : 'Contacter KC_SMA';
?>
<section class="content-header">
  <div class="container-fluid">
    <h1><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="text-muted mb-0">
      <?= $isSuperAdmin
          ? 'Consultez les demandes des écoles et échangez avec leurs responsables.'
          : 'Contactez KC_SMA au sujet de votre abonnement ou pour toute autre demande. Votre école sera jointe automatiquement.' ?>
    </p>
  </div>
</section>
<section class="content">
  <div class="container-fluid">
    <?php if (!empty($success)): ?>
      <div class="alert alert-success" role="status"><?= htmlspecialchars((string) $success, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
      <div class="alert alert-danger" role="alert"><?= htmlspecialchars((string) $error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if (!$isSuperAdmin): ?>
      <div class="card card-outline card-primary mb-4">
        <div class="card-header"><h2 class="card-title h5 mb-0">Nouveau message</h2></div>
        <form method="post" action="<?= BASE_URL ?>/contact/send">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
          <div class="card-body">
            <div class="mb-3">
              <label class="form-label" for="contact-subject">Objet</label>
              <input class="form-control" id="contact-subject" name="subject" maxlength="160"
                     value="<?= htmlspecialchars((string) ($defaultSubject ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div>
              <label class="form-label" for="contact-body">Message</label>
              <textarea class="form-control" id="contact-body" name="body" rows="6" maxlength="5000" required></textarea>
            </div>
          </div>
          <div class="card-footer d-flex justify-content-between">
            <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/dashboard">Annuler</a>
            <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1" aria-hidden="true"></i>Envoyer à KC_SMA</button>
          </div>
        </form>
      </div>
    <?php endif; ?>

    <div class="row">
      <div class="col-lg-5 mb-4">
        <div class="card h-100">
          <div class="card-header">
            <h2 class="card-title h5 mb-0"><?= $isSuperAdmin ? 'Messages reçus' : 'Mes échanges avec KC_SMA' ?></h2>
          </div>
          <div class="list-group list-group-flush">
            <?php if (empty($messages)): ?>
              <p class="text-muted p-3 mb-0"><?= $isSuperAdmin ? 'Aucun message reçu.' : 'Vous n’avez pas encore envoyé de message.' ?></p>
            <?php else: ?>
              <?php foreach ($messages as $contactMessage): ?>
                <?php $messageId = (int) $contactMessage['id']; ?>
                <a class="list-group-item list-group-item-action py-3 <?= (int) ($thread['id'] ?? 0) === $messageId ? 'active' : '' ?>"
                   href="<?= BASE_URL ?>/contact?id=<?= $messageId ?>">
                  <span class="fw-semibold d-block"><?= htmlspecialchars((string) $contactMessage['subject'], ENT_QUOTES, 'UTF-8') ?></span>
                  <small class="d-block"><?= htmlspecialchars($isSuperAdmin
                      ? (string) (($contactMessage['nom_etablissement'] ?? '') ?: $contactMessage['sender_name'])
                      : (string) $contactMessage['sender_name'], ENT_QUOTES, 'UTF-8') ?></small>
                  <small class="text-muted"><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $contactMessage['created_at'])), ENT_QUOTES, 'UTF-8') ?></small>
                </a>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="col-lg-7 mb-4">
        <?php if (empty($thread)): ?>
          <div class="card h-100">
            <div class="card-body text-muted d-flex align-items-center justify-content-center">
              <?= $isSuperAdmin ? 'Sélectionnez un message pour consulter l’échange.' : 'Sélectionnez un échange pour consulter les réponses de KC_SMA.' ?>
            </div>
          </div>
        <?php else: ?>
          <div class="card card-outline card-primary" id="conversation">
            <div class="card-header">
              <h2 class="card-title h5 mb-1"><?= htmlspecialchars((string) $thread['subject'], ENT_QUOTES, 'UTF-8') ?></h2>
              <?php if ($isSuperAdmin): ?>
                <small class="text-muted">
                  <?= htmlspecialchars((string) (($thread['nom_etablissement'] ?? '') ?: 'École non précisée'), ENT_QUOTES, 'UTF-8') ?>
                  · <?= htmlspecialchars((string) $thread['sender_name'], ENT_QUOTES, 'UTF-8') ?>
                  (<?= htmlspecialchars((string) $thread['sender_role'], ENT_QUOTES, 'UTF-8') ?>)
                </small>
              <?php endif; ?>
            </div>
            <div class="card-body">
              <div class="border rounded p-3 mb-3">
                <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
                  <strong><?= htmlspecialchars((string) $thread['sender_name'], ENT_QUOTES, 'UTF-8') ?></strong>
                  <small class="text-muted"><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $thread['created_at'])), ENT_QUOTES, 'UTF-8') ?></small>
                </div>
                <div class="text-break"><?= nl2br(htmlspecialchars((string) $thread['body'], ENT_QUOTES, 'UTF-8')) ?></div>
              </div>

              <?php foreach (($thread['replies'] ?? []) as $reply): ?>
                <?php $fromPlatform = (string) ($reply['sender_role'] ?? '') === \App\Models\User::getRoleLabel('super_admin'); ?>
                <div class="border rounded p-3 mb-3 <?= $fromPlatform ? 'bg-body-tertiary' : '' ?>">
                  <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
                    <strong><?= htmlspecialchars((string) $reply['sender_name'], ENT_QUOTES, 'UTF-8') ?>
                      <small class="text-muted fw-normal">— <?= htmlspecialchars((string) $reply['sender_role'], ENT_QUOTES, 'UTF-8') ?></small>
                    </strong>
                    <small class="text-muted"><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $reply['created_at'])), ENT_QUOTES, 'UTF-8') ?></small>
                  </div>
                  <div class="text-break"><?= nl2br(htmlspecialchars((string) $reply['body'], ENT_QUOTES, 'UTF-8')) ?></div>
                </div>
              <?php endforeach; ?>

              <form method="post" action="<?= BASE_URL ?>/contact/reply">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="message_id" value="<?= (int) $thread['id'] ?>">
                <label class="form-label" for="contact-reply">Votre réponse</label>
                <textarea class="form-control mb-3" id="contact-reply" name="body" rows="4" maxlength="5000" required></textarea>
                <div class="text-end">
                  <button class="btn btn-primary" type="submit"><i class="bi bi-reply me-1" aria-hidden="true"></i>Répondre</button>
                </div>
              </form>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php require __DIR__ . '/../partials/app_footer.php'; ?>
