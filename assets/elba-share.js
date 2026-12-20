/* EL Build Access: share your badges (0.9.0). A panel under the print links: opt in once,
   draw the 1200x630 preview image in the browser, then share to LinkedIn, Facebook, X,
   Instagram (share sheet or download) or email. */
(function () {
	'use strict';
	var S = window.ELBA_SHARE;
	if (!S) { return; }

	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function req(method, url, body) {
		return fetch(url, {
			method: method, credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': S.nonce },
			body: body ? JSON.stringify(body) : undefined
		}).then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw j; } return j; }); });
	}

	/* ── The preview image ─────────────────────────────────────────────── */
	var fontsReady = null;
	function fonts() {
		if (fontsReady) { return fontsReady; }
		var css = new Promise(function (r) {
			var l = document.createElement('link');
			l.rel = 'stylesheet';
			l.onload = l.onerror = function () { r(); };
			l.href = 'https://fonts.googleapis.com/css2?family=Oswald:wght@400;500;700&display=swap';
			document.head.appendChild(l);
		});
		var t = new Promise(function (r) { setTimeout(r, 3000); });
		fontsReady = Promise.race([css.then(function () {
			if (!document.fonts || !document.fonts.load) { return; }
			return Promise.all(['700 60px Oswald', '500 26px Oswald', '400 30px Oswald'].map(function (f) { return document.fonts.load(f); }));
		}), t]).catch(function () {});
		return fontsReady;
	}
	function svgImg(svg, w, h) {
		svg = svg.replace(/<svg /, '<svg xmlns="http://www.w3.org/2000/svg" ')
			.replace(/ width="\d+"/, ' width="' + w + '"').replace(/ height="\d+"/, ' height="' + h + '"');
		return new Promise(function (res, rej) {
			var i = new Image();
			i.onload = function () { res(i); };
			i.onerror = rej;
			i.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
		});
	}
	function wrap(ctx, text, max) {
		var words = text.split(' '), lines = [], line = '';
		words.forEach(function (w) {
			var t = line ? line + ' ' + w : w;
			if (ctx.measureText(t).width > max && line) { lines.push(line); line = w; } else { line = t; }
		});
		if (line) { lines.push(line); }
		return lines;
	}
	function draw(card) {
		var F = '"Oswald", "Arial Narrow", Arial, sans-serif';
		return fonts().then(function () {
			var c = document.createElement('canvas');
			c.width = 1200; c.height = 630;
			var x = c.getContext('2d');
			x.fillStyle = '#ffffff'; x.fillRect(0, 0, 1200, 630);
			x.fillStyle = '#fff3ec'; x.fillRect(0, 0, 500, 630);
			x.fillStyle = '#ff6600'; x.fillRect(0, 0, 1200, 12);
			var art;
			if (card.kind === 'module' || card.svg) {
				art = svgImg(card.svg, 340, card.kind === 'module' ? 401 : 340).then(function (i) {
					x.drawImage(i, 80, card.kind === 'module' ? 115 : 145, 340, card.kind === 'module' ? 401 : 340);
				});
			} else {
				art = Promise.all(card.svgs.map(function (s) { return svgImg(s, 76, 90); })).then(function (imgs) {
					var cols = 5, w = 84, h = 98, x0 = 250 - (cols * w) / 2, y0 = 315 - (Math.ceil(imgs.length / cols) * h) / 2;
					imgs.forEach(function (i, k) { x.drawImage(i, x0 + (k % cols) * w + 4, y0 + Math.floor(k / cols) * h, 76, 90); });
				});
			}
			return art.then(function () {
				var X = 550, W = 590, y = 110;
				x.fillStyle = '#b84a00'; x.font = '500 26px ' + F;
				x.fillText('ENGINEERING LEADERSHIP · BUILD', X, y);
				y += 78;
				x.fillStyle = '#2b2b2b'; x.font = '700 62px ' + F;
				wrap(x, card.name, W).slice(0, 2).forEach(function (l) { x.fillText(l, X, y); y += 70; });
				x.font = '400 44px ' + F;
				wrap(x, card.headline, W).slice(0, 2).forEach(function (l) { x.fillText(l, X, y); y += 54; });
				y += 18;
				if (card.stars) {
					x.font = '700 44px Arial, sans-serif';
					for (var k = 0; k < card.max; k++) {
						x.fillStyle = k < card.level ? '#ff6600' : '#d5d9dd';
						x.fillText('★', X + k * 48, y);
					}
					x.fillStyle = '#4a4f54'; x.font = '400 26px ' + F;
					x.fillText(card.stars.replace(/^\d+ of \d+ stars: /, ''), X + card.max * 48 + 14, y - 6);
					y += 50;
				}
				if (card.kind !== 'module') {
					x.fillStyle = '#4a4f54'; x.font = '400 28px ' + F;
					wrap(x, card.sub, W).slice(0, 3).forEach(function (l) { x.fillText(l, X, y); y += 38; });
					y += 8;
				}
				if (card.date) { x.fillStyle = '#5b5f63'; x.font = '400 26px ' + F; x.fillText(card.date, X, y); }
				x.fillStyle = '#2c3036'; x.fillRect(500, 560, 700, 70);
				x.fillStyle = '#ffffff'; x.font = '500 26px ' + F;
				x.fillText(card.site + '/build', X, 604);
				return c;
			});
		});
	}

	/* ── The panel ─────────────────────────────────────────────────────── */
	var state = {};
	function panelFor(what, link) {
		var p = document.getElementById('elba-share-' + what);
		if (!p) {
			p = document.createElement('div');
			p.id = 'elba-share-' + what;
			var host = link.closest('p') || link;
			host.parentNode.insertBefore(p, host.nextSibling);
		}
		p.className = 'elba-share';
		p.hidden = false;
		return p;
	}
	function links(card, img) {
		var u = encodeURIComponent(card.url), t = encodeURIComponent(card.text);
		var d = card.issued ? new Date(card.issued * 1000) : null;
		var add = card.cert ? 'https://www.linkedin.com/profile/add?startTask=CERTIFICATION_NAME&name=' + encodeURIComponent(card.cert) +
			'&organizationName=' + encodeURIComponent('Engineering Leadership') +
			(d ? '&issueYear=' + d.getFullYear() + '&issueMonth=' + (d.getMonth() + 1) : '') + '&certUrl=' + u : '';
		var mail = 'mailto:?subject=' + encodeURIComponent(card.name + ' ' + card.headline) + '&body=' + encodeURIComponent(card.text + '\n\n' + card.url);
		return '<p class="elba-share-lead">Share your ' + (card.kind === 'module' ? 'badge' : 'badges') + ':</p>' +
			'<div class="elba-share-btns">' +
			'<a class="elba-sh elba-sh-li" target="_blank" rel="noopener" href="https://www.linkedin.com/sharing/share-offsite/?url=' + u + '">LinkedIn</a>' +
			'<a class="elba-sh elba-sh-fb" target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u=' + u + '">Facebook</a>' +
			'<a class="elba-sh elba-sh-x" target="_blank" rel="noopener" href="https://x.com/intent/tweet?text=' + t + '&url=' + u + '">X</a>' +
			'<button type="button" class="elba-sh elba-sh-ig">Instagram</button>' +
			'<a class="elba-sh elba-sh-em" href="' + esc(mail) + '">Email</a>' +
			'<button type="button" class="elba-sh elba-sh-copy">Copy link</button>' +
			'</div>' +
			'<p class="elba-share-more">' +
			(add ? '<a target="_blank" rel="noopener" href="' + esc(add) + '">Add it to your LinkedIn profile</a> · ' : '') +
			'<a target="_blank" rel="noopener" href="' + esc(card.url) + '">See your badge page</a>' +
			(img ? ' · <button type="button" class="elba-share-dl">Download the image</button>' : '') +
			' · <button type="button" class="elba-share-stop">Stop sharing</button></p>' +
			'<p class="elba-share-note" role="status"></p>';
	}
	function show(p, what) {
		var st = state[what];
		p.innerHTML = links(st.card, !!st.blob);
		var note = p.querySelector('.elba-share-note');
		var file = st.blob ? new File([st.blob], 'el-' + what + '-badge.png', { type: 'image/png' }) : null;
		function download() {
			if (!st.blob) { return; }
			var a = document.createElement('a');
			a.href = URL.createObjectURL(st.blob); a.download = file.name;
			document.body.appendChild(a); a.click(); a.remove();
		}
		p.querySelector('.elba-sh-ig').onclick = function () {
			if (file && navigator.canShare && navigator.canShare({ files: [file] })) {
				navigator.share({ files: [file], text: st.card.text + ' ' + st.card.url }).catch(function () {});
				return;
			}
			download();
			note.textContent = file ? 'Image saved. Instagram only takes posts from its app: post the image from your phone, and paste your link (' + st.card.url + ') into the caption or your bio.' : 'The image isn\'t ready. Try again in a moment.';
		};
		var dl = p.querySelector('.elba-share-dl');
		if (dl) { dl.onclick = download; }
		p.querySelector('.elba-sh-copy').onclick = function () {
			var done = function () { note.textContent = 'Link copied: ' + st.card.url; };
			if (navigator.clipboard) { navigator.clipboard.writeText(st.card.url).then(done, function () { note.textContent = st.card.url; }); } else { note.textContent = st.card.url; }
		};
		var stop = p.querySelector('.elba-share-stop');
		stop.onclick = function () {
			if (!stop.dataset.sure) {
				stop.dataset.sure = '1';
				stop.textContent = 'Yes, take down all my badge pages';
				note.textContent = 'Every link you\'ve shared will stop working. You can share again later with a new link.';
				return;
			}
			req('DELETE', S.rest).then(function () {
				S.on = false; state = {};
				p.innerHTML = '<p class="elba-share-lead">Sharing is off. Your badge pages and images have been removed.</p>';
			}, function () { note.textContent = 'That didn\'t work. Please try again.'; });
		};
	}
	function start(p, what) {
		p.innerHTML = '<p class="elba-share-lead">Getting your badge ready&hellip;</p>';
		req('POST', S.rest + '/' + what).then(function (card) {
			S.on = true;
			state[what] = { card: card, blob: null };
			return draw(card).then(function (c) {
				var data = c.toDataURL('image/png');
				return new Promise(function (r) { c.toBlob(function (b) { state[what].blob = b; r(); }, 'image/png'); })
					.then(function () { return req('POST', S.rest + '/' + what + '/image', { png: data }); });
			}).catch(function () {}).then(function () { show(p, what); });
		}, function (e) {
			p.innerHTML = '<p class="elba-share-lead">' + esc((e && e.message) || 'Sharing isn\'t available right now.') + '</p>';
		});
	}
	function open(what, link) {
		var p = document.getElementById('elba-share-' + what);
		if (p && !p.hidden && p.innerHTML) { p.hidden = true; return; } // second click closes it
		p = panelFor(what, link);
		if (S.on) { start(p, what); return; }
		p.innerHTML = '<p class="elba-share-lead"><strong>Share your ' + (what === 'curriculum' ? 'badges' : 'badge') + '</strong></p>' +
			'<p>LinkedIn, Facebook and X need a page to link to, so sharing makes a public badge page with your name, ' +
			(what === 'curriculum' ? 'the badges you\'ve earned' : 'this badge') + ', its stars and dates. ' +
			'Your answers stay private. Anyone with the link can see the page, and you can stop sharing at any time.</p>' +
			'<p><button type="button" class="elba-btn elba-share-yes">Create my badge page</button> <button type="button" class="elba-link elba-share-no">Not now</button></p>';
		p.querySelector('.elba-share-yes').onclick = function () { start(p, what); };
		p.querySelector('.elba-share-no').onclick = function () { p.hidden = true; };
	}

	/* Links: <a class="elba-share-go" data-what="trust">. The module card re-renders, so listen on the document. */
	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('.elba-share-go');
		if (!a) { return; }
		e.preventDefault();
		open(a.getAttribute('data-what'), a);
	});
	window.ELBShare = { open: open, draw: draw };
})();
