<?php
/**
 * View/frontoffice/includes/sos-panel.php — Win Safe SOS: the live alerts for the staff (shared by the agent space
 * and the back-office Reclamations page; also served alone by ?action=sos_panel when js/sos-staff.js refreshes it).
 * For each alert: the citizen and his phone, the exact position (map, live), the address, the nearest hospital and police
 * with their phones, the national numbers in the order to call, the AI brief, "I'm handling it".
 * Expects: $sosAlerts (SosController::openAlerts), $sosSig, $csrfToken, $sosViewer ('ADMIN' | 'AGENT'), $user
 */
$sosViewer = $sosViewer ?? ($_SESSION['role'] ?? 'AGENT');
$sevLabel = [1 => 'Minor', 2 => 'Low', 3 => 'Serious', 4 => 'Urgent', 5 => 'Life-threatening'];
$ago = function (string $d): string {
    $s = max(0, time() - strtotime($d));
    return $s < 60 ? 'just now' : ($s < 3600 ? intdiv($s, 60) . ' min ago' : ($s < 86400 ? intdiv($s, 3600) . ' h ago' : date('d M · H:i', strtotime($d))));
};
?>
<div class="sos-panel" data-sos-panel data-sig="<?= e($sosSig) ?>">
<?php if (!$sosAlerts): ?>
  <div class="sos-calm"><svg class="ico"><use href="img/icons.svg#i-check"/></svg><span><b>No SOS alert right now.</b> When a citizen asks for help, the alert appears here with their live position. Keep a page of the site open to get it.</span></div>
