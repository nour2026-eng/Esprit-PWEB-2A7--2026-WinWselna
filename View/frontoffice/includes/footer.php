<!-- Footer -->
<footer class="footer">
  <div class="container footer-grid">
    <div>
      <a href="<?= e(url('home')) ?>" class="brand"><span class="logo-disc"><img src="img/logo.svg" alt=""></span><b>WIN WSELNA<i>?</i></b></a>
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
        <li class="flex"><img class="ico ico-sm" src="img/ico/pin.svg" alt="">Esprit School of Engineering, Tunisia</li>
        <li class="flex"><img class="ico ico-sm" src="img/ico/mail.svg" alt="">contact@winwselna.tn</li>
        <li class="flex"><img class="ico ico-sm" src="img/ico/phone.svg" alt="">80 100 100</li>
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
<?php
/* what he says when he appears, once per visit and per page */
$am3Tips = ['home' => 'Aslema! Where do you want to go today?', 'news' => 'I can sum up the news for you in one minute.', 'projects' => 'Ask me where a project is at.', 'reclamations' => 'Something broken in your street? Tell me.', 'transport' => 'Looking for a bus or a metro? Ask me.', 'events' => 'I can find the events near you.', 'jobs' => 'I know which jobs are open today.'];
?>
<!-- js/am3.js brings him to life: he follows the mouse, talks, thinks, blinks -->
<button class="chat-fab" aria-label="Ask 3am Win"><span class="am3"><img src="img/am3.webp" alt=""></span><span>Ask 3am Win</span></button>
<?php if (isset($am3Tips[$page ?? ''])): ?><div class="am3-say" data-page="<?= e($page) ?>" hidden><?= e($am3Tips[$page]) ?></div><?php endif; ?>
<!-- the questions are answered by ChatbotController (index.php?action=chat_ask) with the data of the site -->
<div class="chat-panel" role="dialog" aria-label="3am Win assistant" data-chat-url="<?= e(url('chat_ask')) ?>" data-rate-url="<?= e(url('chat_feedback')) ?>" data-user="<?= (int) ($_SESSION['user_id'] ?? 0) ?>" data-csrf="<?= e($csrfToken ?? '') ?>">
  <div class="chat-head"><span class="am3"><img src="img/am3.webp" alt=""></span><div class="grow"><b>3am Win</b><small>Online · English · Français · العربية</small></div><button class="modal-x chat-reset" type="button" aria-label="New conversation" title="New conversation"><img class="ico" src="img/ico/reply.svg" alt=""></button><button class="modal-x chat-close" aria-label="Close"><svg class="ico"><use href="img/icons.svg#i-close"/></svg></button></div>
  <div class="chat-body" aria-live="polite"><div class="msg bot chat-hello"><span class="ar">عسلامة! وين وصلنا اليوم؟</span>Hello! Ask me about the events near you, your tickets and points, the job offers, projects, bus lines or news — in English, French or Arabic.</div></div>
  <div class="chat-quick"><button type="button" data-chat-near data-q="Which events are near me?"><img class="ico ico-sm" src="img/ico/locate.svg" alt="">Events near me</button><button type="button">Which jobs are open?</button><button type="button">Où en sont les projets ?</button><button type="button">كيفاش نبعث شكاية؟</button></div>
  <form class="chat-form"><input type="text" maxlength="500" placeholder="Ask 3am Win…" aria-label="Message" autocomplete="off"><button type="submit" aria-label="Send"><img class="ico ico-sm" src="img/ico/send.svg" alt=""></button></form>
</div>
