/**
 * Arusha Dream Football Centre - Portal PWA, Match-Over Notifications & Mobile App UI
 */
(function () {
  var btn = document.getElementById('mobileMenuBtn');
  var moreBtn = document.getElementById('mobileMoreBtn');
  var closeBtn = document.getElementById('sidebarCloseBtn');
  var sidebar = document.getElementById('portalSidebar');
  var backdrop = document.getElementById('sidebarBackdrop');

  function toggleSidebar(forceClose) {
    if (!sidebar || !backdrop) return;
    if (forceClose) {
      sidebar.classList.remove('open');
      backdrop.classList.remove('open');
      document.body.classList.remove('drawer-open');
    } else {
      var willOpen = !sidebar.classList.contains('open');
      sidebar.classList.toggle('open', willOpen);
      backdrop.classList.toggle('open', willOpen);
      document.body.classList.toggle('drawer-open', willOpen);
    }
  }

  if (btn) btn.addEventListener('click', function () { toggleSidebar(false); });
  if (moreBtn) moreBtn.addEventListener('click', function () { toggleSidebar(false); });
  if (closeBtn) closeBtn.addEventListener('click', function () { toggleSidebar(true); });
  if (backdrop) backdrop.addEventListener('click', function () { toggleSidebar(true); });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      toggleSidebar(true);
      closeNotifPanel();
      closeIosModal();
    }
  });

  // Universal Show / Hide Password Toggle for every password field in the portal
  document.querySelectorAll('input[type="password"]').forEach(function (inp) {
    if (inp.dataset.pwToggleInit === '1') return;
    if (inp.parentElement && inp.parentElement.querySelector('.pw-toggle-btn, .toggle-pw')) {
      inp.dataset.pwToggleInit = '1';
      return;
    }
    inp.dataset.pwToggleInit = '1';

    var wrap = document.createElement('div');
    wrap.className = 'pw-input-wrap';
    inp.parentNode.insertBefore(wrap, inp);
    wrap.appendChild(inp);

    var toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'pw-toggle-btn';
    toggle.setAttribute('aria-label', 'Show password');
    toggle.setAttribute('aria-pressed', 'false');
    toggle.setAttribute('title', 'Show password');
    toggle.innerHTML = '<i class="fa fa-eye" aria-hidden="true"></i>';

    toggle.addEventListener('click', function () {
      var show = inp.type === 'password';
      inp.type = show ? 'text' : 'password';
      toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
      toggle.setAttribute('title', show ? 'Hide password' : 'Show password');
      toggle.innerHTML = show
        ? '<i class="fa fa-eye-slash" aria-hidden="true"></i>'
        : '<i class="fa fa-eye" aria-hidden="true"></i>';
    });

    wrap.appendChild(toggle);
  });

  // Confirm delete actions
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form && form.dataset && form.dataset.confirm) {
      if (!window.confirm(form.dataset.confirm)) {
        e.preventDefault();
      }
    }
  });

  // Styled Image Uploader: pre-upload looping optimizer (<= 350 KB) + live preview
  var MAX_UPLOAD_BYTES = 350 * 1024;

  function formatKb(bytes) {
    return bytes >= 1024 * 1024
      ? (bytes / (1024 * 1024)).toFixed(2) + ' MB'
      : Math.round(bytes / 1024) + ' KB';
  }

  function optimizeImageFileClient(file, maxBytes) {
    return new Promise(function (resolve) {
      if (!file || !file.type || file.type.indexOf('image/') !== 0 || file.type === 'image/gif' || file.size <= maxBytes) {
        resolve({ file: file, optimized: false });
        return;
      }
      if (typeof document.createElement('canvas').toBlob !== 'function' || typeof DataTransfer === 'undefined') {
        resolve({ file: file, optimized: false });
        return;
      }

      var objectUrl = URL.createObjectURL(file);
      var image = new Image();
      image.onload = function () {
        URL.revokeObjectURL(objectUrl);
        var origW = image.naturalWidth || image.width;
        var origH = image.naturalHeight || image.height;
        if (!origW || !origH) {
          resolve({ file: file, optimized: false });
          return;
        }

        // Check if PNG actually has transparent pixels
        var isPng = file.type === 'image/png';
        var hasAlpha = false;
        if (isPng) {
          try {
            var testC = document.createElement('canvas');
            testC.width = Math.min(origW, 64);
            testC.height = Math.min(origH, 64);
            var tctx = testC.getContext('2d');
            tctx.drawImage(image, 0, 0, testC.width, testC.height);
            var px = tctx.getImageData(0, 0, testC.width, testC.height).data;
            for (var p = 3; p < px.length; p += 16) {
              if (px[p] < 250) { hasAlpha = true; break; }
            }
          } catch (e) {}
        }

        var outMime = (file.type === 'image/webp') ? 'image/webp' : (hasAlpha ? 'image/png' : 'image/jpeg');
        var outExt = outMime === 'image/webp' ? '.webp' : (outMime === 'image/png' ? '.png' : '.jpg');
        var maxOrig = Math.max(origW, origH);
        var edges = [maxOrig, 1920, 1600, 1400, 1200, 1024, 860, 720, 600, 480].filter(function (v, i, arr) {
          return v <= maxOrig && arr.indexOf(v) === i;
        });
        var qualities = outMime === 'image/png' ? [1.0] : [0.86, 0.78, 0.70, 0.62, 0.54, 0.46, 0.38, 0.30];

        var bestBlob = null;
        var eIdx = 0;
        var qIdx = 0;

        function nextStep() {
          if (eIdx >= edges.length) {
            finish();
            return;
          }
          var edge = edges[eIdx];
          var scale = Math.min(1, edge / maxOrig);
          var w = Math.max(1, Math.round(origW * scale));
          var h = Math.max(1, Math.round(origH * scale));
          var canvas = document.createElement('canvas');
          canvas.width = w;
          canvas.height = h;
          var ctx = canvas.getContext('2d');
          if (outMime === 'image/jpeg') {
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, w, h);
          }
          ctx.drawImage(image, 0, 0, w, h);

          var q = qualities[qIdx];
          canvas.toBlob(function (blob) {
            if (blob && (!bestBlob || blob.size < bestBlob.size)) {
              bestBlob = blob;
            }
            if (blob && blob.size <= maxBytes) {
              finish();
              return;
            }
            qIdx++;
            if (qIdx >= qualities.length) {
              qIdx = 0;
              eIdx++;
            }
            nextStep();
          }, outMime, q);
        }

        function finish() {
          if (!bestBlob || bestBlob.size >= file.size) {
            resolve({ file: file, optimized: false });
            return;
          }
          var baseName = (file.name || 'image').replace(/\.[^.]+$/, '');
          var optFile = new File([bestBlob], baseName + outExt, { type: outMime, lastModified: Date.now() });
          resolve({ file: optFile, optimized: true, origSize: file.size, newSize: optFile.size });
        }

        nextStep();
      };
      image.onerror = function () {
        URL.revokeObjectURL(objectUrl);
        resolve({ file: file, optimized: false });
      };
      image.src = objectUrl;
    });
  }

  document.querySelectorAll('[data-upload-zone]').forEach(function (zone) {
    var input = zone.querySelector('.img-upload-input');
    var previewWrap = zone.querySelector('[data-upload-preview]');
    var img = zone.querySelector('[data-upload-img]');
    var nameLabel = zone.querySelector('[data-upload-name]');
    var hintEl = zone.querySelector('.img-upload-hint');
    if (!input) return;

    function showPreview(file) {
      if (!file) return;
      if (nameLabel) nameLabel.textContent = file.name + ' (' + formatKb(file.size) + ')';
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
      if (!input.files || !input.files[0]) return;
      var origFile = input.files[0];
      showPreview(origFile);

      if (origFile.size > MAX_UPLOAD_BYTES && origFile.type && origFile.type.indexOf('image/') === 0) {
        var parentForm = input.closest('form');
        var submitBtns = parentForm ? parentForm.querySelectorAll('button[type="submit"], input[type="submit"]') : [];
        submitBtns.forEach(function (b) { b.disabled = true; });
        if (hintEl) {
          hintEl.textContent = 'Optimizing ' + formatKb(origFile.size) + ' down to <= 350 KB before upload...';
          hintEl.style.color = '#15803d';
        }

        optimizeImageFileClient(origFile, MAX_UPLOAD_BYTES).then(function (res) {
          if (res && res.optimized && res.file) {
            try {
              var dt = new DataTransfer();
              dt.items.add(res.file);
              input.files = dt.files;
              showPreview(res.file);
              if (hintEl) {
                hintEl.textContent = 'Optimized before upload: ' + formatKb(res.origSize) + ' -> ' + formatKb(res.newSize);
                hintEl.style.color = '#15803d';
              }
            } catch (e) {}
          } else if (hintEl) {
            hintEl.textContent = 'Ready to upload (' + formatKb(origFile.size) + ')';
          }
          submitBtns.forEach(function (b) { b.disabled = false; });
        });
      }
    });

    ['dragenter', 'dragover'].forEach(function (evtName) {
      zone.addEventListener(evtName, function () { zone.classList.add('is-dragover'); });
    });
    ['dragleave', 'drop'].forEach(function (evtName) {
      zone.addEventListener(evtName, function () { zone.classList.remove('is-dragover'); });
    });
  });

  // Auto-label portal tables for clean mobile stacked-card rendering
  document.querySelectorAll('.portal-table').forEach(function (table) {
    var headers = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) {
      return (th.textContent || '').replace(/\s+/g, ' ').trim();
    });
    if (!headers.length) return;

    table.querySelectorAll('tbody tr').forEach(function (tr) {
      var cells = tr.querySelectorAll('td');
      if (cells.length === 1 && cells[0].hasAttribute('colspan')) {
        tr.classList.add('mobile-empty-row');
        return;
      }
      cells.forEach(function (td, idx) {
        if (!td.getAttribute('data-label') && headers[idx]) {
          td.setAttribute('data-label', headers[idx]);
        }
      });
    });
  });

  // ========================================================================
  // PWA REGISTRATION & ONE-TAP PHONE INSTALL PROMPT
  // ========================================================================
  var swRegistration = null;
  var deferredInstallPrompt = null;
  var installButtons = Array.prototype.slice.call(document.querySelectorAll('[data-pwa-install]'));
  var iosModal = document.getElementById('iosInstallModal');
  var iosClose = document.getElementById('iosInstallClose');
  var iosDone = document.getElementById('iosInstallDone');

  function isStandaloneMode() {
    return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
      || window.navigator.standalone === true;
  }

  function isIosSafari() {
    var ua = window.navigator.userAgent || '';
    var isIos = /iphone|ipad|ipod/i.test(ua);
    var isWebkit = /webkit/i.test(ua);
    var isOther = /crios|fxios|edgios/i.test(ua);
    return isIos && isWebkit && !isOther;
  }

  function setInstallButtonsVisible(show) {
    installButtons.forEach(function (el) {
      el.hidden = !show;
    });
  }

  function closeIosModal() {
    if (iosModal) iosModal.hidden = true;
  }
  if (iosClose) iosClose.addEventListener('click', closeIosModal);
  if (iosDone) iosDone.addEventListener('click', closeIosModal);
  if (iosModal) {
    iosModal.addEventListener('click', function (e) {
      if (e.target === iosModal) closeIosModal();
    });
  }

  if ('serviceWorker' in navigator && window.location.pathname.indexOf('/applicant/') === -1) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('./sw.js', { scope: './' })
        .then(function (reg) { swRegistration = reg; })
        .catch(function () { /* Non-HTTPS or restricted context */ });
    });
  }

  if (!isStandaloneMode() && isIosSafari()) {
    setInstallButtonsVisible(true);
  }

  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferredInstallPrompt = e;
    setInstallButtonsVisible(true);
  });

  window.addEventListener('appinstalled', function () {
    deferredInstallPrompt = null;
    setInstallButtonsVisible(false);
  });

  installButtons.forEach(function (el) {
    el.addEventListener('click', function () {
      if (deferredInstallPrompt) {
        deferredInstallPrompt.prompt();
        deferredInstallPrompt.userChoice.then(function () {
          deferredInstallPrompt = null;
          setInstallButtonsVisible(false);
        }).catch(function () {});
      } else if (isIosSafari() && iosModal) {
        toggleSidebar(true);
        iosModal.hidden = false;
      }
    });
  });

  // ========================================================================
  // MATCH-FINISHED NOTIFICATIONS & LIVE ALERT CENTER (ADMIN PORTAL ONLY)
  // ========================================================================
  if (!document.body || document.body.getAttribute('data-portal-auth') !== '1') {
    return;
  }

  var notifBtn = document.getElementById('portalNotifBtn');
  var notifBadge = document.getElementById('portalNotifBadge');
  var notifPanel = document.getElementById('portalNotifPanel');
  var notifBody = document.getElementById('portalNotifBody');
  var enablePushBtn = document.getElementById('enablePushBtn');
  var toastHost = document.getElementById('matchAlertToastHost');
  var NOTIFIED_STORAGE_KEY = 'adfc_notified_finished_matches_v1';
  var fulltimeTimers = [];

  function closeNotifPanel() {
    if (!notifPanel || !notifBtn) return;
    notifPanel.hidden = true;
    notifBtn.setAttribute('aria-expanded', 'false');
  }

  if (notifBtn && notifPanel) {
    notifBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      var willOpen = notifPanel.hidden;
      notifPanel.hidden = !willOpen;
      notifBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      if (willOpen) {
        pollPortalNotifications(false);
      }
    });
    document.addEventListener('click', function (e) {
      if (!notifPanel.hidden && !notifPanel.contains(e.target) && e.target !== notifBtn) {
        closeNotifPanel();
      }
    });
  }

  function updateEnableButtonUI() {
    if (!enablePushBtn) return;
    if (!('Notification' in window)) {
      enablePushBtn.hidden = true;
      return;
    }
    if (Notification.permission === 'granted') {
      enablePushBtn.innerHTML = '<i class="fa fa-check-circle"></i> Alerts On';
      enablePushBtn.classList.add('is-granted');
      enablePushBtn.disabled = true;
    } else if (Notification.permission === 'denied') {
      enablePushBtn.innerHTML = '<i class="fa fa-bell-slash-o"></i> Blocked';
      enablePushBtn.classList.add('is-denied');
    } else {
      enablePushBtn.innerHTML = '<i class="fa fa-bell"></i> Enable Alerts';
    }
  }

  if (enablePushBtn) {
    updateEnableButtonUI();
    enablePushBtn.addEventListener('click', function () {
      if (!('Notification' in window)) return;
      Notification.requestPermission().then(function (perm) {
        updateEnableButtonUI();
        if (perm === 'granted') {
          dispatchOsNotification(
            'ADFC Match Alerts Enabled',
            'You will be notified automatically when a match finishes so you can enter the final score.',
            'adfc-alerts-enabled',
            './matches.php'
          );
          pollPortalNotifications(true);
        }
      }).catch(function () {});
    });
  }

  function getNotifiedMap() {
    try {
      return JSON.parse(window.localStorage.getItem(NOTIFIED_STORAGE_KEY) || '{}') || {};
    } catch (e) {
      return {};
    }
  }

  function markMatchNotified(id) {
    try {
      var map = getNotifiedMap();
      map[String(id)] = Date.now();
      window.localStorage.setItem(NOTIFIED_STORAGE_KEY, JSON.stringify(map));
    } catch (e) {}
  }

  function dispatchOsNotification(title, body, tag, url) {
    if (!('Notification' in window) || Notification.permission !== 'granted') {
      return false;
    }
    try {
      if (swRegistration && swRegistration.active) {
        swRegistration.active.postMessage({
          type: 'SHOW_NOTIFICATION',
          title: title,
          body: body,
          tag: tag,
          url: url || './matches.php',
          requireInteraction: true
        });
        return true;
      }
      var n = new Notification(title, {
        body: body,
        icon: './assets/icons/icon-192.png',
        tag: tag
      });
      n.onclick = function () {
        window.focus();
        window.location.href = url || './matches.php';
      };
      return true;
    } catch (e) {
      return false;
    }
  }

  function showInAppMatchToast(match) {
    if (!toastHost) return;
    if (toastHost.querySelector('[data-toast-match="' + match.id + '"]')) return;

    var card = document.createElement('div');
    card.className = 'match-alert-toast';
    card.setAttribute('data-toast-match', String(match.id));
    card.innerHTML =
      '<div class="match-alert-toast-icon"><i class="fa fa-futbol-o"></i></div>' +
      '<div class="match-alert-toast-body">' +
        '<strong>Full Time — Update Score</strong>' +
        '<span>' + escapeHtml(match.home_team + ' vs ' + match.opponent) + ' (' + escapeHtml(match.category) + ') has ended.</span>' +
      '</div>' +
      '<div class="match-alert-toast-actions">' +
        '<a href="' + escapeHtml(match.url || 'matches.php') + '" class="btn btn-sm btn-primary">Enter Score</a>' +
        '<button type="button" class="toast-dismiss-btn" aria-label="Dismiss">&times;</button>' +
      '</div>';

    var dismiss = card.querySelector('.toast-dismiss-btn');
    if (dismiss) {
      dismiss.addEventListener('click', function () { card.remove(); });
    }
    toastHost.appendChild(card);
  }

  function escapeHtml(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function renderNotifPanel(data) {
    if (!notifBody) return;
    var items = [];
    var awaiting = data.awaiting_matches || [];
    var live = data.live_matches || [];
    var counts = data.counts || {};

    awaiting.forEach(function (m) {
      items.push(
        '<a class="notif-item is-urgent" href="' + escapeHtml(m.url || 'matches.php') + '">' +
          '<span class="notif-item-ico green"><i class="fa fa-flag-checkered"></i></span>' +
          '<span class="notif-item-text">' +
            '<strong>Match Ended: ' + escapeHtml(m.home_team + ' vs ' + m.opponent) + '</strong>' +
            '<small>' + escapeHtml(m.category) + ' &bull; Tap to enter final score</small>' +
          '</span>' +
        '</a>'
      );
    });

    live.forEach(function (m) {
      items.push(
        '<a class="notif-item" href="matches.php">' +
          '<span class="notif-item-ico red"><i class="fa fa-circle"></i></span>' +
          '<span class="notif-item-text">' +
            '<strong>Live Now: ' + escapeHtml(m.home_team + ' vs ' + m.opponent) + '</strong>' +
            '<small>' + escapeHtml(m.category) + ' &bull; Alert ready at full time</small>' +
          '</span>' +
        '</a>'
      );
    });

    if (counts.registrations > 0) {
      items.push(
        '<a class="notif-item" href="registrations.php?status=pending">' +
          '<span class="notif-item-ico gold"><i class="fa fa-id-card-o"></i></span>' +
          '<span class="notif-item-text">' +
            '<strong>' + counts.registrations + ' Pending Application' + (counts.registrations > 1 ? 's' : '') + '</strong>' +
            '<small>Tap to review and approve or reject</small>' +
          '</span>' +
        '</a>'
      );
    }

    if (counts.messages > 0) {
      items.push(
        '<a class="notif-item" href="messages.php">' +
          '<span class="notif-item-ico blue"><i class="fa fa-envelope"></i></span>' +
          '<span class="notif-item-text">' +
            '<strong>' + counts.messages + ' Unread Contact Message' + (counts.messages > 1 ? 's' : '') + '</strong>' +
            '<small>Tap to read inbox</small>' +
          '</span>' +
        '</a>'
      );
    }

    if (counts.pledges > 0) {
      items.push(
        '<a class="notif-item" href="sponsors.php#pledges">' +
          '<span class="notif-item-ico pink"><i class="fa fa-heart"></i></span>' +
          '<span class="notif-item-text">' +
            '<strong>' + counts.pledges + ' New Sponsor Pledge' + (counts.pledges > 1 ? 's' : '') + '</strong>' +
            '<small>Tap to view support inquiries</small>' +
          '</span>' +
        '</a>'
      );
    }

    if (!items.length) {
      notifBody.innerHTML = '<div class="notif-empty"><i class="fa fa-check-circle" style="color:#16a34a;"></i> All caught up! No pending match scores or unread alerts.</div>';
    } else {
      notifBody.innerHTML = items.join('');
    }
  }

  function updateLiveBadges(counts) {
    if (!counts) return;
    if (notifBadge) {
      var total = counts.total_alerts || 0;
      notifBadge.hidden = total <= 0;
      notifBadge.textContent = total > 99 ? '99+' : String(total);
    }
    var mBadge = document.querySelector('[data-bottom-badge="matches"]');
    if (mBadge) {
      mBadge.hidden = !(counts.awaiting_results > 0);
      mBadge.textContent = String(counts.awaiting_results || 0);
    }
    var rBadge = document.querySelector('[data-bottom-badge="registrations"]');
    if (rBadge) {
      rBadge.hidden = !(counts.registrations > 0);
      rBadge.textContent = String(counts.registrations || 0);
    }
  }

  function scheduleFullTimeChecks(liveMatches) {
    fulltimeTimers.forEach(function (t) { clearTimeout(t); });
    fulltimeTimers = [];
    (liveMatches || []).forEach(function (m) {
      if (!m.fulltime_iso) return;
      var msLeft = new Date(m.fulltime_iso).getTime() - Date.now();
      if (msLeft > 0 && msLeft <= 6 * 3600 * 1000) {
        fulltimeTimers.push(setTimeout(function () {
          pollPortalNotifications(true);
        }, msLeft + 2500));
      }
    });
  }

  function pollPortalNotifications(triggerAlerts) {
    fetch('api/notifications.php', { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (data) {
        if (!data || !data.ok) return;
        updateLiveBadges(data.counts);
        renderNotifPanel(data);
        scheduleFullTimeChecks(data.live_matches);

        if (triggerAlerts && data.awaiting_matches && data.awaiting_matches.length) {
          var notified = getNotifiedMap();
          data.awaiting_matches.forEach(function (m) {
            if (!notified[String(m.id)]) {
              markMatchNotified(m.id);
              dispatchOsNotification(
                'Full Time! Update Match Score',
                m.home_team + ' vs ' + m.opponent + ' (' + m.category + ') is over. Tap to enter the final result.',
                'adfc-match-ended-' + m.id,
                './' + (m.url || 'matches.php')
              );
              // Show calm in-app toast unless already on matches.php
              if (window.location.pathname.indexOf('matches.php') === -1) {
                showInAppMatchToast(m);
              }
            }
          });
        }
      })
      .catch(function () {});
  }

  pollPortalNotifications(true);
  setInterval(function () { pollPortalNotifications(true); }, 60000);
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') {
      pollPortalNotifications(true);
    }
  });
})();
