<?php
/**
 * View/frontoffice/transport-map.php — Win Transport advanced feature: LIVE MAP of the metro, TGM and trains (everyone).
 *  - stations and lines of Tunisia from OpenStreetMap (TransitMapController, JSON loaded by js/transit-map.js)
 *  - vehicles moving on the lines with their speed, simulated from the timetable (frequency + status of transport_lines)
 *  - "Near you": the closest stations highlighted from the GPS position of the visitor
 *  - a station → its next arrivals (speed and distance of the vehicle coming) · "Plan a trip" between two stations
 * Map library: Leaflet 1.9.4 (unpkg, pinned + integrity hash), tiles © OpenStreetMap contributors (tile.openstreetmap.org).
 * Expects: $csrfToken, $isClient
 */
$page = 'transport'; $title = 'Live map · Win Transport';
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

<section class="page-head m-transport">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('transport')) ?>">Win Transport</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Live map</span></div>
        <h1>Where's my metro?</h1>
        <p>Metro, TGM and train stations of Tunisia, the vehicles on their way with their speed, and the stations closest to you.</p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-map"/></svg></span>
    </div>
  </div>
</section>

<section class="container m-transport" style="padding-bottom:60px"
         data-transit-map
         data-url="<?= e(url('transport_network')) ?>"
         data-refresh-url="<?= e(url('transport_network_refresh')) ?>"
         data-csrf="<?= e($csrfToken) ?>"
         data-buy-url="<?= e(url('transport')) ?>"
         data-client="<?= $isClient ? '1' : '' ?>">
  <?php require __DIR__ . '/includes/flash.php'; ?>

  <!-- modes shown on the map + locate me -->
  <div class="toolbar">
    <div class="chips" role="group" aria-label="Modes shown on the map">
      <button class="chip active" type="button" data-mode="metro" aria-pressed="true"><span class="tm-dot" style="--c:#2F6FDB"></span>Metro</button>
      <button class="chip active" type="button" data-mode="tgm" aria-pressed="true"><span class="tm-dot" style="--c:#0F9488"></span>TGM</button>
      <button class="chip active" type="button" data-mode="rfr" aria-pressed="true"><span class="tm-dot" style="--c:#0B7285"></span>RFR</button>
      <button class="chip active" type="button" data-mode="train" aria-pressed="true"><span class="tm-dot" style="--c:#0B2545"></span>Trains</button>
    </div>
    <div class="flex wrap" style="gap:12px">
      <span class="muted tm-clock"><svg class="ico ico-sm"><use href="img/icons.svg#i-clock"/></svg><span data-clock>--:--</span> Tunis time</span>
      <button class="btn btn-module btn-sm" type="button" data-locate><svg class="ico ico-sm"><use href="img/icons.svg#i-locate"/></svg>Locate me</button>
    </div>
  </div>

  <div class="with-aside">
    <div>
      <div class="card tm-map-card">
        <div class="tm-map" id="transit-map" role="application" aria-label="Map of the stations and vehicles"></div>
        <div class="empty tm-map-state" data-map-state>
          <div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-map"/></svg></div>
          <h3>Loading the map…</h3>
          <p>Stations, lines and vehicles are on their way.</p>
        </div>
        <div class="tm-legend" data-legend aria-label="Lines"></div>
      </div>
      <p class="muted tm-note">
        <svg class="ico ico-sm"><use href="img/icons.svg#i-eye"/></svg>
        <span>Stations and lines: © OpenStreetMap contributors. Vehicle positions, speeds and arrival times are <b>estimated</b>
        from the timetable of each line (frequency and status set by the municipality); Transtu and SNCFT publish no live position.</span>
      </p>
    </div>

    <aside class="aside-sticky">
      <!-- Near you (GPS) -->
      <div class="card card-pad">
        <div class="flex between" style="margin-bottom:8px"><h3 style="font-size:17px;margin:0">Near you</h3><span class="badge b-module" data-near-badge hidden>GPS</span></div>
        <div data-near>
          <p class="muted" style="font-size:13.5px;margin:0 0 12px">Allow your location to highlight the stations closest to you on the map.</p>
          <button class="btn btn-ghost btn-sm" type="button" data-locate><svg class="ico ico-sm"><use href="img/icons.svg#i-locate"/></svg>Use my location</button>
        </div>
      </div>

      <!-- Selected station: next arrivals -->
      <div class="card card-pad" data-station-card hidden>
        <div class="flex between" style="gap:8px;align-items:flex-start">
          <div><span class="kicker">Station</span><h3 style="font-size:17px;margin:2px 0 0" data-station-name></h3></div>
          <button class="modal-x" type="button" data-station-close aria-label="Close the station"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button>
        </div>
        <div class="flex wrap" style="gap:6px;margin:10px 0 4px" data-station-lines></div>
        <div data-station-arrivals aria-live="polite"></div>
        <div class="flex wrap" style="gap:8px;margin-top:12px">
          <button class="btn btn-ghost btn-sm" type="button" data-plan-set="from">Leave from here</button>
          <button class="btn btn-ghost btn-sm" type="button" data-plan-set="to">Go here</button>
        </div>
      </div>

      <!-- Plan a trip -->
      <div class="card card-pad">
        <h3 style="font-size:17px;margin:0 0 12px">Plan a trip</h3>
        <form data-plan novalidate>
          <div class="field"><label for="plan-from">From</label><select class="select" id="plan-from" name="from"><option value="">Choose a station</option></select></div>
          <div class="field"><label for="plan-to">To</label><select class="select" id="plan-to" name="to"><option value="">Choose a station</option></select></div>
          <button class="btn btn-ghost btn-sm" type="button" data-plan-swap><svg class="ico ico-sm"><use href="img/icons.svg#i-up"/></svg>Swap</button>
        </form>
        <div data-plan-results aria-live="polite" style="margin-top:10px"></div>
      </div>
    </aside>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="js/transit-map.js?v=<?= filemtime(__DIR__ . '/../js/transit-map.js') ?>"></script>
</body>
</html>
