<?php
/**
 * View/frontoffice/sos.php — Win Safe advanced feature: SOS.
 *  - everyone (visitors too): the GPS finds where you are → the closest hospitals and police / Garde nationale posts
 *    (distance, phone, route) and the national emergency number to call, in the order that fits the emergency
 *  - CLIENT: "Alert the agents" → every administrator and municipal agent is notified with the exact position,
 *    the address and the phone to call back; the position keeps updating while this page is open; the AI reads the
 *    citizen's words and gives the first steps; he sees who handles the alert and can say "I'm safe"
 * Numbers are fixed by the server (SosController::NUMBERS), never written by the AI.
 * Expects: $csrfToken, $sosRole, $sosUser (UserModel|null), $sosActive (array|null), $sosStatus (array|null)
 */
$page = 'reclamations'; $title = 'SOS · Win Safe';
$isClient = $sosRole === 'CLIENT';
$phone = $sosActive['phone'] ?? ($sosUser ? SosController::normalizePhone($sosUser->getPhone()) : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/includes/head.php'; ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
</head>
<body class="front">
<?php require __DIR__ . '/includes/spinner.php'; ?>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<section class="page-head m-safe">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('reclamations')) ?>">Win Safe</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>SOS</span></div>
        <h1>Need help now?</h1>
        <p>We find where you are, the closest hospital and police station, and the number to call.<?= $isClient ? ' One tap also alerts the municipal agents with your exact position.' : '' ?></p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-sos"/></svg></span>
    </div>
  </div>
</section>

