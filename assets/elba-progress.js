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
	function say(t, cls) { pill.textContent = t; pill.className = 'elba-saved' + (cls ? ' ' + cls : ''); }

	function post(url, body) {
		return fetch(url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': C.nonce },
			body: JSON.stringify(body)
		}).then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw j; } return j; }); });
	}

	function save() {
		if (inflight) { again = true; return; }
		inflight = true;
		say('Saving…');
		post(C.rest, { f: all() }).then(function (j) {
			say('Saved to your account', 'ok');
			if (j && typeof j.badges === 'number') { C.badges = j.badges; strip(); }
		}).catch(function () {
			say('Not saved: check your connection', 'err');
		}).then(function () {
			inflight = false;
			if (again) { again = false; save(); }
		});
	}
	function soon() { clearTimeout(timer); timer = setTimeout(save, 900); update(); }

	F.forEach(function (e) { e.addEventListener(e.type === 'checkbox' ? 'change' : 'input', soon); });
	var clr = R.querySelector('#elt-clear');
	if (clr) { clr.addEventListener('click', function () { setTimeout(soon, 0); }); }
	window.addEventListener('pagehide', function () { if (timer) { clearTimeout(timer); save(); } });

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
			'<p class="elba-finish-btns"><button type="button" class="elba-btn elba-mark"' + (ready ? '' : ' disabled') + '>Mark ' + esc(C.name) + ' complete</button>' +
			'<span class="elba-finish-note">' + (ready ? 'Ready when you are.' : 'The button unlocks when both are done.') + '</span></p></div>';
		var b = card.querySelector('.elba-mark');
		if (ready) { b.onclick = function () { mark(false); }; }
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
	function esc(s) { var d = document.createElement('div'); d.textContent = String(s); return d.innerHTML; }

	update();
	if (push) { save(); }
}());
