/* =========================================================
   Win Wselna? — depth (website, agent space, back office)
   1. cards lean towards the mouse, their object floats above them, a light runs over them
   2. the medal of the page headers is a thick coin that spins in, and follows the mouse
   3. <canvas class="flag3d">: a Tunisian flag of cloth, waving in the wind (WebGL)
   Nothing moves when animations are stopped (.calm), and nothing is computed when nobody looks.
   ========================================================= */
(() => {
  const root = document.documentElement;
  if (root.classList.contains('calm')) return;
  const $$ = (s, r = document) => [...r.querySelectorAll(s)], cl = (x, a, b) => Math.max(a, Math.min(b, x));

  /* ---------------------------------------------------------------- 1. cards */
  const CARDS = '.module-card,.post,.project,.event,.job,.step,.line-card,.ticket,.evp,.evc,.kpi,.tr-stat,.pt-badge,.sos-hotline,.profile-card,.cm-post,.tm-cta,.cta-band,.invite-card';
  if (matchMedia('(hover:hover) and (pointer:fine)').matches) {
    const live = new Map(); let raf = 0, last = 0;
    const tick = t => {
      const dt = Math.min((t - (last || t)) / 1000, .04); last = t;
      live.forEach((o, el) => {
        for (const k of ['x', 'y', 'h']) { o['v' + k] += ((o['t' + k] - o[k]) * 150 - o['v' + k] * 15) * dt; o[k] += o['v' + k] * dt; }
        const a = Math.hypot(o.x, o.y);
        if (!o.th && a < .002 && Math.abs(o.h) < .004) { el.style.rotate = ''; el.classList.remove('t3-on'); live.delete(el); return; }
        el.style.rotate = `${(-o.y).toFixed(4)} ${o.x.toFixed(4)} 0 ${(a * o.max).toFixed(3)}deg`;
        el.style.setProperty('--px', o.x.toFixed(3)); el.style.setProperty('--py', o.y.toFixed(3)); el.style.setProperty('--ph', o.h.toFixed(3));
      });
      raf = live.size ? requestAnimationFrame(tick) : 0; if (!raf) last = 0;
    };
    document.addEventListener('pointermove', e => {
      if (e.pointerType === 'touch' || !e.target.closest) return;
      const el = e.target.closest(CARDS);
      live.forEach((o, k) => { if (k !== el) { o.tx = o.ty = o.th = 0; } });
      if (!el) return;
      /* never while somebody writes in the card */
      if (el.contains(document.activeElement) && document.activeElement.matches('input,textarea,select')) { const o = live.get(el); if (o) o.tx = o.ty = o.th = 0; return; }
      const r = el.getBoundingClientRect(); let o = live.get(el);
      if (!o) {
        if (!el.t3) { el.t3 = true; el.parentElement.classList.add('t3-room'); el.classList.add('t3'); const g = document.createElement('i'); g.className = 't3-light'; g.setAttribute('aria-hidden', 'true'); el.append(g); }
        o = { x: 0, y: 0, h: 0, vx: 0, vy: 0, vh: 0, max: cl(2600 / Math.max(r.width, r.height), 2.5, 10) }; live.set(el, o); el.classList.add('t3-on');
      }
      o.tx = cl((e.clientX - r.left) / r.width * 2 - 1, -1, 1); o.ty = cl((e.clientY - r.top) / r.height * 2 - 1, -1, 1); o.th = 1;
      if (!raf) raf = requestAnimationFrame(tick);
    }, { passive: true });
    document.documentElement.addEventListener('pointerleave', () => live.forEach(o => { o.tx = o.ty = o.th = 0; }));
  }

  /* ---------------------------------------------------------------- 2. the medal of the page headers */
  $$('.page-head .ph-ico').forEach(coin => {
    const edge = document.createElement('span'); edge.className = 'coin-edge'; edge.setAttribute('aria-hidden', 'true'); edge.innerHTML = '<i></i>'.repeat(9); coin.prepend(edge); coin.classList.add('coin');
    let a = 0, v = 0, b = 0, vb = 0, ta = -14, tb = 6, raf = 0, last = 0, on = true;
    a = -540;
    const tick = t => {
      const dt = Math.min((t - (last || t)) / 1000, .04); last = t;
      v += ((ta + Math.sin(t / 1400) * 9 - a) * 26 - v * 6.2) * dt; a += v * dt; vb += ((tb + Math.cos(t / 1700) * 4 - b) * 26 - vb * 6.2) * dt; b += vb * dt;
      coin.style.transform = `perspective(700px) rotateX(${b.toFixed(2)}deg) rotateY(${a.toFixed(2)}deg)`;
      raf = on ? requestAnimationFrame(tick) : 0;
    };
    const head = coin.closest('.page-head');
    head.addEventListener('pointermove', e => { const r = coin.getBoundingClientRect(); ta = cl((e.clientX - r.left - r.width / 2) / 14, -34, 34); tb = cl(-(e.clientY - r.top - r.height / 2) / 9, -22, 22); }, { passive: true });
    head.addEventListener('pointerleave', () => { ta = -14; tb = 6; });
    coin.addEventListener('click', () => { v += 1900; });
    new IntersectionObserver(([e]) => { on = e.isIntersecting; if (on && !raf) { last = 0; raf = requestAnimationFrame(tick); } }).observe(coin);
  });

  /* ---------------------------------------------------------------- 3. the flag of cloth */
  const VS = `attribute vec3 a;uniform vec4 uV;/* yaw pitch aspect time */uniform float uW;varying vec2 u;varying vec3 n;varying float pole;
float wave(vec2 p){float k=smoothstep(0.,.35,p.x);return k*(.075*sin(p.x*6.-uV.w*3.6+p.y*1.4)+.034*sin(p.x*11.5-uV.w*5.4-p.y*2.6)+.012*sin(p.x*21.+p.y*7.-uV.w*8.))*(.45+p.x*.6)*uW;}
void main(){pole=a.z;u=a.xy;vec3 p;
  if(a.z>.5){float r=.026;float t=(a.x*2.-1.);p=vec3(t*r-.012,mix(-1.62,.62,a.y),0.);n=vec3(t,0.,sqrt(max(0.,1.-t*t)));}
  else{vec2 q=vec2(a.x*1.5,a.y);float e=.015,z=wave(q);p=vec3(q.x*(.955-.02*uW),.5-q.y-.045*q.x*q.x*.6+z*.12,z);n=normalize(vec3(-(wave(q+vec2(e,0.))-z)/e,(wave(q+vec2(0.,e))-z)/e,1.));}
  p.x-=.72;p.y+=.02;float c=cos(uV.x),s=sin(uV.x);p=vec3(c*p.x+s*p.z,p.y,-s*p.x+c*p.z);n=vec3(c*n.x+s*n.z,n.y,-s*n.x+c*n.z);c=cos(uV.y);s=sin(uV.y);p=vec3(p.x,c*p.y-s*p.z,s*p.y+c*p.z);n=vec3(n.x,c*n.y-s*n.z,s*n.y+c*n.z);
  float d=3.6-p.z;gl_Position=vec4(p.x*4.15/uV.z,(p.y+.12)*4.15,(d-3.6)*.4,d);}`;
  const FS = `precision highp float;varying vec2 u;varying vec3 n;varying float pole;
float disc(vec2 p,float r,float e){return smoothstep(e,-e,length(p)-r);}
float star(vec2 p,float R){float s=1.2566371,a=atan(p.y,-p.x);a=abs(mod(a+s*.5,s)-s*.5);float r=length(p),o=R,i=R*.382,h=s*.5;return smoothstep(.006,-.006,r-o*i*sin(h)/(i*sin(h-a)+o*sin(a)));}
void main(){vec3 N=normalize(n),L=normalize(vec3(-.45,.55,.75));if(!gl_FrontFacing&&pole<.5)N=-N;
  float d=dot(N,L);
  if(pole>.5){vec3 c=mix(vec3(.30,.31,.34),vec3(.93,.94,.96),smoothstep(-.1,.8,d))+pow(max(0.,dot(reflect(-L,N),vec3(0.,0.,1.))),24.)*.8;gl_FragColor=vec4(c,1.);return;}
  vec2 p=vec2(u.x*1.5-.75,u.y-.5);float e=.005;vec3 red=vec3(.875,.02,.09);
  float w=disc(p,.25,e),m=disc(p,.187,e)*(1.-disc(p-vec2(.047,0.),.149,e))+star(p-vec2(.052,0.),.088);
  vec3 c=mix(red,vec3(.985),w);c=mix(c,red,clamp(m,0.,1.)*w);
  float t=.975+.025*sin(u.x*900.)*sin(u.y*600.);
  float sheen=pow(max(0.,dot(reflect(-L,N),vec3(0.,0.,1.))),9.);
  c*=t*(.44+.74*smoothstep(-.35,1.,d));c+=sheen*.17;c=mix(c,c*.8,smoothstep(.035,0.,u.x));
  gl_FragColor=vec4(c,1.);}`;
  $$('canvas.flag3d').forEach(cv => {
    const gl = cv.getContext('webgl', { alpha: true, antialias: true }); if (!gl) return;
    const P = gl.createProgram();
    for (const [t, s] of [[gl.VERTEX_SHADER, VS], [gl.FRAGMENT_SHADER, FS]]) { const o = gl.createShader(t); gl.shaderSource(o, s); gl.compileShader(o); if (!gl.getShaderParameter(o, gl.COMPILE_STATUS)) { console.warn('flag:', gl.getShaderInfoLog(o)); return; } gl.attachShader(P, o); }
    gl.bindAttribLocation(P, 0, 'a'); gl.linkProgram(P); if (!gl.getProgramParameter(P, gl.LINK_STATUS)) return; gl.useProgram(P);
    const X = 60, Y = 34, v = [], ix = [];
    const grid = (nx, ny, pole) => { const b = v.length / 3; for (let j = 0; j <= ny; j++) for (let i = 0; i <= nx; i++) v.push(i / nx, j / ny, pole); for (let j = 0; j < ny; j++) for (let i = 0; i < nx; i++) { const q = b + j * (nx + 1) + i; ix.push(q, q + nx + 1, q + 1, q + 1, q + nx + 1, q + nx + 2); } };
    grid(X, Y, 0); grid(10, 1, 1);
    gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer()); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(v), gl.STATIC_DRAW); gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, gl.createBuffer()); gl.bufferData(gl.ELEMENT_ARRAY_BUFFER, new Uint16Array(ix), gl.STATIC_DRAW);
    gl.enableVertexAttribArray(0); gl.vertexAttribPointer(0, 3, gl.FLOAT, false, 0, 0); gl.enable(gl.DEPTH_TEST);
    const uV = gl.getUniformLocation(P, 'uV'), uW = gl.getUniformLocation(P, 'uW'); let on = false, raf = 0, last = 0, T = 3, yaw = -.9, pit = 0, ty = -.18, tp = .04, wind = 1, tw = 1;
    const tick = t => {
      raf = requestAnimationFrame(tick); const dt = Math.min((t - (last || t)) / 1000, .04); last = t;
      const k = Math.min(devicePixelRatio || 1, 2), w = Math.round(cv.clientWidth * k), h = Math.round(cv.clientHeight * k); if (!w) return; if (cv.width !== w || cv.height !== h) { cv.width = w; cv.height = h; gl.viewport(0, 0, w, h); }
      wind += (tw - wind) * Math.min(1, dt * 2); tw += (1 - tw) * dt * .8; T += dt * (.75 + wind * .3); yaw += (ty + Math.sin(T * .35) * .07 - yaw) * Math.min(1, dt * 3); pit += (tp - pit) * Math.min(1, dt * 3);
      gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT); gl.uniform4f(uV, yaw, pit, w / h, T); gl.uniform1f(uW, wind); gl.drawElements(gl.TRIANGLES, ix.length, gl.UNSIGNED_SHORT, 0);
    };
    const room = cv.closest('.hi3d') || cv;
    room.addEventListener('pointermove', e => { const r = cv.getBoundingClientRect(); ty = cl((e.clientX - r.left - r.width / 2) / 700, -.6, .6); tp = cl((e.clientY - r.top - r.height / 2) / 500, -.3, .3); tw = Math.min(2, tw + Math.hypot(e.movementX, e.movementY) * .012); }, { passive: true });
    room.addEventListener('pointerleave', () => { ty = -.18; tp = .04; });
    const go = () => { cancelAnimationFrame(raf); last = 0; if (on && !document.hidden) raf = requestAnimationFrame(tick); };
    new IntersectionObserver(([e]) => { on = e.isIntersecting; go(); }).observe(cv); document.addEventListener('visibilitychange', go);
    cv.addEventListener('webglcontextlost', () => cancelAnimationFrame(raf)); cv.classList.add('drawn');
  });
})();
