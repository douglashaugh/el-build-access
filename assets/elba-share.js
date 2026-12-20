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
	/* Shrink a line until it fits $max wide. */
	function fit(ctx, text, weight, size, family, max) {
		while (size > 18) {
			ctx.font = weight + ' ' + size + 'px ' + family;
			if (ctx.measureText(text).width <= max) { break; }
			size -= 2;
		}
		return size;
	}
	function starLine(card) {
		if (card.kind !== 'module') { return card.date || ''; }
		var on = '', i;
		for (i = 0; i < card.max; i++) { on += i < card.level ? '★' : '☆'; }
		return on + '   ' + card.stars.replace(/^\d+ of \d+ stars: /, '').split(', ').join(' · ');
	}
	/* The share graphic: 'wide' 1200x630 (link previews) or 'square' 1080x1080 (Instagram). */
	function draw(card, shape) {
		var F = '"Oswald", "Arial Narrow", Arial, sans-serif';
		var sq = shape === 'square', W = sq ? 1080 : 1200, H = sq ? 1080 : 630;
		return fonts().then(function () {
			var c = document.createElement('canvas');
			c.width = W; c.height = H;
			var x = c.getContext('2d');
			var bg = x.createLinearGradient(0, 0, 0, H);
			bg.addColorStop(0, '#2c3036'); bg.addColorStop(1, '#1b1e22');
			x.fillStyle = bg; x.fillRect(0, 0, W, H);
			var gx = sq ? W / 2 : 300, gy = sq ? 380 : 300, gr = sq ? 430 : 330;
			var glow = x.createRadialGradient(gx, gy, 10, gx, gy, gr);
			glow.addColorStop(0, 'rgba(255,102,0,.42)'); glow.addColorStop(1, 'rgba(255,102,0,0)');
			x.fillStyle = glow; x.fillRect(0, 0, W, H);
			x.fillStyle = '#ff6600'; x.fillRect(0, 0, W, 10);

			var art, mod = card.kind === 'module' || !!card.svg;
			if (mod) {
				var bw = sq ? 400 : 330, bh = card.kind === 'module' ? Math.round(bw * 1.18) : bw;
				art = svgImg(card.svg, bw, bh).then(function (i) {
					x.drawImage(i, gx - bw / 2, sq ? 120 : (H - bh) / 2 + 6, bw, bh);
				});
			} else {
				var cols = sq ? 6 : 5, tw = sq ? 112 : 80, th = Math.round(tw * 1.18), gap = sq ? 18 : 12;
				var rows = Math.ceil(card.svgs.length / cols), gw = cols * tw + (cols - 1) * gap;
				var x0 = gx - gw / 2, y0 = sq ? 140 : (H - (rows * th + (rows - 1) * gap)) / 2;
				art = Promise.all(card.svgs.map(function (sv) { return svgImg(sv, tw, th); })).then(function (imgs) {
					imgs.forEach(function (i, k) {
						x.globalAlpha = card.got && !card.got[k] ? 0.28 : 1; // badges not yet earned stay in the background
						x.drawImage(i, x0 + (k % cols) * (tw + gap), y0 + Math.floor(k / cols) * (th + gap), tw, th);
					});
					x.globalAlpha = 1;
				});
			}
			return art.then(function () {
				var X, MW, y, line = starLine(card), size;
				if (sq) {
					X = W / 2; MW = W - 140; x.textAlign = 'center';
					x.fillStyle = '#ff8a3d'; x.font = '500 30px ' + F;
					x.fillText(card.kicker.toUpperCase(), X, 82);
					y = 715;
				} else {
					X = 600; MW = 550; x.textAlign = 'left';
					x.fillStyle = '#ff8a3d'; x.font = '500 26px ' + F;
					x.fillText(card.kicker.toUpperCase(), X, 140);
					y = 245;
				}
				size = fit(x, card.title.toUpperCase(), '700', sq ? 104 : 96, F, MW);
				x.fillStyle = '#ffffff'; x.fillText(card.title.toUpperCase(), X, y);
				y += sq ? 58 : 52;
				x.fillStyle = '#b9bec4'; fit(x, card.line2, '400', sq ? 32 : 28, F, MW);
				x.fillText(card.line2, X, y);
				y += sq ? 78 : 74;
				x.fillStyle = '#ffffff'; fit(x, card.name, '500', sq ? 50 : 44, F, MW);
				x.fillText(card.name, X, y);
				y += sq ? 56 : 50;
				if (line) {
					x.fillStyle = '#ffb380'; fit(x, line, '400', sq ? 32 : 28, F + ', "Segoe UI Symbol", Arial', MW);
					x.fillText(line, X, y);
				}
				// Footer
				var fy = sq ? H - 74 : H - 60;
				x.fillStyle = 'rgba(255,255,255,.08)'; x.fillRect(0, fy, W, H - fy);
				x.fillStyle = '#ff6600'; x.fillRect(0, fy, W, 3);
				x.textAlign = 'left'; x.fillStyle = '#ffffff'; x.font = '500 ' + (sq ? 28 : 24) + 'px ' + F;
				x.fillText('ENGINEERING LEADERSHIP · BUILD', sq ? 60 : 40, fy + (sq ? 48 : 39));
				x.textAlign = 'right'; x.fillStyle = '#b9bec4'; x.font = '400 ' + (sq ? 28 : 24) + 'px ' + F;
				x.fillText(card.site + '/build', W - (sq ? 60 : 40), fy + (sq ? 48 : 39));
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
			// On the dashboard the panel sits under the stats on the right,
			// so it doesn't compete with the title and progress bar.
			var top = link.closest('.elba-dash-top');
			if (top) {
				top.appendChild(p);
			} else {
				var host = link.closest('p') || link;
				host.parentNode.insertBefore(p, host.nextSibling);
			}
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
		return (img ? '<img class="elba-share-preview" alt="Your badge image" width="180" height="180">' : '') +
			'<div class="elba-share-main"><p class="elba-share-lead">Share your ' + (card.kind === 'module' ? 'badge' : 'badges') + ':</p>' +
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
			(img ? ' · Download: <button type="button" class="elba-share-dl">square</button> or <button type="button" class="elba-share-dlw">wide</button>' : '') +
			' · <button type="button" class="elba-share-stop">Stop sharing</button></p>' +
			'<p class="elba-share-note" role="status"></p></div>';
	}
	function show(p, what) {
		var st = state[what];
		p.innerHTML = links(st.card, !!st.sq);
		var note = p.querySelector('.elba-share-note');
		var file = st.sq ? new File([st.sq], 'el-' + what + '-badge.png', { type: 'image/png' }) : null;
		function save(b, name) {
			if (!b) { return; }
			var a = document.createElement('a');
			a.href = URL.createObjectURL(b); a.download = name;
			document.body.appendChild(a); a.click(); a.remove();
		}
		function download() { save(st.sq, file ? file.name : ''); }
		var pv = p.querySelector('.elba-share-preview');
		if (pv && st.sq) { pv.src = URL.createObjectURL(st.sq); }
		var dw = p.querySelector('.elba-share-dlw');
		if (dw) { dw.onclick = function () { save(st.blob, 'el-' + what + '-badge-wide.png'); }; }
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
			var blob = function (c, k) { return new Promise(function (r) { c.toBlob(function (b) { state[what][k] = b; r(); }, 'image/png'); }); };
			return Promise.all([draw(card, 'wide'), draw(card, 'square')]).then(function (cs) {
				var data = cs[0].toDataURL('image/png'); // the wide one is the link preview
				return Promise.all([blob(cs[0], 'blob'), blob(cs[1], 'sq')])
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
