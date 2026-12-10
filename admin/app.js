// Admin PWA za poruke sa kontakt forme
(function () {
  var $ = function (id) { return document.getElementById(id); };
  var csrf = null, poruke = [], filter = 'sve', aktivna = null, postavljeno = true, maskEmail = '';
  var resetToken = new URLSearchParams(location.search).get('reset');

  // ---------- API ----------
  function api(akcija, podaci) {
    var opt = { method: podaci ? 'POST' : 'GET', credentials: 'same-origin', headers: { 'Accept': 'application/json' } };
    if (podaci) {
      var body = new URLSearchParams();
      Object.keys(podaci).forEach(function (k) { var v = podaci[k]; body.append(k, v === true ? '1' : v === false ? '0' : v); });
      opt.headers['X-CSRF'] = csrf || ''; opt.body = body;
    }
    return fetch('api.php?a=' + akcija + (podaci ? '' : '&t=' + Date.now()), opt).then(function (r) {
      return r.text().then(function (t) {
        var d; try { d = JSON.parse(t); } catch (e) {
          if (/^\s*<\?php/.test(t)) return { ok: false, _status: r.status, greska: 'Server ne izvršava PHP – prikazuje kod umesto da ga pokrene.',
            detalji: 'Proverite .htaccess (red AddHandler) ili u SuperHosting panelu ponovo izaberite PHP verziju.' };
          var cist = t.replace(/<style[\s\S]*?<\/style>|<script[\s\S]*?<\/script>/gi, '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
          d = { ok: false, greska: 'Server je vratio neispravan odgovor (HTTP ' + r.status + ').',
            detalji: cist ? cist.slice(0, 220) : 'Prazan odgovor – otvorite admin/provera.php.' };
        }
        d._status = r.status; return d;
      });
    });
  }
  var MREZA = { ok: false, greska: 'Nema internet veze ili server ne odgovara.' };

  function pokazi(ekran) { ['s-load', 's-auth', 's-app'].forEach(function (id) { $(id).hidden = id !== ekran; }); }
  function toast(t) { var el = $('toast'); el.textContent = t; el.hidden = false; clearTimeout(toast.t); toast.t = setTimeout(function () { el.hidden = true; }, 2400); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function inicijali(ime) { return (ime || '?').trim().split(/\s+/).slice(0, 2).map(function (w) { return w[0]; }).join('').toUpperCase(); }
  function greska(el, d) { // prikazuje grešku i tehničke detalje (ako ih ima)
    el.innerHTML = esc(d.greska || 'Greška.') + (d.detalji ? '<span class="detalji">' + esc(d.detalji) + '</span>' : '');
  }

  function kada(iso, puno) {
    var d = new Date(iso), sada = new Date();
    if (puno) return d.toLocaleString('sr-Latn-RS', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    var min = Math.floor((sada - d) / 60000);
    if (min < 1) return 'upravo';
    if (min < 60) return 'pre ' + min + ' min';
    if (d.toDateString() === sada.toDateString()) return d.toLocaleTimeString('sr-Latn-RS', { hour: '2-digit', minute: '2-digit' });
    var juce = new Date(sada); juce.setDate(sada.getDate() - 1);
    if (d.toDateString() === juce.toDateString()) return 'juče';
    return d.toLocaleDateString('sr-Latn-RS', { day: 'numeric', month: 'short' }) + (d.getFullYear() !== sada.getFullYear() ? ' ' + d.getFullYear() : '');
  }

  // ---------- paneli prijave ----------
  var PANELI = ['f-login', 'p-forgot', 'f-code', 'f-reset'];
  function panel(id) {
    pokazi('s-auth');
    PANELI.forEach(function (p) { $(p).hidden = p !== id; $(p).querySelectorAll('.err,.okmsg').forEach(function (e) { e.textContent = ''; }); });
    var f = $(id).querySelector('input:not([hidden]):not([type=checkbox])'); if (f) setTimeout(function () { f.focus(); }, 60);
  }
  function err(id) { return $(id).querySelector('.err'); }

  function pokaziPrijavu(poruka) {
    $('auth-title').textContent = postavljeno ? 'Prijava' : 'Postavite lozinku';
    $('auth-sub').textContent = postavljeno ? 'Admin panel za poruke sa sajta.' : 'Prvo pokretanje: izaberite lozinku od bar 10 znakova. Posle ovoga niko drugi ne može da je postavi.';
    $('a-rep-wrap').hidden = postavljeno;
    $('a-pass').autocomplete = postavljeno ? 'current-password' : 'new-password';
    $('a-btn').textContent = postavljeno ? 'Prijavi se' : 'Sačuvaj i uđi';
    $('go-forgot').hidden = !postavljeno;
    panel('f-login');
    if (poruka) greska(err('f-login'), poruka);
  }

  document.querySelectorAll('.back').forEach(function (b) { b.addEventListener('click', function () { clearReset(); pokaziPrijavu(); }); });
  $('go-forgot').addEventListener('click', function () { $('f-mail').textContent = maskEmail || 'vaš email'; panel('p-forgot'); });
  $('go-code').addEventListener('click', function () { panel('f-code'); });
  document.querySelectorAll('.eye').forEach(function (b) {
    b.addEventListener('click', function () { var i = b.previousElementSibling; var v = i.type === 'password'; i.type = v ? 'text' : 'password'; b.classList.toggle('on', v); });
  });
  function clearReset() { if (resetToken) { resetToken = null; history.replaceState(null, '', location.pathname); } }

  function posle(d, el, btn) { // zajednički završetak za prijavu / postavljanje / oporavak
    if (btn) btn.disabled = false;
    if (!d.ok) { greska(el, d); return; }
    csrf = d.csrf; postavljeno = true; clearReset();
    document.querySelectorAll('#s-auth input[type=password],#c-kod').forEach(function (i) { i.value = ''; });
    otvoriApp();
    if (d.kod) pokaziKod(d.kod, true);
  }

  $('f-login').addEventListener('submit', function (e) {
    e.preventDefault();
    var l = $('a-pass').value, el = err('f-login'), btn = $('a-btn');
    if (!postavljeno && l.length < 10) { el.textContent = 'Lozinka mora imati bar 10 znakova.'; return; }
    if (!postavljeno && l !== $('a-rep').value) { el.textContent = 'Lozinke se ne poklapaju.'; return; }
    btn.disabled = true; el.textContent = '';
    api(postavljeno ? 'prijava' : 'postavi', { lozinka: l, ostani: $('a-stay').checked })
      .then(function (d) { posle(d, el, btn); }).catch(function () { posle(MREZA, el, btn); });
  });

  $('b-sendlink').addEventListener('click', function () {
    var b = this, el = err('p-forgot'), ok = $('p-forgot').querySelector('.okmsg');
    b.disabled = true; el.textContent = ''; ok.textContent = '';
    api('zaboravljena', {}).then(function (d) {
      if (d.ok) ok.textContent = 'Link je poslat na ' + d.email + '. Važi 30 minuta – proverite i Spam.';
      else greska(el, d);
    }).catch(function () { greska(el, MREZA); }).finally(function () { b.disabled = false; });
  });

  $('f-code').addEventListener('submit', function (e) {
    e.preventDefault();
    var el = err('f-code'), btn = this.querySelector('button[type=submit]');
    if ($('c-nova').value.length < 10) { el.textContent = 'Nova lozinka mora imati bar 10 znakova.'; return; }
    if ($('c-nova').value !== $('c-rep').value) { el.textContent = 'Nove lozinke se ne poklapaju.'; return; }
    btn.disabled = true;
    api('oporavak', { kod: $('c-kod').value, nova: $('c-nova').value, ostani: $('c-stay').checked })
      .then(function (d) { posle(d, el, btn); }).catch(function () { posle(MREZA, el, btn); });
  });

  $('f-reset').addEventListener('submit', function (e) {
    e.preventDefault();
    var el = err('f-reset'), btn = this.querySelector('button[type=submit]');
    if ($('r-nova').value.length < 10) { el.textContent = 'Nova lozinka mora imati bar 10 znakova.'; return; }
    if ($('r-nova').value !== $('r-rep').value) { el.textContent = 'Nove lozinke se ne poklapaju.'; return; }
    btn.disabled = true;
    api('reset', { token: resetToken, nova: $('r-nova').value, ostani: $('r-stay').checked })
      .then(function (d) { posle(d, el, btn); }).catch(function () { posle(MREZA, el, btn); });
  });

  // ---------- kod za oporavak ----------
  function pokaziKod(kod, novi) {
    dijalog(novi ? 'Sačuvajte kod za oporavak' : 'Novi kod za oporavak',
      '<p class="muted">Ako zaboravite lozinku, ovim kodom postavljate novu – i kad mejl ne radi. Prikazuje se <b>samo sada</b>. Zapišite ga ili sačuvajte u menadžer lozinki.</p>' +
      '<div class="kod" id="kod-tekst">' + esc(kod) + '</div><button class="btn block" id="kod-copy" type="button">Kopiraj kod</button>',
      'Sačuvao sam', function () { return Promise.resolve(); }, true);
    $('kod-copy').onclick = function () {
      (navigator.clipboard ? navigator.clipboard.writeText(kod) : Promise.reject()).then(function () { toast('Kod je kopiran'); }).catch(function () { toast('Označite kod i kopirajte ga'); });
    };
  }

  // ---------- start ----------
  function start() {
    pokazi('s-load');
    api('stanje').then(function (d) {
      if (!d.ok) { pokaziPrijavu(d); return; }
      postavljeno = d.postavljeno; maskEmail = d.email || '';
      if (resetToken) { panel('f-reset'); return; }
      if (d.prijavljen) { csrf = d.csrf; otvoriApp(); }
      else pokaziPrijavu();
    }).catch(function () { pokaziPrijavu(MREZA); });
  }

  function otvoriApp() { pokazi('s-app'); ucitaj(); }

  // ---------- poruke ----------
  function ucitaj(tiho) {
    var b = $('b-refresh'); b.classList.add('spin');
    return api('poruke').then(function (d) {
      if (d._status === 401) { postavljeno = true; pokaziPrijavu(tiho ? null : { greska: 'Prijava je istekla. Prijavite se ponovo.' }); return; }
      if (!d.ok) { toast(d.greska || 'Greška pri učitavanju.'); return; }
      var stare = poruke.length ? poruke[0].id : null;
      poruke = d.poruke || [];
      $('offline').hidden = true;
      prikazi();
      if (tiho && stare && poruke.length && poruke[0].id !== stare) toast('Stigla je nova poruka');
    }).catch(function () { $('offline').hidden = false; })
      .finally(function () { b.classList.remove('spin'); });
  }

  function prikazi() {
    var q = $('q').value.trim().toLowerCase();
    var nove = poruke.filter(function (p) { return !p.procitano; }).length;
    $('c-all').textContent = poruke.length;
    $('c-new').textContent = nove;
    $('sum').textContent = nove ? nove + (nove === 1 ? ' nepročitana' : ' nepročitanih') : 'Sve je pročitano';
    if ('setAppBadge' in navigator) { (nove ? navigator.setAppBadge(nove) : navigator.clearAppBadge()).catch(function () {}); }
    document.title = (nove ? '(' + nove + ') ' : '') + 'Admin – poruke';

    var lista = poruke.filter(function (p) {
      if (filter === 'nove' && p.procitano) return false;
      if (!q) return true;
      return [p.ime, p.firma, p.email, p.telefon, p.poruka].join(' ').toLowerCase().indexOf(q) > -1;
    });

    if (!lista.length) {
      $('list').innerHTML = '<div class="empty"><svg viewBox="0 0 24 24"><path d="M3 6h18v12H3z"/><path d="m3 7 9 6 9-6"/></svg><p>' +
        (q ? 'Nema rezultata za „' + esc(q) + '“.' : filter === 'nove' ? 'Nema nepročitanih poruka.' : 'Još nema poruka. Kad neko popuni formu na sajtu, pojaviće se ovde.') + '</p></div>';
      return;
    }
    $('list').innerHTML = lista.map(function (p) {
      return '<button class="item' + (p.procitano ? '' : ' new') + '" data-id="' + esc(p.id) + '">' +
        '<div class="avatar">' + esc(inicijali(p.ime)) + '</div><div class="item-body">' +
        '<div class="item-top"><b>' + esc(p.ime) + '</b><time>' + esc(kada(p.datum)) + '</time></div>' +
        (p.firma ? '<div class="firma">' + esc(p.firma) + '</div>' : '') +
        '<p class="preview">' + esc(p.poruka) + '</p></div></button>';
    }).join('');
  }

  $('list').addEventListener('click', function (e) {
    var it = e.target.closest('.item'); if (!it) return;
    otvori(poruke.find(function (p) { return p.id === it.dataset.id; }));
  });

  // ---------- detalj ----------
  function otvori(p) {
    if (!p) return;
    aktivna = p;
    $('d-av').textContent = inicijali(p.ime);
    $('d-name').textContent = p.ime;
    $('d-firma').textContent = p.firma || '';
    $('d-firma').hidden = !p.firma;
    $('d-date').textContent = kada(p.datum, true);
    $('d-email').textContent = p.email; $('d-email').href = 'mailto:' + p.email;
    $('d-tel').textContent = p.telefon || ''; $('d-tel').hidden = !p.telefon;
    $('d-tel').href = 'tel:' + (p.telefon || '').replace(/[^\d+]/g, '');
    $('d-call').hidden = !p.telefon; $('d-call').href = $('d-tel').href;
    var citat = '\n\n\n— ' + p.ime + ' je napisao/la ' + kada(p.datum, true) + ':\n> ' + p.poruka.replace(/\n/g, '\n> ');
    $('d-reply').href = 'mailto:' + p.email + '?subject=' + encodeURIComponent('Re: Vaša poruka sa sajta') + '&body=' + encodeURIComponent('Zdravo ' + p.ime.split(' ')[0] + ',' + citat);
    $('d-msg').textContent = p.poruka;
    $('sheet').hidden = false;
    history.pushState({ detalj: 1 }, '');
    if (!p.procitano) { p.procitano = true; prikazi(); api('procitano', { id: p.id, vrednost: true }); }
  }
  function zatvori(izIstorije) {
    if ($('sheet').hidden) return;
    $('sheet').hidden = true; aktivna = null;
    if (!izIstorije && history.state && history.state.detalj) history.back();
  }
  $('sheet').addEventListener('click', function (e) { if (e.target.closest('[data-close]')) zatvori(); });
  window.addEventListener('popstate', function () { zatvori(true); });

  $('d-copy').addEventListener('click', function () {
    if (!aktivna) return; var em = aktivna.email;
    (navigator.clipboard ? navigator.clipboard.writeText(em) : Promise.reject())
      .then(function () { toast('Email je kopiran'); }).catch(function () { toast(em); });
  });
  $('d-unread').addEventListener('click', function () {
    var p = aktivna; if (!p) return;
    p.procitano = false; prikazi(); zatvori();
    api('procitano', { id: p.id, vrednost: false }).then(function () { toast('Označeno kao nepročitano'); });
  });
  $('d-del').addEventListener('click', function () {
    var p = aktivna; if (!p) return;
    dijalog('Obrisati poruku?', '<p class="muted">Poruka od ' + esc(p.ime) + ' biće trajno obrisana.</p>', 'Obriši', function () {
      return api('obrisi', { id: p.id }).then(function (d) {
        if (!d.ok) throw d.greska;
        poruke = poruke.filter(function (x) { return x.id !== p.id; });
        zatvori(); prikazi(); toast('Poruka je obrisana');
      });
    });
  });

  // ---------- filteri, pretraga, meni ----------
  document.querySelectorAll('.tabs button').forEach(function (b) {
    b.addEventListener('click', function () {
      filter = b.dataset.f;
      document.querySelectorAll('.tabs button').forEach(function (x) { x.classList.toggle('on', x === b); });
      prikazi();
    });
  });
  $('q').addEventListener('input', prikazi);
  $('b-refresh').addEventListener('click', function () { ucitaj(); });
  $('b-menu').addEventListener('click', function (e) { e.stopPropagation(); $('menu').hidden = !$('menu').hidden; });
  document.addEventListener('click', function () { $('menu').hidden = true; });

  $('menu').addEventListener('click', function (e) {
    var m = e.target.dataset.m; if (!m) return;
    $('menu').hidden = true;
    if (m === 'sve') {
      poruke.forEach(function (p) { p.procitano = true; }); prikazi();
      api('sve_procitano', {}).then(function () { toast('Sve je označeno kao pročitano'); });
    }
    if (m === 'odjava') {
      api('odjava', {}).finally(function () { csrf = null; poruke = []; postavljeno = true; if ('clearAppBadge' in navigator) navigator.clearAppBadge().catch(function () {}); pokaziPrijavu(); });
    }
    if (m === 'kod') {
      dijalog('Novi kod za oporavak?', '<p class="muted">Stari kod prestaje da važi i dobijate novi.</p>', 'Napravi novi', function () {
        return api('novi_kod', {}).then(function (d) { if (!d.ok) throw d.greska; setTimeout(function () { pokaziKod(d.kod, false); }, 50); });
      });
    }
    if (m === 'lozinka') {
      dijalog('Promena lozinke',
        '<input type="password" id="l-stara" placeholder="Trenutna lozinka" autocomplete="current-password">' +
        '<input type="password" id="l-nova" placeholder="Nova lozinka (bar 10 znakova)" autocomplete="new-password">' +
        '<input type="password" id="l-rep" placeholder="Ponovite novu lozinku" autocomplete="new-password">' +
        '<p class="muted" style="font-size:13px;margin-top:10px">Drugi uređaji će biti odjavljeni.</p>', 'Sačuvaj',
        function () {
          if ($('l-nova').value !== $('l-rep').value) return Promise.reject('Nove lozinke se ne poklapaju.');
          return api('lozinka', { stara: $('l-stara').value, nova: $('l-nova').value }).then(function (d) {
            if (!d.ok) throw d.greska; csrf = d.csrf; toast('Lozinka je promenjena');
          });
        });
    }
  });

  // ---------- dijalog ----------
  function dijalog(naslov, html, dugme, akcija, bezOtkazi) {
    $('m-title').textContent = naslov; $('m-body').innerHTML = html; $('m-err').textContent = '';
    $('m-ok').textContent = dugme; $('m-cancel').hidden = !!bezOtkazi; $('modal').hidden = false;
    var inp = $('m-body').querySelector('input'); if (inp) setTimeout(function () { inp.focus(); }, 50);
    $('m-ok').onclick = function () {
      $('m-ok').disabled = true;
      Promise.resolve().then(akcija).then(function () { $('modal').hidden = true; })
        .catch(function (g) { $('m-err').textContent = typeof g === 'string' ? g : 'Greška – pokušajte ponovo.'; })
        .finally(function () { $('m-ok').disabled = false; });
    };
  }
  $('m-cancel').addEventListener('click', function () { $('modal').hidden = true; });

  // ---------- automatsko osvežavanje ----------
  setInterval(function () { if (!$('s-app').hidden && document.visibilityState === 'visible') ucitaj(true); }, 60000);
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible' && !$('s-app').hidden) ucitaj(true); });
  window.addEventListener('online', function () { if (!$('s-app').hidden) ucitaj(); });

  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () { navigator.serviceWorker.register('sw.js', { scope: './' }); });
  }

  start();
})();
