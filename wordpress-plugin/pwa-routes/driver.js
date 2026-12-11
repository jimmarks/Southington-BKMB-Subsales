/* Driver's map + black-and-white sheet (prototype). */
(function () {
	'use strict';
	var C = window.SSD || {};
	var app = document.getElementById('app');
	var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
	var $ = function (s, r) { return (r || document).querySelector(s); };
	var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

	// A preview link from an admin carries its token in the #hash; keep it to
	// this tab only and take it out of the address bar.
	var m = location.hash.match(/t=([^&]+)/);
	if (m) {
		sessionStorage.setItem('ssd_token', decodeURIComponent(m[1]));
		history.replaceState(null, '', location.pathname + location.search);
	}
	function token() { return sessionStorage.getItem('ssd_token') || localStorage.getItem('ssd_token') || ''; }
	function signOut() { sessionStorage.removeItem('ssd_token'); localStorage.removeItem('ssd_token'); start(); }

	function api(path, body) {
		var o = { method: body ? 'POST' : 'GET', headers: { 'X-Driver-Token': token() } };
		if (body) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
		return fetch(C.api + path, o).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (j) {
				if (r.status === 401) { signOut(); }
				if (!r.ok) { throw new Error(j.message || 'Something went wrong. Try again.'); }
				return j;
			});
		});
	}

	var S = { data: null, day: 0, mapObj: null };

	// ---- sign in ------------------------------------------------------------
	function signIn(msg) {
		app.innerHTML = '<main class="signin">' +
			'<h1>Driver map</h1><p>Sign in with the name and phone number you used to sign up to drive.</p>' +
			(C.proto ? '<p class="proto">Prototype — not in use yet.</p>' : '') +
			'<form id="f" novalidate><label>Your name<input name="name" autocomplete="name" required></label>' +
			'<label>Your phone<input name="phone" type="tel" inputmode="tel" autocomplete="tel" required></label>' +
			'<p class="err" id="err">' + esc(msg || '') + '</p>' +
			'<button type="submit">Sign in</button></form></main>';
		$('#f').onsubmit = function (e) {
			e.preventDefault();
			var b = $('button', this); b.disabled = true; b.textContent = 'Signing in…';
			fetch(C.api + 'login', { method: 'POST', headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({ name: this.name.value, phone: this.phone.value }) })
				.then(function (r) { return r.json().then(function (j) { if (!r.ok) { throw new Error(j.message || 'Could not sign in.'); } return j; }); })
				.then(function (j) { localStorage.setItem('ssd_token', j.token); start(); })
				.catch(function (er) { signIn(er.message); });
		};
	}

	function start() {
		if (!token()) { return signIn(); }
		app.innerHTML = '<p class="loading">Loading your map…</p>';
		api('today').then(function (d) {
			S.data = d;
			if (!d.days.length) {
				app.innerHTML = '<main class="empty"><h1>No map today</h1><p>' + esc(d.message) + '</p>' +
					'<button type="button" class="link" id="so">Sign out</button></main>';
				$('#so').onclick = signOut;
				return;
			}
			S.day = Math.min(S.day, d.days.length - 1);
			return C.sheet ? renderSheet() : render();
		}).catch(function (e) { app.innerHTML = '<p class="err pad">' + esc(e.message) + '</p>'; });
	}

	// ---- shared drawing -------------------------------------------------------
	function ll(p) { return [p[1], p[0]]; }

	function drawMap(el, day, print) {
		if (S.mapObj) { S.mapObj.remove(); S.mapObj = null; }
		var map = L.map(el, { zoomControl: !print, attributionControl: true, preferCanvas: false });
		S.mapObj = map;
		var tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
			maxZoom: 19, attribution: '&copy; OpenStreetMap contributors', className: print ? 'bw-tiles' : 'soft-tiles', crossOrigin: true
		}).addTo(map);
		var b = L.latLngBounds([]);
		var own = [];
		day.maps.forEach(function (mp) { (mp.outline || []).forEach(function (r) { own.push(r.map(ll)); }); });
		// Everything that is not this team's area is greyed out.
		if (own.length) {
			L.polygon([[[-89, -179], [-89, 179], [89, 179], [89, -179]]].concat(own), {
				stroke: false, fillColor: print ? '#000' : '#334155', fillOpacity: print ? 0.28 : 0.38, fillRule: 'evenodd', interactive: false
			}).addTo(map);
		}
		day.maps.forEach(function (mp) {
			var rings = (mp.outline || []).map(function (r) { return r.map(ll); });
			if (!rings.length) { return; }
			rings.forEach(function (r) { r.forEach(function (p) { b.extend(p); }); });
			// The area to stay inside: a heavy outline, as on the paper maps.
			L.polygon(rings, { color: '#000', weight: print ? 4 : 3, fill: false, interactive: false }).addTo(map);
			L.marker([mp.lat, mp.lng], { interactive: false, icon: L.divIcon({ className: 'mapno', html: '<span>' + mp.number + '</span>', iconSize: [34, 34], iconAnchor: [17, 17] }) }).addTo(map);
		});
		day.pieces.forEach(function (p) {
			var st = lineStyle(p, print);
			(p.lines || []).forEach(function (ln) {
				var line = L.polyline(ln.map(ll), st).addTo(map);
				if (!print) {
					line.on('click', function () { focusStreet(p.id); });
					line.bindTooltip(esc(p.name), { sticky: true });
				}
			});
			// Crossed-through look for no-sale streets: little x marks along it.
			if (p.walk <= 0 && p.blocked && !p.major && p.lines && p.lines[0]) {
				var ln = p.lines[0];
				for (var i = 0; i < ln.length; i += Math.max(1, Math.floor(ln.length / 3))) {
					L.marker(ll(ln[i]), { interactive: false, icon: L.divIcon({ className: 'xmark', html: '×', iconSize: [14, 14], iconAnchor: [7, 8] }) }).addTo(map);
				}
			}
		});
		if (b.isValid()) { map.fitBounds(b, { padding: print ? [6, 6] : [14, 14] }); }
		return { map: map, tiles: tiles };
	}

	// Line styles carry the meaning, so it all still reads printed in black.
	function lineStyle(p, print) {
		var ink = print ? '#000' : null;
		if (p.major) { return { color: ink || '#64748b', weight: 2, dashArray: '1 6', opacity: print ? 0.8 : 0.7 }; }
		if (p.walk <= 0 && p.blocked) { return { color: ink || '#b3261e', weight: 2, dashArray: '2 5', opacity: 0.9 }; }
		if (p.status === 'done') { return { color: ink || '#64748b', weight: 2, dashArray: '9 6', opacity: 0.9 }; }
		if (p.status === 'part') { return { color: ink || '#b45309', weight: 5, dashArray: '14 5 3 5', opacity: 0.95 }; }
		return { color: ink || '#1d4ed8', weight: print ? 6 : 6, opacity: print ? 0.95 : 0.85, lineCap: 'round' };
	}

	function range(p) { return p.min ? (p.min === p.max ? String(p.min) : p.min + '–' + p.max) : ''; }

	function order(ps) {
		var rank = function (p) { return p.major ? 4 : (p.walk <= 0 && p.blocked) ? 3 : p.status === 'done' ? 2 : p.status === 'part' ? 0 : 1; };
		return ps.slice().sort(function (a, b) { return rank(a) - rank(b) || a.name.localeCompare(b.name); });
	}

	function dateLabel(d) {
		return new Date(d + 'T12:00:00').toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' });
	}

	// ---- phone view -------------------------------------------------------------
	function render() {
		var d = S.data, day = d.days[S.day];
		var ps = order(day.pieces);
		var todo = ps.filter(function (p) { return !p.major && !(p.walk <= 0 && p.blocked) && p.status !== 'done'; });
		var done = ps.filter(function (p) { return p.status === 'done' && !p.major; });
		var skip = ps.filter(function (p) { return !p.major && p.walk <= 0 && p.blocked; });
		var houses = todo.reduce(function (a, p) { return a + p.walk; }, 0);
		app.innerHTML =
			'<header class="top"><div><div class="team">' + esc(day.team) + '</div><div class="sub">' + esc(dateLabel(day.date)) +
				' · Map ' + day.maps.map(function (m) { return m.number; }).join(', ') + '</div></div>' +
				'<button type="button" class="link" id="so">' + (d.preview ? 'Close' : 'Sign out') + '</button></header>' +
			(d.preview ? '<div class="banner">Admin preview — this is what the driver sees. Marks you make here are real.</div>' : '') +
			(d.demo ? '<div class="banner">Demo — you aren\'t driving today, so this is a practice team-day. Marks you make here are real.</div>' : '') +
			(d.days.length > 1 ? '<nav class="days">' + d.days.map(function (x, i) { return '<button type="button" data-day="' + i + '" class="' + (i === S.day ? 'on' : '') + '">' + esc(x.team) + '</button>'; }).join('') + '</nav>' : '') +
			'<div id="map" class="map" role="img" aria-label="Map of your area"></div>' +
			mapBar(day) +
			'<div class="sum"><b>' + todo.length + '</b> streets to go · about <b>' + houses + '</b> houses</div>' +
			'<p class="hint">Stay inside the heavy black line. When the kids finish a street, tap <b>Done</b>.</p>' +
			'<ul class="streets" id="list">' + todo.map(row).join('') + '</ul>' +
			(skip.length ? '<h2>Skip these</h2><ul class="streets muted">' + skip.map(function (p) {
				return '<li><div class="nm">' + esc(p.name) + '</div><div class="meta">No-sale</div></li>'; }).join('') + '</ul>' : '') +
			(done.length ? '<details class="donelist"><summary>Already done (' + done.length + ')</summary><ul class="streets muted">' + done.map(row).join('') + '</ul></details>' : '') +
			'<p class="hint">Grey dotted roads are main roads — kids don\'t walk those.</p>' +
			'<p class="hint">While this page is open, your location is shared with the sale admins so they can see where teams are. It is deleted at the end of the day.</p>' +
			'<div id="sheet" class="modal" hidden></div>';
		drawMap($('#map'), day, false);
		$('#so').onclick = function () { if (d.preview) { sessionStorage.removeItem('ssd_token'); window.close(); } else { signOut(); } };
		$$('[data-day]').forEach(function (b) { b.onclick = function () { S.day = +b.dataset.day; render(); }; });
		$$('[data-st]').forEach(function (b) {
			b.onclick = function () {
				var id = +b.closest('li').dataset.id, st = b.dataset.st;
				if (st === 'part') { return partNote(id); }
				mark(id, st, '');
			};
		});
		$$('[data-flag]').forEach(function (b) { b.onclick = function () { flag(+b.closest('li').dataset.id); }; });
		$$('[data-release]').forEach(function (b) { b.onclick = function () { release(+b.dataset.release, b.dataset.why); }; });
		var need = $('#needmap'); if (need) { need.onclick = function () { offerMaps(null); }; }
		share();
	}

	// The maps open now, what's lined up next, and the two ways out of a map.
	function mapBar(day) {
		var h = '<section class="maps">';
		day.maps.forEach(function (m) {
			h += '<div class="mapcard"><div class="mapno-big">Map ' + m.number + '</div>' +
				'<div class="mapbtns"><button type="button" data-release="' + m.id + '" data-why="done">We\'re done with this map</button>' +
				'<button type="button" class="soft" data-release="' + m.id + '" data-why="doesnt_work">This map doesn\'t work</button></div></div>';
		});
		if (!day.maps.length) {
			h += '<div class="mapcard"><div class="mapno-big">No map open</div><div class="mapbtns"><button type="button" id="needmap">Find us a map nearby</button></div></div>';
		}
		if (day.next && day.next.length) {
			h += '<p class="upnext">Up next: ' + day.next.map(function (n) { return 'Map ' + n.number; }).join(', ') + ' — opens when you finish or hand back this one.</p>';
		}
		return h + '</section>';
	}

	function release(mapId, why) {
		var day = S.data.days[S.day];
		var m = day.maps.filter(function (x) { return x.id === mapId; })[0];
		var html = why === 'done'
			? '<h2>Done with Map ' + m.number + '?</h2><p>Any streets you didn\'t mark Done stay open for another team.</p>'
			: '<h2>Map ' + m.number + ' doesn\'t work?</h2><label>What\'s wrong?<select id="rw"><option>Too spread out</option><option>Roads aren\'t safe to walk</option><option>Too far from where we are</option><option>Already sold here</option><option>Something else</option></select></label>' +
			  '<label>Anything else? (optional)<textarea id="rn" rows="2" maxlength="200"></textarea></label>';
		modal(html, function (md) {
			var note = why === 'done' ? '' : ($('#rw').value + ($('#rn').value ? ': ' + $('#rn').value : ''));
			api('release', { campaign_id: day.campaign_id, map_id: mapId, reason: why, note: note }).then(function (r) {
				md.hidden = true;
				if (r.opened) { start(); return; }
				if (r.still_open) { start(); return; }
				offerMaps(r.choices);
			}).catch(function (e) { alert(e.message); });
		});
	}

	// Nothing lined up: show the nearest maps nobody has today.
	function offerMaps(choices) {
		var day = S.data.days[S.day];
		var get = choices ? Promise.resolve({ choices: choices }) : api('take', { campaign_id: day.campaign_id });
		get.then(function (r) {
			var m = $('#sheet');
			m.hidden = false;
			m.innerHTML = '<div class="card" role="dialog" aria-modal="true"><h2>Pick your next map</h2>' +
				(r.choices.length ? '<p>The nearest maps no other team has today.</p><ul class="choices">' + r.choices.map(function (c) {
					return '<li><div><b>Map ' + c.number + '</b><span>' + (c.km !== null ? c.km + ' km away · ' : '') + 'about ' + c.left + ' houses left</span></div>' +
						'<button type="button" data-take="' + c.map_id + '">Take it</button></li>';
				}).join('') + '</ul>' : '<p>No open maps left nearby. Call or text the sale admin.</p>') +
				'<div class="mbtns"><button type="button" class="link" id="mx">Not now</button></div></div>';
			$('#mx').onclick = function () { m.hidden = true; start(); };
			$$('[data-take]', m).forEach(function (b) {
				b.onclick = function () {
					b.disabled = true;
					api('take', { campaign_id: day.campaign_id, map_id: +b.dataset.take }).then(function () { m.hidden = true; start(); })
						.catch(function (e) { alert(e.message); offerMaps(null); });
				};
			});
		}).catch(function (e) { alert(e.message); });
	}

	// Share where the driver is with the sale admins while this page is open.
	var lastSent = { t: 0, lat: 0, lng: 0 };
	function share() {
		if (S.watching || !navigator.geolocation) { return; }
		S.watching = true;
		navigator.geolocation.watchPosition(function (p) {
			var now = Date.now(), c = p.coords;
			var moved = Math.abs(c.latitude - lastSent.lat) * 111000 + Math.abs(c.longitude - lastSent.lng) * 83000;
			if (now - lastSent.t < 60000 && moved < 75) { return; }
			lastSent = { t: now, lat: c.latitude, lng: c.longitude };
			api('ping', { lat: c.latitude, lng: c.longitude, accuracy: Math.round(c.accuracy) }).catch(function () {});
		}, function () {}, { enableHighAccuracy: true, maximumAge: 30000, timeout: 20000 });
	}

	function row(p) {
		var skip = p.skip && p.skip.length && p.walk > 0 ? '<div class="skipnos">Skip no. ' + p.skip.join(', ') + '</div>' : '';
		return '<li data-id="' + p.id + '" class="st-' + p.status + '">' +
			'<div class="nm">' + esc(p.name) + (range(p) ? ' <span class="nos">' + range(p) + '</span>' : '') + '</div>' +
			'<div class="meta">' + p.walk + ' houses' + (p.status === 'part' && p.note ? ' · “' + esc(p.note) + '”' : '') + (p.status === 'done' && p.team ? ' · ' + esc(p.team) : '') + '</div>' + skip +
			'<div class="btns" role="group" aria-label="' + esc(p.name) + '">' +
				'<button type="button" data-st="done" class="' + (p.status === 'done' ? 'on' : '') + '">Done</button>' +
				'<button type="button" data-st="part" class="' + (p.status === 'part' ? 'on' : '') + '">Part</button>' +
				(p.status !== 'open' ? '<button type="button" data-st="open">Undo</button>' : '') +
				'<button type="button" data-flag class="flag" aria-label="Report a problem with ' + esc(p.name) + '">Report</button>' +
			'</div></li>';
	}

	function focusStreet(id) {
		var li = document.querySelector('li[data-id="' + id + '"]');
		if (li) { li.scrollIntoView({ behavior: 'smooth', block: 'center' }); li.classList.add('ping'); setTimeout(function () { li.classList.remove('ping'); }, 1200); }
	}

	function mark(id, status, note) {
		api('mark', { piece_id: id, status: status, note: note }).then(function () {
			var p = S.data.days[S.day].pieces.filter(function (x) { return x.id === id; })[0];
			if (p) { p.status = status; p.note = note; }
			render();
		}).catch(function (e) { alert(e.message); });
	}

	function modal(html, onOk) {
		var m = $('#sheet');
		m.hidden = false;
		m.innerHTML = '<div class="card" role="dialog" aria-modal="true">' + html +
			'<div class="mbtns"><button type="button" class="link" id="mx">Cancel</button><button type="button" id="mok">Save</button></div></div>';
		$('#mx').onclick = function () { m.hidden = true; };
		$('#mok').onclick = function () { onOk(m); };
		var f = $('textarea, select', m); if (f) { f.focus(); }
	}

	function partNote(id) {
		var p = S.data.days[S.day].pieces.filter(function (x) { return x.id === id; })[0];
		modal('<h2>Part of ' + esc(p.name) + '</h2><label>Where did they stop?<textarea id="pn" rows="3" maxlength="200" placeholder="e.g. did up to number 80"></textarea></label>',
			function (m) { m.hidden = true; mark(id, 'part', $('#pn').value); });
	}

	function flag(id) {
		var p = S.data.days[S.day].pieces.filter(function (x) { return x.id === id; })[0];
		var opts = [['no_solicit', 'No soliciting sign'], ['construction', 'Construction'], ['unsafe', 'Unsafe for kids'], ['dont_walk', 'No sidewalk'], ['other', 'Something else']];
		modal('<h2>Report ' + esc(p.name) + '</h2><p>An admin will check it and decide whether to close the street.</p>' +
			'<label>What\'s wrong?<select id="fr">' + opts.map(function (o) { return '<option value="' + o[0] + '">' + o[1] + '</option>'; }).join('') + '</select></label>' +
			'<label>Anything else? (optional)<textarea id="fn" rows="2" maxlength="200"></textarea></label>',
			function (m) {
				api('flag', { piece_id: id, reason: $('#fr').value, note: $('#fn').value })
					.then(function () { m.hidden = true; alert('Thanks — an admin will look at ' + p.name + '.'); })
					.catch(function (e) { alert(e.message); });
			});
	}

	// ---- black-and-white sheet ---------------------------------------------------
	function renderSheet() {
		var d = S.data, day = d.days[S.day];
		var ps = order(day.pieces).filter(function (p) { return !p.major; });
		var walk = ps.filter(function (p) { return !(p.walk <= 0 && p.blocked) && p.status !== 'done'; });
		var houses = walk.reduce(function (a, p) { return a + p.walk; }, 0);
		app.innerHTML =
			'<div class="noprint bar"><button type="button" id="pr" disabled>Loading map…</button>' +
				(d.days.length > 1 ? d.days.map(function (x, i) { return '<button type="button" class="link" data-day="' + i + '">' + esc(x.team) + '</button>'; }).join('') : '') +
				'<span>Letter, portrait. Prints in black and white.</span></div>' +
			'<article class="page">' +
				'<header class="sh"><div><div class="org">Southington BKMB Sub Sale</div><h1>' + esc(day.team) + '</h1></div>' +
				'<div class="shr"><div class="mapnos">Map ' + day.maps.map(function (m) { return m.number; }).join(' + ') + '</div><div>' + esc(dateLabel(day.date)) + '</div>' +
				'<div>Driver: ______________________</div></div></header>' +
				'<div id="smap" class="smap"></div>' +
				'<div class="key"><span><i class="kk walk"></i>Walk today</span><span><i class="kk done"></i>Already done</span>' +
					'<span><i class="kk part"></i>Part done</span><span><i class="kk ns"></i>No-sale — skip</span><span><i class="kk major"></i>Main road — don\'t walk</span>' +
					'<span><i class="kk out"></i>Stay inside</span><span><i class="kk grey"></i>Not your map</span></div>' +
				'<h2>Streets — ' + walk.length + ' to walk, about ' + houses + ' houses. Tick when done.</h2>' +
				'<table class="cl"><thead><tr><th class="ck">Done</th><th>Street</th><th>Nos.</th><th>Houses</th><th>Notes / where you stopped</th></tr></thead><tbody>' +
				ps.map(function (p) {
					var ns = p.walk <= 0 && p.blocked, dn = p.status === 'done';
					return '<tr class="' + (ns ? 'ns' : dn ? 'dn' : '') + '"><td class="ck">' + (ns ? '—' : dn ? '✓' : '<span class="box"></span>') + '</td>' +
						'<td>' + esc(p.name) + '</td><td>' + range(p) + '</td><td>' + (ns ? 'skip' : p.walk) + '</td>' +
						'<td>' + (ns ? 'No-sale' : dn ? 'Done' + (p.team ? ' (' + esc(p.team) + ')' : '') : (p.skip && p.skip.length ? 'Skip no. ' + p.skip.join(', ') : (p.status === 'part' && p.note ? esc(p.note) : ''))) + '</td></tr>';
				}).join('') + '</tbody></table>' +
				'<footer class="sf">Hand this sheet back at the end of the day. Map data © OpenStreetMap contributors.</footer>' +
			'</article>';
		var r = drawMap($('#smap'), day, true);
		var ready = function () { var b = $('#pr'); b.disabled = false; b.textContent = 'Print'; };
		r.tiles.once('load', ready);
		setTimeout(ready, 6000);
		$('#pr').onclick = function () { window.print(); };
		$$('[data-day]').forEach(function (b) { b.onclick = function () { S.day = +b.dataset.day; renderSheet(); }; });
	}

	start();
})();
