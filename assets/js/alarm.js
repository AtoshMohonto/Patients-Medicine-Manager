/* Dose alarms: rings inside the open app, and registers the device for notifications
 * that the server sends while the app is closed. Settings come from window.MM_ALARM. */
(function () {
  'use strict';

  var cfg = window.MM_ALARM;
  if (!cfg) return;

  var MODAL_ID = 'mm-alarm-modal';
  var pushKey = null;
  var timer = null;

  function store(key, value) {
    try {
      if (value === undefined) return window.localStorage.getItem(key);
      window.localStorage.setItem(key, value);
    } catch (e) {}
    return null;
  }

  function api(body) {
    return fetch(cfg.api, body ? {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrf },
      body: JSON.stringify(body)
    } : { cache: 'no-store' }).then(function (res) {
      return res.json().then(function (data) {
        if (!res.ok || !data.ok) {
          var err = new Error(data.error || 'Request failed.');
          err.status = res.status;
          throw err;
        }
        return data;
      });
    });
  }

  // ── Sound ──────────────────────────────────────────────────────────────────
  var audio = null;
  var soundTimer = null;

  function audioContext() {
    var Ctx = window.AudioContext || window.webkitAudioContext;
    if (!audio && Ctx) audio = new Ctx();
    // Browsers keep sound off until the page has been touched once
    if (audio && audio.state === 'suspended') audio.resume().catch(function () {});
    return audio;
  }

  function beep() {
    var ctx = audioContext();
    if (ctx && ctx.state === 'running') {
      [0, 0.22, 0.44].forEach(function (delay) {
        var osc = ctx.createOscillator();
        var gain = ctx.createGain();
        var at = ctx.currentTime + delay;
        osc.frequency.value = 880;
        gain.gain.setValueAtTime(0.0001, at);
        gain.gain.exponentialRampToValueAtTime(0.5, at + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, at + 0.17);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start(at);
        osc.stop(at + 0.18);
      });
    }
    if (navigator.vibrate) {
      try { navigator.vibrate([200, 100, 200]); } catch (e) {}
    }
  }

  document.addEventListener('pointerdown', function () { if (audio) audioContext(); });

  // Rings for one minute, or until the alarm window is closed in any way
  function startRinging() {
    window.clearInterval(soundTimer);
    var left = 40;
    beep();
    soundTimer = window.setInterval(function () {
      var modal = document.getElementById(MODAL_ID);
      if (--left <= 0 || !modal || !modal.classList.contains('is-open')) {
        window.clearInterval(soundTimer);
        return;
      }
      beep();
    }, 1500);
  }

  function ring(alarm) {
    var list = document.getElementById('mm-alarm-list');
    if (!list) return;
    document.getElementById('mm-alarm-title').textContent = alarm.title;
    list.textContent = '';
    alarm.doses.forEach(function (d) {
      var li = document.createElement('li');
      li.className = 'rounded-2xl bg-slate-50 p-3';
      var name = document.createElement('p');
      name.className = 'text-sm font-semibold text-slate-900';
      name.textContent = d.name;
      var info = document.createElement('p');
      info.className = 'text-xs text-slate-500';
      info.textContent = [d.dose, d.timing, d.patient || 'Myself'].filter(Boolean).join(' · ');
      li.appendChild(name);
      li.appendChild(info);
      list.appendChild(li);
    });
    window.mmOpenModal(MODAL_ID);
    startRinging();

    // In a background tab, also show a system notification
    if (document.hidden && 'Notification' in window && Notification.permission === 'granted' && navigator.serviceWorker) {
      navigator.serviceWorker.ready.then(function (reg) {
        return reg.showNotification(window.mmT('Time for your ' + alarm.title.charAt(0).toLowerCase() + alarm.title.slice(1)), {
          body: alarm.doses.map(function (d) { return d.name + ' — ' + d.dose; }).join('\n'),
          tag: 'mm-alarm',
          requireInteraction: true
        });
      }).catch(function () {});
    }
  }

  // ── Checking ───────────────────────────────────────────────────────────────
  function check() {
    window.clearTimeout(timer);
    api().then(function (data) {
      pushKey = data.push_key;
      var rungKey = 'mm_alarm_rung_' + cfg.user;
      var rung = (store(rungKey) || '').split(',');
      var fresh = data.due.filter(function (a) { return rung.indexOf(a.key) === -1; });
      if (fresh.length) {
        store(rungKey, rung.concat(fresh.map(function (a) { return a.key; })).slice(-12).join(','));
        ring({
          title: fresh.length === 1 ? fresh[0].title : 'Medicines due now',
          doses: fresh.reduce(function (all, a) { return all.concat(a.doses); }, [])
        });
      }
      syncDevice(false).catch(function () {});
      // At most 10 minutes apart, which also keeps the sign-in alive while the app is open
      timer = window.setTimeout(check, Math.min(data.next === null ? 600 : data.next + 1, 600) * 1000);
    }).catch(function (err) {
      if (err.status !== 401) timer = window.setTimeout(check, 60000);
    });
  }

  // ── Notifications on this device ───────────────────────────────────────────
  function pushSupported() {
    return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  }

  function keyBytes(key) {
    var raw = window.atob(key.replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(raw, function (c) { return c.charCodeAt(0); });
  }

  function sameKey(sub, bytes) {
    var current = sub.options && sub.options.applicationServerKey;
    if (!current) return true;
    current = new Uint8Array(current);
    return current.length === bytes.length && current.every(function (b, i) { return b === bytes[i]; });
  }

  // Registers the device if permission was given. Tells the server only when something changed.
  function syncDevice(force) {
    if (!pushSupported() || Notification.permission !== 'granted' || !pushKey) return Promise.resolve(false);
    var bytes = keyBytes(pushKey);
    return navigator.serviceWorker.ready.then(function (reg) {
      return reg.pushManager.getSubscription().then(function (sub) {
        if (sub && !sameKey(sub, bytes)) return sub.unsubscribe().then(function () { return null; });
        return sub;
      }).then(function (sub) {
        return sub || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes });
      });
    }).then(function (sub) {
      var mark = cfg.user + '|' + sub.endpoint;
      if (!force && store('mm_push_device') === mark) return true;
      var json = sub.toJSON();
      return api({ action: 'subscribe', endpoint: sub.endpoint, p256dh: json.keys.p256dh, auth: json.keys.auth }).then(function () {
        store('mm_push_device', mark);
        return true;
      });
    });
  }

  // Signing out on purpose stops this account's alarms on this device
  document.addEventListener('click', function (e) {
    var link = e.target.closest('a[href*="logout=1"]');
    if (!link || !store('mm_push_device') || !pushSupported()) return;
    e.preventDefault();
    var go = function () { window.location.href = link.href; };
    window.setTimeout(go, 2500); // never keep the user waiting for a slow connection
    navigator.serviceWorker.getRegistration().then(function (reg) {
      return reg && reg.pushManager.getSubscription();
    }).then(function (sub) {
      store('mm_push_device', '');
      if (!sub) return null;
      return Promise.all([api({ action: 'unsubscribe', endpoint: sub.endpoint }), sub.unsubscribe()]);
    }).then(go, go);
  });

  // ── Alarm settings page ────────────────────────────────────────────────────
  var statusEl = document.getElementById('alarm-device-status');
  var allowBtn = document.getElementById('alarm-allow');
  var testBtn = document.getElementById('alarm-test');

  function showDeviceStatus(problem) {
    if (!statusEl) return;
    var text;
    var canAsk = false;
    if (problem) {
      text = problem;
      canAsk = true;
    } else if (!window.isSecureContext) {
      text = 'Notifications need a secure (https) address. Here the alarm rings only while the app is open.';
    } else if (!pushSupported()) {
      text = 'This browser has no notifications here. On iPhone, first add the app to the Home Screen and open it from there.';
    } else if (Notification.permission === 'denied') {
      text = 'Notifications are blocked for this site. Allow them in the browser or phone settings, then reload this page.';
    } else if (Notification.permission === 'granted') {
      text = 'Notifications are allowed on this device.';
    } else {
      text = 'Notifications are not allowed on this device yet.';
      canAsk = true;
    }
    statusEl.textContent = text;
    allowBtn.classList.toggle('hidden', !canAsk);
  }

  if (statusEl) {
    showDeviceStatus();

    allowBtn.addEventListener('click', function () {
      Notification.requestPermission().then(function () {
        showDeviceStatus();
        if (Notification.permission !== 'granted') return null;
        return (pushKey ? Promise.resolve() : api().then(function (d) { pushKey = d.push_key; }))
          .then(function () { return syncDevice(true); })
          .then(function () { window.mmToast('This device will receive dose alarms', 'success'); });
      }).catch(function () {
        showDeviceStatus('This device could not be registered for notifications. Check the internet connection and try again.');
      });
    });

    testBtn.addEventListener('click', function () {
      audioContext();
      ring({ title: 'Test alarm', doses: [{ name: 'This is how a dose alarm sounds', dose: 'Test', timing: '', patient: 'Myself' }] });
      if (!pushSupported() || Notification.permission !== 'granted') return;
      syncDevice(true).then(function () { return api({ action: 'test' }); }).then(function (r) {
        if (r.sent > 0) window.mmToast('Test notification sent', 'success');
        else window.mmToast('The test notification could not be delivered', 'error');
      }).catch(function (err) { window.mmToast(err.message || 'Test failed', 'error'); });
    });
  }

  if (cfg.enabled) {
    check();
    // Phones pause timers in the background, so look again when the app comes back
    document.addEventListener('visibilitychange', function () { if (!document.hidden) check(); });
  } else if (statusEl) {
    api().then(function (d) { pushKey = d.push_key; }).catch(function () {});
  }
})();
