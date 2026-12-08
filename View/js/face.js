/* =========================================================
   Win Wselna? — face login (View/frontoffice/face-login.php)
   Opens the camera, takes ONE photo into a hidden field, and lets the form send it to PHP.
   The comparison with the profile photo is done on the SERVER (Face++), never in the browser.
   ========================================================= */
(() => {
  const { $, toast, validateForm } = WW;
  const form = $('#face-form'); if (!form) return;
  const cam = $('[data-face-cam]', form), video = $('video', cam), shot = $('img', cam), guide = $('.face-guide', cam), off = $('.face-off', cam);
  const canvas = $('canvas', form), field = form.elements['image'];
  const bStart = $('[data-face-start]', form), bShot = $('[data-face-shot]', form), bRetake = $('[data-face-retake]', form), bSubmit = $('[data-face-submit]', form);
  const ready = !bSubmit.hasAttribute('aria-disabled');
  let stream = null;

  const stop = () => { if (stream) { stream.getTracks().forEach(t => t.stop()); stream = null; } };
  const show = (live) => { video.hidden = !live; guide.hidden = !live; shot.hidden = live; off.hidden = true; };

  async function start() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { toast('Your browser cannot open the camera. Use a recent Chrome, Edge or Firefox.', 'bad'); return; }
    try {
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 960 }, height: { ideal: 720 } }, audio: false });
      video.srcObject = stream; await video.play();
      show(true); field.value = ''; bSubmit.disabled = true;
      bStart.hidden = true; bShot.hidden = false; bRetake.hidden = true;
    } catch (e) {
      toast(e.name === 'NotAllowedError' ? 'Camera access was refused. Allow it in the address bar and try again.' : 'No camera could be opened.', 'bad');
    }
  }

  function take() {
    const w = video.videoWidth, h = video.videoHeight; if (!w) return;
    const scale = Math.min(1, 960 / w);                       // keep the photo small (Face++ max 2 MB)
    canvas.width = Math.round(w * scale); canvas.height = Math.round(h * scale);
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
    const data = canvas.toDataURL('image/jpeg', 0.9);
    field.value = data; shot.src = data;
    stop(); show(false);
    bShot.hidden = true; bRetake.hidden = false; bSubmit.disabled = !ready;
  }

  bStart.addEventListener('click', start);
  bShot.addEventListener('click', take);
  bRetake.addEventListener('click', start);
  window.addEventListener('pagehide', stop);

  form.addEventListener('submit', e => {
    e.preventDefault(); e.stopPropagation();                  // this page handles its own submit
    if (!validateForm(form)) { toast('Please check the highlighted fields', 'bad'); return; }                         // email checked by the shared validation
    if (!field.value) { toast('Take a photo with the camera first.', 'bad'); return; }
    bSubmit.disabled = true; bSubmit.textContent = 'Checking your face…';
    form.submit();
  });
})();
