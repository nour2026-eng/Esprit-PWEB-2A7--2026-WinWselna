<?php
/**
 * Profile photo block (users.image) — shared by the client space, the agent space and the admin profile.
 * Expects: $user (UserModel), $csrfToken, $errors (array: 'photo' key for the error of the last upload)
 */
$photoErr = $errors['photo'] ?? '';
?>
<div class="photo-block">
  <div class="photo-preview">
    <?= avatar($user->getId(), $user->getImage(), $user->getInitials(), '') ?>
    <img class="photo-new" alt="" hidden>
  </div>
  <div class="grow">
    <h4 style="margin:0 0 4px">Profile photo</h4>
    <p class="muted" style="font-size:13px;margin:0 0 10px">Also used to <b>log in with your face</b>: a recent, clear photo of your face only, facing the camera, in good light. JPG, PNG or WEBP · 2 MB max.</p>
    <form method="POST" action="<?= e(url('profile_photo')) ?>" enctype="multipart/form-data" class="flex wrap" style="gap:8px">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
      <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int) PHOTO_MAX_BYTES ?>">
      <label class="btn btn-ghost btn-sm" style="cursor:pointer"><svg class="ico ico-sm"><use href="img/icons.svg#i-upload"/></svg><span data-photo-label>Choose a photo</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-photo-input hidden></label>
      <button class="btn btn-teal btn-sm" type="submit" data-photo-save disabled><svg class="ico ico-sm"><use href="img/icons.svg#i-check"/></svg><?= $user->hasImage() ? 'Replace my photo' : 'Save my photo' ?></button>
    </form>
    <?php if ($user->hasImage()): ?>
      <form method="POST" action="<?= e(url('profile_photo_delete')) ?>" data-confirm="Your profile photo will be removed and face login will no longer work until you add a new one." data-confirm-title="Remove your photo?" data-confirm-ok="Yes, remove it" style="margin-top:8px">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <button class="btn btn-ghost btn-sm" type="submit" style="color:var(--red)"><svg class="ico ico-sm"><use href="img/icons.svg#i-trash"/></svg>Remove my photo</button>
      </form>
    <?php endif; ?>
    <?php if ($photoErr !== ''): ?><p style="margin:8px 0 0;color:var(--red);font-size:12.5px;font-weight:600"><?= e($photoErr) ?></p><?php endif; ?>
  </div>
</div>
