<?php
/**
 * View/backoffice/events.php — Events (Win Event, entity 1): Create / Read / Update / Delete + cancel.
 * Expects: $events (EventModel[]), $stats (array), $projects (array), $filters (array),
 *          $errors (array), $old (array, values of the last failed form), $csrfToken
 */
$errors = $errors ?? []; $old = $old ?? [];
$reopen = (bool) $errors;                               // a failed create / update re-opens the form with its values
$editing = (int) ($old['id'] ?? 0) > 0;
$fe = fn(string $f) => isset($errors[$f]) ? ' has-error' : '';
$fm = fn(string $f) => isset($errors[$f]) ? '<span class="err-srv">' . e($errors[$f]) . '</span>' : '';
$typeBadge = ['CONSULTATION' => 'b-violet', 'MEETING' => 'b-info', 'OPENING' => 'b-ok'];
$filtered = $filters['q'] !== '' || $filters['type'] !== '' || $filters['period'] !== '' || $filters['status'] !== '';
$page = 'events'; $title = 'Events';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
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
      <div class="bc"><a href="<?= e(url('admin')) ?>">Dashboard</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Win Event</span><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Events</span></div>
      <h1><span class="m-dot"></span>Events</h1>
      <p>Entity 1 of Win Event · consultations, meetings and openings, optionally about a project (project_id).</p>
    </div>
    <div class="flex">
      <a class="btn btn-ghost" href="<?= e(url('admin_participations')) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-users"/></svg>Participations</a>
      <button class="btn btn-primary" data-crud-add="event-modal" data-title="Add event"><svg class="ico ico-sm"><use href="img/icons.svg#i-plus"/></svg>Add event</button>
    </div>
  </div>

  <!-- ===== Indicators (advanced: fill rate, attendance rate, waiting list) ===== -->
  <div class="sum-chips">
    <div class="sum-chip" style="--c:var(--c-event)"><i></i><b><?= $stats['upcoming'] ?></b>upcoming events</div>
    <div class="sum-chip" style="--c:var(--teal)"><i></i><b><?= $stats['registrations'] ?></b>registrations</div>
    <div class="sum-chip" style="--c:var(--gold)"><i></i><b><?= $stats['waitlist'] ?></b>on waiting lists</div>
    <div class="sum-chip" style="--c:var(--navy)"><i></i><b><?= $stats['fillRate'] ?>%</b>fill rate (upcoming)</div>
    <div class="sum-chip" style="--c:var(--c-news)"><i></i><b><?= $stats['attendanceRate'] ?>%</b>attendance rate (past)</div>
    <div class="sum-chip" style="--c:var(--red)"><i></i><b><?= $stats['canceled'] ?></b>canceled</div>
  </div>

  <div class="panel" data-table>
    <!-- server-side search & filters (GET) -->
    <form class="table-tools" method="GET" action="<?= e(BASE_URL) ?>index.php">
      <input type="hidden" name="action" value="admin_events">
      <div class="input-ico"><svg class="ico"><use href="img/icons.svg#i-search"/></svg><input class="input" type="search" name="q" maxlength="100" placeholder="Title or place…" value="<?= e($filters['q']) ?>" aria-label="Search"></div>
      <div class="flex">
        <select class="select" name="type" aria-label="Type"><option value="">All types</option><?php foreach (EventModel::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['type'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
        <select class="select" name="period" aria-label="Period"><option value="">All dates</option><option value="upcoming" <?= $filters['period'] === 'upcoming' ? 'selected' : '' ?>>Upcoming</option><option value="past" <?= $filters['period'] === 'past' ? 'selected' : '' ?>>Past</option></select>
        <select class="select" name="status" aria-label="Status"><option value="">All statuses</option><?php foreach (EventModel::STATUSES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
        <button class="btn btn-navy btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-filter"/></svg>Filter</button>
        <?php if ($filtered): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin_events')) ?>">Reset</a><?php endif; ?>
      </div>
    </form>
    <div class="tbl-wrap">
      <table class="tbl ev-tbl">
        <thead><tr><th>ID</th><th>Title</th><th>Type</th><th>Date</th><th>Place</th><th>Registered</th><th>Status</th><th class="no-sort" style="text-align:end">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($events as $ev): $past = $ev->isPast(); $editable = !$past && !$ev->isCanceled(); ?>
          <tr id="event-<?= $ev->getId() ?>">
            <td class="strong"><?= $ev->getId() ?></td>
            <td class="ev-wrap"><b><?= e($ev->getTitle()) ?></b><?php if ($ev->getProjectTitle() !== ''): ?><br><small class="muted">Project: <?= e($ev->getProjectTitle()) ?></small><?php endif; ?>
              <?php if ($editable && $ev->isWeatherRisk()): ?>
              <div class="wx-alert<?= $ev->isWeatherKept() ? ' is-kept' : '' ?>"><span class="badge <?= $ev->isWeatherKept() ? 'b-warn' : 'b-bad' ?>">Weather risk</span><small><?= $ev->weatherIcon() ?> <?= e($ev->weatherText()) ?></small>
                <?php if ($ev->isWeatherKept()): ?><small class="muted">Kept as planned</small><?php else: ?>
                <form method="POST" action="<?= e(url('admin_event_keep')) ?>"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $ev->getId() ?>"><button class="btn btn-ghost btn-sm" type="submit">Keep the event</button></form>
                <small class="muted">or change its date (pencil), or cancel it (cross)</small><?php endif; ?></div>
              <?php elseif ($editable && $ev->getWeather()): ?><br><small class="muted"><?= $ev->weatherIcon() ?> <?= e($ev->weatherText()) ?></small><?php endif; ?></td>
            <td data-v="<?= e($ev->getType()) ?>"><span class="badge <?= $typeBadge[$ev->getType()] ?? 'b-gray' ?>"><?= e(EventModel::TYPES[$ev->getType()] ?? $ev->getType()) ?></span></td>
            <td data-v="<?= e($ev->getEventDate()) ?>"><?= e(date('d M Y · H:i', $ev->startsAt())) ?><br><small class="muted"><?= $ev->durationLabel() ?></small></td>
            <td class="ev-wrap"><?= e($ev->getPlace()) ?><br><small class="muted"><?= e($ev->getGovernorate()) ?><?= $ev->hasPosition() ? '' : ' (no position)' ?></small></td>
            <td data-v="<?= $ev->fillRate() ?>"><div class="mini-progress flex" style="gap:8px"><span><?= $ev->getTaken() ?>/<?= $ev->getCapacity() ?></span><div class="progress" style="width:70px"><i data-v="<?= $ev->fillRate() ?>"></i></div></div><?php if ($ev->getWaiting()): ?><small class="muted">+<?= $ev->getWaiting() ?> waiting</small><?php endif; ?></td>
            <td><?php if ($ev->isCanceled()): ?><span class="badge b-bad">Canceled</span><?php elseif ($past): ?><span class="badge b-gray">Took place</span><?php elseif ($ev->isFull()): ?><span class="badge b-warn">Full</span><?php else: ?><span class="badge b-ok">Open</span><?php endif; ?></td>
            <td class="no-dl"><div class="row-actions">
              <a class="act view" title="List participants" href="<?= e(url('admin_participations', ['event' => $ev->getId()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-users"/></svg></a>
              <?php if ($editable): ?>
              <button class="act edit" title="Edit" data-crud-edit="event-modal" data-title="Edit event #<?= $ev->getId() ?>" data-row="<?= e(json_encode(['id' => $ev->getId(), 'title' => $ev->getTitle(), 'description' => $ev->getDescription(), 'type' => $ev->getType(), 'event_date' => date('Y-m-d\TH:i', strtotime($ev->getEventDate())), 'place' => $ev->getPlace(), 'capacity' => $ev->getCapacity(), 'project_id' => $ev->getProjectId() ?? '',
                  'latitude' => $ev->getLatitude() ?? '', 'longitude' => $ev->getLongitude() ?? '', 'governorate' => $ev->getGovernorate(), 'duration_minutes' => $ev->getDurationMinutes(), 'is_outdoor' => $ev->isOutdoor()])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg></button>
              <form method="POST" action="<?= e(url('admin_event_cancel')) ?>" data-confirm="The event stays visible as canceled and the <?= $ev->getTaken() + $ev->getWaiting() ?> registration(s) are canceled." data-confirm-title="Cancel “<?= e($ev->getTitle()) ?>”?" data-confirm-ok="Yes, cancel the event">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $ev->getId() ?>">
                <button class="act" type="submit" title="Cancel the event"><svg class="ico ico-sm"><use href="img/icons.svg#i-close"/></svg></button>
              </form>
              <?php endif; ?>
              <form method="POST" action="<?= e(url('admin_event_delete')) ?>" data-confirm="The event and its <?= $ev->getTaken() + $ev->getWaiting() ?> registration(s) will be permanently deleted." data-confirm-title="Delete “<?= e($ev->getTitle()) ?>”?" data-confirm-ok="Yes, delete">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= $ev->getId() ?>">
                <button class="act del" type="submit" title="Delete"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg></button>
              </form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$events): ?>
          <tr class="empty-row"><td colspan="8"><?= $filtered ? 'No event matches your filters.' : 'No event yet: click “Add event” to create the first one.' ?></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="table-foot"><span class="t-info"></span><div class="pager"></div></div>
  </div>
