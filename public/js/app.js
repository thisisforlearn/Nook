// Nook — client-side enhancements
(function () {
  'use strict';

  // Auto-dismiss flash messages after 6 seconds
  setTimeout(function () {
    var flashes = document.querySelectorAll('.flash');
    flashes.forEach(function (flash) {
      flash.style.transition = 'opacity 0.4s ease';
      flash.style.opacity = '0';
      setTimeout(function () {
        if (flash.parentNode) flash.parentNode.removeChild(flash);
      }, 400);
    });
  }, 6000);

  // Confirm destructive actions
  var forms = document.querySelectorAll('form[onsubmit*="confirm"]');
  forms.forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (!confirm('Are you sure?')) {
        e.preventDefault();
      }
    });
  });

  // Mobile nav toggle
  var toggle = document.getElementById('nav-toggle');
  var nav = document.getElementById('main-nav');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.contains('open');
      nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', !open);
    });
    // Close nav when clicking a link
    nav.querySelectorAll('a, button').forEach(function (el) {
      el.addEventListener('click', function () {
        nav.classList.remove('open');
        toggle.setAttribute('aria-expanded', 'false');
      });
    });
  }

  // Service worker registration (for offline support)
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('/sw.js').then(function (reg) {
        console.log('ServiceWorker registered with scope: ' + reg.scope);
      }, function (err) {
        console.log('ServiceWorker registration failed: ', err);
      });
    });
  }

  // Prevent double-submit on forms
  var forms = document.querySelectorAll('form');
  forms.forEach(function (form) {
    form.addEventListener('submit', function () {
      var btn = form.querySelector('button[type="submit"]');
      if (btn) {
        btn.disabled = true;
        btn.textContent = btn.textContent + '…';
      }
    });
  });

  // Add loading state to upload button
  var uploadForm = document.querySelector('form[enctype="multipart/form-data"]');
  if (uploadForm) {
    uploadForm.addEventListener('submit', function () {
      var btn = uploadForm.querySelector('button[type="submit"]');
      if (btn) {
        btn.disabled = true;
        btn.textContent = 'Uploading…';
      }
    });
  }
})();
