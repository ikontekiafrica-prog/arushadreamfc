/**
 * Arusha Dream Football Centre - Admin Portal UI Helpers
 */
(function () {
  var btn = document.getElementById('mobileMenuBtn');
  var sidebar = document.getElementById('portalSidebar');
  var backdrop = document.getElementById('sidebarBackdrop');

  function toggleSidebar(forceClose) {
    if (!sidebar || !backdrop) return;
    if (forceClose) {
      sidebar.classList.remove('open');
      backdrop.classList.remove('open');
    } else {
      sidebar.classList.toggle('open');
      backdrop.classList.toggle('open');
    }
  }

  if (btn) {
    btn.addEventListener('click', function () { toggleSidebar(false); });
  }
  if (backdrop) {
    backdrop.addEventListener('click', function () { toggleSidebar(true); });
  }

  // Confirm delete actions
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form && form.dataset && form.dataset.confirm) {
      if (!window.confirm(form.dataset.confirm)) {
        e.preventDefault();
      }
    }
  });

  // Styled Image Uploader: live preview + drag-and-drop highlight
  document.querySelectorAll('[data-upload-zone]').forEach(function (zone) {
    var input = zone.querySelector('.img-upload-input');
    var previewWrap = zone.querySelector('[data-upload-preview]');
    var img = zone.querySelector('[data-upload-img]');
    var nameLabel = zone.querySelector('[data-upload-name]');
    if (!input) return;

    function handleFile(file) {
      if (!file) return;
      if (nameLabel) nameLabel.textContent = file.name;
      if (file.type && file.type.indexOf('image/') === 0 && window.FileReader) {
        var reader = new FileReader();
        reader.onload = function (ev) {
          if (img) img.src = ev.target.result;
          if (previewWrap) previewWrap.classList.add('has-image');
        };
        reader.readAsDataURL(file);
      }
    }

    input.addEventListener('change', function () {
      if (input.files && input.files[0]) {
        handleFile(input.files[0]);
      }
    });

    ['dragenter', 'dragover'].forEach(function (evtName) {
      zone.addEventListener(evtName, function () {
        zone.classList.add('is-dragover');
      });
    });
    ['dragleave', 'drop'].forEach(function (evtName) {
      zone.addEventListener(evtName, function () {
        zone.classList.remove('is-dragover');
      });
    });
  });
})();
