(function () {
  'use strict';
  var aide = document.querySelector('.carnet-installer');
  if (!aide) return;
  if (navigator.standalone) { aide.hidden = true; return; }
  // Ne garder que le mode d'emploi de ce téléphone, s'il est reconnu.
  var iphone = /iPhone|iPad|iPod/.test(navigator.userAgent), android = /Android/.test(navigator.userAgent);
  if (iphone) aide.querySelector('[data-android]').hidden = true;
  if (android) aide.querySelector('[data-iphone]').hidden = true;

  // Android propose un vrai bouton d'installation.
  var ligne = aide.querySelector('[data-installer]'), invite = null;
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    invite = e;
    ligne.hidden = false;
    aide.querySelector('[data-android]').hidden = true;
  });
  ligne.querySelector('button').addEventListener('click', function () { if (invite) { invite.prompt(); invite = null; ligne.hidden = true; aide.querySelector('[data-android]').hidden = false; } });
  window.addEventListener('appinstalled', function () { aide.hidden = true; });
})();
