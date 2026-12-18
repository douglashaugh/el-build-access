/* EL Build Access: save a member's module answers to their account, and award the badge. */
(function () {
	'use strict';
	var C = window.ELBA;
	var R = document.getElementById('elt');
	if (!C || !R) { return; }

	var K = 'elt:' + C.slug + ':';
	var F = [].slice.call(R.querySelectorAll('[data-k]'));
	var done = C.done;
	var timer = null, inflight = false, again = false;

	function val(e) { return e.type === 'checkbox' ? (e.checked ? '1' : '0') : e.value; }
	function setVal(e, v) { if (e.type === 'checkbox') { e.checked = v === '1'; } else { e.value = v; } }
	function local(k, v) { try { localStorage.setItem(K + k, v); } catch (x) {} }
	function all() { var o = {}; F.forEach(function (e) { o[e.dataset.k] = val(e); }); return o; }

	/* 1. The account wins; answers typed in this browser before signing up are kept and sent up. */
	var saved = C.saved || {}, push = !C.visited;
	F.forEach(function (e) {
		var k = e.dataset.k;
		if (Object.prototype.hasOwnProperty.call(saved, k)) {
			setVal(e, saved[k]);
			local(k, saved[k]);
		} else if (val(e) !== '' && val(e) !== '0') {
			push = true;
		}
	});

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
		return { q: q, ex: ex };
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
				'<p>You finished this module on ' + esc(done) + '. Keep working your punchlist; your answers stay here whenever you want to look back.</p>' +
				'<p class="elba-finish-btns">' + (C.next ? '<a class="elba-btn" href="' + C.next.url + '">Next: ' + esc(C.next.name) + ' →</a>' : '') +
				'<a class="elba-link" href="' + C.dash + '">See all your badges</a>' +
				'<button type="button" class="elba-undo">Not finished after all? Undo</button></p></div>';
			card.querySelector('.elba-undo').onclick = function () { mark(true); };
			return;
		}
		card.innerHTML = '<div class="elba-finish-art">' + C.badgeOff + '</div><div class="elba-finish-body">' +
			'<p class="elt-eyebrow">Earn your badge</p><h2>Finish ' + esc(C.name) + '</h2>' +
			'<ul class="elba-reqs">' +
			item(c.q >= C.needQ, 'Answer all ' + C.needQ + ' reflection questions (' + Math.min(c.q, C.needQ) + ' of ' + C.needQ + ')', '#elt-reflect') +
			item(c.ex >= C.needEx, 'Pick at least ' + C.needEx + ' actions for the next 30 days (' + Math.min(c.ex, C.needEx) + ' of ' + C.needEx + ')', '#elt-act') +
			'</ul>' +
			'<p class="elba-finish-btns"><button type="button" class="elba-btn elba-mark' + (ready ? '' : ' elba-wait') + '"' + (ready ? '' : ' aria-disabled="true"') + '>Mark ' + esc(C.name) + ' complete</button>' +
			'<span class="elba-finish-note">' + (ready ? 'Ready when you are.' : 'Your answers save as you go. The badge unlocks when both are done.') + '</span></p></div>';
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
			done = undo ? '' : new Date().toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' });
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
	function esc(s) { var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

	update();
	if (push) { save(); }
}());
