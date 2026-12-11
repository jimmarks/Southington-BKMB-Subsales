/* Route screen inside the sales app's driver view (dev app at /portal-dev/).
   Money | Route tabs. Route shows the street the car is on with Done / Part /
   Report, the nearest open street with directions, and a whole-map button.
   Tap a street on the map for its buttons and directions. */
(function () {
	'use strict';
	var API = (window.SSR_ROUTE || {}).api || '/wp-json/order-manager/v1/routes/driver/';
	var S = { tab: 'money', token: '', data: null, day: null, pos: null, focus: null, map: null, sent: { t: 0, lat: 0, lng: 0 } };
	var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
	var $ = function (s, r) { return (r || document).querySelector(s); };
	var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
	var isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

	// ---- talking to the server ------------------------------------------------
	function call(path, body) {
		var o = { method: body ? 'POST' : 'GET', headers: { 'X-Driver-Token': S.token } };
		if (body) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
		return fetch(API + path, o).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (j) {
				if (r.status === 401) { S.token = ''; sessionStorage.removeItem('rt_token'); }
				if (!r.ok) { throw new Error(j.message || 'Something went wrong. Try again.'); }
				return j;
			});
		});
	}

	// The driver is already signed in to the sales app; sign in to the map
	// with the same name and phone.
	function signIn() {
		S.token = sessionStorage.getItem('rt_token') || '';
		if (S.token) { return Promise.resolve(); }
		return fetch(API + 'login', { method: 'POST', headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ name: localStorage.getItem('userName') || '', phone: localStorage.getItem('userPhone') || '' }) })
			.then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw new Error(j.message || 'Could not open your map.'); } return j; }); })
			.then(function (j) { S.token = j.token; sessionStorage.setItem('rt_token', j.token); });
	}

	function load() {
		return signIn().then(function () { return call('today'); }).then(function (d) {
			S.data = d;
			var team = String(localStorage.getItem('selectedTeamId') || '');
			S.day = d.days.filter(function (x) { return String(x.team_id) === team; })[0] || d.days[0] || null;
			render();
		}).catch(function (e) { view().innerHTML = '<div class="rt-pad"><p class="rt-err">' + esc(e.message) + '</p><button type="button" class="rt-btn" id="rtRetry">Try again</button></div>'; $('#rtRetry').onclick = load; });
	}

	// ---- geometry ---------------------------------------------------------------
	function metres(a, b) { // [lng,lat]
		var dx = (a[0] - b[0]) * 111320 * Math.cos(a[1] * Math.PI / 180), dy = (a[1] - b[1]) * 110540;
		return Math.sqrt(dx * dx + dy * dy);
	}
	function toSeg(p, a, b) {
		var k = 111320 * Math.cos(p[1] * Math.PI / 180);
		var px = p[0] * k, py = p[1] * 110540, ax = a[0] * k, ay = a[1] * 110540, bx = b[0] * k, by = b[1] * 110540;
		var dx = bx - ax, dy = by - ay, l = dx * dx + dy * dy;
		var t = l ? Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / l)) : 0;
		var cx = ax + t * dx, cy = ay + t * dy;
		return { d: Math.sqrt((px - cx) * (px - cx) + (py - cy) * (py - cy)), pt: [cx / k, cy / 110540] };
	}
	function nearestOn(p, piece) {
		var best = { d: Infinity, pt: null };
		(piece.lines || []).forEach(function (ln) {
			for (var i = 1; i < ln.length; i++) { var r = toSeg(p, ln[i - 1], ln[i]); if (r.d < best.d) { best = r; } }
		});
		return best;
	}
	function walkable(p) { return !p.major && !(p.walk <= 0 && p.blocked); }
	function open(p) { return walkable(p) && p.status !== 'done'; }
	function here() { return S.pos ? [S.pos.lng, S.pos.lat] : null; }

	// The street the car is on: the nearest of the team's streets within ~45 m.
	function onStreet() {
		var p = here(); if (!p || !S.day) { return null; }
		var best = null;
		S.day.pieces.forEach(function (pc) {
			if (!walkable(pc)) { return; }
			var r = nearestOn(p, pc);
			if (r.d < 45 && (!best || r.d < best.d)) { best = { piece: pc, d: r.d }; }
		});
		return best && best.piece;
	}
	// The nearest street still to do, and the point on it to drive to.
	function nextStreet(exclude) {
		var p = here(); if (!S.day) { return null; }
		var best = null;
		S.day.pieces.forEach(function (pc) {
			if (!open(pc) || pc === exclude || !(pc.lines && pc.lines.length)) { return; }
			var r = p ? nearestOn(p, pc) : { d: 0, pt: pc.lines[0][0] };
			if (!best || r.d < best.d) { best = { piece: pc, d: r.d, pt: r.pt }; }
		});
		return best;
	}

	// ---- directions: every platform's own maps app, plus Google and Waze --------
	function directions(pt, name) {
		var lat = pt[1].toFixed(6), lng = pt[0].toFixed(6);
		var opts = [];
		if (isIOS) { opts.push(['Apple Maps', 'https://maps.apple.com/?daddr=' + lat + ',' + lng + '&dirflg=d']); }
		opts.push(['Google Maps', 'https://www.google.com/maps/dir/?api=1&destination=' + lat + ',' + lng + '&travelmode=driving']);
		opts.push(['Waze', 'https://waze.com/ul?ll=' + lat + ',' + lng + '&navigate=yes']);
		sheet('<h2>Directions to ' + esc(name) + '</h2><div class="rt-dir">' + opts.map(function (o) {
			return '<a class="rt-btn" href="' + o[1] + '" target="_blank" rel="noopener">' + o[0] + '</a>';
		}).join('') + '</div>', true);
	}

	// ---- marking ------------------------------------------------------------------
	function mark(piece, status, note) {
		return call('mark', { piece_id: piece.id, status: status, note: note || '' }).then(function () {
			piece.status = status; piece.note = note || '';
			closeSheet(); render(); drawMap();
		}).catch(function (e) { alert(e.message); });
	}
	function partSheet(piece) {
		sheet('<h2>Part of ' + esc(piece.name) + '</h2><label>Where did they stop?<textarea id="rtNote" rows="3" maxlength="200" placeholder="e.g. up to number 80"></textarea></label>' +
			'<div class="rt-row"><button type="button" class="rt-btn" id="rtSave">Save</button></div>', true);
		$('#rtSave').onclick = function () { mark(piece, 'part', $('#rtNote').value); };
	}
	function reportSheet(piece) {
		var opts = [['no_solicit', 'No soliciting sign'], ['construction', 'Construction'], ['unsafe', 'Unsafe for kids'], ['dont_walk', 'No sidewalk'], ['other', 'Something else']];
		sheet('<h2>Report ' + esc(piece.name) + '</h2><p>An admin will check it and decide whether to close the street.</p>' +
			'<label>What\'s wrong?<select id="rtWhy">' + opts.map(function (o) { return '<option value="' + o[0] + '">' + o[1] + '</option>'; }).join('') + '</select></label>' +
			'<label>Anything else? (optional)<textarea id="rtNote" rows="2" maxlength="200"></textarea></label>' +
			'<div class="rt-row"><button type="button" class="rt-btn" id="rtSave">Send report</button></div>', true);
		$('#rtSave').onclick = function () {
			call('flag', { piece_id: piece.id, reason: $('#rtWhy').value, note: $('#rtNote').value })
				.then(function () { closeSheet(); toast('Thanks — an admin will look at ' + piece.name + '.'); })
				.catch(function (e) { alert(e.message); });
		};
	}
	function streetButtons(piece) {
		return '<div class="rt-acts">' +
			(piece.status === 'done' ? '<button type="button" class="rt-btn ghost" data-act="open">Undo done</button>'
				: '<button type="button" class="rt-btn big" data-act="done">Street done</button>') +
			'<button type="button" class="rt-btn ghost" data-act="part">Part done</button>' +
			'<button type="button" class="rt-btn warn" data-act="report">Report</button></div>';
	}
	function wireStreet(root, piece) {
		$$('[data-act]', root).forEach(function (b) {
			b.onclick = function () {
				var a = b.dataset.act;
				if (a === 'done' || a === 'open') { mark(piece, a); }
				else if (a === 'part') { partSheet(piece); }
				else if (a === 'report') { reportSheet(piece); }
				else if (a === 'go') { var r = nearestOn(here() || piece.lines[0][0], piece); directions(r.pt || piece.lines[0][0], piece.name); }
			};
		});
	}

	// ---- the Route screen ----------------------------------------------------------------
	function view() {
		var v = $('#routeView');
		if (!v) {
			v = document.createElement('div');
			v.id = 'routeView';
			v.className = 'rt-view';
			($('#appSection') || document.body).appendChild(v);
		}
		return v;
	}

	function range(p) { return p.min ? (p.min === p.max ? 'No. ' + p.min : 'Nos. ' + p.min + '–' + p.max) : ''; }

	function render() {
		var v = view();
		if (S.tab !== 'route') { return; }
		if (!S.data) { v.innerHTML = '<div class="rt-pad"><p>Loading your map…</p></div>'; return; }
		var d = S.day;
		if (!d) { v.innerHTML = '<div class="rt-pad"><h2>No map today</h2><p>' + esc(S.data.message || 'Your team has no map yet.') + '</p></div>'; return; }
		var left = d.pieces.filter(open);
		var houses = left.reduce(function (a, p) { return a + p.walk; }, 0);
		var cur = onStreet();
		var nxt = nextStreet(cur);
		var h = '<div class="rt-pad">';
		h += '<div class="rt-head"><div><div class="rt-maps">Map ' + (d.maps.map(function (m) { return m.number; }).join(' + ') || '—') + '</div>' +
			'<div class="rt-sub">' + left.length + ' streets · about ' + houses + ' houses to go' + (d.next && d.next.length ? ' · up next: Map ' + d.next.map(function (n) { return n.number; }).join(', ') : '') + '</div></div>' +
			'<button type="button" class="rt-btn" id="rtWhole">Whole map</button></div>';
		if (!S.pos) {
			h += '<div class="rt-card muted"><h2>Where are you?</h2><p>' + (S.geoErr ? esc(S.geoErr) : 'Finding your location…') +
				'</p><p>You can also tap a street on the <b>Whole map</b>.</p></div>';
		} else if (cur) {
			h += '<div class="rt-card on" id="rtCur"><div class="rt-label">You\'re on</div><h2>' + esc(cur.name) + '</h2>' +
				'<p class="rt-meta">' + range(cur) + ' · ' + cur.walk + ' houses' + (cur.status === 'done' ? ' · <b>done</b>' : cur.status === 'part' ? ' · part done' : '') + '</p>' +
				(cur.skip && cur.skip.length ? '<p class="rt-skip">Skip no. ' + cur.skip.join(', ') + '</p>' : '') +
				streetButtons(cur) + '</div>';
		} else {
			h += '<div class="rt-card muted"><div class="rt-label">You\'re not on one of your streets</div><p>Drive to the next one below, or tap a street on the <b>Whole map</b>.</p></div>';
		}
		if (nxt) {
			h += '<div class="rt-card" id="rtNext"><div class="rt-label">Next street</div><h2>' + esc(nxt.piece.name) + '</h2>' +
				'<p class="rt-meta">' + range(nxt.piece) + ' · ' + nxt.piece.walk + ' houses' + (S.pos ? ' · ' + dist(nxt.d) + ' away' : '') + '</p>' +
				'<div class="rt-acts"><button type="button" class="rt-btn big" data-act="go">Directions</button></div></div>';
		} else if (d.maps.length) {
			h += '<div class="rt-card"><h2>Every street on this map is done</h2></div>';
		}
		h += '<div class="rt-mapacts">' + d.maps.map(function (m) {
			return '<button type="button" class="rt-btn ghost" data-release="' + m.id + '" data-why="done">Done with Map ' + m.number + '</button>' +
				'<button type="button" class="rt-btn ghost" data-release="' + m.id + '" data-why="doesnt_work">Map ' + m.number + ' doesn\'t work</button>';
		}).join('') + (d.maps.length ? '' : '<button type="button" class="rt-btn" id="rtNeed">Find us a map nearby</button>') + '</div>';
		h += '<p class="rt-note">Your location is shared with the sale admins while this screen is open. It\'s deleted at the end of the day.</p></div>';
		v.innerHTML = h;
		$('#rtWhole').onclick = openMap;
		if (cur) { wireStreet($('#rtCur'), cur); }
		if (nxt) { wireStreet($('#rtNext'), nxt.piece); }
		$$('[data-release]', v).forEach(function (b) { b.onclick = function () { release(+b.dataset.release, b.dataset.why); }; });
		var need = $('#rtNeed'); if (need) { need.onclick = function () { offerMaps(null); }; }
	}

	function dist(m) { return m < 1000 ? Math.round(m / 10) * 10 + ' m' : (m / 1609).toFixed(1) + ' mi'; }

	// ---- map lineup: done / doesn't work / take the nearest -------------------------------
	function release(mapId, why) {
		var m = S.day.maps.filter(function (x) { return x.id === mapId; })[0];
		var html = why === 'done'
			? '<h2>Done with Map ' + m.number + '?</h2><p>Streets you didn\'t mark done stay open for another team.</p>'
			: '<h2>Map ' + m.number + ' doesn\'t work?</h2><label>What\'s wrong?<select id="rtWhy"><option>Too spread out</option><option>Roads aren\'t safe to walk</option><option>Too far from where we are</option><option>Already sold here</option><option>Something else</option></select></label>' +
			  '<label>Anything else? (optional)<textarea id="rtNote" rows="2" maxlength="200"></textarea></label>';
		sheet(html + '<div class="rt-row"><button type="button" class="rt-btn" id="rtSave">' + (why === 'done' ? 'Yes, we\'re done' : 'Hand it back') + '</button></div>', true);
		$('#rtSave').onclick = function () {
			var note = why === 'done' ? '' : ($('#rtWhy').value + ($('#rtNote').value ? ': ' + $('#rtNote').value : ''));
			call('release', { campaign_id: S.day.campaign_id, map_id: mapId, reason: why, note: note }).then(function (r) {
				closeSheet();
				if (r.opened || r.still_open) { load(); } else { offerMaps(r.choices); }
			}).catch(function (e) { alert(e.message); });
		};
	}
	function offerMaps(choices) {
		var get = choices ? Promise.resolve({ choices: choices }) : call('take', { campaign_id: S.day.campaign_id });
		get.then(function (r) {
			sheet('<h2>Pick your next map</h2>' + (r.choices.length ? '<p>The nearest maps no other team has today.</p><ul class="rt-choices">' + r.choices.map(function (c) {
				return '<li><div><b>Map ' + c.number + '</b><span>' + (c.km !== null ? c.km + ' km away · ' : '') + 'about ' + c.left + ' houses left</span></div><button type="button" class="rt-btn" data-take="' + c.map_id + '">Take it</button></li>';
			}).join('') + '</ul>' : '<p>No open maps left nearby. Call or text the sale admin.</p>'), true);
			$$('[data-take]').forEach(function (b) {
				b.onclick = function () {
					b.disabled = true;
					call('take', { campaign_id: S.day.campaign_id, map_id: +b.dataset.take }).then(function () { closeSheet(); load(); })
						.catch(function (e) { alert(e.message); offerMaps(null); });
				};
			});
		}).catch(function (e) { alert(e.message); });
	}

	// ---- whole map ----------------------------------------------------------------------
	function style(p) {
		if (p.major) { return { color: '#64748b', weight: 2, dashArray: '1 6', opacity: 0.7 }; }
		if (p.walk <= 0 && p.blocked) { return { color: '#b3261e', weight: 3, dashArray: '2 5' }; }
		if (p.status === 'done') { return { color: '#64748b', weight: 3, dashArray: '9 6' }; }
		if (p.status === 'part') { return { color: '#b45309', weight: 6, dashArray: '14 5 3 5' }; }
		return { color: '#1d4ed8', weight: 7, opacity: 0.85, lineCap: 'round' };
	}
	function ll(p) { return [p[1], p[0]]; }
	function openMap() {
		var o = $('#rtMap');
		if (!o) {
			o = document.createElement('div');
			o.id = 'rtMap';
			o.className = 'rt-mapwrap';
			o.innerHTML = '<div class="rt-mapbar"><b>Map ' + S.day.maps.map(function (m) { return m.number; }).join(' + ') + '</b><span>Tap a street</span><button type="button" class="rt-btn" id="rtMapClose">Close</button></div><div id="rtLeaf" class="rt-leaf"></div>';
			document.body.appendChild(o);
			$('#rtMapClose').onclick = function () { o.remove(); S.map = null; };
		}
		drawMap(true);
	}
	function drawMap(fit) {
		var el = $('#rtLeaf'); if (!el || !S.day) { return; }
		if (!S.map) {
			S.map = L.map(el, { zoomControl: true, zoomSnap: 0.25 });
			L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors', className: 'rt-tiles' }).addTo(S.map);
			S.layer = L.layerGroup().addTo(S.map);
			fit = true;
		}
		S.layer.clearLayers();
		var b = L.latLngBounds([]), own = [];
		S.day.maps.forEach(function (m) { (m.outline || []).forEach(function (r) { own.push(r.map(ll)); }); });
		if (own.length) {
			L.polygon([[[-89, -179], [-89, 179], [89, 179], [89, -179]]].concat(own), { stroke: false, fillColor: '#334155', fillOpacity: 0.35, fillRule: 'evenodd', interactive: false }).addTo(S.layer);
			L.polygon(own, { color: '#000', weight: 3, fill: false, interactive: false }).addTo(S.layer);
			own.forEach(function (r) { r.forEach(function (p) { b.extend(p); }); });
		}
		S.day.pieces.forEach(function (p) {
			(p.lines || []).forEach(function (ln) {
				var line = L.polyline(ln.map(ll), style(p)).addTo(S.layer);
				// A fat invisible line on top so a finger can hit a thin street.
				var hit = L.polyline(ln.map(ll), { weight: 24, opacity: 0 }).addTo(S.layer);
				var tap = function (e) { streetSheet(p, e.latlng); };
				line.on('click', tap); hit.on('click', tap);
			});
		});
		if (S.pos) {
			L.circleMarker([S.pos.lat, S.pos.lng], { radius: 8, color: '#fff', weight: 3, fillColor: '#2563eb', fillOpacity: 1 }).addTo(S.layer);
		}
		// The overlay has only just been laid out; measure it before fitting.
		if (fit && b.isValid()) { setTimeout(function () { if (S.map) { S.map.invalidateSize(); S.map.fitBounds(b, { padding: [12, 12] }); } }, 60); }
	}
	function streetSheet(p, latlng) {
		var tapped = [latlng.lng, latlng.lat];
		var pt = nearestOn(tapped, p).pt || tapped;
		var html = '<h2>' + esc(p.name) + '</h2><p class="rt-meta">' + range(p) + (walkable(p) ? ' · ' + p.walk + ' houses' : '') +
			(p.status === 'done' ? ' · <b>done</b>' + (p.team ? ' (' + esc(p.team) + ')' : '') : p.status === 'part' ? ' · part done' : '') + '</p>';
		if (p.major) { html += '<p>Main road — kids don\'t walk this one.</p>'; }
		else if (!walkable(p)) { html += '<p>No-sale — skip this street.</p>'; }
		else { html += (p.skip && p.skip.length ? '<p class="rt-skip">Skip no. ' + p.skip.join(', ') + '</p>' : '') + streetButtons(p); }
		html += '<div class="rt-row"><button type="button" class="rt-btn big" id="rtGo">Directions here</button></div>';
		sheet(html, true);
		wireStreet($('#rtSheet'), p);
		$('#rtGo').onclick = function () { directions(pt, p.name); };
	}

	// ---- bottom sheet + toast --------------------------------------------------------------
	function sheet(html, closable) {
		closeSheet();
		var s = document.createElement('div');
		s.id = 'rtSheet';
		s.className = 'rt-sheet';
		s.innerHTML = '<div class="rt-card2" role="dialog" aria-modal="true">' + html + (closable ? '<button type="button" class="rt-x" aria-label="Close">Close</button>' : '') + '</div>';
		document.body.appendChild(s);
		s.onclick = function (e) { if (e.target === s) { closeSheet(); } };
		var x = $('.rt-x', s); if (x) { x.onclick = closeSheet; }
	}
	function closeSheet() { var s = $('#rtSheet'); if (s) { s.remove(); } }
	function toast(msg) {
		var t = document.createElement('div'); t.className = 'rt-toast'; t.textContent = msg; document.body.appendChild(t);
		setTimeout(function () { t.remove(); }, 3000);
	}

	// ---- location ---------------------------------------------------------------------------
	function watch() {
		if (S.watching || !navigator.geolocation) { if (!navigator.geolocation) { S.geoErr = 'This phone can\'t share its location.'; } return; }
		S.watching = true;
		navigator.geolocation.watchPosition(function (p) {
			var c = p.coords, prev = S.pos;
			S.pos = { lat: c.latitude, lng: c.longitude, acc: c.accuracy };
			S.geoErr = '';
			var moved = prev ? metres([prev.lng, prev.lat], [c.longitude, c.latitude]) : 999;
			if (S.tab === 'route' && moved > 12 && !$('#rtSheet')) { render(); }
			if (S.map) { drawMap(false); }
			var now = Date.now();
			if (S.token && (now - S.sent.t > 60000 || metres([S.sent.lng, S.sent.lat], [c.longitude, c.latitude]) > 75)) {
				S.sent = { t: now, lat: c.latitude, lng: c.longitude };
				call('ping', { lat: c.latitude, lng: c.longitude, accuracy: Math.round(c.accuracy) }).catch(function () {});
			}
		}, function (err) {
			S.geoErr = err.code === 1 ? 'Location is turned off for this app. Turn it on in your phone\'s settings to see which street you\'re on.' : 'Can\'t find your location right now.';
			if (S.tab === 'route') { render(); }
		}, { enableHighAccuracy: true, maximumAge: 10000, timeout: 20000 });
	}

	// ---- Money | Route tabs, only while the sales app is in driver mode ---------------------
	function tabs() {
		var bar = $('#rtTabs');
		if (!bar) {
			bar = document.createElement('nav');
			bar.id = 'rtTabs';
			bar.className = 'rt-tabs';
			bar.innerHTML = '<button type="button" data-tab="money">Money</button><button type="button" data-tab="route">Route</button>';
			document.body.appendChild(bar);
			$$('button', bar).forEach(function (b) { b.onclick = function () { setTab(b.dataset.tab); }; });
		}
		return bar;
	}
	function setTab(t) {
		S.tab = t;
		$$('#rtTabs button').forEach(function (b) { b.classList.toggle('on', b.dataset.tab === t); });
		var money = $('#driverMoney');
		if (money) { money.classList.toggle('rt-hide', t === 'route'); }
		view().classList.toggle('rt-hide', t !== 'route');
		if (t === 'route') { watch(); if (!S.data) { render(); load(); } else { render(); } }
	}
	setInterval(function () {
		var money = $('#driverMoney');
		var driving = money && !money.classList.contains('hidden');
		var bar = driving ? tabs() : $('#rtTabs');
		if (bar) { bar.hidden = !driving; }
		document.body.classList.toggle('rt-has-tabs', !!driving);
		if (!driving && S.tab === 'route') { S.tab = 'money'; view().classList.add('rt-hide'); }
		if (driving && !bar.dataset.ready) { bar.dataset.ready = '1'; setTab('money'); }
		if (!driving) { S.data = null; S.token = ''; sessionStorage.removeItem('rt_token'); if (bar) { delete bar.dataset.ready; } }
	}, 800);
	// Keep the map fresh: other teams finish streets too.
	setInterval(function () { if (S.tab === 'route' && S.token && !$('#rtSheet')) { load(); } }, 60000);
})();
