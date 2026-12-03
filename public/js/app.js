// Nook — client-side enhancements
(function () {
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
})();
