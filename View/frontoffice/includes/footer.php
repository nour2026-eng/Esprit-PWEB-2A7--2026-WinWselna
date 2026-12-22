<!-- Footer -->
<footer class="footer">
  <div class="container footer-grid">
    <div>
      <a href="<?= e(url('home')) ?>" class="brand"><img src="img/logo-white.svg" alt=""><b>WIN WSELNA<i>?</i></b></a>
      <p class="ar">الدولة في جيبك</p>
      <p>One account for six public services: news, projects, reclamations, transport, events and local jobs. Built by team Aura Nova.</p>
    </div>
    <div>
      <h4>Modules</h4>
      <ul>
        <li><a href="<?= e(url('news')) ?>">Win News</a></li>
        <li><a href="<?= e(url('community')) ?>">Community</a></li>
        <li><a href="<?= e(url('projects')) ?>">Win Projects</a></li>
        <li><a href="<?= e(url('reclamations')) ?>">Win Safe</a></li>
        <li><a href="<?= e(url('transport')) ?>">Win Transport</a></li>
        <li><a href="<?= e(url('events')) ?>">Win Event</a></li>
        <li><a href="<?= e(url('jobs')) ?>">Win Jobs</a></li>
      </ul>
    </div>
    <div>
      <h4>My account</h4>
      <ul>
        <?php if (AuthController::isAuthenticated()): ?>
          <?php $ftRole = AuthController::currentRole(); ?>
          <li><a href="<?= e(url(AuthController::homeFor($ftRole) === 'home' ? 'account' : AuthController::homeFor($ftRole))) ?>"><?= ['ADMIN' => 'Dashboard', 'AGENT' => 'Agent space'][$ftRole] ?? 'My space' ?></a></li>
          <li><a href="<?= e(url('logout')) ?>">Log out</a></li>
        <?php else: ?>
          <li><a href="<?= e(url('login')) ?>">Log in</a></li>
          <li><a href="<?= e(url('register')) ?>">Create an account</a></li>
        <?php endif; ?>
      </ul>
    </div>
    <div>
      <h4>Contact</h4>
      <ul>
        <li class="flex"><svg class="ico ico-sm"><use href="img/icons.svg#i-pin"/></svg>Esprit School of Engineering, Tunisia</li>
        <li class="flex"><svg class="ico ico-sm"><use href="img/icons.svg#i-mail"/></svg>contact@winwselna.tn</li>
        <li class="flex"><svg class="ico ico-sm"><use href="img/icons.svg#i-phone"/></svg>80 100 100</li>
      </ul>
    </div>
  </div>
  <div class="container footer-bottom">
    <span>© <?= date('Y') ?> Win Wselna? · Team Aura Nova · Esprit School of Engineering</span>
    <span>Web Technologies Project 2A · 2026–2027</span>
  </div>
</footer>

<!-- Back to top -->
<button class="to-top" aria-label="Back to top"><svg class="ico"><use href="img/icons.svg#i-up"/></svg></button>

<!-- 3am Win assistant -->
<button class="chat-fab" aria-label="Ask 3am Win"><img src="img/mascot.webp" alt="">Ask 3am Win</button>
<!-- the questions are answered by ChatbotController (index.php?action=chat_ask) with the data of the site -->
<div class="chat-panel" role="dialog" aria-label="3am Win assistant" data-chat-url="<?= e(url('chat_ask')) ?>" data-rate-url="<?= e(url('chat_feedback')) ?>" data-user="<?= (int) ($_SESSION['user_id'] ?? 0) ?>" data-csrf="<?= e($csrfToken ?? '') ?>">
  <div class="chat-head"><img src="img/mascot.webp" alt=""><div class="grow"><b>3am Win</b><small>Online · English · Français · العربية</small></div><button class="modal-x chat-reset" type="button" aria-label="New conversation" title="New conversation"><svg class="ico"><use href="img/icons.svg#i-reply"/></svg></button><button class="modal-x chat-close" aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
  <div class="chat-body" aria-live="polite"><div class="msg bot chat-hello"><span class="ar">عسلامة! وين وصلنا اليوم؟</span>Hello! Ask me about the events near you, your tickets and points, the job offers, projects, bus lines or news — in English, French or Arabic.</div></div>
  <div class="chat-quick"><button type="button" data-chat-near data-q="Which events are near me?"><svg class="ico ico-sm"><use href="img/icons.svg#i-locate"/></svg>Events near me</button><button type="button">Which jobs are open?</button><button type="button">Où en sont les projets ?</button><button type="button">كيفاش نبعث شكاية؟</button></div>
  <form class="chat-form"><input type="text" maxlength="500" placeholder="Ask 3am Win…" aria-label="Message" autocomplete="off"><button type="submit" aria-label="Send"><svg class="ico ico-sm"><use href="img/icons.svg#i-send"/></svg></button></form>
</div>
