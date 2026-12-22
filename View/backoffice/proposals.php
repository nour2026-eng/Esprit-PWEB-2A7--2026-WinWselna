<?php
/**
 * View/backoffice/proposals.php — Win Event: proposals of the citizens (ADMIN). Those with enough votes are decided here:
 * accept = date, capacity and duration → the event is created · refuse = a reason, sent to the author.
 * Expects: $proposals (ProposalModel[]), $errors, $old (values of the last refused form: id, form…), $csrfToken
 */
$errors = $errors ?? []; $old = $old ?? [];
$pending = array_filter($proposals, fn($p) => $p->getStatus() === 'PENDING');
$others = array_filter($proposals, fn($p) => $p->getStatus() !== 'PENDING');
$page = 'proposals'; $title = 'Proposals';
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
<main class="content m-event">
  <?php require __DIR__ . '/../frontoffice/includes/flash.php'; ?>
  <div class="page-title">
    <div>
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Event</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Proposals</span></div>
      <h1><span class="m-dot"></span>Proposals</h1>
      <p>Events proposed by the citizens. With <?= PROPOSAL_VOTES ?> votes a proposal arrives here for your decision.</p>
    </div>
    <a class="btn btn-ghost" href="<?= e(url('proposals')) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-eye"/></svg>See the public page</a>
  </div>

  <h2 style="font-size:18px">To decide <?php if ($pending): ?><span class="badge b-warn"><?= count($pending) ?></span><?php endif; ?></h2>
  <?php if (!$pending): ?><p class="card card-pad muted">No proposal is waiting for a decision.</p><?php endif; ?>
  <?php foreach ($pending as $p):
    $mine = (int) ($old['id'] ?? 0) === $p->getId();
    $acc = $mine && ($old['form'] ?? '') === 'admin_proposal_accept';
    $err = fn(string $f, bool $on) => $on && isset($errors[$f]) ? [' has-error', '<span class="err-srv">' . e($errors[$f]) . '</span>'] : ['', ''];
    [$dc, $dm] = $err('event_date', $acc); [$cc, $cm] = $err('capacity', $acc); [$rc, $rm] = $err('reason', $mine && !$acc); ?>
  <article class="card pp" id="proposal-<?= $p->getId() ?>">
    <div class="flex wrap" style="gap:8px"><span class="badge b-violet"><?= e(EventModel::TYPES[$p->getType()]) ?></span><span class="badge b-ok"><?= $p->getVotes() ?> votes</span><?php if ($p->isOutdoor()): ?><span class="badge b-info">Outdoors</span><?php endif; ?></div>
    <h3 translate="no" dir="auto"><?= e($p->getTitle()) ?></h3>
    <div class="pp-facts"><span>By <i translate="no" style="font-style:normal"><?= e($p->getAuthorFullName()) ?></i></span><a href="<?= e(Geo::mapsLink($p->getLatitude(), $p->getLongitude())) ?>" target="_blank" rel="noopener" translate="no"><?= e($p->getPlace()) ?>, <?= e($p->getGovernorate()) ?></a><span>Wanted date: <?= e(date('d M Y', strtotime($p->getWantedDate()))) ?></span></div>
    <?php if ($p->getDescription() !== ''): ?><p translate="no" dir="auto"><?= nl2br(e($p->getDescription())) ?></p><?php endif; ?>
    <div class="pp-decide">
      <form method="POST" action="<?= e(url('admin_proposal_accept')) ?>" data-validate data-server novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $p->getId() ?>">
        <h4>Accept: create the event</h4>
        <div class="pp-when">
          <div class="field<?= $dc ?>"><label>Date and time <span class="req">*</span></label><input name="event_date" type="datetime-local" class="input" required data-future data-future-hours="1" value="<?= e($acc ? ($old['event_date'] ?? '') : max($p->getWantedDate(), date('Y-m-d', strtotime('+1 day'))) . 'T10:00') ?>"><span class="err">At least 1 hour from now</span><?= $dm ?></div>
          <div class="field"><label>Duration</label><select name="duration_minutes" class="select"><?php foreach ([60 => '1 h', 90 => '1 h 30', 120 => '2 h', 180 => '3 h', 240 => '4 h', 480 => '8 h'] as $m => $l): ?><option value="<?= $m ?>" <?= (int) ($acc ? ($old['duration_minutes'] ?? 120) : 120) === $m ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
          <div class="field<?= $cc ?>"><label>Capacity <span class="req">*</span></label><input name="capacity" type="number" class="input" required min="1" max="5000" data-digits value="<?= e($acc ? ($old['capacity'] ?? '') : '') ?>"><span class="err">1 to 5 000</span><?= $cm ?></div>
        </div>
        <button class="btn btn-teal btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Accept and publish</button>
      </form>
      <form method="POST" action="<?= e(url('admin_proposal_refuse')) ?>" data-validate data-server novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $p->getId() ?>">
        <h4>Refuse</h4>
        <div class="field<?= $rc ?>"><label>Reason, sent to the author <span class="req">*</span></label><textarea name="reason" class="textarea" required data-min="10" data-max="300" rows="2"><?= e($mine && !$acc ? ($old['reason'] ?? '') : '') ?></textarea><span class="err">10 to 300 characters</span><?= $rm ?></div>
        <button class="btn btn-ghost btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-close"/></svg>Refuse the proposal</button>
      </form>
    </div>
  </article>
  <?php endforeach; ?>

  <h2 style="font-size:18px;margin-top:28px">All the other proposals</h2>
  <div class="panel" data-table>
    <div class="tbl-wrap">
      <table class="tbl tbl-fit">
        <thead><tr><th>Proposal</th><th>Author</th><th>Votes</th><th>State</th><th>Date</th></tr></thead>
        <tbody>
        <?php foreach ($others as $p): [$badge, $label] = ProposalModel::STATUSES[$p->getStatus()]; ?>
          <tr>
            <td data-v="<?= e(mb_strtolower($p->getTitle())) ?>"><div class="cell-2"><?php if ($p->getEventId()): ?><a href="<?= e(url('event', ['id' => $p->getEventId()])) ?>" translate="no"><?= e($p->getTitle()) ?></a><?php else: ?><span translate="no"><?= e($p->getTitle()) ?></span><?php endif; ?><small translate="no"><?= e($p->getRefusalReason() !== '' ? $p->getRefusalReason() : $p->getPlace() . ', ' . $p->getGovernorate()) ?></small></div></td>
            <td data-v="<?= e(mb_strtolower($p->getAuthorFullName())) ?>" translate="no"><?= e($p->getAuthorFullName()) ?></td>
            <td data-v="<?= $p->getVotes() ?>"><?= $p->getVotes() ?> / <?= PROPOSAL_VOTES ?></td>
            <td data-v="<?= $p->getStatus() ?>"><span class="badge <?= $badge ?>"><?= $label ?></span></td>
            <td data-v="<?= e($p->getCreatedAt()) ?>"><?= e(date('d M Y', strtotime($p->getCreatedAt()))) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$others): ?><tr class="empty-row"><td colspan="5">No other proposal yet.</td></tr><?php endif; ?>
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
