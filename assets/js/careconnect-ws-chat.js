/**
 * CareConnect v3.1 — Real-Time WebSocket Chat Client
 * - Authenticates via first-frame JSON (never puts token in URL query string)
 * - Safe textContent rendering (anti-XSS)
 * - Draft-safe send error handling, whitespace & IME Enter guards
 * - Typing auto-expiry + cleanup on disconnect/clear/blur
 * - Polling in-flight lock, stop on 401/403/404, auto-lock when completed
 */
(function () {
  'use strict';

  var cfg = document.getElementById('ccChatConfig');
  var stream = document.getElementById('chatStream');
  if (!cfg || !stream) return;

  stream.scrollTop = stream.scrollHeight;
  if (cfg.dataset.canSend !== '1') return;

  var wsEnabled = cfg.dataset.wsEnabled === '1';
  var wsUrl = cfg.dataset.wsUrl || '';
  var wsToken = cfg.dataset.wsToken || '';
  var pollUrl = cfg.dataset.pollUrl || '';
  var myRole = cfg.dataset.role || 'user';
  var peerLabel = cfg.dataset.peerLabel || 'Participant';
  var lastId = parseInt(cfg.dataset.lastId || '0', 10) || 0;

  var statusBadge = document.getElementById('wsStatusBadge');
  var statusText = document.getElementById('wsStatusText');
  var presenceBadge = document.getElementById('peerPresenceBadge');
  var typingEl = document.getElementById('ccTypingIndicator');
  var errorBox = document.getElementById('ccWsError');
  var form = document.querySelector('.cc-chat-composer');
  var input = form ? form.querySelector('textarea[name="message"]') : null;
  var submitBtn = form ? form.querySelector('button[type="submit"]') : null;

  var seenIds = {};
  stream.querySelectorAll('.cc-msg[data-msg-id]').forEach(function (el) {
    var id = parseInt(el.dataset.msgId || '0', 10);
    if (id > 0) seenIds[id] = true;
  });

  var ws = null;
  var wsReady = false;
  var sessionClosed = false;
  var reconnectAttempts = 0;
  var reconnectTimer = null;
  var pollTimer = null;
  var pollInFlight = false;
  var typingSent = false;
  var typingStopTimer = null;
  var typingHideTimer = null;
  var errorHideTimer = null;

  function showError(msg) {
    if (!errorBox) return;
    errorBox.textContent = String(msg);
    errorBox.hidden = false;
    clearTimeout(errorHideTimer);
    errorHideTimer = setTimeout(function () { errorBox.hidden = true; }, 4500);
  }

  function clearTyping() {
    clearTimeout(typingHideTimer);
    if (typingEl) typingEl.hidden = true;
  }

  function setStatus(mode, label) {
    if (!statusBadge) return;
    statusBadge.className = 'cc-badge ' + (mode === 'ws' ? 'cc-badge-verified' : (mode === 'poll' ? 'cc-badge-new' : 'cc-badge-pending'));
    if (statusText) statusText.textContent = label;
    else statusBadge.textContent = label;
  }

  function lockCompleted() {
    if (sessionClosed) return;
    sessionClosed = true;
    wsReady = false;
    clearTyping();
    if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    if (reconnectTimer) { clearTimeout(reconnectTimer); reconnectTimer = null; }
    if (ws) { try { ws.close(); } catch (e) {} }
    if (input) input.disabled = true;
    if (submitBtn) submitBtn.disabled = true;
    setStatus('done', 'Completed');
    showError('This session is now completed and read-only.');
  }

  function appendMessage(m) {
    var msgId = parseInt(m.id || '0', 10);
    if (msgId > 0 && seenIds[msgId]) return;
    if (msgId > 0) {
      seenIds[msgId] = true;
      if (msgId > lastId) lastId = msgId;
    }
    var empty = stream.querySelector('.cc-empty-state');
    if (empty) empty.remove();

    var mine = m.sender_role === myRole;
    var bubble = document.createElement('div');
    bubble.className = 'cc-msg ' + (mine ? 'cc-msg-mine' : 'cc-msg-peer');
    if (msgId > 0) bubble.dataset.msgId = String(msgId);

    var body = document.createElement('div');
    body.style.whiteSpace = 'pre-wrap';
    body.textContent = String(m.message || '');

    var meta = document.createElement('div');
    meta.className = 'cc-msg-meta';
    var who = document.createElement('span');
    who.textContent = mine ? 'You' : peerLabel;
    var when = document.createElement('span');
    when.textContent = String(m.time_label || 'Just now');
    meta.appendChild(who);
    meta.appendChild(when);

    bubble.appendChild(body);
    bubble.appendChild(meta);
    stream.appendChild(bubble);
    stream.scrollTop = stream.scrollHeight;
  }

  function startFallbackPolling() {
    if (pollTimer || sessionClosed || !pollUrl) return;
    var sep = pollUrl.indexOf('?') === -1 ? '?' : '&';
    pollTimer = setInterval(function () {
      if (document.hidden || wsReady || pollInFlight || sessionClosed) return;
      pollInFlight = true;
      fetch(pollUrl + sep + 'after=' + lastId, { credentials: 'same-origin' })
        .then(function (r) {
          if (r.status === 401 || r.status === 403 || r.status === 404) {
            if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
            showError('Session ended or access expired. Please reload.');
            return null;
          }
          return r.ok ? r.json() : null;
        })
        .then(function (data) {
          if (!data || !data.ok) return;
          if (Array.isArray(data.messages)) data.messages.forEach(appendMessage);
          if (data.status === 'completed') lockCompleted();
        })
        .catch(function () {})
        .finally(function () { pollInFlight = false; });
    }, 2000);
  }

  function scheduleReconnect() {
    if (sessionClosed || !wsEnabled || !wsUrl || !wsToken || reconnectTimer) return;
    if (reconnectAttempts >= 8) return;
    var delay = Math.min(20000, 1500 * Math.pow(1.6, reconnectAttempts));
    reconnectAttempts++;
    reconnectTimer = setTimeout(function () {
      reconnectTimer = null;
      connectWS();
    }, delay);
  }

  function sendStopTyping() {
    if (!typingSent) return;
    typingSent = false;
    if (wsReady && ws && ws.readyState === WebSocket.OPEN) {
      try { ws.send(JSON.stringify({ type: 'stop_typing' })); } catch (e) {}
    }
  }

  function connectWS() {
    if (sessionClosed || !wsEnabled || !wsUrl || !wsToken || typeof window.WebSocket === 'undefined') {
      setStatus('poll', 'Live Sync');
      startFallbackPolling();
      return;
    }
    try {
      // Authenticate via first JSON frame — never leak token in URL query string
      ws = new WebSocket(wsUrl);
    } catch (e) {
      setStatus('poll', 'Live Sync');
      startFallbackPolling();
      return;
    }

    ws.addEventListener('open', function () {
      try {
        ws.send(JSON.stringify({ type: 'auth', token: wsToken }));
      } catch (e) {
        wsReady = false;
      }
    });

    ws.addEventListener('message', function (ev) {
      var data;
      try { data = JSON.parse(ev.data); } catch (e) { return; }
      if (!data || !data.type) return;

      if (data.type === 'authenticated') {
        wsReady = true;
        reconnectAttempts = 0;
        setStatus('ws', 'Real-Time WS');
        return;
      }
      if (data.type === 'chat') {
        appendMessage(data);
        if (data.sender_role !== myRole) clearTyping();
        return;
      }
      if (data.type === 'typing' && typingEl && data.sender_role !== myRole) {
        clearTimeout(typingHideTimer);
        if (data.active) {
          typingEl.textContent = peerLabel + ' is typing...';
          typingEl.hidden = false;
          typingHideTimer = setTimeout(clearTyping, 4000);
        } else {
          typingEl.hidden = true;
        }
        return;
      }
      if (data.type === 'presence' && presenceBadge) {
        presenceBadge.hidden = false;
        presenceBadge.className = 'cc-badge ' + (data.peer_online ? 'cc-badge-verified' : 'cc-badge-public');
        presenceBadge.textContent = data.peer_online ? 'Peer Online' : 'Peer Offline';
        if (!data.peer_online) clearTyping();
        return;
      }
      if (data.type === 'error' && data.error) {
        showError(data.error);
      }
    });

    ws.addEventListener('close', function () {
      wsReady = false;
      clearTyping();
      if (!sessionClosed) {
        setStatus('poll', 'Live Sync');
        if (presenceBadge) presenceBadge.hidden = true;
        startFallbackPolling();
        scheduleReconnect();
      }
    });

    ws.addEventListener('error', function () {
      wsReady = false;
    });
  }

  if (form && input) {
    form.addEventListener('submit', function (e) {
      if (sessionClosed) { e.preventDefault(); return; }
      var text = input.value.trim();
      if (!text) {
        e.preventDefault();
        input.focus();
        return;
      }
      if (wsReady && ws && ws.readyState === WebSocket.OPEN) {
        e.preventDefault();
        try {
          ws.send(JSON.stringify({ type: 'chat', message: text }));
          input.value = '';
          input.focus();
          sendStopTyping();
        } catch (err) {
          wsReady = false;
          showError('Connection dropped. Please press Send again.');
        }
        return;
      }
      // HTTP POST fallback: disable button briefly to prevent double-submit
      if (submitBtn) submitBtn.disabled = true;
    });

    input.addEventListener('keydown', function (e) {
      if (e.isComposing || e.keyCode === 229) return;
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        if (typeof form.requestSubmit === 'function') {
          form.requestSubmit();
        } else if (submitBtn) {
          submitBtn.click();
        }
      }
    });

    input.addEventListener('input', function () {
      if (!wsReady || !ws || ws.readyState !== WebSocket.OPEN) return;
      if (input.value.trim() === '') {
        clearTimeout(typingStopTimer);
        sendStopTyping();
        return;
      }
      if (!typingSent) {
        typingSent = true;
        try { ws.send(JSON.stringify({ type: 'typing' })); } catch (e) { typingSent = false; }
      }
      clearTimeout(typingStopTimer);
      typingStopTimer = setTimeout(sendStopTyping, 1400);
    });

    input.addEventListener('blur', sendStopTyping);
    window.addEventListener('beforeunload', sendStopTyping);
  }

  window.addEventListener('online', function () {
    if (!wsReady && !sessionClosed) {
      reconnectAttempts = 0;
      connectWS();
    }
  });
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden && !wsReady && !sessionClosed) {
      reconnectAttempts = 0;
      connectWS();
    }
  });

  startFallbackPolling();
  connectWS();
})();
