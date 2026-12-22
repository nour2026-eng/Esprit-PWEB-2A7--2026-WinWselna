<?php
/**
 * View/frontoffice/events-map.php — Win Event: the events on a map (A1.3 – A1.5).
 * The cards are written by the server; js/events-map.js puts a marker for each one, and sorts them by distance
 * ("Near me" with the GPS, or from a governorate). The popup of a marker shows the content of its card.
 * Expects: $events (EventModel[], scheduled, with a position), $user, $myMap, $csrfToken
 */
$typeBadge = ['CONSULTATION' => 'b-violet', 'MEETING' => 'b-info', 'OPENING' => 'b-ok'];
$from = 'events';
$eventTab = 'events_map';
$page = 'events'; $title = 'Events map';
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

<section class="page-head m-event">
  <div class="container">
    <div class="ph-box">
      <div>
        <div class="crumbs"><a href="<?= e(url('home')) ?>">Home</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><a href="<?= e(url('events')) ?>">Win Event</a><svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg><span>Map</span></div>
        <h1>What is happening near you?</h1>
        <p>Every upcoming consultation, meeting and opening, on the map. Share your position or choose a governorate to see the closest ones first.</p>
      </div>
      <span class="ph-ico"><svg class="ico"><use href="img/icons.svg#i-map"/></svg></span>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/event-nav.php'; ?>

<section class="container m-event ev-page">
  <?php require __DIR__ . '/includes/flash.php'; ?>

  <div class="evm-tools" data-evm-tools>
    <button class="btn btn-primary" type="button" data-near><svg class="ico ico-sm"><use href="img/icons.svg#i-locate"/></svg>Near me</button>
    <select class="select" data-gov aria-label="Governorate">
      <option value="">All governorates</option>
      <?php foreach (Geo::CENTRES as $g => [$lat, $lon]): ?><option value="<?= e($g) ?>" data-lat="<?= $lat ?>" data-lon="<?= $lon ?>"><?= e($g) ?></option><?php endforeach; ?>
    </select>
    <div class="evm-radius" role="group" aria-label="Distance" data-radius hidden>
      <?php foreach ([5, 10, 25, 50] as $km): ?><button class="chip<?= $km === 25 ? ' active' : '' ?>" type="button" data-km="<?= $km ?>" aria-pressed="<?= $km === 25 ? 'true' : 'false' ?>"><?= $km ?> km</button><?php endforeach; ?>
    </div>
    <button class="link-btn" type="button" data-evm-reset hidden>Show everything</button>
    <p class="muted" data-evm-count aria-live="polite"><?= count($events) ?> events</p>
  </div>

  <div class="evm">
    <div class="card evm-map-card">
      <div class="evm-map" data-evm-map role="application" aria-label="Map of the events"></div>
      <div class="tm-legend">
        <span><i class="evm-key s-free"></i>Places free</span><span><i class="evm-key s-full"></i>Full, waiting list</span><span><i class="evm-key s-closed"></i>Registrations closed</span>
      </div>
    </div>
    <div class="evm-list" data-evm-list>
      <?php foreach ($events as $ev): $myReg = $myMap[$ev->getId()] ?? null; ?>
      <article class="card evm-card" data-ev="<?= $ev->getId() ?>" data-lat="<?= $ev->getLatitude() ?>" data-lon="<?= $ev->getLongitude() ?>" data-state="<?= $ev->mapState() ?>" data-governorate="<?= e($ev->getGovernorate()) ?>" data-icon="<?= $ev->weatherIcon() ?>">
        <div class="evm-body">
          <div class="flex wrap" style="gap:6px">
            <span class="badge <?= $typeBadge[$ev->getType()] ?? 'b-gray' ?>"><?= e(EventModel::TYPES[$ev->getType()] ?? $ev->getType()) ?></span>
            <span class="evm-km" data-distance hidden></span>
            <?php if ($ev->getWeather()): ?><span class="evm-weather<?= $ev->isWeatherRisk() ? ' is-risk' : '' ?>" title="<?= e($ev->weatherText()) ?>"><?= $ev->weatherIcon() ?> <?= $ev->getWeather()['temp'] ?> °C</span><?php endif; ?>
          </div>
          <h3><a href="<?= e(url('event', ['id' => $ev->getId()])) ?>"><bdi data-mt><?= e($ev->getTitle()) ?></bdi></a></h3>
          <p class="muted"><?= e(date('D d M Y · H:i', $ev->startsAt())) ?><br><span translate="no"><?= e($ev->getPlace()) ?></span></p>
          <p class="evm-left"><?= $ev->isFull() ? 'Full, waiting list' : $ev->placesLeft() . ' places left' ?></p>
          <?php require __DIR__ . '/event-action.php'; ?>
        </div>
        <button class="act evm-go" type="button" data-show title="Show on the map" aria-label="Show on the map"><svg class="ico ico-sm"><use href="img/icons.svg#i-pin"/></svg></button>
      </article>
      <?php endforeach; ?>
      <div class="empty" data-evm-empty <?= $events ? 'hidden' : '' ?>><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-map"/></svg></div>
        <h3><?= $events ? 'No event in this area' : 'No event scheduled yet' ?></h3>
        <p>Try a bigger distance, or propose an event for your neighbourhood.</p>
        <a class="btn btn-primary btn-sm" href="<?= e(url('proposals')) ?>#propose">Propose an event</a></div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
<?php require __DIR__ . '/includes/scripts.php'; ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="js/events-map.js?v=<?= filemtime(__DIR__ . '/../js/events-map.js') ?>"></script>
</body>
</html>
