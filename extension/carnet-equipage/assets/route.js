(function () {
  'use strict';
  var R = window.CARNET_ROUTE, boite = document.querySelector('[data-carte]');
  if (!R || !boite || !window.L) return;
  var calme = matchMedia('(prefers-reduced-motion: reduce)').matches;
  var MER = '#2c8aa6', TERRE = '#f3ecdf', UNITE = 1048576;
  var FONDS = { 200: '#1c7391', 1000: '#155f7d', 2000: '#114f6c', 3000: '#0e425e', 4000: '#0b3650', 5000: '#092c43' };
  var donnees = {};

  function charger(nom) {
    if (!donnees[nom]) donnees[nom] = fetch(R.fonds + nom + '.json?v=' + R.v).then(function (r) { return r.json(); }).then(function (ps) {
      if (nom === 'noms') return ps;
      return ps.map(function (p) {
        var o = { d: p[0], b: [Infinity, Infinity, -Infinity, -Infinity] };
        o.r = p.slice(1).map(function (a) {
          var t = new Float32Array(a.length), x = 0, y = 0;
          for (var i = 0; i < a.length; i += 2) {
            t[i] = x += a[i]; t[i + 1] = y += a[i + 1];
            if (x < o.b[0]) o.b[0] = x; if (y < o.b[1]) o.b[1] = y; if (x > o.b[2]) o.b[2] = x; if (y > o.b[3]) o.b[3] = y;
          }
          return t;
        });
        return o;
      });
    });
    return donnees[nom];
  }

  /* Chemin d'un polygone dans une tuile. Les points loin du cadre, du même côté que leurs voisins, ne sont pas tracés. */
  function tracer(c, p, x0, y0, k, cote) {
    var m = 24;
    p.r.forEach(function (t) {
      var n = t.length, avant = 0, commun = 0, px = 0, py = 0, saute = false;
      for (var i = 0; i < n; i += 2) {
        var x = (t[i] - x0) * k, y = (t[i + 1] - y0) * k;
        var z = (x < -m ? 1 : x > cote + m ? 2 : 0) | (y < -m ? 4 : y > cote + m ? 8 : 0);
        if (!i) { c.moveTo(x, y); commun = z; }
        else if (z & commun) { commun &= z; saute = true; }
        else {
          if (saute) c.lineTo(px, py);
          commun = saute ? avant & z : 0;
          saute = !!commun;
          if (!saute) { c.lineTo(x, y); commun = z; }
        }
        avant = z; px = x; py = y;
      }
      if (saute) c.lineTo(px, py);
      c.closePath();
    });
  }
  var Fond = L.GridLayer.extend({
    createTile: function (co, fini) {
      var e = document.createElement('canvas'), cote = this.getTileSize().x, dpr = Math.min(2, window.devicePixelRatio || 1);
      e.width = e.height = cote * dpr;
      var pas = UNITE / Math.pow(2, co.z) * cote / 256, monde = UNITE / pas;
      var x0 = ((co.x % monde) + monde) % monde * pas, y0 = co.y * pas, k = cote / pas;
      Promise.all([charger('fonds'), charger(co.z > 6 ? 'terre-10' : 'terre-50')]).then(function (d) {
        var c = e.getContext('2d'), marge = 24 / k;
        var vu = function (p) { return p.b[0] < x0 + pas + marge && p.b[2] > x0 - marge && p.b[1] < y0 + pas + marge && p.b[3] > y0 - marge; };
        c.scale(dpr, dpr);
        c.fillStyle = MER; c.fillRect(0, 0, cote, cote);
        d[0].filter(vu).forEach(function (p) { c.beginPath(); tracer(c, p, x0, y0, k, cote); c.fillStyle = FONDS[p.d]; c.fill('evenodd'); });
        c.beginPath();
        d[1].filter(vu).forEach(function (p) { tracer(c, p, x0, y0, k, cote); });
        c.lineJoin = 'round';
        // Une lueur claire le long des côtes, comme un haut-fond.
        [[26, .07], [16, .09], [8, .14], [3, .3]].forEach(function (g) { c.lineWidth = g[0]; c.strokeStyle = 'rgba(160,226,232,' + g[1] + ')'; c.stroke(); });
        c.fillStyle = TERRE; c.fill('evenodd');
        fini(null, e);
      }, function (x) { fini(x, e); });
      return e;
    }
  });

  var carte = L.map(boite, { zoomControl: false, attributionControl: false, scrollWheelZoom: false, minZoom: 2, maxZoom: 11, worldCopyJump: true, fadeAnimation: !calme, zoomAnimation: !calme });
  L.control.zoom({ position: 'topright', zoomInTitle: 'Agrandir', zoomOutTitle: 'Réduire' }).addTo(carte);
  L.control.attribution({ position: 'bottomright', prefix: false }).addAttribution('Carte : Natural Earth').addTo(carte);
  new Fond({ updateWhenZooming: false, keepBuffer: 3 }).addTo(carte);

  /* La carte passe sous le carnet : on cadre dans la partie qui reste libre. */
  function libre() {
    var fil = document.querySelector('.carnet-fil'), b = boite.getBoundingClientRect();
    if (!fil || matchMedia('(max-width: 900px)').matches) return [40, 40];
    return [Math.max(40, fil.getBoundingClientRect().right - b.left + 40), 60];
  }

  /* ---- Le trajet ---- */
  var es = R.etapes, pts = [], milles = 0;
  es.forEach(function (e, i) {
    var lon = e.pos[1];
    if (i) { while (lon - pts[i - 1].lng > 180) lon -= 360; while (lon - pts[i - 1].lng < -180) lon += 360; }
    pts.push(L.latLng(e.pos[0], lon));
  });
  /* La route notée par le bateau quand elle existe, prolongée par les étapes plus récentes. */
  var trace = R.trace || [], fin = trace.length ? trace[trace.length - 1][2] : -1, chemin = [];
  trace.map(function (p) { return [p[0], p[1]]; }).concat(es.filter(function (e) { return e.le > fin; }).map(function (e) { return e.pos; })).forEach(function (p) {
    var d = chemin[chemin.length - 1], lon = p[1];
    if (d) { while (lon - d.lng > 180) lon -= 360; while (lon - d.lng < -180) lon += 360; }
    var q = L.latLng(p[0], lon);
    if (d) milles += q.distanceTo(d) / 1852;
    chemin.push(q);
  });
  R.chemin = chemin.map(function (p) { return { lat: p.lat, lng: p.lng }; });
  if (chemin.length > 1) {
    [[14, .16], [7, .3]].forEach(function (g) { L.polyline(chemin, { color: '#ff7a59', weight: g[0], opacity: g[1], interactive: false }).addTo(carte); });
    L.polyline(chemin, { color: '#fff', weight: 2.5, interactive: false }).addTo(carte);
    var m = document.querySelector('[data-milles]');
    if (milles >= 1) { m.innerHTML = trace.length ? '<b></b> milles<span> parcourus</span>' : '<b></b> milles<span> entre les étapes</span>'; m.firstChild.textContent = Math.round(milles).toLocaleString('fr-FR'); m.hidden = false; }
  }
  var reperes = es.map(function (e, i) {
    var a = document.createElement('a');
    a.href = e.lien; a.title = e.nom + ', ' + e.jour; a.className = 'carnet-repere' + (i === es.length - 1 ? ' est-dernier' : '');
    if (e.photo) { a.style.backgroundImage = 'url("' + encodeURI(decodeURI(e.photo)).replace(/"/g, '%22') + '")'; }
    a.append(Object.assign(document.createElement('span'), { textContent: e.nom }));
    a.addEventListener('click', function (x) {
      var t = document.querySelector('.carnet-fil .post-' + e.id);
      if (!t) return;
      x.preventDefault(); t.scrollIntoView({ behavior: calme ? 'auto' : 'smooth', block: matchMedia('(max-width: 900px)').matches ? 'start' : 'center' });
    });
    var r = L.marker(pts[i], { icon: L.divIcon({ html: a, className: 'carnet-ancre', iconSize: [0, 0] }), keyboard: false }).addTo(carte);
    r.el = a;
    return r;
  });

  /* ---- Noms et vignettes : on n'affiche que ce qui ne se chevauche pas ---- */
  var noms = L.layerGroup().addTo(carte), actif = -1;
  function ranger() {
    var pris = [], t = carte.getSize(), z = carte.getZoom();
    var place = function (x, y, l, h) {
      if (pris.some(function (p) { return x < p[2] && x + l > p[0] && y < p[3] && y + h > p[1]; })) return false;
      return !!pris.push([x, y, x + l, y + h]);
    };
    var ordre = reperes.map(function (r, i) { return i; }).reverse().sort(function (a, b) { return (b === actif) - (a === actif); });
    ordre.forEach(function (i) {
      var p = carte.latLngToContainerPoint(pts[i]), grand = place(p.x - 26, p.y - 26, 52, 52);
      reperes[i].el.classList.toggle('est-petit', !grand);
      reperes[i].el.classList.toggle('a-nom', grand && place(p.x - es[i].nom.length * 4, p.y + 27, es[i].nom.length * 8, 20));
    });
    charger('noms').then(function (ns) {
      noms.clearLayers();
      var b = carte.getBounds(), n = 0;
      for (var i = 0; i < ns.length && n < 45; i++) {
        var o = ns[i];
        if (o[3] > z + .5) break;
        var lon = o[2] + 360 * Math.round((b.getCenter().lng - o[2]) / 360);
        if (!b.contains([o[1], lon])) continue;
        var p = carte.latLngToContainerPoint([o[1], lon]), l = o[0].length * (o[4] ? 9 : 7) + 12;
        if (p.x < 0 || p.x > t.x || !place(p.x - (o[4] ? l / 2 : 6), p.y - 11, l, 22)) continue;
        var s = document.createElement('span'); s.textContent = o[0];
        L.marker([o[1], lon], { interactive: false, keyboard: false, zIndexOffset: -1000, icon: L.divIcon({ html: s, iconSize: [0, 0], className: 'carnet-nom' + (o[4] ? ' est-mer' : '') }) }).addTo(noms);
        n++;
      }
    });
  }
  carte.on('moveend zoomend resize', ranger);

  function cadrer() {
    var g = libre();
    var tout = pts.concat(chemin);
    if (tout.length) carte.fitBounds(L.latLngBounds(tout), { paddingTopLeft: g, paddingBottomRight: [100, 100], maxZoom: 8, animate: false });
    else carte.setView([43, -6], 5, { animate: false });
  }
  function viser(i) {
    if (i === actif || !pts[i]) return;
    if (actif >= 0) reperes[actif].el.classList.remove('est-actif');
    actif = i; reperes[i].el.classList.add('est-actif');
    // On garde l'étape précédente à l'écran, pour voir le chemin parcouru.
    var b = L.latLngBounds([pts[i], pts[Math.max(0, i - 1)]]), g = libre();
    carte[calme ? 'fitBounds' : 'flyToBounds'](b, { paddingTopLeft: [g[0] + 40, g[1] + 20], paddingBottomRight: g[0] > 40 ? [120, 100] : [60, 125], maxZoom: 8, duration: 1.1 });
  }
  cadrer();
  var seul = es.findIndex(function (e) { return e.id === R.actif; });
  if (seul >= 0) viser(seul);

  /* ---- Le récit fait avancer la carte ---- */
  var textes = es.map(function (e) { return document.querySelector('.carnet-fil .post-' + e.id); });
  if (seul < 0 && window.IntersectionObserver) {
    var attente;
    var oeil = new IntersectionObserver(function (vus) {
      vus.forEach(function (v) {
        if (!v.isIntersecting) return;
        var i = textes.indexOf(v.target);
        clearTimeout(attente); attente = setTimeout(function () { viser(i); }, 180);
      });
    }, { rootMargin: '-55% 0px -40% 0px' });
    textes.forEach(function (t) { if (t) oeil.observe(t); });
  }
})();
