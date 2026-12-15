/* Sales Maps (prototype) - admin big-screen tool. */
(function () {
	'use strict';
	var C = window.SSR || {};
	var $ = function (s, r) { return (r || document).querySelector(s); };
	var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
	var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
	var num = function (n) { return Number(n || 0).toLocaleString(); };

	function api(path, opts) {
		opts = opts || {};
		var o = { method: opts.method || 'GET', headers: { 'X-WP-Nonce': C.nonce }, credentials: 'same-origin' };
		if (opts.body) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(opts.body); }
		return fetch(C.api + path, o).then(function (r) {
			return r.json().then(function (j) {
				if (!r.ok) { throw new Error((j && j.message) || ('Request failed (' + r.status + ')')); }
				return j;
			});
		});
	}

	var S = { plans: [], seasons: [], reasons: {}, plan: null, data: null, sel: null, selPiece: null, rules: [], drawing: null, actual: null };

	// ---- map ---------------------------------------------------------------
	var map = L.map('ssr-map', { preferCanvas: true, zoomControl: true }).setView([41.598, -72.878], 13);
	L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
		maxZoom: 19, attribution: '&copy; OpenStreetMap contributors'
	}).addTo(map);
	var gOutlines = L.layerGroup().addTo(map);
	var gStreets = L.layerGroup().addTo(map);
	var gLabels = L.layerGroup().addTo(map);
	var gRules = L.layerGroup().addTo(map);
	var gActual = L.layerGroup().addTo(map);
	var gDraw = L.layerGroup().addTo(map);

	// One look per street state. Dash patterns carry the meaning, so the
	// screen agrees with the black-and-white sheet.
	// Neighbouring maps never share a tint, so ownership reads at a glance.
	var TINTS = ['#2563eb', '#16a34a', '#d97706', '#9333ea', '#db2777', '#0891b2', '#65a30d', '#dc2626'];
	function ringsLL(m) { return (m.outline || []).map(function (r) { return r.map(function (p) { return [p[1], p[0]]; }); }); }

	function styleFor(p, inSel) {
		if (p.major) { return { color: '#5b5b66', weight: 2, opacity: 0.55, dashArray: '1 5' }; }
		if (p.walk <= 0 && p.blocked > 0) { return { color: '#b3261e', weight: 4, opacity: 0.85, dashArray: '2 7' }; }
		// Some houses closed, some not (a number range, or a closed house).
		if (p.blocked > 0) { return { color: '#b3261e', weight: 4, opacity: 0.9, dashArray: '10 6' }; }
		if (p.status === 'done') { return { color: '#15803d', weight: 4, opacity: 0.85 }; }
		if (p.status === 'part') { return { color: '#b45309', weight: 4, opacity: 0.9, dashArray: '12 4 2 4' }; }
		if (S.sel && !inSel) { return { color: '#2563eb', weight: 2.5, opacity: 0.3 }; }
		return { color: inSel ? '#1d4ed8' : '#2563eb', weight: inSel ? 5 : 3.5, opacity: inSel ? 0.95 : 0.7 };
	}

	function draw() {
		gOutlines.clearLayers(); gStreets.clearLayers(); gLabels.clearLayers(); gRules.clearLayers();
		if (!S.data) { return; }
		S.data.maps.forEach(function (m) {
			var rings = ringsLL(m);
			if (!rings.length) { return; }
			var on = S.sel === m.id;
			var dim = S.sel && !on;
			var poly = L.polygon(rings, {
				color: '#111827', weight: on ? 3.5 : 1.2, opacity: on ? 1 : (dim ? 0.35 : 0.7),
				fillColor: m.left <= 0 ? '#9ca3af' : TINTS[(m.tint || 0) % TINTS.length],
				fillOpacity: on ? 0.22 : (dim ? 0.05 : (m.left <= 0 ? 0.25 : 0.14)), fillRule: 'evenodd'
			}).addTo(gOutlines);
			poly.on('click', function () { selectMap(m.id); });
			var lbl = L.marker([m.lat, m.lng], {
				icon: L.divIcon({ className: 'ssr-num' + (on ? ' on' : '') + (m.left <= 0 ? ' gone' : ''), html: '<span>' + m.number + '</span>', iconSize: [30, 30], iconAnchor: [15, 15] }),
				keyboard: false
			}).addTo(gLabels);
			lbl.on('click', function () { selectMap(m.id); });
		});
		S.data.pieces.forEach(function (p) {
			var st = styleFor(p, S.sel === p.map_id);
			(p.lines || []).forEach(function (ln) {
				var pl = L.polyline(ln.map(function (q) { return [q[1], q[0]]; }), st).addTo(gStreets);
				pl.on('click', function (e) { L.DomEvent.stopPropagation(e); showPiece(p.id); });
				pl.bindTooltip(esc(p.name) + ' · ' + p.walk + ' houses', { sticky: true });
			});
		});
		S.rules.forEach(function (r) {
			if (r.status === 'active' && r.kind === 'street' && r.near) {
				JSON.parse(r.near).forEach(function (ln) {
					L.polyline(ln.map(function (q) { return [q[1], q[0]]; }), { color: '#b3261e', weight: 4, opacity: 0.85, dashArray: '2 7', interactive: false }).addTo(gRules);
				});
			}
			if (r.kind !== 'area' || !r.area) { return; }
			var pts = JSON.parse(r.area);
			L.polygon(pts.map(function (p) { return [p[1], p[0]]; }), {
				color: '#b3261e', weight: 2, dashArray: '4 4', fillColor: '#b3261e', fillOpacity: r.status === 'active' ? 0.12 : 0.04
			}).addTo(gRules).bindTooltip((S.reasons[r.reason] || r.reason) + (r.status === 'suggested' ? ' (suggested)' : ''));
		});
	}

	// ---- loading -----------------------------------------------------------
	function loadPlans(selectId) {
		return api('plans').then(function (j) {
			S.plans = j.plans; S.seasons = j.seasons; S.reasons = j.reasons; S.target = j.target;
			var sel = $('#ssr-plan');
			sel.innerHTML = S.plans.length ? S.plans.map(function (p) {
				return '<option value="' + p.id + '">' + esc(p.season || ('Season ' + p.season_id)) + ' — ' + esc(p.label) + '</option>';
			}).join('') : '<option value="">No plans yet</option>';
			var id = selectId || (S.plans[0] && S.plans[0].id);
			if (id) { sel.value = id; return loadPlan(id); }
			renderOverview();
		});
	}

	function loadPlan(id) {
		$('[data-pane="overview"]').innerHTML = '<p class="ssr-muted">Loading…</p>';
		return Promise.all([api('plans/' + id), api('nosale')]).then(function (r) {
			S.plan = id; S.data = r[0]; S.rules = r[1].rules;
			if (!S.sel || !S.data.maps.some(function (m) { return m.id === S.sel; })) { S.sel = null; }
			draw(); renderAll();
			if (!S.fitted && S.data.maps.length) {
				var b = L.latLngBounds([]);
				S.data.maps.forEach(function (m) { ringsLL(m).forEach(function (r) { r.forEach(function (p) { b.extend(p); }); }); });
				map.fitBounds(b, { padding: [20, 20] }); S.fitted = true;
			}
		}).catch(fail);
	}

	function refresh() { return loadPlan(S.plan); }
	function fail(e) { toast(e.message || String(e), true); }

	function toast(msg, bad) {
		var t = $('#ssr-toast');
		if (!t) { t = document.createElement('div'); t.id = 'ssr-toast'; t.setAttribute('role', 'status'); document.body.appendChild(t); }
		t.textContent = msg; t.className = bad ? 'bad on' : 'on';
		clearTimeout(t._h); t._h = setTimeout(function () { t.className = ''; }, 3500);
	}

	function renderAll() { renderOverview(); renderMaps(); renderNosale(); renderHandout(); fillStreets(); }

	// ---- street search ---------------------------------------------------------
	function fillStreets() {
		var names = {};
		S.data.pieces.forEach(function (p) { names[p.name] = true; });
		$('#ssr-streets').innerHTML = Object.keys(names).sort().map(function (n) { return '<option value="' + esc(n) + '"></option>'; }).join('');
	}
	// Every house that bought in a past season, as green dots (bigger = bought more than once).
	var gPast = L.layerGroup().addTo(map);
	$('#ssr-past').onchange = function () {
		gPast.clearLayers();
		if (!this.value) { return; }
		api('past-sales?season_id=' + this.value).then(function (r) {
			r.points.forEach(function (p) {
				L.circleMarker([p[0], p[1]], { radius: p[2] > 1 ? 5 : 3.5, color: '#14532d', weight: 1, fillColor: '#22c55e', fillOpacity: 0.85, interactive: false }).addTo(gPast);
			});
			toast(r.points.length + ' houses bought' + (r.not_placed ? ' (' + r.not_placed + ' orders had an address that couldn\'t be placed)' : '') + '.');
		}).catch(fail);
	};

	$('#ssr-search').onsubmit = function (e) {
		e.preventDefault();
		var q = $('#ssr-street').value.trim().toLowerCase();
		if (!q || !S.data) { return; }
		var hits = S.data.pieces.filter(function (p) { return p.name.toLowerCase() === q; });
		if (!hits.length) { hits = S.data.pieces.filter(function (p) { return p.name.toLowerCase().indexOf(q) !== -1; }); }
		var names = {}; hits.forEach(function (p) { names[p.name] = true; });
		if (!hits.length) { toast('No street by that name in this plan.', true); return; }
		if (Object.keys(names).length > 1) { toast(Object.keys(names).length + ' streets match - pick one from the list.', true); return; }
		gFocus.clearLayers();
		var b = L.latLngBounds([]);
		hits.forEach(function (p) {
			(p.lines || []).forEach(function (ln) {
				var ll = ln.map(function (q2) { return [q2[1], q2[0]]; });
				L.polyline(ll, { color: '#facc15', weight: 14, opacity: 0.55 }).addTo(gFocus);
				L.polyline(ll, { color: '#111', weight: 3, dashArray: '8 6' }).addTo(gFocus);
				ll.forEach(function (q2) { b.extend(q2); });
			});
		});
		if (b.isValid()) { map.fitBounds(b, { padding: [60, 60], maxZoom: 17 }); }
		// One stretch: open it, ready to mark. Several (a long street across
		// maps): open the first; the rest are highlighted on the map.
		showPiece(hits[0].id);
	};

	// ---- overview: capacity -------------------------------------------------
	function renderOverview() {
		var el = $('[data-pane="overview"]');
		if (!S.data) {
			el.innerHTML = '<p>No maps yet. Choose <b>New plan…</b> to draw a season\'s maps.</p>';
			return;
		}
		var c = S.data.capacity, d = S.data;
		var left = d.maps.reduce(function (a, m) { return a + m.left; }, 0);
		var done = d.pieces.filter(function (p) { return p.status === 'done'; }).length;
		var ratio = c.demand ? Math.min(1.5, c.walkable / c.demand) : 1;
		var short = c.shortfall > 0;
		var pl = S.plans.filter(function (x) { return +x.id === +S.plan; })[0] || {};
		var season = pl.season || ('Season ' + d.plan.season_id);
		if (!c.days.length) {
			el.innerHTML = '<p class="ssr-src">Counts use sign-ups for the <b>' + esc(season) + '</b> season.</p>' +
				'<div class="ssr-cap ok"><div class="ssr-cap-h">No kids signed up for ' + esc(season) + ' yet</div>' +
				'<p>' + num(c.walkable) + ' walkable houses across ' + d.maps.length + ' maps. The check fills in as kids sign up.</p></div>' + legend();
			return;
		}
		el.innerHTML =
			'<p class="ssr-src">Counts use sign-ups for the <b>' + esc(season) + '</b> season.</p>' +
			'<div class="ssr-cap ' + (short ? 'short' : 'ok') + '">' +
				'<div class="ssr-cap-h">' + (short ? 'Not enough town for this many kids' : 'Enough town for everyone') + '</div>' +
				'<div class="ssr-cap-bar"><span style="width:' + Math.round(Math.min(1, ratio) * 100) + '%"></span></div>' +
				'<dl><div><dt>Walkable houses</dt><dd>' + num(c.walkable) + '</dd></div>' +
				'<div><dt>Needed (' + c.per_kid + ' a kid × team-days)</dt><dd>' + num(c.demand) + '</dd></div>' +
				(short ? '<div><dt>Short by</dt><dd>' + num(c.shortfall) + '</dd></div>' : '') + '</dl>' +
				(short ? '<p>Each kid would get about <b>' + Math.round(c.per_kid * c.walkable / c.demand) + '</b> houses instead of ' + c.per_kid + '. Options: cap teams per day, or add an area outside the usual town.</p>' : '') +
			'</div>' +
			'<table class="ssr-t"><thead><tr><th>Sale day</th><th>Teams</th><th>Kids</th><th>Houses needed</th></tr></thead><tbody>' +
			c.days.map(function (x) { return '<tr><td>' + esc(fmtDate(x.date)) + '</td><td>' + x.teams + '</td><td>' + x.kids + '</td><td>' + num(x.need) + '</td></tr>'; }).join('') +
			'</tbody></table>' +
			'<dl class="ssr-facts"><div><dt>Maps</dt><dd>' + d.maps.length + '</dd></div>' +
			'<div><dt>Target size</dt><dd>' + d.plan.target + ' houses</dd></div>' +
			'<div><dt>Still to walk</dt><dd>' + num(left) + '</dd></div>' +
			'<div><dt>Streets done</dt><dd>' + done + ' of ' + d.pieces.length + '</dd></div></dl>' +
			'<div class="ssr-row"><label title="About how many houses each map should hold - roughly one team\'s day of selling. Redraw cuts the town into maps of about this many walkable houses (no-sale houses and main roads don\'t count). Smaller = more maps, each easier to finish; bigger = fewer, larger maps. Last season a team covered about 450 houses a day.">Map size <span class="ssr-help" aria-hidden="true">?</span> <input type="number" id="ssr-target" min="150" max="1200" step="25" value="' + d.plan.target + '"></label>' +
			'<button type="button" class="button" id="ssr-redraw">Redraw maps</button></div>' +
			'<p class="ssr-muted">Redrawing replaces every map in this plan and clears its handouts and street marks.</p>' +
			'<div id="ssr-demo" class="ssr-demo"></div>' +
			legend();
		loadDemo();
		$('#ssr-redraw').onclick = function () {
			if (!confirm('Redraw every map in this plan? Handouts and street marks for it are cleared.')) { return; }
			this.disabled = true; this.textContent = 'Drawing…';
			api('plans/' + S.plan + '/generate', { method: 'POST', body: { target: +$('#ssr-target').value } })
				.then(function (r) { toast('Drew ' + r.maps + ' maps.'); S.sel = null; return refresh(); }).catch(fail);
		};
	}

	function legend() {
		return '<div class="ssr-legend"><h3>Key</h3><ul>' +
			'<li><i class="k open"></i>To walk</li><li><i class="k done"></i>Done (closed for the season)</li>' +
			'<li><i class="k part"></i>Part done</li><li><i class="k blocked"></i>No-sale</li><li><i class="k partns"></i>Partly no-sale (some houses)</li>' +
			'<li><i class="k major"></i>Don\'t walk (main road / no sidewalk)</li></ul></div>';
	}

	// ---- maps list + a map's streets -----------------------------------------
	function renderMaps() {
		var el = $('[data-pane="maps"]');
		if (!S.data) { el.innerHTML = ''; return; }
		el.innerHTML = '<table class="ssr-t ssr-click"><thead><tr><th>Map</th><th>Streets</th><th>Walkable</th><th>Left</th></tr></thead><tbody>' +
			S.data.maps.map(function (m) {
				return '<tr data-map="' + m.id + '" class="' + (S.sel === m.id ? 'on' : '') + '"><td><b>' + m.number + '</b></td><td>' + m.streets + '</td><td>' + num(m.walk) + '</td><td>' +
					(m.left <= 0 ? '<span class="ssr-pill gone">Finished</span>' : num(m.left)) + '</td></tr>';
			}).join('') + '</tbody></table>';
		$$('tr[data-map]', el).forEach(function (tr) { tr.onclick = function () { selectMap(+tr.dataset.map, true); }; });
	}

	function selectMap(id, zoom) {
		S.sel = id; S.selPiece = null;
		draw(); renderMaps();
		var m = S.data.maps.filter(function (x) { return x.id === id; })[0];
		if (zoom && m && m.outline && m.outline.length) { map.fitBounds([].concat.apply([], ringsLL(m)), { padding: [30, 30] }); }
		showMapDetail(m);
	}

	function showMapDetail(m) {
		var el = $('#ssr-detail');
		var ps = S.data.pieces.filter(function (p) { return p.map_id === m.id; })
			.sort(function (a, b) { return (a.major - b.major) || a.name.localeCompare(b.name); });
		el.hidden = false;
		el.innerHTML = '<div class="ssr-dh"><h2>Map ' + m.number + '</h2><button type="button" class="ssr-x" aria-label="Close">×</button></div>' +
			'<p>' + num(m.walk) + ' walkable houses · ' + num(m.left) + ' left · ' + m.streets + ' streets</p>' +
			'<table class="ssr-t ssr-click"><thead><tr><th>Street</th><th>Nos.</th><th>Houses</th><th>State</th></tr></thead><tbody>' +
			ps.map(function (p) {
				return '<tr data-piece="' + p.id + '"><td>' + esc(p.name) + '</td><td class="ssr-nos">' + range(p) + '</td><td>' + p.walk +
					(p.blocked ? ' <small>(' + p.blocked + ' no-sale)</small>' : '') + '</td><td>' + statePill(p) + '</td></tr>';
			}).join('') + '</tbody></table>';
		$('.ssr-x', el).onclick = function () { el.hidden = true; S.sel = null; draw(); renderMaps(); };
		$$('tr[data-piece]', el).forEach(function (tr) { tr.onclick = function () { showPiece(+tr.dataset.piece); }; });
	}

	function range(p) { return p.min ? (p.min === p.max ? p.min : p.min + '–' + p.max) : ''; }

	function statePill(p) {
		if (p.major) { return '<span class="ssr-pill major">Don\'t walk</span>'; }
		if (p.walk <= 0 && p.blocked) { return '<span class="ssr-pill blocked">No-sale</span>'; }
		if (p.status === 'done') { return '<span class="ssr-pill done">Done' + (p.team ? ' · ' + esc(p.team) : '') + '</span>'; }
		if (p.status === 'part') { return '<span class="ssr-pill part">Part</span>'; }
		return '<span class="ssr-pill open">To walk</span>';
	}

	// ---- one street ----------------------------------------------------------
	function showPiece(id) {
		var p = S.data.pieces.filter(function (x) { return x.id === id; })[0];
		if (!p) { return; }
		if (S.sel !== p.map_id) { S.sel = p.map_id; draw(); renderMaps(); }
		var m = S.data.maps.filter(function (x) { return x.id === p.map_id; })[0];
		var el = $('#ssr-detail');
		el.hidden = false;
		var reasons = Object.keys(S.reasons).map(function (k) { return '<option value="' + k + '">' + esc(S.reasons[k]) + '</option>'; }).join('');
		el.innerHTML = '<div class="ssr-dh"><h2>' + esc(p.name) + '</h2><button type="button" class="ssr-back">‹ Map ' + m.number + '</button></div>' +
			'<p>' + (range(p) ? 'Nos. ' + range(p) + ' · ' : '') + p.houses + ' houses on this stretch · ' + p.walk + ' walkable · ' + statePill(p) + '</p>' +
			(p.note ? '<p class="ssr-note">“' + esc(p.note) + '”' + (p.by ? ' — ' + esc(p.by) : '') + '</p>' : '') +
			'<fieldset><legend>Mark it</legend><div class="ssr-row">' +
				'<button type="button" class="button" data-st="done">Done</button>' +
				'<button type="button" class="button" data-st="part">Part done</button>' +
				'<button type="button" class="button" data-st="open">Not done</button></div>' +
				'<input type="text" id="ssr-pnote" placeholder="Note (where they stopped, etc.)" maxlength="200"></fieldset>' +
			'<fieldset><legend>Walk it?</legend><div class="ssr-row">' +
				(p.major ? '<button type="button" class="button" data-walk="1">Kids can walk this road</button>'
					: '<button type="button" class="button" data-walk="0">Don\'t walk (no sidewalk)</button>') + '</div></fieldset>' +
			((p.rules || []).length ? '<fieldset><legend>Closed by</legend>' + p.rules.map(function (id) {
				var r = S.rules.filter(function (x) { return +x.id === +id; })[0];
				if (!r) { return ''; }
				var span = r.kind === 'range' ? ' nos. ' + (r.from_no === r.to_no ? r.from_no : r.from_no + '–' + r.to_no) : r.kind === 'area' ? ' (drawn area)' : ' (whole street)';
				return '<div class="ssr-row"><span>' + esc(S.reasons[r.reason] || r.reason) + span + ' · ' + (r.scope === 'season' ? 'this season' : 'for good') + '</span>' +
					'<button type="button" class="button-link" data-redo="' + r.id + '" data-d="review">Review again</button>' +
					'<button type="button" class="button-link" data-redo="' + r.id + '" data-d="dismiss">Remove</button></div>';
			}).join('') + '</fieldset>' : '') +
			'<fieldset><legend>No-sale</legend>' +
				'<div class="ssr-row"><select id="ssr-reason">' + reasons + '</select>' +
				'<select id="ssr-scope"><option value="permanent">For good</option><option value="season">This season only</option></select></div>' +
				'<div class="ssr-row"><button type="button" class="button" id="ssr-ns-street">Whole street</button>' +
				'<button type="button" class="button" id="ssr-ns-stretch">This stretch only</button></div><div class="ssr-row">' +
				'<span class="ssr-or">or numbers</span><input type="number" id="ssr-from" placeholder="from" min="0"><input type="number" id="ssr-to" placeholder="to" min="0">' +
				'<button type="button" class="button" id="ssr-ns-range">Just these</button></div>' +
				'<p class="ssr-muted">One house: put the same number in both boxes.</p></fieldset>' +
			'<fieldset><legend>Move to another map</legend><div class="ssr-row"><input type="number" id="ssr-move" min="1" placeholder="Map no.">' +
				'<button type="button" class="button" id="ssr-move-go">Move</button></div></fieldset>';
		$('.ssr-back', el).onclick = function () { showMapDetail(m); };
		wireRedo(el, function () { showPiece(p.id); });
		$$('[data-st]', el).forEach(function (b) {
			b.onclick = function () {
				api('pieces/' + p.id, { method: 'POST', body: { status: b.dataset.st, note: $('#ssr-pnote').value } })
					.then(function () { toast(p.name + ': ' + b.textContent); return refresh(); }).then(function () { showPiece(p.id); }).catch(fail);
			};
		});
		$$('[data-walk]', el).forEach(function (b) {
			b.onclick = function () {
				api('pieces/' + p.id, { method: 'POST', body: { walkable: b.dataset.walk === '1' } })
					.then(refresh).then(function () { showPiece(p.id); }).catch(fail);
			};
		});
		function addRule(body) {
			body.reason = $('#ssr-reason').value; body.scope = $('#ssr-scope').value; body.name = p.name; body.piece_id = p.id;
			api('nosale', { method: 'POST', body: body }).then(function () { toast('No-sale saved.'); return refresh(); })
				.then(function () { showPiece(p.id); }).catch(fail);
		}
		$('#ssr-ns-street').onclick = function () { addRule({ kind: 'street', whole: 1 }); };
		$('#ssr-ns-stretch').onclick = function () { addRule({ kind: 'street' }); };
		$('#ssr-ns-range').onclick = function () {
			var f = +$('#ssr-from').value, t = +$('#ssr-to').value || f;
			if (!f) { toast('Enter a house number.', true); return; }
			addRule({ kind: 'range', from_no: f, to_no: t });
		};
		$('#ssr-move-go').onclick = function () {
			var n = +$('#ssr-move').value;
			var target = S.data.maps.filter(function (x) { return x.number === n; })[0];
			if (!target) { toast('There is no map ' + n + '.', true); return; }
			api('pieces/' + p.id, { method: 'POST', body: { map_id: target.id } })
				.then(function () { toast(p.name + ' moved to map ' + n + '.'); return refresh(); }).then(function () { showPiece(p.id); }).catch(fail);
		};
	}

	// ---- no-sale list + suggestion queue ---------------------------------------
	function renderNosale() {
		var el = $('[data-pane="nosale"]');
		var sug = S.rules.filter(function (r) { return r.status === 'suggested'; });
		var act = S.rules.filter(function (r) { return r.status === 'active'; });
		var gone = S.rules.filter(function (r) { return r.status === 'dismissed'; });
		var q = $('#ssr-queue'); q.hidden = !sug.length; q.textContent = sug.length;
		var what = function (r) {
			if (r.kind === 'street') { return esc(r.name); }
			if (r.kind === 'range') { return esc(r.name) + ' ' + (r.from_no === r.to_no ? r.from_no : r.from_no + '–' + r.to_no); }
			if (r.kind === 'area') { return 'Drawn area'; }
			return 'House #' + r.address_id;
		};
		var src = { driver: 'Driver', osm: 'OpenStreetMap', admin: 'Admin' };
		el.innerHTML =
			'<div class="ssr-row"><button type="button" class="button button-primary" id="ssr-draw">Draw a no-sale area</button></div>' +
			'<p class="ssr-muted">Click points around a neighbourhood, then Finish. Streets and single houses are marked from a street (click it on the map).</p>' +
			'<h3>Waiting for a decision' + (sug.length ? ' (' + sug.length + ')' : '') + '</h3>' +
			(sug.length ? '<ul class="ssr-q">' + sug.map(function (r) {
				var nos = streetNos(r.street_key);
				return '<li data-id="' + r.id + '"><div><b>' + what(r) + '</b> · ' + esc(S.reasons[r.reason] || r.reason) +
					' <button type="button" class="button-link" data-zoom="' + r.id + '">Show on map</button>' +
					'<br><small>' + esc(src[r.source] || r.source) + (r.created_by && r.source === 'driver' ? ' · ' + esc(r.created_by) : '') + (r.note ? ' · “' + esc(r.note) + '”' : '') +
					(nos ? ' · houses ' + nos : (r.kind === 'street' ? ' · <b>no houses in the address list</b>' : '')) + '</small></div>' +
					(r.kind === 'street' ? '<div class="ssr-row ssr-part"><span class="ssr-or">Only part of it? Nos.</span><input type="number" class="ssr-pf" min="0" placeholder="from"><input type="number" class="ssr-pt" min="0" placeholder="to"><span class="ssr-or">(leave blank for the whole street)</span></div>' : '') +
					'<div class="ssr-row"><button type="button" class="button" data-d="season">Close this season</button>' +
					'<button type="button" class="button" data-d="permanent">Close for good</button>' +
					'<button type="button" class="button-link" data-d="dismiss">Dismiss</button></div></li>';
			}).join('') + '</ul>' : '<p class="ssr-muted">Nothing waiting.</p>') +
			'<h3>Active (' + act.length + ')</h3>' +
			(act.length ? '<table class="ssr-t"><tbody>' + act.map(function (r) {
				return '<tr><td>' + what(r) + ' <button type="button" class="button-link" data-zoom="' + r.id + '">Show</button></td><td>' + esc(S.reasons[r.reason] || r.reason) + '</td><td>' + (r.scope === 'season' ? 'This season' : 'For good') +
					'</td><td class="ssr-acts"><button type="button" class="button-link" data-redo="' + r.id + '" data-d="review">Review again</button>' +
					'<button type="button" class="button-link" data-redo="' + r.id + '" data-d="dismiss">Remove</button></td></tr>';
			}).join('') + '</tbody></table>' : '<p class="ssr-muted">None yet. Start with last year\'s highlighted no-soliciting streets.</p>') +
			(gone.length ? '<details class="ssr-gone"><summary>Removed or dismissed (' + gone.length + ')</summary><table class="ssr-t"><tbody>' + gone.map(function (r) {
				return '<tr><td>' + what(r) + ' <button type="button" class="button-link" data-zoom="' + r.id + '">Show</button></td><td>' + esc(S.reasons[r.reason] || r.reason) +
					'</td><td><button type="button" class="button-link" data-redo="' + r.id + '" data-d="review">Review again</button></td></tr>';
			}).join('') + '</tbody></table></details>' : '');
		$$('li[data-id] [data-d]', el).forEach(function (b) {
			b.onclick = function () {
				var li = b.closest('li'), body = { decision: b.dataset.d };
				var f = li.querySelector('.ssr-pf'), t = li.querySelector('.ssr-pt');
				if (f && b.dataset.d !== 'dismiss' && (f.value || t.value)) {
					body.from_no = +f.value || +t.value; body.to_no = +t.value || +f.value;
				}
				api('nosale/' + li.dataset.id, { method: 'POST', body: body }).then(function () { toast('Saved.'); gFocus.clearLayers(); return refresh(); }).catch(fail);
			};
		});
		$$('[data-zoom]', el).forEach(function (b) {
			b.onclick = function () { zoomRule(S.rules.filter(function (r) { return String(r.id) === b.dataset.zoom; })[0]); };
		});
		wireRedo(el);
		$('#ssr-draw').onclick = startDraw;
	}

	// Undo a decision: send it back to the queue, or remove it.
	function wireRedo(root, after) {
		$$('[data-redo]', root).forEach(function (b) {
			b.onclick = function () {
				api('nosale/' + b.dataset.redo, { method: 'POST', body: { decision: b.dataset.d } })
					.then(function () { toast(b.dataset.d === 'review' ? 'Back in "Waiting for a decision".' : 'Removed.'); return refresh(); })
					.then(function () { if (after) { after(); } }).catch(fail);
			};
		});
	}

	// House-number span a street has in this plan, e.g. "2–246".
	function streetNos(key) {
		if (!key || !S.data) { return ''; }
		var lo = Infinity, hi = -Infinity;
		S.data.pieces.forEach(function (p) { if (p.key === key && p.min) { lo = Math.min(lo, p.min); hi = Math.max(hi, p.max); } });
		return isFinite(lo) ? (lo === hi ? String(lo) : lo + '–' + hi) : '';
	}

	// Fly to a no-sale entry and outline it in a heavy dashed line.
	var gFocus = L.layerGroup().addTo(map);
	function zoomRule(r) {
		if (!r) { return; }
		gFocus.clearLayers();
		var b = L.latLngBounds([]);
		if (r.kind === 'area' && r.area) {
			var pts = JSON.parse(r.area).map(function (p) { return [p[1], p[0]]; });
			L.polygon(pts, { color: '#111', weight: 4, dashArray: '8 6', fill: false }).addTo(gFocus);
			pts.forEach(function (p) { b.extend(p); });
		} else if (S.data) {
			var near = r.near ? JSON.parse(r.near) : null;
			var close = function (p) {
				if (!near) { return true; }
				return (p.lines || []).some(function (ln) { return ln.some(function (q) {
					return near.some(function (nl) { return nl.some(function (n) {
						return Math.abs(n[0] - q[0]) * 83000 < 200 && Math.abs(n[1] - q[1]) * 111000 < 200;
					}); });
				}); });
			};
			S.data.pieces.forEach(function (p) {
				if (p.key !== r.street_key || !close(p)) { return; }
				(p.lines || []).forEach(function (ln) {
					var ll = ln.map(function (q) { return [q[1], q[0]]; });
					L.polyline(ll, { color: '#facc15', weight: 14, opacity: 0.55 }).addTo(gFocus);
					L.polyline(ll, { color: '#111', weight: 3, dashArray: '8 6' }).addTo(gFocus);
					ll.forEach(function (q) { b.extend(q); });
				});
			});
		}
		if (!b.isValid() && r.near) {
			// A road with no houses on it in the town's address list (often a
			// private road inside a park, whose homes are listed under the
			// park's name). Show where it is anyway.
			JSON.parse(r.near).forEach(function (ln) {
				var ll = ln.map(function (q) { return [q[1], q[0]]; });
				L.polyline(ll, { color: '#facc15', weight: 14, opacity: 0.55 }).addTo(gFocus);
				L.polyline(ll, { color: '#111', weight: 3, dashArray: '8 6' }).addTo(gFocus);
				ll.forEach(function (q) { b.extend(q); });
			});
			toast('No houses on this road in the town\'s address list, so closing it changes nothing on the maps.');
		}
		if (b.isValid()) { map.fitBounds(b, { padding: [60, 60], maxZoom: 17 }); }
		else { toast('That street isn\'t on any map in this plan.', true); }
	}

	function startDraw() {
		if (S.drawing) { return; }
		S.drawing = [];
		var bar = document.createElement('div');
		bar.className = 'ssr-drawbar';
		var reasons = Object.keys(S.reasons).map(function (k) { return '<option value="' + k + '">' + esc(S.reasons[k]) + '</option>'; }).join('');
		bar.innerHTML = '<span>Click around the area…</span><select id="ssr-dr-reason">' + reasons + '</select>' +
			'<select id="ssr-dr-scope"><option value="permanent">For good</option><option value="season">This season</option></select>' +
			'<input type="text" id="ssr-dr-note" placeholder="Name or note (e.g. The Meadows condos)">' +
			'<button type="button" class="button button-primary" id="ssr-dr-done">Finish</button><button type="button" class="button" id="ssr-dr-cancel">Cancel</button>';
		$('#ssr-map').appendChild(bar);
		L.DomEvent.disableClickPropagation(bar);
		map.getContainer().style.cursor = 'crosshair';
		var line = L.polyline([], { color: '#b3261e', dashArray: '4 4' }).addTo(gDraw);
		function onClick(e) { S.drawing.push([e.latlng.lng, e.latlng.lat]); line.addLatLng(e.latlng); L.circleMarker(e.latlng, { radius: 4, color: '#b3261e' }).addTo(gDraw); }
		map.on('click', onClick);
		function end() { map.off('click', onClick); gDraw.clearLayers(); bar.remove(); map.getContainer().style.cursor = ''; S.drawing = null; }
		$('#ssr-dr-cancel').onclick = end;
		$('#ssr-dr-done').onclick = function () {
			if (S.drawing.length < 3) { toast('Click at least three points.', true); return; }
			api('nosale', { method: 'POST', body: { kind: 'area', area: S.drawing, reason: $('#ssr-dr-reason').value, scope: $('#ssr-dr-scope').value, note: $('#ssr-dr-note').value } })
				.then(function () { end(); toast('Area saved.'); return refresh(); }).catch(fail);
		};
	}

	// ---- hand out -------------------------------------------------------------
	function renderHandout() {
		var el = $('[data-pane="handout"]');
		if (!S.data) { el.innerHTML = ''; return; }
		el.innerHTML = '<div class="ssr-row"><label>Sale day <select id="ssr-day">' +
			S.data.days.map(function (d) { return '<option value="' + d.id + '">' + esc(fmtDate(d.date)) + '</option>'; }).join('') +
			'</select></label><label class="ssr-chk"><input type="checkbox" id="ssr-actual"> Show where teams really sold</label>' +
			'<label class="ssr-chk"><input type="checkbox" id="ssr-live"> Show drivers (live)</label></div><div id="ssr-ho"></div>';
		var day = $('#ssr-day');
		if (S.day) { day.value = S.day; }
		day.onchange = function () { S.day = +day.value; loadHandout(); if ($('#ssr-actual').checked) { loadActual(); } };
		$('#ssr-actual').onchange = function () { if (this.checked) { loadActual(); } else { gActual.clearLayers(); } };
		$('#ssr-live').onchange = function () {
			clearInterval(S.liveT); gLive.clearLayers();
			if (this.checked) { loadLive(); S.liveT = setInterval(loadLive, 60000); }
		};
		S.day = +day.value;
		loadHandout();
	}

	function loadHandout() {
		var box = $('#ssr-ho');
		if (!S.day) { box.innerHTML = '<p class="ssr-muted">This season has no sale days.</p>'; return; }
		box.innerHTML = '<p class="ssr-muted">Working it out…</p>';
		api('plans/' + S.plan + '/handout?campaign_id=' + S.day).then(function (h) {
			var byId = {}; S.data.maps.forEach(function (m) { byId[m.id] = m; });
			if (!h.teams.length) { box.innerHTML = '<p class="ssr-muted">No teams signed up for this day.</p>'; return; }
			box.innerHTML = (h.scaled ? '<p class="ssr-warn">Not enough map left for this day — every team gets about ' + Math.round(h.scale * 100) + '% of a full share.</p>' : '') +
				'<table class="ssr-t ssr-ho"><thead><tr><th>Team</th><th>Kids</th><th>Houses</th><th>Maps</th></tr></thead><tbody>' +
				h.teams.map(function (t) {
					var saved = h.saved[t.team_id];
					var mine = (h.rows || []).filter(function (r) { return r.team_id === t.team_id; });
					var nums = saved ? saved.map(function (id) { return byId[id] ? byId[id].number : '?'; }) : t.maps.map(function (m) { return m.number + (m.shared ? '' : ''); });
					return '<tr data-team="' + t.team_id + '"><td><b>' + esc(t.team) + '</b><div class="ssr-acts">' +
						'<button type="button" class="button-link" data-view="' + t.team_id + '">Driver view</button>' +
						'<button type="button" class="button-link" data-print="' + t.team_id + '">Print sheet</button>' +
						'<button type="button" class="button-link" data-demo="' + t.team_id + '">Use for phone demo</button></div></td>' +
						'<td>' + t.kids + '</td><td>' + num(t.target) + '</td>' +
						'<td><input type="text" class="ssr-maps" value="' + nums.join(', ') + '" aria-label="Map numbers for ' + esc(t.team) + '">' +
						(saved ? '' : '<div class="ssr-muted">suggested</div>') +
						(mine.length ? '<div class="ssr-states">' + mine.map(function (r) {
							var lbl = r.status === 'active' ? 'working' : r.status === 'queued' ? 'up next' : (r.reason === 'doesnt_work' ? 'didn\'t work' : 'done');
							return '<span class="ssr-st ' + r.status + '" title="' + esc(r.note || '') + '">' + r.number + ' ' + lbl + (r.source === 'driver' ? ' · driver took it' : '') + '</span>';
						}).join('') + '</div>' : '') + '</td></tr>';
				}).join('') + '</tbody></table>' +
				'<div class="ssr-row"><button type="button" class="button button-primary" id="ssr-ho-save">Save handout</button>' +
				'<span class="ssr-muted">The first number is the map they start on; the rest are lined up and open when the driver finishes or hands one back. Saving again resets the day\'s progress on what\'s open.</span></div>';
			$('#ssr-ho-save').onclick = function () {
				var teams = $$('tr[data-team]', box).map(function (tr) {
					var ids = $('.ssr-maps', tr).value.split(/[\s,]+/).filter(Boolean).map(function (n) {
						var m = S.data.maps.filter(function (x) { return x.number === +n; })[0]; return m ? m.id : null;
					}).filter(Boolean);
					return { team_id: +tr.dataset.team, maps: ids };
				});
				api('plans/' + S.plan + '/handout', { method: 'POST', body: { campaign_id: S.day, teams: teams } })
					.then(function () { toast('Handout saved.'); loadHandout(); }).catch(fail);
			};
			$$('[data-print]', box).forEach(function (b) {
				b.onclick = function () {
					var w = window.open('about:blank', '_blank');
					api('preview-token', { method: 'POST', body: { campaign_id: S.day, team_id: +b.dataset.print } }).then(function (r) {
						w.location = r.url + '?sheet=1#t=' + encodeURIComponent(r.token);
					}).catch(function (e) { w.close(); fail(e); });
				};
			});
			$$('[data-demo]', box).forEach(function (b) {
				b.onclick = function () {
					api('demo', { method: 'POST', body: { campaign_id: S.day, team_id: +b.dataset.demo } }).then(function (r) {
						toast('Phone demo now shows ' + r.demo_label + '.');
					}).catch(fail);
				};
			});
			$$('[data-view]', box).forEach(function (b) {
				b.onclick = function () {
					var tr = b.closest('tr');
					api('preview-token', { method: 'POST', body: { campaign_id: S.day, team_id: +b.dataset.view } }).then(function (r) {
						phoneDialog(r.url + '#t=' + encodeURIComponent(r.token), $('b', tr).textContent);
					}).catch(fail);
				};
			});
		}).catch(fail);
	}

	// People allowed to sign in to the driver map before it's switched on,
	// and the team-day they see when they aren't really driving today.
	function loadDemo() {
		var el = $('#ssr-demo');
		if (!el) { return; }
		api('demo').then(function (d) {
			var qr = '';
			if (window.qrcode) { var q = window.qrcode(0, 'M'); q.addData(d.url); q.make(); qr = q.createSvgTag({ cellSize: 3, margin: 1, scalable: true }); }
			el.innerHTML = '<h3>Try it on your phone</h3>' +
				'<p>' + (d.enabled ? 'The driver map is switched on for every driver.' : 'The driver map is off for drivers. These people can sign in to it anyway, with their own name and phone:') + '</p>' +
				'<ul class="ssr-testers">' + (d.testers.length ? d.testers.map(function (t) {
					return '<li>' + esc(t.name) + ' <button type="button" class="button-link" data-untest="' + t.id + '">Remove</button></li>'; }).join('') : '<li class="ssr-muted">Nobody yet.</li>') + '</ul>' +
				'<div class="ssr-row"><input type="text" id="ssr-tn" placeholder="Name"><input type="tel" id="ssr-tp" placeholder="Phone"><button type="button" class="button" id="ssr-tadd">Add</button></div>' +
				'<p>They see <b>' + (d.demo_label ? esc(d.demo_label) : 'nothing yet') + '</b> — pick another with <b>Use for phone demo</b> in Hand out. On a day they really drive, they see that instead.</p>' +
				'<div class="ssr-demo-qr"><div class="ssr-qr small">' + qr + '</div><div><b>' + esc(d.url) + '</b><br><span class="ssr-muted">Scan to open, then sign in. Add it to the home screen to keep it.</span></div></div>';
			$('#ssr-tadd').onclick = function () {
				api('demo', { method: 'POST', body: { name: $('#ssr-tn').value, phone: $('#ssr-tp').value } }).then(function () { toast('Added.'); loadDemo(); }).catch(fail);
			};
			$$('[data-untest]', el).forEach(function (b) {
				b.onclick = function () { api('demo', { method: 'POST', body: { remove: +b.dataset.untest } }).then(loadDemo).catch(fail); };
			});
		}).catch(fail);
	}

	// The driver's view for one team-day, to open here or scan onto a phone.
	// The link works for 16 hours and only ever shows that one team-day.
	function phoneDialog(url, team) {
		var d = document.createElement('div');
		d.className = 'ssr-modal';
		var qr = '';
		if (window.qrcode) {
			var q = window.qrcode(0, 'M'); q.addData(url); q.make();
			qr = q.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
		}
		d.innerHTML = '<div class="ssr-modal-card" role="dialog" aria-modal="true" aria-label="Driver view for ' + esc(team) + '">' +
			'<div class="ssr-dh"><h2>Driver view — ' + esc(team) + '</h2><button type="button" class="ssr-x" aria-label="Close">×</button></div>' +
			'<p>Scan with your phone\'s camera to try it as the driver would. The link works for 16 hours and shows only this team\'s day. Marks made there are real.</p>' +
			'<div class="ssr-qr">' + qr + '</div>' +
			'<div class="ssr-row"><button type="button" class="button button-primary" id="ssr-open">Open here</button>' +
			'<button type="button" class="button" id="ssr-copy">Copy link</button></div></div>';
		document.body.appendChild(d);
		var close = function () { d.remove(); };
		$('.ssr-x', d).onclick = close;
		d.onclick = function (e) { if (e.target === d) { close(); } };
		$('#ssr-open', d).onclick = function () { window.open(url, '_blank'); };
		$('#ssr-copy', d).onclick = function () { navigator.clipboard.writeText(url).then(function () { toast('Link copied.'); }); };
	}

	var gLive = L.layerGroup().addTo(map);
	function loadLive() {
		api('plans/' + S.plan + '/drivers?campaign_id=' + S.day).then(function (r) {
			gLive.clearLayers();
			r.drivers.forEach(function (d) {
				L.marker([d.lat, d.lng], { icon: L.divIcon({ className: 'ssr-car' + (d.mins > 15 ? ' old' : ''),
					html: '<span>' + esc(d.team) + '<small>' + (d.mins < 1 ? 'now' : d.mins + ' min ago') + '</small></span>', iconSize: null }) })
					.bindTooltip(esc(d.team) + ' — ' + (d.mins < 1 ? 'just now' : d.mins + ' min ago') + ' (' + esc(d.src) + ')').addTo(gLive);
			});
			if (!r.drivers.length) { toast('No driver locations yet today.'); }
		}).catch(fail);
	}

	var teamColors = ['#1d4ed8', '#b91c1c', '#047857', '#7c3aed', '#c2410c', '#0e7490', '#a21caf', '#4d7c0f', '#be123c', '#1e3a8a', '#854d0e', '#0f766e', '#6d28d9', '#9f1239', '#155e75', '#3f6212', '#7e22ce', '#9a3412', '#065f46'];
	function loadActual() {
		gActual.clearLayers();
		api('plans/' + S.plan + '/actual?campaign_id=' + S.day).then(function (r) {
			var idx = {}, n = 0;
			r.points.forEach(function (p) {
				if (!(p[2] in idx)) { idx[p[2]] = teamColors[n++ % teamColors.length]; }
				L.circleMarker([p[0], p[1]], { radius: 4, color: '#fff', weight: 1, fillColor: idx[p[2]], fillOpacity: 0.95 })
					.bindTooltip(esc(p[3] || 'Team ' + p[2])).addTo(gActual);
			});
			toast(r.points.length + ' sales with GPS that day.');
		}).catch(fail);
	}

	// ---- misc -----------------------------------------------------------------
	function fmtDate(d) {
		var x = new Date(d + 'T12:00:00');
		return x.toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
	}

	$$('.ssr-tabs button').forEach(function (b) {
		b.onclick = function () {
			$$('.ssr-tabs button').forEach(function (x) { x.classList.toggle('on', x === b); });
			$('#ssr-detail').hidden = true;
			$$('.ssr-pane[data-pane]').forEach(function (p) { p.hidden = p.dataset.pane !== b.dataset.tab; });
		};
	});
	$('#ssr-plan').onchange = function () { S.fitted = false; S.sel = null; $('#ssr-detail').hidden = true; loadPlan(+this.value); };
	$('#ssr-new').onclick = function () {
		var opts = S.seasons.map(function (s) { return s.id + ' = ' + s.label; }).join('\n');
		var sid = prompt('Draw maps for which season? Enter its number:\n' + opts, S.seasons[0] ? S.seasons[0].id : '');
		if (!sid) { return; }
		toast('Drawing maps…');
		api('plans', { method: 'POST', body: { season_id: +sid, label: 'Maps', target: S.target } })
			.then(function (r) { toast('Drew ' + r.maps + ' maps.'); S.fitted = false; return loadPlans(r.id); }).catch(fail);
	};

	loadPlans();
})();
