<?php
/**
 * Point of the map + governorate of a form (events in the back office, citizen proposals). js/geo-picker.js fills
 * latitude / longitude at each click, and proposes the governorate and the place (index.php?action=geo_where).
 * Expects: $old, $fe, $fm (values and errors of the form), $csrfToken
 */
?>
<div class="field<?= $fe('latitude') ?>" style="grid-column:1/-1">
  <label>Position on the map <span class="req">*</span></label>
  <div class="geo-pick" data-geo-picker data-url="<?= e(url('geo_where')) ?>" data-csrf="<?= e($csrfToken) ?>" data-centres="<?= e(json_encode(Geo::CENTRES)) ?>">
    <div class="geo-map" data-geo-map></div>
    <p class="geo-hint" data-geo-hint>Click on the map to place the event. You can drag the marker.</p>
  </div>
  <input type="text" name="latitude" required hidden value="<?= e($old['latitude'] ?? '') ?>"><input type="text" name="longitude" hidden value="<?= e($old['longitude'] ?? '') ?>">
  <span class="err">Click on the map to show where the event takes place</span><?= $fm('latitude') ?>
</div>
<div class="field<?= $fe('governorate') ?>"><label>Governorate <span class="req">*</span></label><select name="governorate" class="select" required><option value="">Choose…</option><?php foreach (AuthController::GOVERNORATES as $g): ?><option value="<?= e($g) ?>" <?= ($old['governorate'] ?? '') === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select><span class="err">Choose a governorate</span><?= $fm('governorate') ?></div>
