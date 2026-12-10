/* TranslateRocket — chat in one foreign language (1.8.80, from the Premium chat). One script for the visitor's bubble,
   the owner's private link and the owner's screen. Messages are written with textContent: nothing a person types is ever read as HTML. */
(function () {
	'use strict';
	function start(root) {
		var cfg;
		try { cfg = JSON.parse(root.getAttribute('data-trrc')); } catch (e) { return; }
		var box = root.querySelector('.trrc-box'), log = root.querySelector('.trrc-log'), note = root.querySelector('.trrc-note');
		var fStart = root.querySelector('.trrc-start'), fReply = root.querySelector('.trrc-reply'), opener = root.querySelector('.trrc-open'), badge = root.querySelector('.trrc-badge'), again = root.querySelector('.trrc-again');
		var agent = cfg.role === 'agent', ticket = cfg.kind === 'ticket', KEY = 'trrf_t', last = 0, timer = null, busy = false, closed = false;
		var words = {};
		root.querySelectorAll('.trrc-words [data-w]').forEach(function (s) { words[s.getAttribute('data-w')] = s.textContent; });
		var token = agent ? cfg.token : '';
		if (!agent) {
			var m = /[?&]trrf=([A-Za-z0-9]{32})/.exec(location.search);
			var kept = false;
			try { if (m) { localStorage.setItem(KEY, m[1]); kept = true; } token = localStorage.getItem(KEY) || ''; } catch (e) { token = m ? m[1] : ''; }
			// 1.8.83: once kept by the browser, the key leaves the address bar (it is not copied, shared or read by other scripts).
			if (kept && window.history && history.replaceState) {
				try { var u = new URL(location.href); u.searchParams.delete('trrf'); history.replaceState(history.state, '', u.pathname + u.search + u.hash); } catch (e3) {}
			}
		}
		function say(k) { note.textContent = k ? (words[k] || k) : ''; }
		function call(what, data) {
			var d = new FormData();
			Object.keys(data).forEach(function (k) { d.append(k, data[k]); });
			if (token) { d.append(agent ? 'a' : 't', token); }
			return fetch(cfg.rest + what, { method: 'POST', body: d, credentials: 'omit', cache: 'no-store' }).then(function (r) {
				return r.json().then(function (j) { return { ok: r.ok, status: r.status, body: j }; }, function () { return { ok: false, status: r.status, body: {} }; });
			});
		}
		function time(iso) { var d = new Date(iso); return isNaN(d) ? '' : d.toLocaleString([], { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }); }
		function draw(msg) {
			if (msg.id <= last) { return; }
			last = msg.id;
			var el = document.createElement('div');
			el.className = 'trrc-msg ' + (msg.mine ? 'is-mine' : 'is-theirs');
			var p = document.createElement('p'); p.className = 'trrc-text'; p.textContent = msg.text; el.appendChild(p);
			if (msg.other && agent) {
				// The owner always sees both: what was written and what was read.
				var o = document.createElement('p'); o.className = 'trrc-other'; o.textContent = msg.other; el.appendChild(o);
			} else if (msg.other && !msg.mine) {
				var b = document.createElement('button'); b.type = 'button'; b.className = 'trrc-flip'; b.textContent = words.original; var shown = false;
				b.addEventListener('click', function () { shown = !shown; p.textContent = shown ? msg.other : msg.text; b.textContent = shown ? words.transl : words.original; });
				el.appendChild(b);
			}
			var t = document.createElement('small'); t.className = 'trrc-time'; t.textContent = time(msg.time) + (msg.asis && agent ? ' · ' + words.asis : ''); el.appendChild(t);
			log.appendChild(el);
			log.scrollTop = log.scrollHeight;
		}
		function isOpen() { return cfg.inline || !box.hidden; }
		function mode() {
			var talking = !!token;
			if (fStart) { fStart.hidden = talking; }
			var hello = root.querySelector('.trrc-hello'); if (hello) { hello.hidden = talking; }
			fReply.hidden = !talking || closed;
			log.hidden = !talking;
			// A new one can be started when this one is closed; a request, at any time.
			if (again) { again.hidden = !talking || !(closed || ticket); }
		}
		function forget() {
			token = ''; last = 0; closed = false; log.textContent = '';
			try { localStorage.removeItem(KEY); } catch (e) {}
			mode();
		}
		function poll() {
			if (!token || busy) { return; }
			busy = true;
			call('list', isOpen() ? { after: last } : { after: last, peek: 1 }).then(function (r) {
				busy = false;
				if (r.status === 404) { if (agent) { say('gone'); stop(); } else { forget(); } return; }
				if (!r.ok) { return; }
				if (isOpen()) { (r.body.messages || []).forEach(draw); }
				if (badge) { var n = isOpen() ? 0 : (r.body.unread || 0); badge.hidden = !n; badge.textContent = n || ''; }
				var was = closed; closed = r.body.status === 1;
				if (closed !== was) { mode(); say(closed ? 'closed' : ''); }
			}, function () { busy = false; });
		}
		function stop() { if (timer) { clearInterval(timer); timer = null; } }
		function run() { stop(); if (token) { poll(); timer = setInterval(poll, isOpen() ? 4000 : 45000); } }
		var tease = root.querySelector('.trrc-tease');
		function open(yes, quiet) {
			box.hidden = !yes; opener.setAttribute('aria-expanded', yes ? 'true' : 'false'); root.classList.toggle('is-open', yes);
			if (tease) { tease.hidden = true; }
			if (yes) { mode(); var f = (token ? fReply : fStart || fReply).querySelector('input,textarea'); if (f && !quiet) { f.focus(); } }
			run();
		}
		// The invitation, or the chat that opens by itself: once per visit, never again for who closed it.
		if (opener && tease && cfg.opens) {
			var seen = false;
			try { seen = !!sessionStorage.getItem('trrf_seen') || !!localStorage.getItem('trrf_quiet'); } catch (e) {}
			if (!seen && !token) {
				setTimeout(function () {
					if (!box.hidden) { return; }
					try { sessionStorage.setItem('trrf_seen', '1'); } catch (e) {}
					if (cfg.opens === 'auto' && window.innerWidth >= 768) { open(true, true); } else { tease.hidden = false; }
				}, Math.max(1, cfg.delay || 8) * 1000);
			}
			tease.querySelector('.trrc-tease-go').addEventListener('click', function () { open(true); });
			tease.querySelector('.trrc-tease-x').addEventListener('click', function () { tease.hidden = true; try { localStorage.setItem('trrf_quiet', '1'); } catch (e) {} });
		}
		if (opener) {
			opener.addEventListener('click', function () { open(box.hidden); });
			root.querySelector('.trrc-x').addEventListener('click', function () { open(false); opener.focus(); });
			root.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) { open(false); opener.focus(); } });
		}
		if (fStart) {
			// The visitor's own language first, when the page is in the site's language and the browser says another.
			var sel = fStart.querySelector('select[name=lang]');
			var nav = ((navigator.languages && navigator.languages[0]) || navigator.language || '').toLowerCase(), base = nav.split('-')[0];
			if (sel && base && cfg.lang === cfg.source) {
				var has = Array.prototype.filter.call(sel.options, function (o) { return o.value === nav || o.value === base || o.value.split('-')[0] === base; })[0];
				if (has) { sel.value = has.value; } else if (/^[a-z]{2,3}$/.test(base)) {
					var name = base.toUpperCase();
					try { name = new Intl.DisplayNames([base], { type: 'language' }).of(base) || name; } catch (e) {}
					var o = document.createElement('option'); o.value = base; o.textContent = name.charAt(0).toUpperCase() + name.slice(1); sel.appendChild(o); sel.value = base;
				}
			}
			fStart.addEventListener('submit', function (e) {
				e.preventDefault();
				var f = fStart.elements;
				if (!f.name.value.trim() || !f.message.value.trim()) { say(ticket ? 'mail' : 'needs'); return; }
				if (ticket && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(f.email.value.trim())) { say('mail'); f.email.focus(); return; }
				var btn = fStart.querySelector('.trrc-send'); btn.disabled = true; say('sending');
				call('start', { kind: cfg.kind, name: f.name.value, email: f.email ? f.email.value : '', subject: f.subject ? f.subject.value : '', lang: f.lang.value, message: f.message.value, website: f.website.value, page: location.href }).then(function (r) {
					btn.disabled = false;
					if (!r.ok || !r.body.token) { say(r.status === 429 ? 'slow' : (r.status === 400 ? (ticket ? 'mail' : 'needs') : 'failed')); return; }
					token = r.body.token;
					try { localStorage.setItem(KEY, token); } catch (e2) {}
					f.message.value = ''; if (f.subject) { f.subject.value = ''; } mode();
					if (ticket) { note.textContent = (words.number || '').replace('%s', r.body.number) + '. ' + words.sent_t; } else { say('sent'); }
					run();
				}, function () { btn.disabled = false; say('failed'); });
			});
		}
		fReply.addEventListener('submit', function (e) {
			e.preventDefault();
			var ta = fReply.elements.text, v = ta.value.trim();
			if (!v) { return; }
			var btn = fReply.querySelector('.trrc-send'); btn.disabled = true; say('sending');
			call('send', { text: v }).then(function (r) {
				btn.disabled = false;
				if (!r.ok) { say(r.status === 429 ? 'slow' : (r.status === 410 ? 'closed' : (r.status === 404 ? 'gone' : 'failed'))); return; }
				ta.value = ''; say(''); draw(r.body.message); ta.focus();
			}, function () { btn.disabled = false; say('failed'); });
		});
		if (again) { again.querySelector('.trrc-new').addEventListener('click', function () { forget(); say(''); var f = fStart.querySelector('input,textarea'); if (f) { f.focus(); } }); }
		fReply.elements.text.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); fReply.requestSubmit ? fReply.requestSubmit() : fReply.querySelector('.trrc-send').click(); }
		});
		document.addEventListener('visibilitychange', function () { if (document.hidden) { stop(); } else { run(); } });
		mode();
		if (agent && !cfg.inline) { open(true); } else { run(); }
	}
	function all() {
		document.querySelectorAll('.trrc[data-trrc]').forEach(function (r) { if (!r.trrcOn) { r.trrcOn = true; start(r); } });
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', all); } else { all(); }
})();
