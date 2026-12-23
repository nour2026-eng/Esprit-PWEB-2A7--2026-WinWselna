/* =========================================================
   Win Wselna? — 3am Win, alive (website and back office)
   One picture (img/am3.webp) bent by a shader: the head turns, the eyes follow the pointer, he blinks, talks,
   raises his eyebrows, looks at his phone. The puppet is drawn ONCE per frame and copied in every <span class="am3"> on the screen,
   so ten of them cost the same as one. Without WebGL, or when animations are stopped, the picture simply stays.
   Moods come from the page:  dispatchEvent(new CustomEvent('ww:am3', { detail: { do: 'talk', ms: 2500 } }))
     talk · think · happy · sad · wave · look (el) · hop
   ========================================================= */
(() => {
  const root = document.documentElement, spots = [...document.querySelectorAll('.am3')];
  if (!spots.length || root.classList.contains('calm')) return;
  const cv = document.createElement('canvas'), gl = cv.getContext('webgl', { alpha: true, premultipliedAlpha: true, preserveDrawingBuffer: true });
  if (!gl) return;

  /* ---------- the drawing: every pixel looks for the place of the picture it comes from.
     Unit: the picture is 700 × 890, the stage is 820 × 970 (room to move) */
  const VS = 'attribute vec2 p;varying vec2 v;void main(){v=vec2(p.x*.5+.5,.5-p.y*.5);gl_Position=vec4(p,0.,1.);}';
  const FS = `precision highp float;varying vec2 v;uniform sampler2D T;
uniform vec4 uHead;/* yaw pitch roll brow */uniform vec4 uEye;/* x y lid wink */uniform vec4 uBody;/* lean breath hop stretch */uniform vec4 uArm;/* phone tap glow mouth */uniform vec3 uSoft;/* tassel moustache smile */
vec2 rot(vec2 p,vec2 c,float a){float s=sin(a),k=cos(a);p-=c;return vec2(k*p.x-s*p.y,s*p.x+k*p.y)+c;}
float g(vec2 p,vec2 c,vec2 r){vec2 d=(p-c)/r;return exp(-dot(d,d));}
vec4 tex(vec2 q){vec2 u=q/vec2(700.,890.);if(u.x<0.||u.y<0.||u.x>1.||u.y>1.)return vec4(0.);vec4 c=texture2D(T,u);return c;}
void main(){
  vec2 p=v*vec2(820.,970.)-vec2(60.,80.);
  p.y+=uBody.z;p.y=890.+(p.y-890.)/(1.+uBody.y+uBody.w);p.x=390.+(p.x-390.)/(1.-uBody.w*.6);
  p=rot(p,vec2(400.,1100.),-uBody.x);
  p.x-=uHead.x*9.*sqrt(max(0.,1.-pow((p.x-390.)/330.,2.)))*smoothstep(430.,620.,p.y);
  /* arm with the phone, hand that points */
  float a=smoothstep(222.,150.,p.x)*smoothstep(812.,690.,p.y)*smoothstep(350.,400.,p.y+max(0.,190.-p.x));
  p=mix(p,rot(p,vec2(165.,800.),-uArm.x),a);
  p-=vec2(-uArm.y*.5,uArm.y)*g(p,vec2(325.,655.),vec2(115.,62.));
  /* head: roll around the neck, then turn as a ball */
  float h=smoothstep(530.,425.,p.y)*smoothstep(172.,214.,p.x+max(0.,370.-p.y));
  p=mix(p,rot(p,vec2(395.,490.),-uHead.z),h);
  vec2 e=(p-vec2(385.,275.))/vec2(205.,275.);float z=sqrt(max(0.,1.-dot(e,e)));
  float nose=g(p,vec2(338.,335.),vec2(55.,60.));
  p-=vec2(uHead.x*17.,uHead.y*13.)*(z+nose*.55)*h;
  p.x-=uSoft.x*smoothstep(478.,505.,p.x)*smoothstep(30.,210.,p.y)*smoothstep(235.,205.,p.y);
  /* eyebrows, moustache, cheeks */
  p.y+=uHead.w*(g(p,vec2(262.,232.),vec2(46.,20.))+g(p,vec2(400.,214.),vec2(54.,20.)));
  p.y+=uSoft.y*(g(p,vec2(248.,385.),vec2(34.,34.))+g(p,vec2(452.,360.),vec2(34.,34.)));
  /* mouth: the chin goes down, the inside opens */
  float m=uArm.w*smoothstep(100.,30.,abs(p.x-355.))*smoothstep(545.,430.,p.y);
  if(p.y>405.)p.y=p.y<413.+m?405.+(p.y-405.)*8./(8.+m):p.y-m;
  /* eyes */
  vec2 c1=vec2(278.,296.),c2=vec2(401.,281.),r1=vec2(27.,20.),r2=vec2(29.,21.);
  vec2 c=p.x<340.?c1:c2,r=p.x<340.?r1:r2;float d=length((p-c)/r),lid=p.x<340.?uEye.z:max(uEye.z,uEye.w);
  vec4 col=tex(p-uEye.xy*smoothstep(1.,.3,d));
  float bend=(p.x-c.x)/r.x;float up=c.y-r.y*1.25+lid*r.y*2.25-bend*bend*4.*(1.-lid)+bend*bend*-3.*lid;
  float k=smoothstep(1.16,1.04,d);
  if(lid>.02&&k>0.){vec4 s=vec4((tex(vec2(300.,186.)).rgb+tex(vec2(345.,182.)).rgb+tex(vec2(390.,184.)).rgb)/3.,1.);float ly=(p.y-c.y)/r.y;s.rgb*=.80+.20*(1.-bend*bend)*(1.-ly*ly*.55);s.rgb=mix(s.rgb,s.rgb*vec3(1.,.88,.84),smoothstep(-.2,1.,ly));
    float on=smoothstep(up+1.2,up-1.2,p.y);col=mix(col,s,on*k);col.rgb*=1.-.62*k*smoothstep(3.6,.4,abs(p.y-up))*smoothstep(1.05,.9,abs(bend));}
  /* light of the phone, light of the room */
  vec2 f=rot(p,vec2(86.,500.),.16)-vec2(86.,500.);float scr=smoothstep(3.,-3.,max(abs(f.x)-34.,abs(f.y)-98.));
  col.rgb+=col.a*uArm.z*(scr*vec3(.10,.12,.16)+.16*g(p,vec2(240.,400.),vec2(130.,150.))*vec3(.6,.75,1.));
  col.rgb*=1.+uHead.x*(p.x-380.)*.00035;
  gl_FragColor=vec4(col.rgb*1.,col.a);
}`;
  const prog = gl.createProgram();
  for (const [t, s] of [[gl.VERTEX_SHADER, VS], [gl.FRAGMENT_SHADER, FS]]) { const o = gl.createShader(t); gl.shaderSource(o, s); gl.compileShader(o); if (!gl.getShaderParameter(o, gl.COMPILE_STATUS)) { console.warn('am3:', gl.getShaderInfoLog(o)); return; } gl.attachShader(prog, o); }
  gl.linkProgram(prog); if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) return; gl.useProgram(prog);
  gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer()); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
  gl.enableVertexAttribArray(0); gl.bindAttribLocation(prog, 0, 'p'); const loc = gl.getAttribLocation(prog, 'p'); gl.enableVertexAttribArray(loc); gl.vertexAttribPointer(loc, 2, gl.FLOAT, false, 0, 0);
  const U = {}; ['uHead', 'uEye', 'uBody', 'uArm', 'uSoft'].forEach(k => { U[k] = gl.getUniformLocation(prog, k); });

  /* ---------- the character: targets, reached by springs */
  const S = {}; ['yaw', 'pitch', 'roll', 'brow', 'gx', 'gy', 'lean', 'hop', 'squash', 'phone', 'tap', 'glow', 'mouth', 'tassel', 'mous'].forEach(k => { S[k] = { x: 0, v: 0, to: 0, k: 90, d: 14 }; });
  Object.assign(S.gx, { k: 320, d: 30 }); Object.assign(S.gy, { k: 320, d: 30 }); Object.assign(S.mouth, { k: 520, d: 34 }); Object.assign(S.tassel, { k: 60, d: 4 }); Object.assign(S.hop, { k: 170, d: 11 }); Object.assign(S.squash, { k: 260, d: 11 });
  const M = { x: innerWidth / 2, y: innerHeight / 2, at: -9e9 }, mood = { name: 'idle', end: 0 };
  let now = 0, blinkAt = 1.5, lid = 0, blinkT = -1, wink = 0, glanceAt = 3, glance = [0, 0], shy = false, lookEl = null, scrollV = 0, lastY = scrollY, asleep = 0, awake = performance.now();
  const act = (name, ms = 1600) => { mood.name = name; mood.end = now + ms / 1000; awake = performance.now(); };
  const hop = (v = 620) => { S.hop.v += v; S.squash.v -= .9; };
  const cue = d => {
    if (d.do === 'look') { lookEl = d.el || null; return; }
    if (d.do === 'hop') return hop();
    if (d.do === 'happy') hop(520);
    act(d.do, d.ms);
  };
  addEventListener('ww:am3', e => cue(e.detail || {}));
  addEventListener('pointermove', e => { M.x = e.clientX; M.y = e.clientY; M.at = performance.now(); if (asleep > .5) { hop(300); act('happy', 700); } awake = M.at; }, { passive: true });
  ['keydown', 'scroll', 'pointerdown'].forEach(k => addEventListener(k, () => { awake = performance.now(); }, { passive: true }));
  /* he closes his eyes while a password is typed */
  document.addEventListener('focusin', e => { shy = e.target.matches('input[type=password]'); lookEl = e.target.matches('input,textarea,select') ? e.target : null; });
  document.addEventListener('focusout', () => { shy = false; lookEl = null; });
  /* a touch makes him jump and wink; the button and the panel keep their own work */
  spots.forEach(s => {
    s.addEventListener('pointerenter', () => { act('greet', 900); hop(260); });
    s.addEventListener('click', () => { hop(700); wink = 1; act('happy', 1200); });
  });

  /* ---------- where he is shown */
  const views = spots.map(el => {
    const c = document.createElement('canvas'); c.setAttribute('aria-hidden', 'true');
    return { el, c, x: c.getContext('2d'), on: false, face: el.classList.contains('is-face'), w: 0, h: 0 };
  });
  const io = new IntersectionObserver(es => { es.forEach(e => { views.find(o => o.el === e.target).on = e.isIntersecting; }); go(); });
  const DPR = Math.min(devicePixelRatio || 1, 2);
  const fit = o => { const w = Math.round(o.el.clientWidth * DPR), h = Math.round(o.el.clientHeight * DPR); if (w && (w !== o.w || h !== o.h)) { o.c.width = o.w = w; o.c.height = o.h = h; } };

  const rnd = (a, b) => a + Math.random() * (b - a), cl = (x, a, b) => Math.max(a, Math.min(b, x));
  const step = (o, dt) => { o.v += ((o.to - o.x) * o.k - o.v * o.d) * dt; o.x += o.v * dt; };
  let raf = 0, last = 0;
  const frame = t => {
    raf = requestAnimationFrame(frame);
    const vis = views.filter(o => o.on && o.el.clientWidth && getComputedStyle(o.el).visibility !== 'hidden'); if (!vis.length) { last = 0; return; }
    const dt = Math.min((t - (last || t)) / 1000, .04); last = t; now += dt;
    if (mood.name !== 'idle' && now > mood.end) mood.name = 'idle';
    const md = mood.name;

    /* where does he look: a field in use, the pointer, or somewhere by himself */
    const ref = vis.reduce((a, b) => b.el.clientHeight > a.el.clientHeight ? b : a), r = ref.el.getBoundingClientRect(), cx = r.left + r.width * .52, cy = r.top + r.height * .34;
    let tx = 0, ty = 0;
    if (now > glanceAt) { glance = Math.random() < .45 ? [0, 0] : [rnd(-.8, .8), rnd(-.4, .5)]; glanceAt = now + rnd(1.4, 3.6); }
    const target = lookEl && lookEl.isConnected ? lookEl.getBoundingClientRect() : null;
    if (target && target.width) { tx = (target.left + target.width / 2 - cx) / 420; ty = (target.top + target.height / 2 - cy) / 420; }
    else if (performance.now() - M.at < 4000) { tx = (M.x - cx) / 420; ty = (M.y - cy) / 420; }
    else [tx, ty] = glance;
    tx = cl(tx, -1, 1); ty = cl(ty, -1, 1);

    const idleFor = (performance.now() - awake) / 1000; asleep += ((idleFor > 45 && md === 'idle' ? 1 : 0) - asleep) * Math.min(1, dt * 2);
    let brow = 0, mouth = 0, roll = Math.sin(now * .7) * .012, phone = Math.sin(now * 1.1) * .018, tap = 0, glow = 0, lean = Math.sin(now * .55) * .006;
    if (md === 'talk') { mouth = Math.max(0, Math.sin(now * 17) * .6 + Math.sin(now * 11.3) * .5 + .15) * 15; brow = 4 + Math.sin(now * 3.1) * 4; roll += Math.sin(now * 2.3) * .035; tap = Math.max(0, Math.sin(now * 4.2)) * 10; phone += Math.sin(now * 2.9) * .03; }
    else if (md === 'think') { tx = -.55; ty = .55 + Math.sin(now * 1.3) * .1; brow = -3; roll += .05; tap = Math.max(0, Math.sin(now * 9)) * 9; glow = .7 + Math.sin(now * 5) * .3; phone += .045; }
    else if (md === 'happy') { brow = 8; mouth = 9; roll += Math.sin(now * 13) * .045; phone += .09; }
    else if (md === 'greet') { brow = 7; mouth = 4; roll -= .03; phone += .07; }
    else if (md === 'wave') { brow = 6; mouth = 6; phone += .10 + Math.sin(now * 12) * .07; roll += Math.sin(now * 6) * .03; }
    else if (md === 'sad') { brow = -6; ty = .7; roll += .06; lean += .012; }
    if (shy) { ty = .2; tx = -tx * .6; roll -= .05; brow = 5; }
    if (asleep > .4) { ty = .75; tx = 0; brow = -2; roll += .07; mouth = 2 + Math.sin(now * 1.6) * 2; }
    scrollV += ((scrollY - lastY) / Math.max(dt, .008) - scrollV) * Math.min(1, dt * 9); lastY = scrollY;
    const sv = cl(scrollV / 2600, -1, 1);

    S.yaw.to = tx; S.pitch.to = ty * .8 - sv * .5; S.gx.to = tx * 7.5; S.gy.to = ty * 5; S.roll.to = roll + tx * .035; S.brow.to = brow - ty * 2; S.mouth.to = mouth; S.phone.to = phone - sv * .06; S.tap.to = tap; S.glow.to = glow; S.lean.to = lean + tx * .012;
    S.tassel.to = -S.yaw.v * 1.6 - S.roll.v * 60 + Math.sin(now * 1.7) * 1.5; S.mous.to = Math.sin(now * 2.1) * .8 + mouth * .22 + brow * .15;
    for (let i = 0; i < 2; i++) for (const k in S) step(S[k], dt / 2);
    if (S.hop.x < 0) { S.hop.x = 0; if (S.hop.v < -120) S.squash.v -= .5; S.hop.v *= -.25; }

    if (now > blinkAt) { blinkT = 0; blinkAt = now + (Math.random() < .2 ? .28 : rnd(2, 5.2)); }
    if (blinkT >= 0) { blinkT += dt / .17; if (blinkT > 1) blinkT = -1; }
    wink *= Math.exp(-dt * 3.2);
    const want = Math.max(blinkT >= 0 ? Math.sin(Math.PI * blinkT) : 0, shy ? 1 : 0, asleep > .3 ? asleep : 0, md === 'happy' ? .12 : 0, cl(ty, 0, 1) * .22);
    lid += (want - lid) * Math.min(1, dt * 34);

    vis.forEach(fit);
    const H = Math.min(900, Math.max(...vis.map(o => o.face ? o.h * 2.05 : o.h))), W = Math.round(H * 820 / 970);
    if (cv.height !== Math.round(H)) { cv.width = W; cv.height = Math.round(H); gl.viewport(0, 0, cv.width, cv.height); }
    gl.uniform4f(U.uHead, S.yaw.x, S.pitch.x, S.roll.x, S.brow.x); gl.uniform4f(U.uEye, S.gx.x, S.gy.x, lid, wink > .25 ? Math.min(1, wink * 1.6) : 0);
    gl.uniform4f(U.uBody, S.lean.x, Math.sin(now * 1.9) * .005, Math.min(70, S.hop.x), cl(S.squash.x, -.06, .06)); gl.uniform4f(U.uArm, S.phone.x, S.tap.x, S.glow.x, Math.max(0, S.mouth.x)); gl.uniform3f(U.uSoft, cl(S.tassel.x, -16, 16), S.mous.x, 0);
    gl.clear(gl.COLOR_BUFFER_BIT); gl.drawArrays(gl.TRIANGLES, 0, 3);
    vis.forEach(o => {
      o.x.clearRect(0, 0, o.w, o.h);
      if (o.face) { const k = cv.width / 820, s = 430 * k; o.x.drawImage(cv, 225 * k, 78 * k, s, s * o.h / o.w, 0, 0, o.w, o.h); }
      else { const w = o.h * 820 / 970; o.x.drawImage(cv, (o.w - w) / 2, 0, w, o.h); }
    });
  };
  const go = () => { cancelAnimationFrame(raf); last = 0; if (!document.hidden && views.some(o => o.on)) raf = requestAnimationFrame(frame); };
  document.addEventListener('visibilitychange', go);
  cv.addEventListener('webglcontextlost', () => { cancelAnimationFrame(raf); io.disconnect(); views.forEach(o => { o.c.remove(); o.el.classList.remove('drawn'); }); });

  const im = new Image();
  im.onload = () => {
    gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, true);
    gl.bindTexture(gl.TEXTURE_2D, gl.createTexture()); gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, im);
    [[gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE], [gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE], [gl.TEXTURE_MIN_FILTER, gl.LINEAR], [gl.TEXTURE_MAG_FILTER, gl.LINEAR]].forEach(([a, b]) => gl.texParameteri(gl.TEXTURE_2D, a, b));
    views.forEach(o => { o.el.append(o.c); o.el.classList.add('drawn'); io.observe(o.el); });
    act('wave', 2200);
  };
  im.src = 'img/am3.webp';
})();