<?php else: ?>
  <div class="sos-panel-head">
    <h3><span class="sos-pulse" aria-hidden="true"></span>SOS alerts · <?= count($sosAlerts) ?> open</h3>
    <small class="muted">Positions update live while the citizen's SOS page is open.</small>
  </div>
  <?php foreach ($sosAlerts as $a):
    $cat = SosController::CATEGORIES[$a['category']] ?? SosController::CATEGORIES['OTHER'];
    $near = $a['near']; $t = $a['triage'];
    $mine = (int) $a['handled_by'] === (int) ($_SESSION['user_id'] ?? 0);
    $lat = (float) $a['lat']; $lon = (float) $a['lon'];
    $mapData = ['lat' => $lat, 'lon' => $lon, 'acc' => $a['accuracy'] !== null ? (int) $a['accuracy'] : null,
                'places' => array_map(fn($p, $k) => ['n' => $p['n'], 'lat' => $p['lat'], 'lon' => $p['lon'], 'k' => $k],
                                      [$near['hospitals'][0] ?? null, $near['police'][0] ?? null], ['h', 'p'])];
    $mapData['places'] = array_values(array_filter($mapData['places'], fn($p) => $p['n'] !== null));
  ?>
  <article class="card sos-alert<?= $a['safe_at'] ? ' is-safe' : '' ?>" id="sos-<?= (int) $a['id'] ?>" data-sos-alert="<?= (int) $a['id'] ?>">
    <header class="sos-alert-head">
      <span class="sos-alert-ico"><svg class="ico"><use href="img/icons.svg#<?= e($cat[1]) ?>"/></svg></span>
      <div class="grow" style="min-width:0">
        <h4>SOS #<?= (int) $a['reclamation_id'] ?> · <?= e($cat[0]) ?> · <?= e($a['client']) ?></h4>
        <small>Sent <?= e($ago($a['created_at'])) ?> (<?= e(date('H:i', strtotime($a['created_at']))) ?>) · position <span data-sos-age><?= e($ago($a['position_at'])) ?></span></small>
      </div>
      <div class="flex wrap" style="gap:6px;justify-content:flex-end">
        <?php if ($a['safe_at']): ?><span class="badge b-ok">Safe now · <?= e(date('H:i', strtotime($a['safe_at']))) ?></span><?php endif; ?>
        <?php if ($t): ?><span class="badge <?= $t['severity'] >= 4 ? 'b-bad' : ($t['severity'] === 3 ? 'b-warn' : 'b-info') ?>"><?= e($sevLabel[$t['severity']] ?? '') ?></span><?php endif; ?>
        <span class="badge <?= $a['handler'] ? 'b-warn' : 'b-bad' ?>"><?= $a['handler'] ? 'Handled by ' . e($mine ? 'you' : $a['handler']) : 'Nobody on it yet' ?></span>
      </div>
    </header>

    <div class="sos-alert-body">
      <div class="sos-alert-map">
        <div class="sos-map" data-sos-map="<?= e(json_encode($mapData)) ?>" role="img" aria-label="Position of the citizen on a map"></div>
        <div class="sos-coords">
          <span><svg class="ico ico-sm"><use href="img/icons.svg#i-pin"/></svg><b data-sos-coords><?= sprintf('%.6f, %.6f', $lat, $lon) ?></b></span>
          <span class="muted" data-sos-acc><?= $a['accuracy'] !== null ? '± ' . e(SosController::km((int) $a['accuracy'])) : 'placed by hand' ?></span>
          <button type="button" class="link-btn" data-sos-copy>Copy</button>
          <a class="link-btn" href="<?= e(SosController::mapsLink($lat, $lon)) ?>" target="_blank" rel="noopener" data-sos-maps>Open in Maps</a>
        </div>
        <?php if ($a['address']): ?><p class="sos-address"><?= e($a['address']) ?></p><?php endif; ?>
      </div>

      <div class="sos-alert-info">
        <a class="sos-call is-client" href="tel:<?= e($a['phone']) ?>">
          <svg class="ico"><use href="img/icons.svg#i-phone"/></svg>
          <span><small>Call the citizen</small><b><?= e($a['phone']) ?></b></span>
        </a>
        <?php if ($a['profile_phone'] && SosController::normalizePhone((string) $a['profile_phone']) !== $a['phone']): ?>
          <small class="muted">Profile phone: <a href="tel:<?= e($a['profile_phone']) ?>"><?= e($a['profile_phone']) ?></a></small>
        <?php endif; ?>

        <?php if ($a['message']): ?><blockquote class="sos-quote">“<?= e($a['message']) ?>”</blockquote><?php endif; ?>
        <?php if ($t): ?>
          <p class="sos-brief"><svg class="ico ico-sm"><use href="img/icons.svg#i-chat"/></svg><span><b><?= $t['source'] === 'AI' ? 'AI brief' : 'Brief' ?>:</b> <?= e($t['brief']) ?></span></p>
        <?php endif; ?>

        <div class="sos-numbers">
          <?php foreach (array_slice($near['order'], 0, 3) as $i => $n): [$nl] = SosController::NUMBERS[$n]; ?>
            <a class="sos-num<?= $i === 0 ? ' is-first' : '' ?>" href="tel:<?= $n ?>"><b><?= $n ?></b><span><?= e($nl) ?></span></a>
          <?php endforeach; ?>
        </div>

        <ul class="sos-near">
          <?php foreach ([['Hospital', 'i-sos', $near['hospitals'][0] ?? null], ['Police', 'i-safe', $near['police'][0] ?? null]] as [$kind, $ico, $p]): if (!$p) continue; ?>
          <li>
            <svg class="ico ico-sm"><use href="img/icons.svg#<?= $ico ?>"/></svg>
            <div class="grow" style="min-width:0">
              <b><?= e($p['n']) ?></b>
              <small><?= e(['clinic' => 'Private clinic', 'guard' => 'Garde nationale'][$p['type']] ?? $kind) ?> · <?= e(SosController::km($p['dist'])) ?> from the citizen · ≈ <?= (int) $p['drive'] ?> min by car</small>
            </div>
            <?php if ($p['tel']): ?><a class="btn btn-ghost btn-sm" href="tel:<?= e($p['tel']) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-phone"/></svg><?= e($p['tel']) ?></a><?php endif; ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(SosController::directionsLink((float) $p['lat'], (float) $p['lon'], $lat, $lon)) ?>" target="_blank" rel="noopener" title="Route from <?= e($p['n']) ?> to the citizen"><svg class="ico ico-sm"><use href="img/icons.svg#i-map"/></svg>Route</a>
          </li>
          <?php endforeach; ?>
        </ul>

        <div class="flex wrap" style="gap:8px;margin-top:auto">
          <?php if (!$a['handler'] || !$mine): ?>
            <?php if (!$a['handler']): ?>
            <form method="POST" action="<?= e(url('sos_take')) ?>">
              <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
              <button class="btn btn-module btn-sm" type="submit"><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>I'm handling it</button>
            </form>
            <?php endif; ?>
          <?php endif; ?>
          <?php if ($sosViewer === 'AGENT'): ?>
            <button type="button" class="btn btn-<?= $mine ? 'module' : 'ghost' ?> btn-sm" data-open="respond-modal" data-respond="<?= (int) $a['reclamation_id'] ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-reply"/></svg>Respond to the citizen</button>
          <?php else: ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin_reclamations', ['q' => '#' . $a['reclamation_id']])) ?>"><svg class="ico ico-sm"><use href="img/icons.svg#i-eye"/></svg>Open reclamation #<?= (int) $a['reclamation_id'] ?></a>
          <?php endif; ?>
          <span class="muted" style="font-size:12.5px;align-self:center"><?= (int) $a['responses'] ?> response(s) · <?= e(ReclamationModel::STATUSES[$a['status']] ?? $a['status']) ?></span>
        </div>
      </div>
    </div>
  </article>
  <?php endforeach; ?>
<?php endif; ?>
</div>
