/*! NK Outbound Tracker 1.2.0 | GPL-2.0-or-later */
(function () {
	'use strict';
	var C = window.NKOT;
	if (!C) { return; }
	if (C.dnt && (navigator.doNotTrack === '1' || window.doNotTrack === '1')) { return; }
	if (C.consent && !window.NKOT_CONSENT) {
		// Wait until the cookie banner grants consent: document.dispatchEvent(new Event('nkot:consent'))
		document.addEventListener('nkot:consent', function () { window.NKOT_CONSENT = true; boot(); }, { once: true });
		return;
	}
	boot();

	function boot() {

	function cookie(n) { var m = document.cookie.match(new RegExp('(?:^|; )' + n + '=([^;]*)')); return m ? decodeURIComponent(m[1]) : ''; }
	function setCookie(n, v, days) { document.cookie = n + '=' + encodeURIComponent(v) + ';max-age=' + days * 86400 + ';path=/;SameSite=Lax' + (location.protocol === 'https:' ? ';Secure' : ''); }
	function rnd() {
		var a = new Uint8Array(8);
		(window.crypto || window.msCrypto).getRandomValues(a);
		return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
	}
	function slug(s) { return String(s || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60); }

	var vid = cookie('nkot_v');
	if (!/^[a-f0-9]{16}$/.test(vid)) { vid = rnd(); setCookie('nkot_v', vid, 365); }

	var ref = '';
	try {
		ref = sessionStorage.getItem('nkot_ref');
		if (ref === null) {
			var q = new URLSearchParams(location.search), us = q.get('utm_source');
			if (us) { ref = 'utm:' + us; }
			else if (q.get('gclid')) { ref = 'utm:google-cpc'; }
			else if (document.referrer) {
				var h = new URL(document.referrer).hostname.replace(/^www\./, '');
				ref = h === location.hostname.replace(/^www\./, '') ? '(direct)' : h;
			} else { ref = '(direct)'; }
			sessionStorage.setItem('nkot_ref', ref);
		}
	} catch (e) { ref = ref || '(direct)'; }

	// One visit = one browser tab session. Used for landing page, pages per visit and time to click.
	var S = { sid: '', t: Date.now(), n: 1, lp: C.path, isNew: false };
	try {
		var raw = sessionStorage.getItem('nkot_s');
		var o = raw ? JSON.parse(raw) : null;
		if (o && o.sid && o.t) { S = { sid: o.sid, t: o.t, n: (o.n || 0) + 1, lp: o.lp || C.path, isNew: false }; }
		else { S = { sid: rnd(), t: Date.now(), n: 1, lp: C.path, isNew: true }; }
		sessionStorage.setItem('nkot_s', JSON.stringify({ sid: S.sid, t: S.t, n: S.n, lp: S.lp }));
	} catch (e) { /* storage blocked: visits are not tracked */ }

	function send(ep, data) {
		data.vid = vid; data.ref = ref; data.path = C.path; data.pid = C.pid; data.title = C.title; data.type = C.type; data.group = C.group;
		data.sid = S.sid; data.lp = S.lp; data.pages = S.n; data.secs = Math.max(0, Math.round((Date.now() - S.t) / 1000)); data.lang = (navigator.language || '').slice(0, 10);
		var body = JSON.stringify(data), url = C.rest + ep;
		try {
			if (navigator.sendBeacon && navigator.sendBeacon(url, new Blob([body], { type: 'text/plain' }))) { return; }
		} catch (e) {}
		try { fetch(url, { method: 'POST', body: body, keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'text/plain' } }); } catch (e) {}
	}

	function allowed(host) {
		host = (host || '').toLowerCase();
		for (var i = 0; i < C.hosts.length; i++) {
			var h = C.hosts[i];
			if (host === h || host.slice(-h.length - 1) === '.' + h) { return true; }
		}
		return false;
	}

	function label(a) {
		var t = a.getAttribute('data-nkot-label') || a.getAttribute('aria-label') || a.textContent || a.title || '';
		return t.replace(/\s+/g, ' ').trim().slice(0, 150) || '(no text)';
	}

	function isCta(a) {
		if (!C.cta) { return false; }
		try { return a.matches(C.cta); } catch (e) { return false; }
	}

	function decorate(a) {
		if (!C.auto) { return; }
		var u;
		try { u = new URL(a.href, location.href); } catch (e) { return; }
		if (u.searchParams.get('utm_source')) { return; }
		var cta = isCta(a);
		u.searchParams.set('utm_source', C.source);
		u.searchParams.set('utm_medium', cta ? C.medium + '-cta' : C.medium);
		u.searchParams.set('utm_campaign', slug(C.group) || 'site');
		u.searchParams.set('utm_content', C.slug || 'page');
		u.searchParams.set('utm_term', slug(label(a)));
		a.href = u.toString();
	}

	function scan() {
		var links = document.querySelectorAll('a[href]');
		for (var i = 0; i < links.length; i++) {
			var a = links[i], h;
			if (a.__nkot) { continue; }
			try { h = new URL(a.href, location.href).hostname; } catch (e) { continue; }
			if (allowed(h)) { a.__nkot = 1; decorate(a); }
		}
	}

	function onClick(ev) {
		if (ev.type === 'auxclick' && ev.button !== 1) { return; }
		var a = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
		if (!a) { return; }
		var h;
		try { h = new URL(a.href, location.href).hostname; } catch (e) { return; }
		if (!allowed(h)) { return; }
		decorate(a);
		send('c', { url: a.href, text: label(a), kind: isCta(a) ? 'cta' : 'link' });
	}

	document.addEventListener('click', onClick, true);
	document.addEventListener('auxclick', onClick, true);

	function init() {
		scan();
		if (C.views) { send('v', { isnew: S.isNew ? 1 : 0 }); }
		if (window.MutationObserver) {
			var t;
			new MutationObserver(function () { clearTimeout(t); t = setTimeout(scan, 300); }).observe(document.body, { childList: true, subtree: true });
		}
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
	}
})();