</main>
</div>
</div>

<!-- Create / Update form (same form: an empty id = create) -->
<div class="modal" id="event-modal" aria-hidden="true" data-reopen="<?= $reopen ? '1' : '' ?>" data-title-add="Add event" data-title-edit="<?= $editing ? 'Edit event #' . (int) $old['id'] : 'Edit event' ?>">
  <div class="modal-backdrop"></div>
  <div class="modal-box" style="width:min(680px,100%)">
    <div class="modal-head"><h3 data-modal-title><?= $editing ? 'Edit event #' . (int) $old['id'] : 'Add event' ?></h3><button class="modal-x" data-close aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
    <form method="POST" action="<?= e(url('admin_event_save')) ?>" data-validate data-server novalidate>
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="id" value="<?= (int) ($old['id'] ?? 0) ?: '' ?>">
      <div class="modal-body">
        <?php if ($reopen && !empty($errors['form'])): ?><div class="alert alert-error"><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span><?= e($errors['form']) ?></span></div><?php endif; ?>
        <div class="grid-2">
          <div class="field<?= $fe('title') ?>" style="grid-column:1/-1"><label>Title <span class="req">*</span></label><input name="title" type="text" class="input" required data-min="5" data-max="150" value="<?= e($old['title'] ?? '') ?>"><span class="err">5 to 150 characters</span><?= $fm('title') ?></div>
          <div class="field<?= $fe('type') ?>"><label>Type <span class="req">*</span></label><select name="type" class="select" required><option value="">Choose…</option><?php foreach (EventModel::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= ($old['type'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select><span class="err">Choose a type</span><?= $fm('type') ?></div>
          <div class="field<?= $fe('project_id') ?>"><label>Project</label><select name="project_id" class="select"><option value="">None</option><?php foreach ($projects as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (string) ($old['project_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?> (<?= e($p['governorate']) ?>)</option><?php endforeach; ?></select><span class="err">Choose a project</span><?= $fm('project_id') ?></div>
          <div class="field<?= $fe('event_date') ?>"><label>Date and time <span class="req">*</span></label><input name="event_date" type="datetime-local" class="input" required data-future data-future-hours="<?= EventController::MIN_HOURS_BEFORE ?>" value="<?= e($old['event_date'] ?? '') ?>"><span class="err">At least <?= EventController::MIN_HOURS_BEFORE ?> hour from now</span><?= $fm('event_date') ?></div>
          <div class="field<?= $fe('capacity') ?>"><label>Capacity <span class="req">*</span></label><input name="capacity" type="number" class="input" required min="1" max="5000" step="1" data-digits value="<?= e($old['capacity'] ?? '') ?>"><span class="err">A whole number between 1 and 5 000</span><?= $fm('capacity') ?></div>
          <div class="field<?= $fe('duration_minutes') ?>"><label>Duration <span class="req">*</span></label><select name="duration_minutes" class="select" required data-default="120"><?php $dur = (int) ($old['duration_minutes'] ?? 120); $list = array_unique([30, 45, 60, 90, 120, 150, 180, 240, 300, 360, 480, 600, 720, ...array_map(fn($x) => $x->getDurationMinutes(), $events), $dur]); sort($list); foreach ($list as $m): ?><option value="<?= $m ?>" <?= $dur === $m ? 'selected' : '' ?>><?= $m < 60 ? "$m min" : intdiv($m, 60) . ' h' . ($m % 60 ? ' ' . sprintf('%02d', $m % 60) : '') ?></option><?php endforeach; ?></select><span class="err">30 minutes to 12 hours</span><?= $fm('duration_minutes') ?></div>
          <div class="field" style="align-self:end"><label class="check"><input type="checkbox" name="is_outdoor" value="1" <?= !empty($old['is_outdoor']) ? 'checked' : '' ?>>Outdoors (the weather is checked 48 h before)</label></div>
          <?php require __DIR__ . '/../frontoffice/includes/geo-picker.php'; ?>
          <div class="field<?= $fe('place') ?>"><label>Place <span class="req">*</span></label><input name="place" type="text" class="input" required data-min="3" data-max="150" value="<?= e($old['place'] ?? '') ?>"><span class="err">3 to 150 characters</span><?= $fm('place') ?></div>
          <div class="field<?= $fe('description') ?>" style="grid-column:1/-1"><label>Description</label><textarea name="description" class="textarea" data-max="2000" placeholder="What will be discussed, who should come…"><?= e($old['description'] ?? '') ?></textarea><span class="err">At most 2 000 characters</span><?= $fm('description') ?></div>
        </div>
        <p class="muted" style="font-size:12.5px;margin:0">Rules: no two events at the same place (or less than 100 m apart) less than 2 hours apart · a new date or place is sent to the registered citizens · the capacity can't go below the citizens already registered · raising it gives places to the waiting list.</p>
      </div>
      <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>Save</button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="js/geo-picker.js?v=<?= filemtime(__DIR__ . '/../js/geo-picker.js') ?>"></script>
</body>
</html>
