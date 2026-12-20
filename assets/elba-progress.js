/* EL Build Access: save a member's module answers to their account, and award the badge. */
(function () {
	'use strict';
	var C = window.ELBA;
	var R = document.getElementById('elt');
	if (!C || !R) { return; }

	var K = 'elt:' + C.slug + ':';
	var F = [].slice.call(R.querySelectorAll('[data-k]'));
	/* Reminder emails link to #elba-wk: give the first weekly check-in that id now and scroll to it. */
	(function () {
		var w1 = R.querySelector('[data-k="wk1"]');
		if (!w1) { return; }
		if (!w1.id) { w1.id = 'elba-wk'; }
		if (location.hash === '#elba-wk') { setTimeout(function () { w1.scrollIntoView({ block: 'center' }); }, 0); }
	})();
	var done = C.done, committed = C.committed;
	var timer = null, inflight = false, again = false;

	function val(e) { return e.type === 'checkbox' ? (e.checked ? '1' : '0') : e.value; }
	function setVal(e, v) { if (e.type === 'checkbox') { e.checked = v === '1'; } else { e.value = v; } }
	function local(k, v) { try { localStorage.setItem(K + k, v); } catch (x) {} }
	var extra = [], pending = false;
	/* While the member hasn't said whether to keep a guest's answers, those are never sent. */
	function all() { var o = {}; F.forEach(function (e) { if (!pending || extra.indexOf(e) < 0) { o[e.dataset.k] = val(e); } }); return o; }

	/* 1. The account wins. Answers already in this browser that the account doesn't have are
	      sent up only if this member typed them; answers from a guest session need a yes first. */
	var saved = C.saved || {}, push = !C.visited;
	var G = window.ELB_GUARD || {}, mine = String(G.prev || '') === String(C.uid);
	F.forEach(function (e) {
		var k = e.dataset.k;
		if (Object.prototype.hasOwnProperty.call(saved, k)) {
			setVal(e, saved[k]);
			local(k, saved[k]);
		} else if (val(e) !== '' && val(e) !== '0') {
			extra.push(e);
		}
	});
	var ask = extra.length > 0 && !mine;
	pending = ask;
	if (extra.length && mine) { push = true; }

	/* 2. The kit says answers stay in this browser; for members they don't. */
	[].slice.call(R.querySelectorAll('#elt-reflect p')).forEach(function (p) {
		if (p.textContent.indexOf('saved only in this browser') > -1) {
			p.innerHTML = p.innerHTML.replace(/Your answers are saved only in this browser\.?/, 'Your answers are saved to your account, so they follow you to any device.');
		}
	});

	/* 3. Save status, beside the Reflect heading. */
	var pill = document.createElement('span');
	pill.className = 'elba-saved';
	pill.setAttribute('role', 'status');
	var rh = R.querySelector('#elt-reflect h2');
	if (rh) { rh.appendChild(pill); }
	/* The same status floats at the bottom of the screen, so it shows wherever the member is working. */
	var toast = document.createElement('div');
	toast.className = 'elba-toast';
	toast.setAttribute('aria-hidden', 'true');
	document.body.appendChild(toast);
	var hide = null;
	function say(t, cls) {
		pill.textContent = t; pill.className = 'elba-saved' + (cls ? ' ' + cls : '');
		toast.textContent = (cls === 'ok' ? '✓ ' : '') + t;
		toast.className = 'elba-toast on' + (cls ? ' ' + cls : '');
		clearTimeout(hide);
		if (cls === 'ok') { hide = setTimeout(function () { toast.className = 'elba-toast ok'; }, 2200); }
	}

	function post(url, body, keep) {
		return fetch(url, {
			method: 'POST',
			credentials: 'same-origin',
			keepalive: !!keep,
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': C.nonce },
			body: JSON.stringify(body)
		}).then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw j; } return j; }); });
	}

	var tries = 0;
	function save(keep) {
		if (inflight && !keep) { again = true; return; }
		inflight = true;
		say('Saving…');
		post(C.rest, { f: all() }, keep).then(function (j) {
			tries = 0;
			say('Saved to your account', 'ok');
			if (j && typeof j.badges === 'number') { C.badges = j.badges; strip(); }
			if (j && j.awarded && !done) {
				done = today(); update();
				card.classList.add('elba-pop');
			}
		}).catch(function (e) {
			var code = e && e.code ? String(e.code) : '';
			if (/nonce|forbidden|not_logged_in/.test(code)) {
				say('Not saved: your session expired. Reload the page (your answers are kept in this browser).', 'err');
			} else if (tries < 2) {
				tries++;
				say('Retrying…');
				again = true;
			} else {
				say('Not saved: check your connection', 'err');
			}
		}).then(function () {
			inflight = false;
			if (again) { again = false; setTimeout(save, tries ? 2000 : 0); }
		});
	}
	function soon() { clearTimeout(timer); timer = setTimeout(save, 900); update(); }

	F.forEach(function (e) { e.addEventListener(e.type === 'checkbox' ? 'change' : 'input', soon); });
	var clr = R.querySelector('#elt-clear');
	if (clr) { clr.addEventListener('click', function () { setTimeout(soon, 0); }); }
	window.addEventListener('pagehide', function () { if (timer) { clearTimeout(timer); save(true); } });

	/* 4. Journey strip at the top of the module. */
	var bar = document.createElement('div');
	bar.className = 'elba-strip';
	function strip() {
		var pct = Math.round(100 * C.badges / C.total);
		bar.innerHTML = '<span class="elba-strip-l">Your journey</span>' +
			'<span class="elba-strip-m"><span style="width:' + pct + '%"></span></span>' +
			'<span class="elba-strip-n">' + C.badges + ' of ' + C.total + ' badges</span>' +
			'<a href="' + C.dash + '">Dashboard →</a>';
	}
	strip();
	R.insertBefore(bar, R.firstChild);

	/* 5. Completion card after Step 4. */
	var card = document.createElement('section');
	card.className = 'elt-step elba-finish';
	card.id = 'elba-finish';
	var act = R.querySelector('#elt-act');
	if (act && act.parentNode) { act.parentNode.insertBefore(card, act.nextSibling); }

	function counts() {
		var q = 0, ex = 0;
		F.forEach(function (e) {
			var k = e.dataset.k;
			if (/^q\d+$/.test(k) && e.value.trim() !== '') { q++; }
			if (/^ex\d+$/.test(k) && e.checked) { ex++; }
		});
		var wk = 0;
		F.forEach(function (e) { if (/^wk\d+$/.test(e.dataset.k) && e.checked) { wk++; } });
		return { q: q, ex: ex, wk: wk };
	}
	function item(ok, text, href) {
		return '<li class="' + (ok ? 'ok' : '') + '"><span class="elba-tick" aria-hidden="true">' + (ok ? '✓' : '') + '</span>' +
			(href && !ok ? '<a href="' + href + '">' + text + '</a>' : text) + '</li>';
	}
	function update() {
		if (!card.parentNode) { return; }
		var c = counts(), ready = c.q >= C.needQ && c.ex >= C.needEx;
		if (done) {
			card.innerHTML = '<div class="elba-finish-art">' + C.badgeOn + '</div><div class="elba-finish-body">' +
				'<p class="elt-eyebrow">Badge earned</p><h2>' + esc(C.name) + ': complete</h2>' +
				'<p>You earned this badge on ' + esc(done) + '. Keep working your punchlist; your answers stay here whenever you want to look back.</p>' +
				'<p class="elba-finish-btns">' + (C.next ? '<a class="elba-btn" href="' + C.next.url + '">Next: ' + esc(C.next.name) + ' →</a>' : '') +
				'<a class="elba-link" href="' + C.dash + '">See all your badges</a>' +
				'<button type="button" class="elba-undo">Not finished after all? Undo</button></p></div>';
			card.querySelector('.elba-undo').onclick = function () { mark(true); };
			return;
		}
		if (committed) {
			var wk = Math.min(c.wk, C.needWk);
			var wkEl = R.querySelector('[data-k="wk1"]');
			card.innerHTML = '<div class="elba-finish-art">' + C.badgeMid[wk] + '</div><div class="elba-finish-body">' +
				'<p class="elt-eyebrow">Committed</p><h2>' + esc(C.name) + ': now live it</h2>' +
				'<p>You committed on ' + esc(committed) + '. The badge lands as soon as you\'ve ticked every weekly check-in, at your own pace:</p>' +
				'<ul class="elba-reqs">' +
				item(wk >= C.needWk, 'Tick all ' + C.needWk + ' weekly check-ins (' + wk + ' of ' + C.needWk + ')', wkEl ? '#elba-wk' : '') +
				(C.verified ? '' : item(false, 'Confirm your email (<a href="' + C.resend + '">resend the link</a>)', '')) +
				'</ul>' +
				(C.remind ? '' : '<p class="elba-remind-hint">Want a nudge each week? <a href="' + C.remindUrl + '">Help me stay on track</a></p>') +
				'<p class="elba-finish-btns">' + (C.next ? '<a class="elba-btn" href="' + C.next.url + '">Next: ' + esc(C.next.name) + ' →</a>' : '') +
				'<a class="elba-link" href="' + C.dash + '">See all your badges</a>' +
				'<button type="button" class="elba-undo">Not ready after all? Undo</button></p></div>';
			if (wkEl && !wkEl.id) { wkEl.id = 'elba-wk'; }
			card.querySelector('.elba-undo').onclick = function () { mark(true); };
			return;
		}
		card.innerHTML = '<div class="elba-finish-art">' + C.badgeOff + '</div><div class="elba-finish-body">' +
			'<p class="elt-eyebrow">Commit to it</p><h2>Finish ' + esc(C.name) + '</h2>' +
			'<ul class="elba-reqs">' +
			item(c.q >= C.needQ, 'Answer all ' + C.needQ + ' reflection questions (' + Math.min(c.q, C.needQ) + ' of ' + C.needQ + ')', '#elt-reflect') +
			item(c.ex >= C.needEx, 'Pick at least ' + C.needEx + ' actions for the next 30 days (' + Math.min(c.ex, C.needEx) + ' of ' + C.needEx + ')', '#elt-act') +
			'</ul>' +
			'<p class="elba-finish-btns"><button type="button" class="elba-btn elba-mark' + (ready ? '' : ' elba-wait') + '"' + (ready ? '' : ' aria-disabled="true"') + '>Mark ' + esc(C.name) + ' complete</button>' +
			'<span class="elba-finish-note">' + (ready ? 'Ready when you are. The badge follows once you\'ve ticked the ' + C.needWk + ' weekly check-ins.' : 'Your answers save as you go. You can commit when both are done.') + '</span></p></div>';
		var b = card.querySelector('.elba-mark');
		b.onclick = ready ? function () { mark(false); } : function () { nudge(c); };
	}
	function mark(undo) {
		var b = card.querySelector('button');
		if (b) { b.disabled = true; }
		clearTimeout(timer);
		post(C.rest, { f: all() }).then(function () {
			return post(C.rest + '/complete', undo ? { undo: 1 } : {});
		}).then(function (j) {
			C.badges = j.badges;
			var st = (j && j.status) || {};
			if (undo) { done = ''; committed = ''; }
			else {
				committed = committed || today();
				if (st.done && !done) { done = today(); }
			}
			strip(); update();
			if (!undo) { card.classList.add('elba-pop'); card.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
		}).catch(function (e) {
			say((e && e.message) || 'Something went wrong. Try again.', 'err');
			update();
		});
	}
	/* Clicking the button early takes the member to what is still missing. */
	function nudge(c) {
		var to = null;
		if (c.q < C.needQ) {
			F.some(function (e) { if (/^q\d+$/.test(e.dataset.k) && e.value.trim() === '') { to = e; return true; } return false; });
		} else {
			to = R.querySelector('#elt-ex') || R.querySelector('#elt-act');
		}
		var n = card.querySelector('.elba-finish-note');
		if (n) {
			n.textContent = c.q < C.needQ
				? 'Answer the reflection questions first: ' + c.q + ' of ' + C.needQ + ' done. Taking you there…'
				: 'Pick at least ' + C.needEx + ' actions first: ' + c.ex + ' of ' + C.needEx + ' picked.';
			n.className = 'elba-finish-note err';
		}
		if (to) {
			setTimeout(function () {
				to.scrollIntoView({ behavior: 'smooth', block: 'center' });
				try { to.focus({ preventScroll: true }); } catch (x) {}
			}, 900);
		}
	}
	function today() { return new Date().toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' }); }
	function esc(s) { var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

	/* 6. Answers found in this browser from before signing in: keep them, or start clean. */
	function offer() {
		var box = document.createElement('div');
		box.className = 'elba-keep';
		box.setAttribute('role', 'alert');
		box.innerHTML = '<p><strong>Keep the answers already in this browser?</strong> ' +
			'This browser has ' + extra.length + ' answer' + (extra.length === 1 ? '' : 's') + ' for ' + esc(C.name) +
			' that ' + (extra.length === 1 ? 'isn\'t' : 'aren\'t') + ' in your account.</p>' +
			'<p class="elba-keep-btns"><button type="button" class="elba-btn elba-keep-yes">Yes, keep them</button>' +
			'<button type="button" class="elba-btn elba-btn-ghost elba-keep-no">Discard</button></p>';
		R.insertBefore(box, bar.nextSibling);
		box.querySelector('.elba-keep-yes').onclick = function () {
			box.parentNode.removeChild(box);
			pending = false;
			save(); update();
		};
		box.querySelector('.elba-keep-no').onclick = function () {
			extra.forEach(function (e) { try { localStorage.removeItem(K + e.dataset.k); } catch (x) {} });
			if (C.visited) { location.reload(); return; }
			// Record the visit with only what the account already had, then reload clean.
			var f = {};
			Object.keys(saved).forEach(function (k) { f[k] = saved[k]; });
			post(C.rest, { f: f }).then(function () { location.reload(); }, function () { location.reload(); });
		};
	}

	update();
	if (ask) { offer(); } else if (push) { save(); }
}());
