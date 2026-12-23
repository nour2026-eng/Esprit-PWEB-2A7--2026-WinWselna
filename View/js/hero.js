/* View/js/hero.js — the opening scene of the home page, drawn live with WebGL (no library).
   THE STORY: the white disc of the flag rises like a moon and a brush paints the red field around it · light flies up from the water and draws the
   crescent and the star · the six services shoot out of the star and turn around the flag in 3D, each with its trail.
   IT ANSWERS: the mouse tilts the flag and makes rings on the water · pointing at a service turns the star towards it
   · a click on the flag bursts the emblem into particles, which draw it again · on scroll the flag sets into the sea
   and the six services fly down, each to its own card.
   The links stay real HTML (.sat): readable, translated, usable with the keyboard. Without WebGL, or when the system asks
   for less motion, this file does nothing and the simple version made in css/style.css stays. */
(() => {
  const hero = document.querySelector('.hero'), flag = hero && hero.querySelector('.flag'), cv = hero && hero.querySelector('.hero-gl');
  if (!cv || document.documentElement.classList.contains('calm')) return;
  const gl = cv.getContext('webgl', { alpha: false, antialias: false, powerPreference: 'high-performance' });
  if (!gl) return;

  /* ---------------------------------------------------------------- shaders */
  const COMMON = `precision highp float;
uniform vec2 uRes,uC,uTilt;uniform float uDpr,uR,uH,uT,uIn,uSet,uDark;
uniform vec4 uOrb;            // radius x, flattening, roll, spin
uniform float uF;             // radius of the red field, in discs
uniform float uL[6];          // how far each service has left the star (0..1)
mat2 rot(float a){float c=cos(a),s=sin(a);return mat2(c,s,-s,c);}
vec2 orbit(float a,float l){return rot(uOrb.z)*vec2(uOrb.x*cos(a),uOrb.x*uOrb.y*sin(a))*l;}
`;
  const VS_BG = 'attribute vec2 p;void main(){gl_Position=vec4(p,0.,1.);}';
  const FS_BG = COMMON + `
uniform vec3 uBeam,uRip[5];uniform float uStar,uEmb,uFlash,uPaint;
float hash(vec2 p){return fract(sin(dot(p,vec2(41.3,289.1)))*43758.5453);}
float noise(vec2 p){vec2 i=floor(p),f=fract(p);f=f*f*(3.-2.*f);return mix(mix(hash(i),hash(i+vec2(1.,0.)),f.x),mix(hash(i+vec2(0.,1.)),hash(i+1.),f.x),f.y);}

float star(vec2 p,float r,float k){                       // five points, one towards the left like on the flag
  p=rot(uStar)*vec2(p.y,-p.x);const vec2 k1=vec2(.809016994,-.587785252),k2=vec2(-k1.x,k1.y);
  p.x=abs(p.x);p-=2.*max(dot(k1,p),0.)*k1;p-=2.*max(dot(k2,p),0.)*k2;p.x=abs(p.x);p.y-=r;
  vec2 ba=k*vec2(-k1.y,k1.x)-vec2(0.,1.);float h=clamp(dot(p,ba)/dot(ba,ba),0.,r);
  return length(p-ba*h)*sign(p.y*ba.x-p.x*ba.y);}
vec4 disc(vec2 p,float px){                               // the flag: white silk disc + red emblem. px = one pixel
  vec2 q=(p-uC)/uR;if(dot(q,q)>1.9)return vec4(0.);
  q/=cos(uTilt.yx*.8);q*=1.+dot(q,uTilt)*.22;             // it turns towards the mouse
  float a1=q.x*5.2-uT*1.7+q.y*1.8,a2=q.x*2.6+q.y*4.1-uT*1.15,a3=q.y*7.-q.x*3.+uT*.9;
  vec2 g=vec2(5.2*cos(a1)+1.4*cos(a2),1.8*cos(a1)+2.2*cos(a2)+1.8*cos(a3))*.034; // slope of the cloth
  float r=length(q),e=smoothstep(.2,1.,r);
  vec2 f=q+g*.16*(1.-e*.55);r=length(f);
  float w=px/uR,m=1.-smoothstep(1.-w,1.+w,r);if(m<=0.)return vec4(0.);
  vec3 n=normalize(vec3(-g*2.2-uTilt*.5,1.)),l=normalize(vec3(-.45,-.6,.75));
  float sh=.87+.19*dot(n,l),sp=pow(max(dot(reflect(-l,n),vec3(0.,0.,1.)),0.),26.);
  vec3 c=vec3(1.)*sh;
  float ang=atan(f.y,f.x);ang=abs(ang);                   // the crescent is painted from its back to its two tips
  float open=smoothstep(0.,.10,uEmb*1.25-(3.1416-ang)/3.1416);
  float cr=max(length(f)-.68,.544-length(f-vec2(.17,0.)));
  float st=star(f-vec2(.2,0.),.31*clamp(uEmb*3.2-2.2,0.,1.)+.0001,.382);
  float em=max((1.-smoothstep(-w,w,cr))*open,(1.-smoothstep(-w,w,st))*step(.69,uEmb));
  c=mix(c,vec3(.90,.0,.085)*(sh*1.03),em);
  c+=sp*mix(.10,.32,em);c*=1.-.16*smoothstep(.86,1.,r);
  return vec4(c,m);}
vec4 field(vec2 p,float px){                              // the red of the flag, painted: hairs of the brush, rough edge, drops
  vec2 q=(p-uC)/uR;float r=length(q);if(r>uF*1.4)return vec4(0.);
  q/=cos(uTilt.yx*.5);q*=1.+dot(q,uTilt)*.09;r=length(q);
  float an=atan(q.y,q.x),tu=fract(an/6.28318+.42);        // the brush starts at the top left and makes one turn
  vec2 ci=vec2(cos(an),sin(an));
  float hair=noise(vec2(r*46.,tu*9.))*.6+noise(vec2(r*120.,tu*22.+3.))*.4;
  float ed=uF*(1.+.030*(noise(ci*2.6+4.)-.5)+.020*(noise(ci*9.)-.5));
  float w=px/uR,m=1.-smoothstep(-w,w,r-ed);
  float rim=smoothstep(ed*.86,ed,r);m*=1.-smoothstep(.62,.80,hair)*rim*.95;       // the brush runs dry near the edge
  float head=uPaint*1.12-tu-hair*.07;m*=smoothstep(0.,.02,head);
  for(int i=0;i<16;i++){float f=float(i),a=hash(vec2(f,3.))*6.283,d=uF*(1.05+.24*hash(vec2(f,7.))),s=.010+.026*pow(hash(vec2(f,11.)),3.);
    m=max(m,(1.-smoothstep(s-w,s+w,length(q-vec2(cos(a),sin(a))*d)))*step(fract(a/6.28318+.42)*.9,uPaint-.08));}
  float a1=q.x*3.1-uT*1.3+q.y*1.5,a2=q.y*2.9+q.x*1.2-uT*.9;
  float sh=.93+.075*cos(a1)+.05*cos(a2)+(hair-.5)*.16;     // cloth folds + relief of the paint
  vec3 c=mix(vec3(.88,.035,.125),vec3(.72,.0,.085),clamp(q.y*.35+.3,0.,1.))*sh;
  c*=1.-.30*exp(-abs(length((p-uC-vec2(0.,uR*.07))/uR)-1.)*9.);                     // shadow of the white disc
  return vec4(c,m);}
vec3 sky(vec2 p){
  float y=clamp(p.y/uH,0.,1.);
  vec3 d=mix(vec3(1.),vec3(1.,.985,.986),y*y*y),n=mix(vec3(.070,.050,.055),vec3(.190,.055,.075),y*y);
  vec3 c=mix(d,n,uDark);
  float r=length(p-uC)/uR;
  float ha;
  ha=exp(-max(r-uF,0.)*2.4)*uPaint;c+=mix(-vec3(.0,.075,.065)*ha,vec3(.24,.045,.065)*ha,uDark);        // halo
  c+=(mix(vec3(.95,.18,.25),vec3(1.,.90,.80),uDark)-c)*uFlash*exp(-abs(r-(1.-uFlash)*2.6)*7.)*.75;    // ring of light when the star is born
  return c;}
void main(){
  vec2 p=vec2(gl_FragCoord.x,uRes.y*uDpr-gl_FragCoord.y)/uDpr;float px=1./uDpr;vec3 c;
  if(p.y<uH){
    c=sky(p);
    vec2 s=floor(p/3.),o=fract(p/3.)-.5;float h=hash(s);  // stars: many at night, a few by day
    if(h>.9965)c+=(1.-smoothstep(.1,.5,length(o)))*(.35+.65*sin(uT*(1.+h*3.)+h*900.))*mix(.28,.9,uDark)*(1.-p.y/uH);
    vec2 q=rot(-uOrb.z)*(p-uC);q.y/=uOrb.y;               // the path of the services
    float lr=length(q),ol=abs(lr-uOrb.x*uL[5])*mix(uOrb.y,1.,abs(q.x)/max(lr,1.));
    c=mix(c,mix(vec3(.80,.10,.18),vec3(1.,.8,.82),uDark),(1.-smoothstep(.4,1.5,ol))*mix(.42,.30,uDark)*step(.02,uL[5]));
    vec4 f=field(p,px);c=mix(c,f.rgb,f.a);f=disc(p,px);c=mix(c,f.rgb,f.a);
    if(uBeam.z>.01){vec2 a=uC,ab=uBeam.xy-a;float t=clamp(dot(p-a,ab)/dot(ab,ab),0.,1.),d=length(p-a-ab*t);c=mix(c,vec3(1.,.93,.80),exp(-d*.26)*uBeam.z*.8*t*smoothstep(uR*.95,uR*1.05,length(p-uC)));}
  }else{                                                  // the sea: perspective waves + mirror of what is above
    float dy=p.y-uH,k=clamp(dy/(uRes.y-uH),0.,1.),z=1./(k*1.5+.055);
    vec2 w=vec2((p.x-uC.x)*z*.012,z*3.2);
    float t=uT*1.25,n=sin(w.x*1.7+w.y*2.3+t)+.7*sin(w.x*-2.9+w.y*3.7+t*1.3)+.5*sin(w.x*6.1+w.y*7.9-t*1.9)+.3*sin(w.x*-11.+w.y*13.+t*2.6);
    for(int i=0;i<5;i++){vec3 r=uRip[i];if(r.z>0.&&r.z<3.){vec2 d=(p-r.xy)*vec2(1.,2.6+2.*(1.-k));float L=length(d);n+=3.2*sin(L*.16-r.z*9.)*exp(-abs(L-r.z*62.)*.045)*(1.-r.z/3.);}}
    vec2 m=vec2(p.x+n*(2.+k*13.),uH-dy*1.35-n*(1.+k*7.));
    vec3 deep=mix(vec3(.985,.905,.915),vec3(.085,.030,.040),uDark),re=sky(m);
    c=mix(deep,re,.62-.34*k);c-=(1.-uDark)*vec3(.025,.12,.105)*smoothstep(.6,2.2,-n);
    vec4 f=field(m,px*3.);c=mix(c,f.rgb*mix(1.05,.72,uDark),f.a*(.52-.30*k));f=disc(m,px*3.);c=mix(c,f.rgb*mix(.97,.62,uDark),f.a*(.82-.40*k));
    float gx=exp(-pow((p.x-uC.x)/(uR*(.75+k*.9)),2.));     // light of the disc broken on the waves
    c+=vec3(1.,.97,.93)*smoothstep(1.35,2.1,n)*gx*(.55-.3*k)*smoothstep(.2,1.3,uIn);
    c+=smoothstep(1.7,2.4,n)*.10;c+=mix(-vec3(.05,.26,.23),vec3(.20,.10,.11),uDark)*exp(-dy*.6);
  }
  gl_FragColor=vec4(c,1.);}`;

  /* particles. kind 0: they leave the water and draw the emblem · 1: trail of a service · 2: spray that floats up */
  const VS_P = COMMON + `
attribute vec4 a;attribute vec3 b;uniform float uBurst;varying vec4 vC;
float ease(float x){return 1.-pow(1.-x,3.);}
void main(){vec2 p;float s=1.,al=0.;vec3 col=vec3(1.);float add=1.;
  if(b.z<.5){
    vec2 to=uC+b.xy*uR;float t=clamp((uIn-.75-a.y*.75)/(.75+a.z*.35),0.,1.),k=ease(t);
    vec2 from=vec2(uC.x+(a.x-.5)*uRes.x*1.1,uH+a.w*70.);
    p=mix(from,to,k);float an=(1.-k)*(3.5+a.z*3.);p=uC+rot(an)*(p-uC)*(1.+.0*k);p.y=min(p.y,uH+a.w*70.);
    al=step(.001,t)*(1.-smoothstep(2.35,2.8,uIn));s=mix(2.6,1.7,k)+a.w;
    col=mix(mix(vec3(.93,.25,.33),vec3(1.,.90,.88),uDark),vec3(.90,.0,.09),smoothstep(.72,1.,k));add=1.-smoothstep(.7,.95,k);
    if(uBurst>0.){                                         // out in a spiral, then back in place
      float o=uBurst<.42?ease(uBurst/.42):1.-smoothstep(.42,.97,uBurst);
      vec2 d=b.xy*(1.1+a.z*2.1)+(a.yw-.5)*1.3;p=uC+rot(o*(1.6+a.x*2.))*(b.xy+d*o)*uR;
      al=1.-smoothstep(.93,1.,uBurst);s=1.8+a.w*1.6+o;
      float out1=smoothstep(.85,1.15,length(p-uC)/uR);col=mix(vec3(.90,.0,.09),mix(vec3(.86,.05,.13),vec3(1.,.80,.76),uDark),out1);add=out1*.8;}
  }else if(b.z<1.5){
    int i=int(b.x+.5);float l=0.;for(int j=0;j<6;j++)if(j==i)l=uL[j];
    float an=uOrb.w+b.x*1.0471976-1.5707963-a.x*a.x*.82-.10;
    p=uC+orbit(an,l*(1.-a.x*.35*(1.-l)))+(a.yz-.5)*(3.+a.x*20.)+vec2(sin(uT*2.+a.w*40.),cos(uT*1.7+a.w*60.))*a.x*4.;
    al=pow(1.-a.x,1.3)*smoothstep(0.,.25,l)*(1.-uSet*1.6);s=(3.8-a.x*2.4)*(.6+a.w*.7);
    col=mix(mix(vec3(.80,.03,.11),vec3(1.,.85,.86),uDark),mix(vec3(.96,.45,.52),vec3(1.,.40,.48),uDark),a.x);
  }else{
    float t=fract(a.y+uT*(.02+a.z*.03));p=vec2(a.x*uRes.x+sin(uT*.5+a.w*30.)*18.,uH+20.-t*uH*.95);
    al=sin(t*3.1416)*.5*(.4+.6*sin(uT*2.+a.w*50.))*smoothstep(.5,2.,uIn);s=1.+a.w*1.5;col=mix(vec3(.90,.30,.38),vec3(1.,.75,.77),uDark);}
  gl_Position=vec4(p.x/uRes.x*2.-1.,1.-p.y/uRes.y*2.,0.,1.);gl_PointSize=max(s*uDpr*1.5,1.5);
  al=clamp(al,0.,1.);add*=uDark;vC=vec4(col*al,al*(1.-add));/* light adds up at night, by day the points are coloured */}`;
  const FS_P = 'precision mediump float;varying vec4 vC;void main(){float d=length(gl_PointCoord-.5)*2.;gl_FragColor=vC*(1.-smoothstep(.35,1.,d));}';

  const make = (v, f) => {
    const p = gl.createProgram();
    [[gl.VERTEX_SHADER, v], [gl.FRAGMENT_SHADER, f]].forEach(([t, s]) => { const o = gl.createShader(t); gl.shaderSource(o, s); gl.compileShader(o); if (!gl.getShaderParameter(o, gl.COMPILE_STATUS)) console.warn('hero:', gl.getShaderInfoLog(o)); gl.attachShader(p, o); });
    gl.linkProgram(p);
    if (!gl.getProgramParameter(p, gl.LINK_STATUS)) return null;
    const u = {}, n = gl.getProgramParameter(p, gl.ACTIVE_UNIFORMS);
    for (let i = 0; i < n; i++) { const k = gl.getActiveUniform(p, i).name; u[k.replace('[0]', '')] = gl.getUniformLocation(p, k); }
    return { p, u, at: k => gl.getAttribLocation(p, k) };
  };
  const bg = make(VS_BG, FS_BG), pt = make(VS_P, FS_P);
  if (!bg || !pt) return;                                             // old graphics card: the simple version stays
  const quad = gl.createBuffer(); gl.bindBuffer(gl.ARRAY_BUFFER, quad); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);

  /* the points of the emblem: random points kept when they fall inside the crescent or the star */
  const R = Math.random, small = innerWidth < 700, pts = [];
  const inStar = (x, y) => { const r = Math.hypot(x, y); let a = Math.atan2(y, -x); const s = Math.PI * 2 / 5; a = Math.abs(((a % s) + s * 1.5) % s - s / 2); const o = .31, i = .1184, h = s / 2; return r < o * i * Math.sin(h) / (i * Math.sin(h - a) + o * Math.sin(a)); };
  const N0 = small ? 1300 : 2800, N1 = small ? 90 : 240, N2 = small ? 60 : 170;
  while (pts.length < N0 * 7) { const x = R() * 1.4 - .7, y = R() * 1.4 - .7; if ((Math.hypot(x, y) < .68 && Math.hypot(x - .17, y) > .544) || inStar(x - .2, y)) pts.push(R(), R(), R(), R(), x, y, 0); }
  for (let i = 0; i < 6; i++) for (let k = 0; k < N1; k++) pts.push(R(), R(), R(), R(), i, 0, 1);
  for (let k = 0; k < N2; k++) pts.push(R(), R(), R(), R(), 0, 0, 2);
  const cloud = gl.createBuffer(), COUNT = pts.length / 7; gl.bindBuffer(gl.ARRAY_BUFFER, cloud); gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(pts), gl.STATIC_DRAW);

  /* ---------------------------------------------------------------- measures */
  const sats = [...flag.querySelectorAll('.sat')], disc = flag.querySelector('.flag-disc');
  const G = { w: 0, h: 0, cx: 0, cy: 0, r: 0, hz: 0, orb: 0, q: 1 }, dark = () => +(document.documentElement.dataset.theme === 'dark');
  let night = dark();
  const size = () => {
    const h = hero.getBoundingClientRect(), f = flag.getBoundingClientRect();
    G.w = h.width; G.h = h.height; G.cx = f.left + f.width / 2 - h.left; G.cy = f.top + f.height / 2 - h.top;
    G.r = disc.offsetWidth / 2; G.orb = (flag.offsetWidth - (small ? 76 : 84)) / 2; G.f = G.orb * .83; G.hz = Math.min(G.cy + G.f * 1.05, G.h - 84);
    G.dpr = Math.min(devicePixelRatio || 1, 1.5) * G.q; cv.width = Math.round(G.w * G.dpr); cv.height = Math.round(G.h * G.dpr);
  };
  hero.classList.add('gl-on'); size();
  new ResizeObserver(size).observe(hero);

  /* ---------------------------------------------------------------- what the visitor does */
  const M = { x: 0, y: 0, tx: 0, ty: 0, px: -999, py: -999 }, rips = Array.from({ length: 5 }, () => [0, 0, 9]);
  let ripAt = 0, ripN = 0, over = -1, burst = 0, spin = 0, speed = 1, star = 0, beam = 0, flash = 0;
  const ripple = (x, y) => { rips[ripN++ % 5] = [x, y, .001]; };
  hero.addEventListener('pointermove', e => {
    const h = hero.getBoundingClientRect(), x = e.clientX - h.left, y = e.clientY - h.top;
    M.px = x; M.py = y; M.tx = Math.max(-1, Math.min(1, (x - G.cx) / (G.w * .5))); M.ty = Math.max(-1, Math.min(1, (y - G.cy) / (G.h * .5)));
    if (y > G.hz && performance.now() - ripAt > 260) { ripAt = performance.now(); ripple(x, y); }
  }, { passive: true });
  hero.addEventListener('pointerleave', () => { M.tx = M.ty = 0; M.px = M.py = -999; });
  hero.addEventListener('pointerdown', e => {
    const h = hero.getBoundingClientRect(), x = e.clientX - h.left, y = e.clientY - h.top;
    if (e.target.closest('a,button')) return;
    if (Math.hypot(x - G.cx, y - G.cy) < G.r && time > 3 && !burst) burst = .0001; else if (y > G.hz) ripple(x, y);
  });
  sats.forEach((s, i) => ['pointerenter', 'focus'].forEach(k => s.addEventListener(k, () => { over = i; })) || ['pointerleave', 'blur'].forEach(k => s.addEventListener(k, () => { over = -1; })));

  /* ---------------------------------------------------------------- on scroll: each service flies to its own card */
  const cards = [...document.querySelectorAll('#modules .module-card')], wide = matchMedia('(min-width:861px)');
  const flyers = cards.length === sats.length ? sats.map((s, i) => { const g = document.createElement('span'); g.className = 'flyer'; g.setAttribute('aria-hidden', 'true'); g.append(s.querySelector('.svc').cloneNode(true)); document.body.append(g); return { g, ico: cards[i].querySelector('.svc'), sat: s.querySelector('.svc'), home: null, state: '' }; }) : [];
  const io3 = t => t * t * (3 - 2 * t);
  const fly = () => {
    if (!flyers.length) return;
    const on = wide.matches && time > 3.2, y = scrollY, first = cards[0].getBoundingClientRect().top + y, end = Math.max(260, first - innerHeight * .52);
    flyers.forEach((f, i) => {
      const t = on ? Math.max(0, Math.min(1, (y - 30 - i * end * .055) / (end * .62))) : 0, st = !on || t <= 0 ? 'home' : t >= 1 ? 'there' : 'air';
      if (st !== f.state) {
        f.g.classList.toggle('on', st === 'air'); sats[i].classList.toggle('away', st !== 'home'); f.ico.classList.toggle('waits', on && st !== 'there');
        if (st === 'there' && f.state === 'air') { f.ico.classList.remove('landed'); void f.ico.offsetWidth; f.ico.classList.add('landed'); }
        f.state = st;
      }
      if (st !== 'air') return;
      const a = f.sat.getBoundingClientRect(), b = f.ico.getBoundingClientRect(), k = io3(t), ax = a.left + a.width / 2, ay = a.top + a.height / 2, bx = b.left + b.width / 2, by = b.top + b.height / 2;
      const bow = Math.sin(k * Math.PI) * (i % 2 ? -1 : 1) * Math.min(150, Math.abs(bx - ax) * .22 + 40);
      f.g.style.transform = `translate(${ax + (bx - ax) * k + bow - 33}px,${ay + (by - ay) * k - 33}px) rotate(${(1 - k) * k * 4 * (i % 2 ? -90 : 90)}deg) scale(${1 + Math.sin(k * Math.PI) * .35})`;
    });
  };

  /* ---------------------------------------------------------------- the film */
  const clamp = x => x < 0 ? 0 : x > 1 ? 1 : x, back = x => 1 + 2.2 * Math.pow(x - 1, 3) + 1.2 * Math.pow(x - 1, 2), out = x => 1 - Math.pow(1 - x, 4);
  let time = 0, clock = 0, last = 0, t0 = 0, raf = 0, seen = true, slow = 0, frames = 0;
  const L = new Float32Array(6), rip = new Float32Array(15);
  const common = P => {
    gl.useProgram(P.p); const u = P.u;
    gl.uniform2f(u.uRes, G.w, G.h); gl.uniform2f(u.uC, G.cx, G.sy); gl.uniform2f(u.uTilt, M.x * .55, M.y * .45); gl.uniform1f(u.uDpr, G.dpr); gl.uniform1f(u.uR, G.r); gl.uniform1f(u.uF, G.f / G.r); gl.uniform1f(u.uH, G.hz);
    gl.uniform1f(u.uT, clock); gl.uniform1f(u.uIn, time); gl.uniform1f(u.uSet, G.set); gl.uniform1f(u.uDark, night); gl.uniform4f(u.uOrb, G.orb, G.flat, G.roll, spin); gl.uniform1fv(u.uL, L);
  };
  const frame = now => {
    raf = requestAnimationFrame(frame);
    const dt = Math.min((now - (last || now)) / 1000, .05); last = now; clock += dt;
    /* on a phone the flag is under the text: the film waits until it is on the screen */
    if (time !== 0 || flag.getBoundingClientRect().top + G.r < innerHeight * .8) time = time < 0 ? Math.min(0, time + dt) : time + dt;
    /* a slow computer gets fewer pixels, never a jerky film */
    if (++frames > 20 && G.q > .4) { slow = slow * .95 + dt * .05; if (frames > 80 && slow > .026) { G.q *= .75; frames = 21; slow = .016; size(); } }
    M.x += (M.tx - M.x) * Math.min(1, dt * 5); M.y += (M.ty - M.y) * Math.min(1, dt * 5);
    night += (dark() - night) * Math.min(1, dt * 4);
    G.set = clamp((scrollY - Math.max(0, hero.offsetTop + G.cy - innerHeight * .5)) / (G.h * .8));
    G.sy = G.cy + (1 - back(clamp(time / 1.5))) * G.f * 2.2 + G.set * G.f * 1.4;         // moonrise, and moonset on scroll
    G.flat = .95 + M.y * .05; G.roll = -.20 + M.x * .16;
    speed += ((over >= 0 ? 0 : 1) - speed) * Math.min(1, dt * 6); spin += dt * .16 * speed * (1 + 5 * Math.exp(-Math.max(0, time - 2.2) * 1.5));
    if (burst) { burst += dt / 2.3; if (burst >= 1) { burst = 0; flash = 1; } }
    if (time > 2.15 && time - dt <= 2.15) flash = 1;
    flash = Math.max(0, flash - dt / 1.1);
    const emb = burst ? (burst < .9 ? 0 : (burst - .9) * 10) : clamp((time - 1.45) / 1);
    /* the services */
    sats.forEach((s, i) => {
      L[i] = out(clamp((time - 2.2 - i * .1) / 1.1));
      const a = spin + i * Math.PI / 3 - Math.PI / 2, x0 = G.orb * Math.cos(a) * L[i], y0 = G.orb * G.flat * Math.sin(a) * L[i], c = Math.cos(G.roll), sn = Math.sin(G.roll);
      let x = x0 * c - y0 * sn, y = x0 * sn + y0 * c;
      const mx = M.px - G.cx - x, my = M.py - G.sy - y, d = Math.hypot(mx, my), pull = over === i ? 0 : Math.max(0, 1 - d / 120) * .22; x += mx * pull; y += my * pull;
      const z = Math.sin(a), sc = (.93 + z * .13) * (.2 + .8 * L[i]);
      s.style.transform = `translate(${x.toFixed(2)}px,${(y + G.sy - G.cy).toFixed(2)}px) scale(${sc.toFixed(3)})`; s.style.opacity = clamp(L[i] * 3 - .4); s.style.zIndex = 10 + Math.round(z * 5);
      if (over === i) { beam += (1 - beam) * Math.min(1, dt * 8); frame.b = [G.cx + x, G.sy + y]; const want = Math.atan2(y, x) + Math.PI; let df = (want - star) % (Math.PI * 2 / 5); if (df > Math.PI / 5) df -= Math.PI * 2 / 5; if (df < -Math.PI / 5) df += Math.PI * 2 / 5; star += df * Math.min(1, dt * 7); }
    });
    if (over < 0) { beam *= Math.exp(-dt * 7); star -= star * Math.min(1, dt * 3); }
    rips.forEach((r, i) => { if (r[2] < 3) r[2] += dt; rip.set(r, i * 3); });
    fly();
    if (!seen) return;
    gl.viewport(0, 0, cv.width, cv.height); gl.disable(gl.BLEND); common(bg);
    gl.uniform3f(bg.u.uBeam, (frame.b || [0])[0], (frame.b || [0, 0])[1], beam); gl.uniform3fv(bg.u.uRip, rip); gl.uniform1f(bg.u.uStar, star); gl.uniform1f(bg.u.uEmb, emb); gl.uniform1f(bg.u.uPaint, io3(clamp((time - .55) / 1.35))); gl.uniform1f(bg.u.uFlash, flash);
    gl.bindBuffer(gl.ARRAY_BUFFER, quad); const p = bg.at('p'); gl.enableVertexAttribArray(p); gl.vertexAttribPointer(p, 2, gl.FLOAT, false, 0, 0); gl.drawArrays(gl.TRIANGLES, 0, 3);
    gl.enable(gl.BLEND); gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA); common(pt); gl.uniform1f(pt.u.uBurst, burst);
    gl.bindBuffer(gl.ARRAY_BUFFER, cloud); const a = pt.at('a'), b = pt.at('b'); gl.enableVertexAttribArray(a); gl.enableVertexAttribArray(b); gl.vertexAttribPointer(a, 4, gl.FLOAT, false, 28, 0); gl.vertexAttribPointer(b, 3, gl.FLOAT, false, 28, 16); gl.drawArrays(gl.POINTS, 0, COUNT);
  };
  const go = () => { last = 0; frames = 0; cancelAnimationFrame(raf); raf = requestAnimationFrame(frame); }, stop = () => cancelAnimationFrame(raf);
  cv.addEventListener('webglcontextlost', () => { stop(); hero.classList.remove('gl-on'); flyers.forEach(f => { f.g.remove(); f.ico.classList.remove('waits'); }); sats.forEach(s => { s.classList.remove('away'); s.removeAttribute('style'); }); });
  /* nothing runs when nobody looks: hidden tab, or hero and cards out of the screen */
  const watch = new IntersectionObserver(es => { es.forEach(e => { if (e.target === hero) seen = e.isIntersecting; }); if (seen) go(); else { fly(); stop(); } }); watch.observe(hero);
  addEventListener('scroll', () => { if (!seen) fly(); }, { passive: true });
  document.addEventListener('visibilitychange', () => document.hidden ? stop() : seen && go());
  /* first page of the visit: wait for the end of the loading screen */
  if (!document.documentElement.classList.contains('seen')) { time = -1.5; }
})();