<section class="container m-safe" style="padding-bottom:60px"
         data-sos
         data-csrf="<?= e($csrfToken) ?>"
         data-nearby-url="<?= e(url('sos_nearby')) ?>"
         data-send-url="<?= e(url('sos_send')) ?>"
         data-update-url="<?= e(url('sos_update')) ?>"
         data-enrich-url="<?= e(url('sos_enrich')) ?>"
         data-safe-url="<?= e(url('sos_safe')) ?>"
         data-client="<?= $isClient ? '1' : '' ?>"
         data-status="<?= e($sosStatus ? json_encode($sosStatus, JSON_UNESCAPED_UNICODE) : '') ?>"
         data-numbers="<?= e(json_encode(array_map(fn($v) => $v[0], SosController::NUMBERS), JSON_UNESCAPED_UNICODE)) ?>">
  <?php require __DIR__ . '/includes/flash.php'; ?>

  <!-- the national numbers: always visible, they work without GPS, account or internet -->
  <div class="sos-hotlines" role="list" aria-label="Emergency numbers in Tunisia">
    <?php foreach (SosController::NUMBERS as $n => [$nl, $nd, $ni]): ?>
    <a class="sos-hotline" href="tel:<?= $n ?>" role="listitem" data-num="<?= $n ?>">
      <b><?= $n ?></b>
      <span><strong><?= e($nl) ?></strong><small><?= e($nd) ?></small></span>
      <svg class="ico"><use href="img/icons.svg#i-phone"/></svg>
    </a>
    <?php endforeach; ?>
  </div>
  <p class="muted sos-note">Free calls from any phone, 24 h a day. In a life-threatening situation, call first: the alert to the agents comes in addition, it does not replace the emergency services.</p>

  <div class="with-aside sos-layout">
    <!-- ===== Where you are + nearest help ===== -->
    <div style="min-width:0">
      <div class="card sos-map-card">
        <div class="sos-map is-big" data-map role="img" aria-label="Map: your position and the nearest hospitals and police stations"></div>
        <div class="sos-map-state" data-map-state>
          <svg class="ico"><use href="img/icons.svg#i-locate"/></svg>
          <b>Finding where you are…</b>
          <small>Allow the location when your browser asks.</small>
        </div>
      </div>
      <div class="sos-where" data-where aria-live="polite">
        <span class="muted">Your position will appear here.</span>
      </div>
      <div class="alert alert-warn" data-rough hidden><svg class="ico"><use href="img/icons.svg#i-locate"/></svg><span data-rough-text></span></div>

      <div class="grid-2 sos-near-grid">
        <div class="card card-pad">
          <h3 class="sos-h3"><svg class="ico ico-sm"><use href="img/icons.svg#i-sos"/></svg>Closest hospitals</h3>
          <div data-list="hospitals"><p class="muted" style="margin:0;font-size:14px">Waiting for your position…</p></div>
        </div>
        <div class="card card-pad">
          <h3 class="sos-h3"><svg class="ico ico-sm"><use href="img/icons.svg#i-safe"/></svg>Closest police stations</h3>
          <div data-list="police"><p class="muted" style="margin:0;font-size:14px">Waiting for your position…</p></div>
        </div>
      </div>
      <p class="muted" style="font-size:12.5px;margin:10px 2px 0">Distances in a straight line, times by car estimated. Places and phones from OpenStreetMap contributors: when no phone is listed, call the national number.</p>
    </div>

    <!-- ===== Alert the agents (CLIENT) ===== -->
    <aside class="aside-sticky" style="min-width:0">
      <div class="card card-pad sos-call-first" data-call-first hidden>
        <small class="muted" style="font-weight:600">Call first</small>
        <a class="sos-big-call" href="tel:190" data-call-first-link><b data-call-first-num>190</b><span data-call-first-label>SAMU · ambulance</span><svg class="ico"><use href="img/icons.svg#i-phone"/></svg></a>
      </div>

      <?php if (!$isClient): ?>
      <div class="card card-pad">
        <div class="empty m-safe" style="padding:18px 6px">
          <div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-bell"/></svg></div>
          <?php if (!$sosRole): ?>
            <h3>Alert the municipal agents</h3>
            <p>Log in with your citizen account to send your exact position and phone to the agents, who check on you and send help to where you are.</p>
            <a class="btn btn-module btn-sm" href="<?= e(url('login')) ?>">Log in<svg class="ico ico-sm"><use href="img/icons.svg#i-arrow"/></svg></a>
          <?php else: ?>
            <h3>Alerts are sent by citizens</h3>
            <p>You receive them in <?= $sosRole === 'ADMIN' ? 'the back office (Reclamations)' : 'your agent space (Reclamations)' ?>, with the bell at the top of the page.</p>
            <a class="btn btn-module btn-sm" href="<?= e(url($sosRole === 'ADMIN' ? 'admin_reclamations' : 'agent')) ?><?= $sosRole === 'AGENT' ? '#t-reclamations' : '' ?>">See the alerts<svg class="ico ico-sm"><use href="img/icons.svg#i-arrow"/></svg></a>
          <?php endif; ?>
        </div>
      </div>
      <?php else: ?>
      <!-- the form (hidden while an alert is running) -->
      <form class="card card-pad sos-form" data-sos-form novalidate<?= $sosActive ? ' hidden' : '' ?>>
        <h2 style="font-size:20px;margin:0 0 4px">Alert the agents</h2>
        <p class="muted" style="font-size:13.5px;margin:0 0 14px">Every administrator and municipal agent gets your position, your phone and your message right away.</p>
        <div class="alert alert-error" data-form-error hidden><svg class="ico"><use href="img/icons.svg#i-close"/></svg><span></span></div>
        <fieldset class="field sos-cats">
          <legend>What is happening? <span class="req">*</span></legend>
          <?php foreach (SosController::CATEGORIES as $k => [$cl, $ci]): ?>
          <label class="sos-cat"><input type="radio" name="category" value="<?= $k ?>" required><span><svg class="ico"><use href="img/icons.svg#<?= $ci ?>"/></svg><?= e($cl) ?></span></label>
          <?php endforeach; ?>
          <span class="err-srv" data-err="category" hidden></span>
        </fieldset>
        <div class="field">
          <label for="sos-msg">In a few words <small class="muted">(optional · any language)</small></label>
          <textarea class="textarea" id="sos-msg" name="message" rows="3" maxlength="<?= SosController::MSG_MAX ?>" placeholder="e.g. My father fell and is not answering · 3 people hurt in a car accident"></textarea>
          <span class="err-srv" data-err="message" hidden></span>
        </div>
        <div class="field">
          <label for="sos-phone">Phone to call you back <span class="req">*</span></label>
          <input class="input" id="sos-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" required value="<?= e($phone) ?>" placeholder="e.g. 22 123 456">
          <span class="err-srv" data-err="phone" hidden></span>
        </div>
        <span class="err-srv" data-err="position" hidden></span>
        <button class="btn sos-send" type="submit" data-send disabled>
          <svg class="ico"><use href="img/icons.svg#i-sos"/></svg><span data-send-label>Waiting for your position…</span>
        </button>
        <small class="muted" style="display:block;margin-top:8px;font-size:12px">Your position is shared only with the municipal staff, and only for this alert. The AI reads your message only (no name, phone or position) to suggest first steps.</small>
      </form>

      <!-- the running alert -->
      <div class="card card-pad sos-live" data-sos-live hidden>
        <div class="sos-live-head">
          <span class="sos-pulse" aria-hidden="true"></span>
          <div class="grow"><h2 data-live-title>Alert sent</h2><small class="muted" data-live-sub></small></div>
        </div>
        <ol class="sos-steps-status" data-live-track>
          <li data-track="sent"><b>Alert sent</b><small data-track-sent></small></li>
          <li data-track="handled"><b>An agent is on it</b><small data-track-handled>Waiting for an agent…</small></li>
          <li data-track="done"><b>Closed</b><small data-track-done>When the agents close it</small></li>
        </ol>
        <p class="sos-sharing" data-sharing><svg class="ico ico-sm"><use href="img/icons.svg#i-locate"/></svg><span>Sharing your live position · keep this page open</span></p>
        <div class="sos-ai" data-ai>
          <h3 class="sos-h3"><svg class="ico ico-sm"><use href="img/icons.svg#i-chat"/></svg><span data-ai-title>First steps</span></h3>
          <ol class="sos-tips" data-tips><li class="muted">Preparing advice for your situation…</li></ol>
        </div>
        <div data-responses></div>
        <div class="flex wrap" style="gap:8px;margin-top:14px">
          <button class="btn btn-teal btn-sm" type="button" data-safe-btn><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg>I'm safe now</button>
          <button class="btn btn-ghost btn-sm" type="button" data-edit-btn><svg class="ico ico-sm"><use href="img/icons.svg#i-edit"/></svg>Add details</button>
        </div>
      </div>
      <?php endif; ?>
    </aside>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="js/sos.js?v=<?= filemtime(__DIR__ . '/../js/sos.js') ?>"></script>
</body>
</html>
