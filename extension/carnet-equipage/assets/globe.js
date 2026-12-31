(function () {
  'use strict';
  /*
   * Le trajet sur le globe 3D de Google. Google compte chaque globe créé : un seul par page, et rien ne lui est demandé avant
   * l'accord de la personne. Repris de Bottle Earth.
   */
  var R = window.CARNET_ROUTE, bouton = document.querySelector('[data-globe]');
  if (!R || !R.google || !bouton || !window.HTMLDialogElement) return;
  var calme = matchMedia('(prefers-reduced-motion: reduce)').matches, LOIN = 25000000, boite = null, carte = null;
  var REFUS = 'Google refuse la vue 3D. Prévenez le responsable du carnet : la clé est peut-être à vérifier.';

  function el(nom, plus, enfants) {
    var e = Object.assign(document.createElement(nom), plus || {});
    (enfants || []).forEach(function (x) { e.append(x); });
    return e;
  }
  function charger() {
    return new Promise(function (ok, non) {
      var s = el('script', { async: true });
      var rate = function () { clearTimeout(tard); s.remove(); non(new Error('La 3D de Google ne se charge pas. Vérifiez le réseau, ou un bloqueur de publicité.')); };
      // Un bloqueur peut laisser passer le fichier et arrêter la suite.
      var tard = setTimeout(rate, 20000);
      window.carnetGoogle = function () { clearTimeout(tard); ok(window.google.maps.importLibrary('maps3d')); };
      s.onerror = rate;
      s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(R.google) + '&v=quarterly&loading=async&language=fr&callback=carnetGoogle';
      document.head.append(s);
    });
  }

  function vue() {
    var c = R.chemin, a = 90, b = -90, g = 999, d = -999;
    c.forEach(function (p) { a = Math.min(a, p.lat); b = Math.max(b, p.lat); g = Math.min(g, p.lng); d = Math.max(d, p.lng); });
    var large = (d - g) * Math.cos((a + b) * Math.PI / 360), m = Math.max(b - a, large, large * innerHeight / innerWidth) * 111000; // Sur un téléphone tenu debout, la largeur manque la première.
    return { center: { lat: (a + b) / 2, lng: ((g + d) / 2 + 540) % 360 - 180, altitude: 0 }, range: Math.min(LOIN, Math.max(8000, m * 2.4)), tilt: m > 1500000 ? 0 : 45, heading: 0 };
  }
  var pres = function (p) { return { center: { lat: p.lat, lng: p.lng, altitude: 0 }, range: 9000, tilt: 65, heading: 0 }; };

  function dessiner(lib, scene) {
    var chemin = R.chemin.map(function (p) { return { lat: p.lat, lng: (p.lng % 360 + 540) % 360 - 180 }; }), fin = chemin[chemin.length - 1];
    carte = new lib.Map3DElement(Object.assign(vue(), { mode: 'HYBRID', language: 'fr', description: 'Le trajet sur le globe', defaultUIHidden: true }));
    var ordre = 0, voler = function (v, ms) {
      ordre++;
      // La position lue chez Google a des accesseurs qu'une copie simple ne garde pas.
      var p = carte.center;
      carte.flyCameraTo({ endCamera: Object.assign({ center: { lat: p.lat, lng: p.lng, altitude: p.altitude }, range: carte.range, tilt: carte.tilt, heading: carte.heading }, v), durationMillis: calme ? 0 : ms || 500 });
    };
    if (chemin.length > 1) carte.append(new lib.Polyline3DElement({ path: chemin, altitudeMode: 'CLAMP_TO_GROUND', strokeColor: '#ffffff', strokeWidth: 9, outerColor: '#ff7a59', outerWidth: .5 }));
    var poser = function (o, photo, classe, vers) {
      // Google refuse toute propriété qu'il ne connaît pas : le repère à image n'a pas de nom affiché, l'épingle n'a pas d'image.
      var m = photo ? new lib.MarkerInteractiveElement({ position: o.position, title: o.nom }) : new lib.Marker3DInteractiveElement({ position: o.position, label: o.nom });
      if (photo) m.append(el('img', { src: photo, alt: o.nom, className: classe }));
      m.addEventListener('gmp-click', function (x) { x.stopPropagation(); voler(vers, 2500); });
      carte.append(m);
    };
    R.etapes.forEach(function (e) {
      var p = { lat: e.pos[0], lng: e.pos[1] };
      poser({ position: p, nom: e.nom }, e.photo, 'carnet-globe-photo', pres(p));
    });
    var bateau = fin && R.modele && lib.Model3DElement;
    if (bateau) {
      // Pour Google, le sol du large est le fond de la mer : le bateau se pose au niveau zéro, pas au sol. Il grandit quand on s'éloigne, sinon il disparaîtrait à quelques centaines de mètres.
      var taille = function () { return Math.min(20000, Math.max(1, carte.range / 350)); };
      var avant = chemin.slice(0, -1).reverse().find(function (p) { return p.lat !== fin.lat || p.lng !== fin.lng; }) || fin;
      var cap = Math.atan2((((fin.lng - avant.lng) % 360 + 540) % 360 - 180) * Math.cos(fin.lat * Math.PI / 180), fin.lat - avant.lat) * 180 / Math.PI;
      // Un fichier glTF a sa hauteur sur l'axe Y ; Google attend la hauteur sur Z, d'où les 270°.
      var coque = new lib.Model3DElement({ src: R.modele, position: { lat: fin.lat, lng: fin.lng, altitude: 0 }, altitudeMode: 'ABSOLUTE', orientation: { heading: (cap + 630) % 360, tilt: 270, roll: 0 }, scale: taille() });
      carte.append(coque);
      carte.addEventListener('gmp-rangechange', function () { coque.scale = taille(); });
    } else if (fin && R.bateau) poser({ position: { lat: fin.lat, lng: fin.lng }, nom: 'Le bateau' }, R.bateau, 'carnet-globe-photo est-bateau', pres(fin));
    // Pour la 3D, Google écrit un refus de clé dans la console, sans aucun événement. Le seul signe : ses éléments ne se créent plus.
    var guet = setInterval(function () { if (refus(lib)) refuser(); }, 300), fini = function () { clearInterval(guet); };
    var refuser = function () { fini(); dire(scene, REFUS); };
    setTimeout(fini, 60000);
    carte.addEventListener('gmp-steadychange', function (e) { if (e.isSteady) fini(); });
    carte.addEventListener('gmp-error', refuser);
    var b = function (t, nom, f) { var x = el('button', { type: 'button', textContent: t, title: nom, onclick: f }); x.setAttribute('aria-label', nom); return x; };
    // D'abord à la verticale : Google donne alors l'altitude du sol sous le bateau, qui peut être à quai ou à terre.
    var approcher = function () {
      var ms = calme ? 0 : 3000, la = function (h) { return { lat: fin.lat, lng: fin.lng, altitude: h }; };
      voler({ center: la(0), range: 2500, tilt: 0, heading: 0 }, ms);
      var moi = ordre;
      setTimeout(function () {
        if (!carte || ordre !== moi) return;
        var h = Math.max(0, carte.center.altitude || 0);
        coque.position = la(h);
        voler({ center: la(h + 9), range: 130, tilt: 72, heading: 0 }, 2500);
      }, ms + 900);
    };
    var barre = el('div', { className: 'carnet-globe-barre' }, [
      b('+', 'Zoomer', function () { voler({ range: carte.range / 1.8 }); }), b('−', 'Dézoomer', function () { voler({ range: Math.min(LOIN, carte.range * 1.8) }); }),
      b('◢', "Incliner, jusqu'à l'horizon, puis remettre à plat", function () { voler({ tilt: [45, 67, 82].find(function (t) { return t > carte.tilt + 5; }) || 0 }); }), b('N', 'Remettre le nord en haut', function () { voler({ heading: 0 }); }),
    ]);
    var bas = el('div', { className: 'carnet-globe-bas' }, [b('Tout le trajet', 'Tout le trajet', function () { voler(vue(), 2000); })]);
    if (fin) bas.append(b('Voir le bateau', 'Voir le bateau', bateau ? approcher : function () { voler(Object.assign(pres(fin), { range: 3000 }), 3500); }));
    scene.replaceChildren(carte, barre, bas);
  }
  function refus(lib) { try { new lib.MarkerInteractiveElement({ position: { lat: 0, lng: 0 } }); return false; } catch (e) { return true; } }
  function dire(scene, t) { scene.replaceChildren(el('p', { className: 'carnet-globe-mot', textContent: t })); carte = null; boite = null; }

  function ouvrir() {
    if (!boite) {
      var scene = el('div', { className: 'carnet-globe-scene' }), fermer = el('button', { type: 'button', className: 'carnet-globe-fermer', textContent: 'Revenir au carnet' });
      var d = boite = el('dialog', { className: 'carnet-globe' }, [scene, fermer]);
      d.setAttribute('aria-label', 'Vue 3D du trajet');
      fermer.onclick = function () { d.close(); };
      d.addEventListener('close', function () { if (boite !== d) d.remove(); bouton.focus(); });
      var oui = el('button', { type: 'button', textContent: 'Ouvrir la vue 3D' });
      oui.onclick = function () {
        scene.replaceChildren(el('p', { className: 'carnet-globe-mot', textContent: 'Le globe arrive…' }));
        charger().then(function (lib) { try { dessiner(lib, scene); } catch (e) { console.error(e); throw new Error(refus(lib) ? REFUS : 'La vue 3D a une panne, sans rapport avec la clé. Prévenez le responsable du carnet.'); } }).catch(function (e) { dire(scene, e.message); });
      };
      scene.append(el('div', { className: 'carnet-globe-accord' }, [el('h2', { textContent: 'Le trajet en 3D' }),
        el('p', { textContent: "Cette vue vient de Google. En l'ouvrant, Google reçoit votre adresse IP et les endroits que vous regardez, donc ceux du trajet." }), oui]));
      document.body.append(d);
    }
    boite.showModal();
  }
  bouton.hidden = false;
  bouton.addEventListener('click', ouvrir);
})();
