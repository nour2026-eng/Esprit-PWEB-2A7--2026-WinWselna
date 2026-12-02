<?php
/**
 * View/backoffice/applications.php — Win Jobs, entity 2: applications (ADMIN only).
 * Read / filter (all offers or one offer), accept / refuse / back to sent, view the CV, delete.
 * No "add" button: applications are created by clients on the website.
 * Expects: $user (UserModel), $applications (ApplicationModel[]), $counts (array),
 *          $filters (array from ApplicationController::readFilters: q, offer_id, status, sort),
 *          $offerOptions (array id/title), $csrfToken
 */
$page = 'applications'; $title = 'Applications';
$filtered = $filters['q'] !== '' || $filters['offer_id'] !== '' || $filters['status'] !== '';
$fmtDate = fn($d) => $d ? date('d M Y', strtotime((string) $d)) : '—';
$offerTitle = '';
foreach ($offerOptions as $op) {
    if ((string) $op['id'] === $filters['offer_id']) { $offerTitle = (string) $op['title']; }
}
$backOffer = (int) ($filters['offer_id'] ?: 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
</head>
<body class="admin">
<div class="admin-wrap">
<?php require __DIR__ . '/includes/sidebar.php'; ?>
<div class="main">
<?php require __DIR__ . '/includes/topbar.php'; ?>
<main class="content m-jobs">
  <?php require __DIR__ . '/../frontoffice/includes/flash.php'; ?>
  <div class="page-title">
    <div>
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Jobs</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('admin_job_offers')) ?>">Job offers</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Applications</span></div>
      <h1><span class="m-dot"></span>Applications<?= $offerTitle !== '' ? ' · ' . e($offerTitle) : '' ?></h1>
      <p>Entity 2 of Win Jobs · a client (user_id) applies to a job offer (job_offer_id) with a CV. Accept, refuse or set back to "Sent" if you made a mistake.</p>
    </div>
    <div class="flex wrap" style="gap:8px">
      <a class="btn btn-ghost" href="<?= e(url('admin_applications_pdf', array_filter($filters, fn($v) => $v !== ''))) ?>" data-export><svg class="ico ico-sm"><use href="img/icons.svg#i-download"/></svg>Export PDF</a>
      <?php if ($offerTitle !== ''): ?><a class="btn btn-ghost" href="<?= e(url('admin_applications')) ?>">All applications</a><?php endif; ?>
    </div>
  </div>

  <div class="sum-chips">
    <div class="sum-chip" style="--c:var(--c-jobs)"><i></i><b><?= $counts['ALL'] ?></b>applications</div>
    <div class="sum-chip" style="--c:#1F57B8"><i></i><b><?= $counts['SENT'] ?></b>sent</div>
    <div class="sum-chip" style="--c:var(--teal)"><i></i><b><?= $counts['OK'] ?></b>accepted</div>
    <div class="sum-chip" style="--c:var(--red)"><i></i><b><?= $counts['REFUSED'] ?></b>refused</div>
  </div>

  <div class="panel" data-table>
    <form class="table-tools users-tools" method="GET" action="<?= e(BASE_URL) ?>index.php" data-live>
      <input type="hidden" name="action" value="admin_applications">
      <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Candidate name or email…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
      <select class="select" name="offer_id" aria-label="Filter by offer"><option value="">All offers</option><?php foreach ($offerOptions as $op): ?><option value="<?= (int) $op['id'] ?>" <?= $filters['offer_id'] === (string) $op['id'] ? 'selected' : '' ?>>#<?= (int) $op['id'] ?> · <?= e($op['title']) ?></option><?php endforeach; ?></select>
      <select class="select" name="status" aria-label="Filter by status"><option value="">All statuses</option><?php foreach (ApplicationModel::LABELS as $k => $l): ?><option value="<?= $k ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      <select class="select" name="sort" aria-label="Sort by" data-default="newest"><?php foreach (ApplicationController::SORTS as $k => [$label]): ?><option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>>Sort: <?= e($label) ?></option><?php endforeach; ?></select>
      <div class="flex" style="gap:6px">
        <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Apply</button>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin_applications')) ?>" data-reset<?= ($filtered || $filters['sort'] !== 'newest') ? '' : ' hidden' ?>>Reset</a>
        <span class="live-count muted" data-live-count aria-live="polite"><?= count($applications) ?> result<?= count($applications) === 1 ? '' : 's' ?></span>
      </div>
    </form>
    <div class="tbl-wrap">
      <table class="tbl tbl-fit">
        <thead><tr><th>ID</th><th>Candidate</th><th>Phone</th><th>Offer</th><th>Status</th><th>Applied</th><th class="no-sort" style="text-align:right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($applications as $a): $st = $a->getStatus(); $who = $a->getUserFullName(); ?>
          <tr>
            <td data-v="<?= $a->getId() ?>">#<?= $a->getId() ?></td>
            <td data-v="<?= e(mb_strtolower($who)) ?>"><div class="who"><?= avatar($a->getUserId(), $a->getUserImage(), $a->getUserInitials()) ?><div class="who-txt"><b><?= e($who) ?></b><small class="mail"><?= e($a->getUserEmail()) ?></small></div></div></td>
            <td><?= e($a->getUserPhone()) ?></td>
            <td data-v="<?= e(mb_strtolower($a->getOfferTitle())) ?>"><div class="cell-2"><span><?= e($a->getOfferTitle()) ?></span><small><?= e($a->getProjectTitle()) ?> · deadline <?= e($fmtDate($a->getOfferDeadline())) ?></small></div></td>
            <td data-v="<?= e($st) ?>"><span class="badge <?= $a->getStatusBadge() ?>"><?= e($a->getStatusLabel()) ?></span></td>
            <td data-v="<?= e($a->getAppliedAt()) ?>"><?= e($fmtDate($a->getAppliedAt())) ?></td>
            <td class="no-dl"><div class="row-actions">
              <a class="act view" href="<?= e(url('job_cv', ['id' => $a->getId()])) ?>" target="_blank" rel="noopener" title="View CV"><svg class="ico ico-sm"><use href="img/icons.svg#i-file"/></svg></a>
              <?php
              // SENT → accept / refuse · OK / REFUSED → back to "Sent" (admin mistake)
              $moves = $st === 'SENT'
                  ? [['OK', 'unban', 'check', 'Accept', 'Accept this application?', e($who) . ' will see the application as accepted.', 'Yes, accept', true],
                     ['REFUSED', 'ban', 'ban', 'Refuse', 'Refuse this application?', e($who) . ' will see the application as refused.', 'Yes, refuse', false]]
                  : [['SENT', 'edit', 'reply', 'Back to "Sent"', 'Set back to "Sent"?', 'The decision is cancelled: the application waits for an answer again.', 'Yes, set back', true]];
              foreach ($moves as [$to, $cls, $ico, $label, $qTitle, $qMsg, $qOk, $safe]): ?>
              <form method="POST" action="<?= e(url('admin_application_status')) ?>" data-confirm="<?= $qMsg ?>" data-confirm-title="<?= e($qTitle) ?>" data-confirm-ok="<?= e($qOk) ?>"<?= $safe ? ' data-confirm-safe' : '' ?>>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $a->getId() ?>">
                <input type="hidden" name="status" value="<?= $to ?>">
                <input type="hidden" name="back_offer" value="<?= $backOffer ?>">
                <button class="act <?= $cls ?>" type="submit" title="<?= e($label) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-<?= $ico ?>"/></svg></button>
              </form>
              <?php endforeach; ?>
              <form method="POST" action="<?= e(url('admin_application_delete')) ?>" data-confirm="The application of <?= e($who) ?> and the CV file will be permanently deleted." data-confirm-title="Delete this application?" data-confirm-ok="Yes, delete">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= $a->getId() ?>">
                <input type="hidden" name="back_offer" value="<?= $backOffer ?>">
                <button class="act del" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button>
              </form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$applications): ?>
          <tr class="empty-row"><td colspan="7"><?= $filtered ? 'No application matches your search.' : 'No applications in the database yet.' ?></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot"><span class="t-info"></span><div class="pager"></div></div>
  </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
</div>
</div>

<?php require __DIR__ . '/includes/scripts.php'; ?>
</body>
</html>
