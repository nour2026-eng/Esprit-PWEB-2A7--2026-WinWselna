<?php
/**
 * View/frontoffice/includes/headlines.php — one section of live headlines (news.php): a big one, five beside it, the others below.
 * A click opens the article on the website of the newspaper. data-mt = the title is translated when it is in another language
 * (js/i18n.js writes "Translated from … · Show original" in [data-mt-note]).
 * Expects: $scope ('LOCAL' | 'GLOBAL'), $feed (index.php, route "news"), $filters
 */
$f = $feed[$scope];
$items = $f['items'];
$here = Lang::current();
$hlLink = fn(HeadlineModel $h) => 'href="' . e($h->getUrl()) . '" target="_blank" rel="noopener noreferrer"';
$hlImg = function (HeadlineModel $h, string $class, bool $lazy = true): string {
    $name = e(mb_strtoupper(mb_substr($h->getSourceName(), 0, 1)));
    return '<span class="' . $class . '" data-letter="' . $name . '" translate="no">' . ($h->getImageUrl()
        ? '<img src="' . e($h->getImageUrl()) . '" alt="" referrerpolicy="no-referrer"' . ($lazy ? ' loading="lazy"' : '') . ' data-news-img>' : '') . '</span>';
};
$hlMeta = function (HeadlineModel $h) use ($here): string {
    $out = '<div class="hl-meta"><b translate="no">' . e($h->getSourceName()) . '</b><span>' . e($h->getAge()) . '</span>';
    if ($h->getLang() !== $here) {                          // the article itself is in another language: Google can open it translated
        $out .= '<a class="hl-gt" target="_blank" rel="noopener noreferrer" title="Open the full article translated by Google" href="'
              . e('https://translate.google.com/translate?' . http_build_query(['sl' => $h->getLang(), 'tl' => $here, 'u' => $h->getUrl()])) . '"><svg class="ico"><use href="img/icons.svg#i-globe"/></svg>Read it translated</a>';
    }
    return $out . '</div><div class="mt-note" data-mt-note hidden></div>';
};
$modeUrl = function (string $mode) use ($f, $scope): string {
    $keep = array_filter(['tn' => $_GET['tn'] ?? '', 'world' => $_GET['world'] ?? ''], fn($v) => $v === 'all');
    unset($keep[$f['param']]);
    return url('news', $keep + ($mode === 'all' ? [$f['param'] => 'all'] : [])) . ($scope === 'LOCAL' ? '#tunisia' : '#world');
};
?>
<div class="hl-head">
  <div>
    <span class="kicker"><i class="hl-live" aria-hidden="true"></i><?= $scope === 'LOCAL' ? 'Local news' : 'Global news' ?></span>
    <h2><?= $scope === 'LOCAL' ? 'Tunisia, right now' : 'Around the world' ?></h2>
  </div>
  <?php if ($f['hasMine']): ?>
  <div class="hl-switch" role="group" aria-label="Language of the newspapers">
    <a href="<?= e($modeUrl('mine')) ?>" class="<?= $f['mode'] === 'mine' ? 'active' : '' ?>"<?= $f['mode'] === 'mine' ? ' aria-current="true"' : '' ?>><?= ['en' => 'Newspapers in English', 'fr' => 'Newspapers in French', 'ar' => 'Newspapers in Arabic'][$here] ?></a>
    <a href="<?= e($modeUrl('all')) ?>" class="<?= $f['mode'] === 'all' ? 'active' : '' ?>"<?= $f['mode'] === 'all' ? ' aria-current="true"' : '' ?>>All, translated</a>
  </div>
  <?php elseif ($items): ?>
  <span class="hl-allnote"><svg class="ico ico-sm"><use href="img/icons.svg#i-globe"/></svg>Tunisian newspapers write in Arabic and French: titles are translated for you</span>
  <?php endif; ?>
</div>

<?php if (!$items): ?>
  <div class="empty m-news"><div class="empty-ico"><svg class="ico"><use href="img/icons.svg#i-news"/></svg></div><h3>The newspapers do not answer right now</h3><p>Headlines come back by themselves as soon as the connection does. Reload the page in a few minutes.</p></div>
<?php return; endif; ?>

<?php $lead = $items[0]; $side = array_slice($items, 1, 5); $more = array_slice($items, 6); ?>
<div class="hl-top">
  <article class="hl-lead" data-mt-scope>
    <a <?= $hlLink($lead) ?> class="hl-lead-link">
      <?= $hlImg($lead, 'hl-lead-img', false) ?>
      <h3 data-mt="<?= e($lead->getLang()) ?>" dir="auto"><?= e($lead->getTitle()) ?></h3>
      <?php if ($lead->getExcerpt() !== ''): ?><p data-mt="<?= e($lead->getLang()) ?>" dir="auto"><?= e($lead->getExcerpt()) ?></p><?php endif; ?>
    </a>
    <?= $hlMeta($lead) ?>
  </article>
  <div class="hl-side">
    <?php foreach ($side as $h): ?>
    <article class="hl-row" data-mt-scope>
      <a <?= $hlLink($h) ?> tabindex="-1" aria-hidden="true"><?= $hlImg($h, 'hl-thumb') ?></a>
      <div class="hl-txt"><h3><a <?= $hlLink($h) ?> data-mt="<?= e($h->getLang()) ?>" dir="auto"><?= e($h->getTitle()) ?></a></h3><?= $hlMeta($h) ?></div>
    </article>
    <?php endforeach; ?>
  </div>
</div>
<?php if ($more): ?>
<div class="hl-more" id="more-<?= strtolower($scope) ?>">
  <?php foreach ($more as $i => $h): ?>
  <article class="hl-line" data-mt-scope<?= $i >= 6 ? ' data-hl-extra hidden' : '' ?>><h3><a <?= $hlLink($h) ?> data-mt="<?= e($h->getLang()) ?>" dir="auto"><?= e($h->getTitle()) ?></a></h3><?= $hlMeta($h) ?></article>
  <?php endforeach; ?>
</div>
<?php if (count($more) > 6): ?><button type="button" class="btn btn-ghost hl-show" data-hl-show="more-<?= strtolower($scope) ?>">Show more headlines<svg class="ico ico-sm"><use href="img/icons.svg#i-chevron"/></svg></button><?php endif; ?>
<?php endif; ?>
