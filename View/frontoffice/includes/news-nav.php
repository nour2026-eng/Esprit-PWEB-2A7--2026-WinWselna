<?php /* Sections of Win News (news.php + community.php). Expects $newsTab: 'news' or 'community'. */ ?>
<nav class="nw-nav" aria-label="Win News sections">
  <div class="container">
    <a href="<?= e(url('news')) ?>#tunisia"><i class="nw-dot" style="--d:var(--red)"></i>Tunisia</a>
    <a href="<?= e(url('news')) ?>#world"><i class="nw-dot" style="--d:var(--c-news)"></i>World</a>
    <a href="<?= e(url('news')) ?>#official"><i class="nw-dot" style="--d:var(--gold)"></i>Official articles</a>
    <a href="<?= e(url('community')) ?>" class="nw-nav-cm<?= $newsTab === 'community' ? ' active' : '' ?>"<?= $newsTab === 'community' ? ' aria-current="page"' : '' ?>><svg class="ico ico-sm"><use href="img/icons.svg#i-chat"/></svg>Community</a>
  </div>
</nav>
