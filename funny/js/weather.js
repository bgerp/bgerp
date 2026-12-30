(function (window, document) {
    'use strict';

    if (window.funnyWeather) return;
    var initialized = false;
    var kinds = {
        'clear-day': 'sun', 'clear-night': 'moon', 'partly-cloudy-day': 'sun clouds',
        'partly-cloudy-night': 'moon clouds', cloudy: 'clouds', fog: 'fog', wind: 'wind clouds',
        rain: 'rain clouds', 'showers-day': 'rain sun clouds', 'showers-night': 'rain moon clouds',
        snow: 'snow clouds', 'snow-showers-day': 'snow sun clouds', 'snow-showers-night': 'snow moon clouds',
        sleet: 'rain snow clouds', 'rain-snow': 'rain snow clouds',
        'rain-snow-showers-day': 'rain snow clouds', 'rain-snow-showers-night': 'rain snow clouds',
        hail: 'snow clouds', thunder: 'rain clouds', 'thunder-rain': 'rain clouds',
        'thunder-showers-day': 'rain clouds', 'thunder-showers-night': 'rain clouds'
    };

    window.funnyWeather = {
        /** Character decoration is optional when the weather controller is disabled or absent. */
        current: function () { return ''; },
        trace: function () {},
        trigger: function () {},
        wind: function () { return {x:0,y:0,speed:0}; },
        surfaceNear: function () { return null; },
        corniceNear: function () { return null; },
        iciclesNear: function () { return null; },
        dripNear: function () { return null; },
        heat: function () {},
        visible: function () { return false; },
        sky: function () { return null; },
        skyBottom: function () { return 0; },
        /** Uses the forecast snapshot loaded with the page, without background requests. */
        init: function (options) {
            if (initialized || ['on', 'sound'].indexOf(options.mode) < 0 || window.self !== window.top) return;
            initialized = true;
            var scene = window.funnyScene;
            var reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
            var layer = null, canvas = null, context = null, audio = null, sun = null, moon = null, clouds = null, skyState = null;
            var timer = 0, frame = 0, printing = false, focused = document.hasFocus();
            var fadingLayer = null, fadeTimer = 0;
            var lastPointer = null;
            var gentle = options.strength === 'gentle', strength = gentle ? 0.55 : 1;
            var frequent = options.frequency === 'frequent';
            var remaining = nextDelay();
            var lastFrame = 0, lastLayout = 0, width = 0, height = 0, weather = '';
            var skyHeight = 0, area = null, surfaceRoot = document.body, dark = false;
            var elapsed = 0, lastProgress = 0, maxParticles = 0;
            var particles = [], banks = [];
            var surfaces = '[id^="blockPortal_"], .listTable, .singleView, .formTable, button, input:not([type="hidden"]), select, textarea, a, span, label, summary, h1, h2, h3, h4, p, li, td, th';
            var roofSnow = null;
            var details = [], gustAt = 6000, lastTrace = -Infinity, rippleAt = 0;
            var starSeen = false, starAt = 0, rainbowSeen = false, lightningAt = 0;
            var windMotions = [], windPicked = false, fallen = 0, fallAt = 14000;
            // Bearings describe where wind comes from; without a saved bearing keep one gentle heading per page.
            var bearing = typeof options.windDirection === 'number' ? options.windDirection * Math.PI / 180 : (Math.random() < 0.5 ? Math.PI / 2 : -Math.PI / 2) + (Math.random() - 0.5) * 0.6;
            var wind = {x:-Math.sin(bearing),y:Math.cos(bearing),speed:typeof options.wind === 'number' ? Math.max(0, Math.min(60, options.wind)) : 8};
            // Software keyboards and IMEs also report edits without physical key events.
            var inputs = ['pointermove', 'pointerdown', 'pointerup', 'keydown', 'keyup', 'beforeinput', 'input', 'paste', 'cut', 'drop',
                'compositionstart', 'compositionupdate', 'compositionend', 'focusin', 'focusout', 'wheel', 'touchmove', 'scroll'];
            var interactive = 'a,button,input,select,textarea,label,summary,[role="button"],[role="link"],[role="textbox"],[tabindex],[onclick],[contenteditable]:not([contenteditable="false"])';

            /** Every new idle period starts with the same interval as a freshly loaded page. */
            function nextDelay() {
                return frequent ? 10000 + Math.random() * 14000 : 60000 + Math.random() * 60000;
            }

            /** Neither visual nor audio work is allowed in a background or unfocused page. */
            function active() {
                return focused && document.visibilityState === 'visible' && document.hasFocus() &&
                    !(document.activeElement && document.activeElement.tagName === 'IFRAME') &&
                    !printing && !reduced.matches && !(scene && scene.paused());
            }

            /** The server has already resolved the user's location and hourly/daily fallback. */
            function forecast() {
                if (Date.now() >= options.expires) return '';
                var kind = kinds[options.icon] || '';
                if (!kind) return '';
                if (typeof options.temperature === 'number' && options.temperature <= 8) kind += ' cold';
                if (typeof options.wind === 'number' && options.wind >= 20 && kind.indexOf('wind') < 0) kind += ' wind';
                return kind;
            }

            /** Audio is unlocked by a real gesture and stays silent until a weather effect starts. */
            function unlock(event) {
                if (options.mode !== 'sound' || !active() || !event.isTrusted || audio) return;
                var AudioContext = window.AudioContext || window.webkitAudioContext;
                if (!AudioContext) return;
                try {
                    audio = new AudioContext();
                    audio.resume().catch(function () {});
                } catch (ignore) { audio = null; }
            }

            /** Discard scheduled sound instead of replaying it when focus returns. */
            function stopSound() {
                if (audio) {
                    audio.close().catch(function () {});
                    audio = null;
                }
            }

            /** Short rain, wind or snow rustles; clear skies use a brief chime, never a sustained beep. */
            function sound() {
                if (!active() || !audio || audio.state !== 'running') return;
                var wet = weather.indexOf('rain') >= 0, snowy = weather.indexOf('snow') >= 0;
                var windy = weather.indexOf('wind') >= 0, airy = /snow|fog|wind|clouds/.test(weather);
                var night = weather.indexOf('moon') >= 0;
                var duration = wet ? 2.4 : windy ? 2 : snowy ? 1.2 : airy ? 1 : night ? 0.8 : 0.65;
                var volume = wet ? 0.035 : windy ? 0.022 : snowy ? 0.012 : airy ? 0.008 : 0.018;
                var owner = audio, gain, source, filter, now = owner.currentTime + 0.025;
                if (scene && !scene.cue(0, duration * 1000 + 30, function () {
                    if (gain && owner.state !== 'closed') scene.fade(gain.gain, owner.currentTime);
                }, 'weather')) return;
                gain = owner.createGain();
                // A cue cancelled before its scheduled start must not fade from GainNode's default 1.
                gain.gain.value = 0;
                gain.gain.setValueAtTime(0, now);
                gain.gain.linearRampToValueAtTime(volume * strength, now + Math.min(0.4, duration / 4));
                gain.gain.linearRampToValueAtTime(0, now + duration);
                gain.connect(owner.destination);
                if (wet || airy) {
                    var buffer = owner.createBuffer(1, Math.ceil(owner.sampleRate * duration), owner.sampleRate);
                    var data = buffer.getChannelData(0);
                    for (var i = 0; i < data.length; i++) data[i] = Math.random() * 2 - 1;
                    source = owner.createBufferSource();
                    source.buffer = buffer;
                    filter = owner.createBiquadFilter();
                    filter.type = 'lowpass'; filter.frequency.value = wet ? 1400 : windy ? (snowy ? 700 : 380) : snowy ? 350 : 250;
                    source.connect(filter); filter.connect(gain);
                } else {
                    source = owner.createOscillator(); source.type = 'sine';
                    source.frequency.setValueAtTime(night ? 440 : 880, now);
                    source.frequency.exponentialRampToValueAtTime(night ? 392 : 1175, now + duration);
                    source.connect(gain);
                }
                source.start(now); source.stop(now + duration);
                // An old source ending after a new gesture must never close that gesture's context.
                source.onended = function () {
                    source.disconnect(); gain.disconnect(); if (filter) filter.disconnect();
                    if (audio === owner) stopSound();
                };
            }

            /** Decorations never participate in layout, focus, hit testing or accessibility. */
            function element(name, parent) {
                var node = document.createElement('div'); node.className = 'funny-weather-' + name;
                parent.appendChild(node); return node;
            }

            /** Shared, bounded lifetime for wind, runoff and footprints; no per-particle timers. */
            function detail(kind, x, y, life) {
                var limit = Math.max(6, Math.min(gentle ? 12 : 24, Math.floor(width * height / 33000 * (scene ? scene.quality() : 1))));
                if (!layer || details.length >= limit) return null;
                var node = element(kind, layer);
                node.style.left = x + 'px'; node.style.top = y + 'px';
                details.push({node: node, until: performance.now() + life});
                return node;
            }

            /** Quiet seasonal gusts and occasional runoff only while the idle weather is visible. */
            function animateDetails(time) {
                details = details.filter(function (item) {
                    if (time < item.until && (!item.valid || item.valid())) return true;
                    if (item.clean) item.clean();
                    if (item.land) {
                        var settled=item.land(); item.land=null;
                        if (settled) { item.until=time+4400; return true; }
                    }
                    item.node.remove(); return false;
                });
                // A localized, single pulse belongs to an actual storm snapshot, never ordinary rain.
                if (lightningAt && elapsed >= lightningAt) {
                    lightningAt = elapsed + 20000 + Math.random() * 15000;
                    if (detail('lightning', width * (0.15 + Math.random() * 0.7), height * 0.04, 850) && window.funnyEffects && typeof window.funnyEffects.lightning === 'function') window.funnyEffects.lightning();
                }
                // A clear night gets at most one small meteor per page, without flashes or sound.
                if (!starSeen && weather.indexOf('moon') >= 0 && !/clouds|rain|snow|fog/.test(weather) && elapsed >= starAt) {
                    var meteorX=width*(.15+Math.random()*.25), meteorY=height*.12;
                    if (detail('meteor',meteorX,meteorY,2400)) {
                        starSeen=true;
                        if (window.funnyEffects && typeof window.funnyEffects.meteor === 'function') window.funnyEffects.meteor(meteorX,meteorY,Math.min(width*.32,350));
                    }
                }
                if (!rainbowSeen && weather.indexOf('rain') >= 0 && weather.indexOf('sun') >= 0 && elapsed >= 9000) {
                    if (detail('rainbow', width * 0.15, height * 0.18, 14000)) rainbowSeen = true;
                }
                if (elapsed >= gustAt) {
                    gustAt = elapsed + 18000 + Math.random() * 17000;
                    var month = new Date().getMonth() + 1;
                    var season = month >= 9 && month <= 11 ? 'leaf' : month >= 3 && month <= 5 ? 'petal' : month >= 6 && month <= 8 ? 'seed' : 'flake';
                    var restingEdges = season === 'leaf' ? (canvas ? banks : visibleEdges()) : [];
                    var pieces = season === 'leaf' ? 1 + Math.floor(Math.random() * (gentle ? 3 : 7)) : (gentle ? 1 : 3);
                    for (var i = 0; i < pieces; i++) {
                        var horizontal = Math.abs(wind.x) >= Math.abs(wind.y);
                        var distance = horizontal ? (width + 180) / Math.abs(wind.x) : (height + 180) / Math.abs(wind.y);
                        var duration = Math.max(7000, Math.min(24000, distance / (50 + wind.speed * 5) * 1000 * (0.85 + Math.random() * 0.3)));
                        var x = horizontal ? (wind.x > 0 ? -30 - i * 30 : width + 30 + i * 30) : width * (0.1 + Math.random() * 0.8);
                        var y = horizontal ? height * (0.12 + Math.random() * 0.7) : (wind.y > 0 ? -30 - i * 30 : height + 30 + i * 30);
                        // CSS delays stagger leaves without extra timers; cleanup includes their waiting time.
                        var delay = season === 'leaf' ? Math.random() * 2000 : 0;
                        var piece = detail('wind-piece', x, y, duration + delay);
                        if (!piece) break;
                        if (i === 0 && window.funnyEffects && window.funnyEffects.gust) window.funnyEffects.gust(wind);
                        piece.style.animationDelay = delay + 'ms';
                        piece.style.animationFillMode = 'both';
                        piece.style.setProperty('--travel', (wind.x * distance + (Math.random() - 0.5) * 50) + 'px');
                        piece.style.setProperty('--lift', (wind.y * distance + (Math.random() - 0.5) * 100) + 'px');
                        piece.style.setProperty('--gust-duration', duration + 'ms');
                        var shape = element(season, piece);
                        shape.style.setProperty('--tumble-duration', (1.8 + Math.random() * 3) + 's');
                        shape.style.setProperty('--turn-from', (-10 - Math.random() * 90) + 'deg');
                        shape.style.setProperty('--turn-to', (40 + Math.random() * 160) + 'deg');
                        shape.style.animationDelay = -Math.random() * 4 + 's';
                        shape.style.animationDirection = Math.random() < 0.5 ? 'alternate' : 'alternate-reverse';
                        var item = details[details.length-1];
                        if (season === 'leaf') item.airborneFrom = time+delay;
                        if (season === 'leaf' && i === 0 && restingEdges.length) {
                            var edge = restingEdges[Math.floor(Math.random() * restingEdges.length)];
                            item.rest = {x:(edge.left + edge.right) / 2,y:edge.top - 13,from:time + delay + duration * 0.35,to:time + delay + duration * 0.65};
                            piece.classList.add('funny-weather-resting');
                            piece.style.setProperty('--rest-x', (edge.left + (edge.right - edge.left) / 2 - x) + 'px');
                            piece.style.setProperty('--rest-y', (edge.top - 13 - y) + 'px');
                            shape.style.animationDelay = delay + 'ms'; shape.style.animationDirection = 'normal';
                        }
                        if (season === 'flake') shape.textContent = '\u2744\uFE0E';
                    }
                }
                if (weather.indexOf('rain') < 0) return;
                banks.forEach(function (bank) {
                    if (bank.bead || elapsed < bank.dripAt || bank.amount < 0.35) return;
                    bank.dripAt = elapsed + 6000 + Math.random() * 6000;
                    var drop = detail('runoff', Math.random() < 0.5 ? bank.left + 4 : bank.right - 4, bank.top, 1200);
                    if (drop) {
                        var fall = Math.min(height - bank.top + 12, 70 + Math.random() * 70);
                        drop.style.setProperty('--fall', fall + 'px');
                        details[details.length-1].drip = {x:Number.parseFloat(drop.style.left),y:bank.top,fall:fall,born:time};
                        if (bank.amount >= 4) detail('splash', Number.parseFloat(drop.style.left), bank.top, 850);
                        // A shallow pool under a floating leaf loses water with its visible runoff.
                        if (time<bank.leafUntil && bank.amount<.5) {
                            bank.amount=Math.max(0,bank.amount-.16);
                            bank.node.style.height=bank.amount+'px';
                        }
                    }
                });
            }

            /** A visitor leaves a fading mark only where its feet cross an existing wet/snowy edge. */
            function trace(fromX, fromY, x, y) {
                var now = performance.now();
                if (!layer || !active() || now - lastTrace < 120) return;
                for (var i = 0; i < banks.length; i++) {
                    var bank = banks[i], dy = y - fromY;
                    var crossing = dy ? (bank.top - fromY) / dy : -1;
                    var markX = crossing >= 0 && crossing <= 1 ? fromX + (x - fromX) * crossing : x;
                    if (bank.amount < 0.4 || markX < bank.left + 8 || markX > bank.right - 8 ||
                        (!(crossing >= 0 && crossing <= 1) && Math.abs(y - bank.top) > 12)) continue;
                    var snowy = weather.indexOf('snow') >= 0;
                    if (detail(snowy ? 'footprints' : 'splash', markX, bank.top - bank.amount / 2, snowy ? 3200 : 850)) lastTrace = now;
                    return;
                }
            }

            /** Water and resting leaves share visible edges without duplicating nested text borders. */
            function visibleEdges() {
                var next = [], nodes = (area ? surfaceRoot : document).querySelectorAll(area ? surfaces + ", .portal > .legend" : surfaces);
                for (var i = 0; i < nodes.length && next.length < 160; i++) {
                    var rect = nodes[i].getBoundingClientRect();
                    if (area && (rect.top < area.top || rect.left >= area.right || rect.right <= area.left)) continue;
                    if (rect.width < 8 || rect.height < 6 || rect.top < 8 || rect.top >= height || rect.right <= 0 ||
                        rect.left >= width || nodes[i].closest('[aria-hidden="true"], .funny-weather-layer, .funny-visitor, .funny-peeker, .funny-stats') || window.getComputedStyle(nodes[i]).visibility === 'hidden') continue;
                    var left = Math.max(area ? area.left : 0, rect.left), right = Math.min(area ? area.right : width, rect.right);
                    if (next.some(function (b) { return Math.abs(b.top - rect.top) < 3 && b.left <= left + 2 && b.right >= right - 2; })) continue;
                    next.push({id: nodes[i].id, target: nodes[i], left: left, right: right, top: rect.top});
                }
                return next.sort(function (a, b) { return a.top - b.top; });
            }

            /** Deposits survive layout refreshes; a few snowy edges grow icicles only below freezing. */
            function updateBanks() {
                var iceCount = 0;
                var next = visibleEdges().map(function (edge) {
                    var bank = banks.filter(function (b) { return b.target === edge.target || (edge.id && b.id === edge.id); })[0];
                    if (!bank) bank = {id: edge.id, target: edge.target, amount: 0, born: elapsed, dripAt: elapsed + 8000, node: element('bank', layer)};
                    bank.left = edge.left; bank.right = edge.right; bank.top = edge.top;
                    bank.node.style.left = bank.left + 'px'; bank.node.style.top = bank.top + 'px';
                    bank.node.style.width = (bank.right - bank.left) + 'px';
                    if (weather.indexOf('snow') >= 0 && typeof options.temperature === 'number' && options.temperature < 0 &&
                        bank.amount > 0.8 && bank.right - bank.left >= 40 && iceCount < (gentle ? 3 : 6)) {
                        if (!bank.ice) {
                            bank.ice = element('icicles', bank.node);
                            ['short','long','tip'].forEach(function (size) { element('icicle-' + size, bank.ice); });
                        }
                        bank.ice.style.height = Math.min(24, bank.amount * 2) * strength + 'px'; iceCount++;
                    } else if (bank.ice) { bank.ice.remove(); bank.ice = null; }
                    return bank;
                });
                banks.forEach(function (bank) { if (next.indexOf(bank) < 0) bank.node.remove(); });
                banks = next;
                updateGutters();
            }

            /** Route established rain deposits along the outer edges of visible v2 portal cards. */
            function updateGutters() {
                if (!area || !/rain|snow/.test(weather)) return;
                var frozen = typeof options.temperature==='number' && options.temperature<0;
                if (!frozen && weather.indexOf('rain')<0) return;
                var headers = surfaceRoot.querySelectorAll('.portal > .legend'), used = [];
                for (var i=0; i<Math.min(48,headers.length) && used.length<(gentle?1:2); i++) {
                    var header = headers[i], r = header.getBoundingClientRect();
                    if (r.width<136 || r.top<area.top || r.top>height-76 || r.right>area.right || r.left<area.left ||
                        window.getComputedStyle(header).visibility!=='visible') continue;
                    var bank = banks.find(function (b) {
                        return b.amount>=.65 && Math.abs(b.top-r.top)<5 && b.left<=r.left+4 && b.right>=r.right-4;
                    });
                    if (!bank || used.indexOf(bank)>=0) continue;
                    var x = wind.x>0 ? r.right-3 : r.left+3;
                    if (document.elementFromPoint && !header.contains(document.elementFromPoint(x,r.top+r.height/2))) continue;
                    var floor = Math.min(height-32,header.parentElement.getBoundingClientRect().bottom+9,r.top+200);
                    if (floor-r.top<54) continue;
                    if (!bank.gutter) bank.gutter = element(frozen?'frozen-gutter':'gutter',bank.node);
                    var size = Math.min(1,(bank.amount-.5)/1.4);
                    var span = frozen ? 8+size*41 : floor-r.top;
                    bank.gutter.style.left = x-bank.left+'px';
                    bank.gutter.style.height = span+'px';
                    bank.gutter.style.opacity = (.3+.65*size).toFixed(2);
                    bank.gutter.style.width = (frozen?9+size*7:2+size*4)+'px';
                    bank.stream = frozen ? null : {x:x,y:floor,header:header};
                    used.push(bank);
                }
                banks.forEach(function (b) {
                    if (b.gutter && used.indexOf(b)<0) { b.gutter.remove(); b.gutter = b.stream = null; }
                });
            }

            /** Only running water has a landing spot. Moving, replacing or drying the edge releases it. */
            window.funnyWeather.gutterNear = function (x,y,radius) {
                if (!window.funnyWeather.visible()) return null;
                var bank = banks.find(function (b) {
                    return b.stream && Math.hypot(x-b.stream.x,y-b.stream.y)<radius;
                });
                if (!bank) return null;
                var flow = bank.stream;
                return {x:flow.x,y:flow.y,valid:function () {
                    return window.funnyWeather.visible() && banks.indexOf(bank)>=0 && bank.amount>=.65 &&
                        flow.header.isConnected && bank.stream && bank.stream.header===flow.header &&
                        Math.abs(flow.x-bank.stream.x)+Math.abs(flow.y-bank.stream.y)<4;
                }};
            };

            /** Native animations move a few visible items without changing their layout or inline styles. */
            function sway(item) {
                var amount = Math.min(4, wind.speed / 12) * strength * item.weight;
                var x = wind.x * amount, y = wind.y * amount * 0.45, angle = wind.x * amount * 0.3;
                item.animation = item.target.animate([
                    {transform:'none'},
                    {transform:'translate(' + x + 'px,' + y + 'px) rotate(' + angle + 'deg)'},
                    {transform:'translate(' + x * 0.25 + 'px,' + -y * 0.2 + 'px) rotate(' + -angle * 0.3 + 'deg)'},
                    {transform:'none'}
                ], {duration:item.duration,iterations:Infinity,easing:'ease-in-out'});
            }

            /** Wind can loosen at most two small decorative items; controls only sway a few pixels. */
            function moveSurfaces() {
                if (wind.speed < 12 || elapsed < 5000) return;
                if (!windPicked) {
                    windPicked = true;
                    var nodes = (area ? surfaceRoot : document).querySelectorAll(surfaces + ', img'), candidates = [];
                    for (var i = 0; i < nodes.length && i < 250; i++) {
                        var node = nodes[i], rect = node.getBoundingClientRect(), style = window.getComputedStyle(node);
                        if (area && (rect.top < area.top || rect.left < area.left || rect.right > area.right)) continue;
                        if (!node.animate || rect.width < 8 || rect.width > 360 || rect.height < 8 || rect.height > 160 ||
                            rect.top < 8 || rect.bottom > height - 8 || rect.left < 8 || rect.right > width - 8 ||
                            node.closest('[aria-hidden="true"], .funny-controls, .funny-stats, [contenteditable="true"]') ||
                            node === document.activeElement || (document.activeElement && node.contains(document.activeElement)) ||
                            /^(hidden|collapse)$/.test(style.visibility) || Number(style.opacity) === 0 ||
                            /^(fixed|sticky)$/.test(style.position) || (style.display === 'inline' && node.tagName !== 'IMG') ||
                            (style.transform && style.transform !== 'none') || (style.animationName && style.animationName !== 'none') ||
                            candidates.some(function (other) { return other.contains(node) || node.contains(other); })) continue;
                        candidates.push(node);
                    }
                    var limit = Math.max(2, Math.round((gentle ? 4 : 9) * (scene ? scene.quality() : 1)));
                    while (candidates.length && windMotions.length < limit) {
                        var target = candidates.splice(Math.floor(Math.random() * candidates.length), 1)[0], r = target.getBoundingClientRect();
                        var item = {target:target,weight:0.6 + Math.random() * 0.4,duration:2800 + Math.random() * 2800,
                            loose:r.width <= 110 && r.height <= 50};
                        windMotions.push(item); sway(item);
                    }
                }
                windMotions = windMotions.filter(function (item) {
                    if (!item.target.isConnected) { item.animation.cancel(); return false; }
                    if (item.falling && item.animation.playState === 'finished') { item.animation.cancel(); item.falling = false; sway(item); }
                    return true;
                });
                if (wind.speed < 30 || fallen >= (gentle ? 1 : 2) || elapsed < fallAt || (scene && scene.quality() < 0.7)) return;
                fallAt = elapsed + 18000 + Math.random() * 15000;
                // Recheck descendants because an AJAX refresh may have added a link or button.
                var loose = windMotions.filter(function (item) { return item.loose && !item.fell && !item.target.closest(interactive) && !item.target.querySelector(interactive); });
                if (!loose.length || Math.random() > 0.4) return;
                var item = loose[Math.floor(Math.random() * loose.length)];
                item.animation.cancel(); item.fell = item.falling = true; fallen++;
                item.animation = item.target.animate([
                    {transform:'none',offset:0},
                    {transform:'translate(' + wind.x * 12 * strength + 'px,2px) rotate(' + wind.x * 6 + 'deg)',offset:0.18},
                    {transform:'translate(' + wind.x * 24 * strength + 'px,' + (28 + wind.speed / 2) * strength + 'px) rotate(' + wind.x * 18 + 'deg)',offset:0.45},
                    {transform:'none',offset:1}
                ], {duration:6000,easing:'ease-in-out'});
            }

            /** The panel takes up visible space but never needs its own particles. */
            function particleLimit() {
                var pixels = area ? area.width * area.height : width * height;
                return Math.round(Math.min(90, Math.max(25, Math.round(pixels / 15000))) * strength);
            }

            /** Precipitation is recycled instead of allocating a new DOM node for every drop. */
            function resetParticle(particle) {
                particle.x = (area ? area.left : 0) + Math.random() * ((area ? area.width : width) + 80) - 40;
                particle.y = (area ? area.top : 0) - 20;
                particle.snow = weather.indexOf('snow') >= 0 && (weather.indexOf('rain') < 0 || Math.random() < 0.55);
                particle.size = particle.snow ? 1.5 + Math.random() * 2 : 11 + Math.random() * 7;
                particle.speed = particle.snow ? 22 + Math.random() * 25 : 250 + Math.random() * 150;
                particle.phase = Math.random() * Math.PI * 2;
            }

            /** Keep both arcs and the cloud lanes together at the top, including on short screens. */
            function skyBand(kind) {
                return /sun|moon|clouds/.test(kind) ? Math.min(132, Math.round(window.innerHeight * 0.28)) : 0;
            }

            /** Local decorative arcs run in opposite directions: sun 06:00-18:00, moon 18:00-06:00. */
            function positionSky() {
                var node = sun || moon;
                if (!node) { skyState = null; return; }
                var now = new Date(), hour = now.getHours() + now.getMinutes() / 60 + now.getSeconds() / 3600;
                var progress = Math.max(0, Math.min(1, moon ? (hour < 12 ? hour + 6 : hour - 18) / 12 : (hour - 6) / 12));
                var size = Math.min(moon ? 52 : 90, Math.round(skyHeight * 0.74)), x = moon ? 0.1 + 0.8 * progress : 0.9 - 0.8 * progress;
                node.style.width = node.style.height = size + 'px';
                node.style.left = ((area ? area.left : 0) + Math.max(0, (area ? area.width : width) - size) * x).toFixed(2) + 'px';
                node.style.top = ((area ? area.top : 0) + (skyHeight - size) * (0.06 + 0.80 * (1 - Math.sin(progress * Math.PI)))).toFixed(2) + 'px';
                skyState = {kind:moon ? 'moon' : 'sun',x:Number.parseFloat(node.style.left) + size / 2,y:Number.parseFloat(node.style.top) + size / 2};
                if (moon) {
                    // Mean phase from NASA's 2000-01-06 18:14 UTC new moon; decorative, not an ephemeris.
                    var cycles = (now.getTime() - Date.UTC(2000, 0, 6, 18, 14)) / (29.530588 * 86400000);
                    var phase = cycles - Math.floor(cycles), curve = Math.cos(phase * Math.PI * 2);
                    skyState.phase = phase;
                    moon.style.setProperty('--moon-lit-left', phase < 0.5 ? '50%' : '0%');
                    moon.style.setProperty('--moon-curve', Math.abs(curve).toFixed(4));
                    moon.style.setProperty('--moon-curve-color', curve >= 0 ? '#657184' : '#f1f4ea');
                    moon.style.setProperty('--moon-glow', (0.08 + (1 - curve) * 0.12).toFixed(3));
                    moon.setAttribute('data-moon-phase', phase.toFixed(4));
                }
            }

            /** A single snow shelf grows below the toolbar. Only its falling piece can touch an actor. */
            function slideSnow(time) {
                if (!roofSnow) return;
                var roof = roofSnow, effects = window.funnyEffects;
                if (!roof.piece) {
                    if (elapsed < roof.dropAt) return;
                    var aim = effects && effects.snowTarget && effects.snowTarget(time);
                    roof.x = Math.max(area.left + 20, Math.min(area.right - 20, aim || area.left + area.width * (.2 + Math.random() * .6)));
                    roof.piece = element('snowball', layer);
                    roof.piece.style.left = roof.x + 'px';
                    roof.node.style.setProperty('--break-at', roof.x - area.left + 'px');
                    roof.node.classList.add('funny-weather-broken');
                    roof.start = elapsed;
                    roof.y = area.top;
                }
                var y = area.top + 510 * Math.pow((elapsed - roof.start) / 1000, 2);
                if (y > height + 24 || (effects && effects.landSnow && effects.landSnow(roof.x, roof.y, y, time))) {
                    roof.piece.remove();
                    roofSnow = null;
                    return;
                }
                roof.piece.style.transform = 'translateY(' + y + 'px)';
                roof.y = y;
            }

            /** Deflect only loose pieces already in flight, including the last second of a fade. */
            function panelGust(next, previous) {
                var sky = layer || fadingLayer;
                if (!sky || !active() || wind.speed < 20) return;
                var direction = Math.sign(next.left - previous.left || next.right - previous.right);
                if (!direction) return;
                var push = direction * Math.min(115, wind.speed * 3) * strength;
                sky.querySelectorAll('.funny-weather-wind-piece:not(.funny-weather-resting,.funny-weather-borrowed,.funny-weather-snagged)').forEach(function (piece) {
                    if (piece.animate) piece.animate([{translate:'0px 0px'}, {translate:push + 'px -24px'}, {translate:'0px 0px'}],
                        {duration:1050, easing:'ease-out'});
                });
            }

            /** One canvas, at most 90 particles and 30 painted frames per second. */
            function animate(time) {
                frame = 0;
                if (!active() || Date.now() >= options.expires) { stop(); return; }
                if (scene && context) scene.sample(time);
                // Cap delayed callbacks so a stalled tab cannot suddenly acquire full accumulation.
                elapsed += Math.min(1000, time - lastProgress); lastProgress = time;
                animateDetails(time);
                slideSnow(time);
                if (time - lastLayout >= 1000) {
                    if (forecast() !== weather) { stop(); return; }
                    dark = !!area && document.documentElement.classList.contains('v2-dark');
                    if (area && area !== scene.area()) {
                        area = scene.area();
                        if (canvas) maxParticles = particleLimit();
                    }
                    if (canvas || (typeof options.temperature === 'number' && options.temperature < 0)) updateBanks();
                    moveSurfaces();
                    positionSky();
                    layer.style.opacity = (Math.min(1, elapsed / 8000) * strength).toFixed(3);
                    surfaceRoot.style.setProperty('--funny-weather-exposure', (Math.min(1, elapsed / (weather.indexOf('rain') >= 0 ? 60000 : 90000)) * strength).toFixed(3));
                    lastLayout = time;
                }
                if (context && time - lastFrame >= 1000 / 30) {
                    var dt = Math.min(0.07, (time - lastFrame) / 1000); lastFrame = time;
                    context.clearRect(0, 0, width, height);
                    // Build the shower over twenty seconds, with new drops/flakes entering from above.
                    var count = Math.ceil(maxParticles * Math.min(1, elapsed / 20000) * (scene ? scene.quality() : 1));
                    if (particles.length > count) particles.length = count;
                    while (particles.length < count) { var particle = {}; resetParticle(particle); particles.push(particle); }
                    particles.forEach(function (p) {
                        var previousY = p.y;
                        var drift = wind.speed * (p.snow ? 1 : 2.5);
                        p.y += (p.speed + wind.y * drift * 0.25) * dt;
                        p.x += (wind.x * drift + (p.snow ? Math.sin(time / 1600 + p.phase) * 12 : 0)) * dt;
                        for (var i = 0; i < banks.length; i++) {
                            var bank = banks[i];
                            if (p.x >= bank.left && p.x <= bank.right && previousY < bank.top && p.y >= bank.top) {
                                if (!p.snow && bank.amount > 0.25 && time >= rippleAt) {
                                    detail('ripple', p.x, bank.top - bank.amount / 2, 900);
                                    rippleAt = time + (gentle ? 900 : 400);
                                }
                                var deposit = (p.snow ? 0.1 : 0.02) * 300 / Math.max(120, bank.right - bank.left);
                                var snowy = weather.indexOf('snow') >= 0, limit = snowy ? 12 : 4;
                                // Full upper edges let new drops reach the next visible element below.
                                if (bank.amount >= limit) continue;
                                // Short travel to upper blocks must not fill their deposits in a few seconds.
                                bank.amount = Math.max(bank.amount, Math.min(limit, limit * (elapsed - bank.born) / (snowy ? 120000 : 90000), bank.amount + deposit));
                                bank.node.style.height = bank.amount + 'px'; resetParticle(p); break;
                            }
                        }
                        if (p.y > height + 20 || p.x < -40 || p.x > width + 40) resetParticle(p);
                        context.beginPath();
                        if (p.snow) {
                            context.fillStyle = dark ? '#f5fcff' : 'rgba(245,250,255,0.9)'; context.arc(p.x, p.y, p.size, 0, Math.PI * 2); context.fill();
                            context.strokeStyle = dark ? '#a2d4f5' : 'rgba(112,143,168,0.4)'; context.lineWidth = 0.6; context.stroke();
                        } else {
                            context.strokeStyle = dark ? 'rgba(141,205,247,0.85)' : 'rgba(57,129,178,0.72)'; context.lineWidth = 1.35;
                            context.moveTo(p.x, p.y); context.lineTo(p.x - wind.x * drift / p.speed * p.size, p.y - p.size); context.stroke();
                        }
                    });
                }
                if (context) frame = window.requestAnimationFrame(animate);
                else timer = window.setTimeout(function () { timer = 0; animate(performance.now()); }, 1000);
            }

            /** Appearance events start weather only when there is no running scene. */
            function start(reason) {
                if (layer || !active()) return;
                weather = forecast();
                if (!weather) { stopSound(); return; }
                finishFade();
                window.clearTimeout(timer); timer = 0;
                if (scene) scene.reveal();
                remaining = nextDelay();
                elapsed = 0; gustAt = 6000; lastTrace = -Infinity; rainbowSeen = false; rippleAt = 0;
                windPicked = false; fallen = 0; fallAt = 14000;
                starAt = 18000 + Math.random() * 22000;
                lightningAt = /^thunder/.test(options.icon) ? 8000 + Math.random() * 6000 : 0;
                area = scene && scene.area();
                width = area ? document.documentElement.clientWidth : window.innerWidth; height = window.innerHeight;
                skyHeight = skyBand(weather);
                surfaceRoot = area ? scene.content() : document.body;
                layer = element('layer', scene ? scene.stage() : document.body);
                if (area) {
                    scene.sky(weather);
                    if (weather.indexOf('snow') >= 0) roofSnow = {node:element('snow-shelf', layer), dropAt:15000 + Math.random() * 9000};
                }
                layer.style.setProperty('--funny-sky-height', skyHeight + 'px');
                layer.setAttribute('aria-hidden', 'true'); layer.setAttribute('data-weather', weather);
                layer.style.opacity = '0';
                surfaceRoot.style.setProperty('--funny-weather-exposure', '0');
                if (weather.indexOf('rain') >= 0) surfaceRoot.classList.add('funny-weather-text-wet');
                else if (weather.indexOf('sun') >= 0 && !(options.temperature < 0)) surfaceRoot.classList.add('funny-weather-text-warm');
                if (typeof options.temperature === 'number' && options.temperature < 0) surfaceRoot.classList.add('funny-weather-text-frost');
                weather.split(' ').forEach(function (kind) { layer.classList.add('funny-weather-has-' + kind); });
                ['sun', 'moon', 'clouds', 'fog'].forEach(function (kind) {
                    if (weather.indexOf(kind) < 0) return;
                    var node = element(kind, layer);
                    if (kind === 'sun') sun = node;
                    if (kind === 'moon') moon = node;
                    if (kind !== 'clouds') return;
                    clouds = node;
                    // Both ends lie beyond the viewport, including the puff shadows, so loops cannot jump visibly.
                    // Keep clouds in the top strip, with only a small vertical component of the wind.
                    var distance = width + 1040, dx = (wind.x >= 0 ? 1 : -1) * distance, dy = wind.y * 30;
                    node.style.setProperty('--cloud-start-x', (wind.x >= 0 ? -520 : width + 520) + 'px');
                    node.style.setProperty('--cloud-start-y', (28 - dy / 2) + 'px');
                    node.style.setProperty('--cloud-travel-x', dx + 'px');
                    node.style.setProperty('--cloud-travel-y', dy + 'px');
                    node.style.setProperty('--cloud-lane-x', '0px');
                    node.style.setProperty('--cloud-lane-y', '30px');
                    node.style.setProperty('--cloud-duration', Math.max(20000, distance / (16 + wind.speed * 1.4) * 1000) + 'ms');
                });
                positionSky();
                if (/rain|snow/.test(weather)) {
                    canvas = document.createElement('canvas'); layer.appendChild(canvas);
                    canvas.width = width; canvas.height = height; context = canvas.getContext('2d');
                    if (context) {
                        updateBanks();
                        maxParticles = particleLimit();
                    }
                }
                if (reason !== 'notification' && reason !== 'peek') sound();
                lastProgress = lastFrame = lastLayout = performance.now();
                animate(performance.now());
            }

            /** Finishes visual fading after audio and JavaScript animation have already stopped. */
            function finishFade() {
                window.clearTimeout(fadeTimer); fadeTimer = 0;
                if (fadingLayer) { fadingLayer.remove(); fadingLayer = null; }
                surfaceRoot.classList.remove('funny-weather-text-wet', 'funny-weather-text-warm', 'funny-weather-text-frost');
                surfaceRoot.style.removeProperty('--funny-weather-exposure');
            }

            /** Input may fade the visuals; losing focus always removes them and sound immediately. */
            function stop(fade) {
                window.clearTimeout(timer); timer = 0;
                window.cancelAnimationFrame(frame); frame = 0; stopSound();
                if (area && layer) scene.sky('');
                roofSnow = null;
                windMotions.forEach(function (item) { item.animation.cancel(); }); windMotions = [];
                if (layer && fade === true && active()) {
                    fadingLayer = layer; layer = null;
                    fadingLayer.classList.add('funny-weather-fading');
                    fadingLayer.style.opacity = '0';
                    surfaceRoot.style.setProperty('--funny-weather-exposure', '0');
                    fadeTimer = window.setTimeout(finishFade, 1000);
                } else {
                    if (layer) { layer.remove(); layer = null; }
                    finishFade();
                }
                particles = []; banks = []; canvas = context = sun = moon = clouds = null;
                details = [];
            }

            /** Disabled characters leave weather its own timer with the same idle range on every appearance. */
            function schedule() {
                if (!options.standalone || layer || timer || !active() || !forecast()) return;
                timer = window.setTimeout(function () {
                    timer = 0;
                    if (!active()) return;
                    start('random');
                }, remaining);
            }

            /** Input restarts idle waiting; only blank clicks preserve an already running scene. */
            function activity(event) {
                if (!active()) return;
                if (event.type === 'pointermove' && typeof event.clientX === 'number') {
                    var unchanged = lastPointer && lastPointer.x === event.clientX && lastPointer.y === event.clientY;
                    lastPointer = {x: event.clientX, y: event.clientY};
                    // Browsers may emit a move at the same coordinates before a click.
                    if (unchanged) return;
                }
                remaining = nextDelay();
                if (layer) {
                    if ((event.type === 'pointerdown' || event.type === 'pointerup') && (!event.target || !event.target.closest(interactive))) return;
                    stop(true);
                } else { window.clearTimeout(timer); timer = 0; }
                schedule();
            }

            /** Focus starts a fresh idle interval instead of resuming a nearly expired countdown. */
            function focusChanged(event) {
                if (event && event.type === 'strength') {
                    gentle = scene.gentle(); strength = gentle ? 0.55 : 1;
                    if (canvas) maxParticles = particleLimit();
                    return;
                }
                if (event && (event.type === 'blur' || event.type === 'pagehide')) focused = false;
                if (event && (event.type === 'focus' || event.type === 'pageshow')) focused = document.hasFocus();
                lastPointer = null;
                stop();
                activity({type: 'focus'});
            }
            window.funnyWeather.current = function () { return active() ? forecast() : ''; };
            /** Share the position and phase already used to draw the visible sky. */
            window.funnyWeather.visible = function () { return !!layer && active() && forecast() === weather; };
            window.funnyWeather.sky = function () { return window.funnyWeather.visible() ? skyState : null; };
            /** A group chooses its portal just before starting the sky. Input releases the band after its fade. */
            window.funnyWeather.skyBottom = function (upcoming) {
                var bounds = scene && scene.area();
                var band = layer || fadingLayer ? skyHeight : upcoming && active() ? skyBand(forecast()) : 0;
                return (bounds ? bounds.top : 0) + band;
            };
            /** Local heat melts only our accumulated snow/water, using cached edges without layout reads. */
            window.funnyWeather.heat = function (x, y, radius, power) {
                if (!layer || !active() || !/rain|snow/.test(weather)) return;
                banks.forEach(function (bank) {
                    var px = Math.max(bank.left, Math.min(bank.right, x));
                    if (Math.hypot(px-x,bank.top-y) >= radius || bank.amount <= 0) return;
                    bank.amount = Math.max(0,bank.amount-Math.min(1,Math.max(0,power))*0.3);
                    bank.node.style.height = bank.amount+'px';
                    if (bank.ice && bank.amount < 0.8) { bank.ice.remove(); bank.ice = null; }
                });
            };
            /** A snowy edge lends two chimes and one edible tip. The bite belongs to the drawn icicle until it melts. */
            window.funnyWeather.iciclesNear = function (x, y, radius) {
                if (!window.funnyWeather.visible()) return null;
                var nearest = radius, pair = null;
                banks.forEach(function (bank) {
                    if (!bank.ice || parseFloat(bank.ice.style.height) < 3) return;
                    var ice = bank.ice, a = ice.children[0], b = ice.children[1];
                    var first = a.getBoundingClientRect(), second = b.getBoundingClientRect();
                    var px = (first.left + first.right + second.left + second.right) / 4;
                    var py = (first.bottom + second.bottom) / 2, distance = Math.hypot(px - x, py - y);
                    if (distance >= nearest || !first.width || !second.height) return;
                    nearest = distance;
                    var left = bank.left, right = bank.right, top = bank.top;
                    function valid() {
                        return window.funnyWeather.visible() && banks.indexOf(bank) >= 0 && bank.ice === ice &&
                            bank.target.isConnected && bank.left === left && bank.right === right && bank.top === top;
                    }
                    pair = {x:px,y:py,tips:[{x:(first.left+first.right)/2,y:first.bottom},{x:(second.left+second.right)/2,y:second.bottom}],valid:valid,
                        biteTip:function (mouthX,mouthY) {
                            if (!valid() || b.getAttribute('data-bitten')) return false;
                            var tip=b.getBoundingClientRect();
                            if (Math.hypot((tip.left+tip.right)/2-mouthX,tip.bottom-mouthY)>8) return false;
                            b.setAttribute('data-bitten','true');
                            return true;
                        },canBite:function () { return valid() && !b.getAttribute('data-bitten'); },tap:function (index) {
                        if (valid()) (index ? b : a).setAttribute('data-ringing','true');
                    },release:function () {
                        a.setAttribute('data-ringing',''); b.setAttribute('data-ringing','');
                    }};
                });
                return pair;
            };
            /** Actors use accumulated, visible deposits; collecting never changes the underlying element. */
            window.funnyWeather.surfaceNear = function (x, y, kind, radius) {
                if (!layer || !active() || ['snow','frost','ice','water','dry'].indexOf(kind) < 0) return null;
                if ((kind === 'frost' || kind === 'ice') && !(typeof options.temperature === 'number' && options.temperature < 0 && elapsed >= 6000)) return null;
                if ((kind === 'snow' || kind === 'dry') && weather.indexOf('snow') < 0) return null;
                if (kind === 'water' && (weather.indexOf('rain') < 0 || weather.indexOf('snow') >= 0 || options.temperature < 0)) return null;
                var best = null, nearest = radius;
                function matchesDeposit(bank) {
                    return kind === 'frost' || (kind === 'dry' ? bank.amount < 0.25 : bank.amount >= 0.25);
                }
                banks.forEach(function (bank) {
                    if (!matchesDeposit(bank)) return;
                    var px = Math.max(bank.left + 4, Math.min(bank.right - 4, x)), distance = Math.hypot(px - x, bank.top - y);
                    if (distance < nearest) { nearest = distance; best = {bank:bank,x:px,y:bank.top}; }
                });
                if (!best) return null;
                var bank = best.bank, left = bank.left, right = bank.right, top = bank.top, consumed = false, cracked = false;
                function sameEdge() {
                    return !!layer && active() && banks.indexOf(bank)>=0 && bank.target.isConnected &&
                        bank.left===left && bank.right===right && bank.top===top;
                }
                function valid() { return sameEdge() && matchesDeposit(bank); }
                return {x:best.x,y:best.y,left:bank.left,right:bank.right,valid:valid,edgeValid:sameEdge,
                    floatLeaf:function () { if (kind==='water' && valid()) bank.leafUntil=performance.now()+2300; },
                    drained:function () { return kind==='water' && sameEdge() && bank.amount<.25; },step:function (x) {
                    if (kind !== 'snow' || !valid() || x < bank.left || x > bank.right) return false;
                    detail('footprints', x, bank.top - bank.amount / 2, 3200); return true;
                },thaw:function () {
                    if (kind!=='frost' || !valid() || bank.thaw) return false;
                    var patch=detail('breath-window',best.x,top,4100);
                    if (!patch) return false;
                    bank.thaw=patch;
                    bank.node.style.setProperty('--thaw-x',(best.x-left)+'px');
                    bank.node.classList.add('funny-thawed-edge');
                    details[details.length-1].clean=function () {
                        bank.thaw=null;bank.node.classList.remove('funny-thawed-edge');bank.node.style.removeProperty('--thaw-x');
                    };
                    details[details.length-1].valid=valid;
                    return true;
                },drink:function () {
                    if (kind !== 'water' || consumed || !valid()) return false;
                    consumed = true; bank.amount = Math.max(0,bank.amount-0.3); bank.node.style.height = bank.amount+'px';
                    detail('ripple',best.x,bank.top,1000); return true;
                },crack:function (maker,turn) {
                    if (kind !== 'ice' || cracked || !valid()) return false;
                    var node = detail('ice-crack',best.x,bank.top,2600);
                    if (!node) return false;
                    if (maker==='polarbear') details[details.length-1].bearCrack={x:best.x,y:bank.top,valid:valid,turn:turn};
                    cracked = true; return true;
                },collect:function () {
                    if (kind !== 'snow' || !valid()) return false;
                    bank.amount = Math.max(0, bank.amount - 0.35); bank.node.style.height = bank.amount + 'px';
                    return true;
                }};
            };
            /** Reserve a hoof-sized patch above the next overlapping edge, then move its snow on impact. */
            window.funnyWeather.corniceNear = function (x,y,radius) {
                var surface=window.funnyWeather.surfaceNear(x,y,'snow',radius);
                if (!surface || !window.funnyWeather.visible()) return null;
                var at=surface.x, source=banks.find(function (bank) {
                    return bank.top===surface.y && bank.left===surface.left && bank.right===surface.right;
                });
                if (!source || source.amount<1) return null;
                var below=banks.find(function (bank) { return bank.top>source.top+12 && at>=bank.left+5 && at<=bank.right-5; });
                if (!below || below.amount>=12) return null;
                var floor=below.top, left=below.left, right=below.right, used=false;
                function landingValid() {
                    if (banks.indexOf(below)<0 || !below.target.isConnected || below.top!==floor || below.left!==left || below.right!==right) return false;
                    var rect=below.target.getBoundingClientRect();
                    return rect.top===floor && Math.max(0,rect.left)===left && Math.min(width,rect.right)===right;
                }
                function valid() { return !used && surface.valid() && source.amount>=1 && landingValid() && below.amount<12; }
                return {x:at,y:source.top,valid:valid,breakOff:function () {
                    if (!valid()) return false;
                    var duration=Math.min(850,220+1.6*(floor-source.top));
                    var clump=detail('cornice-fall',at,source.top,duration);
                    if (!clump) return false;
                    used=true;
                    var area=Math.min(source.amount*Math.min(20,source.right-source.left),(12-below.amount)*(right-left));
                    source.amount-=area/(source.right-source.left);
                    source.amount=Math.max(0,source.amount);
                    source.node.style.height=source.amount+'px';
                    clump.style.setProperty('--fall',(floor-source.top)+'px');
                    clump.style.animationDuration=duration+'ms';
                    details[details.length-1].land=function () {
                        if (!landingValid()) return;
                        below.amount=Math.min(12,below.amount+area/(right-left));
                        below.node.style.height=below.amount+'px';
                        // Keep the settled mound in the same bounded detail slot.
                        clump.className='funny-weather-cornice-pile';
                        clump.style.top=floor+'px'; clump.style.animationDuration=''; return true;
                    };
                    detail('hoof-notch',at,source.top,4200);
                    return true;
                }};
            };
            /** Return a bear-made fracture only while its weather decoration and edge still exist. */
            window.funnyWeather.crackAhead=function (x,y,dx,dy) {
                if (!window.funnyWeather.visible()) return null;
                var item=details.find(function (d) {
                    var c=d.bearCrack;
                    if (!c || d.until-performance.now()<700 || !c.valid()) return false;
                    var ahead=(c.x-x)*dx+(c.y-y)*dy, lateral=Math.abs((c.x-x)*dy-(c.y-y)*dx);
                    return ahead>5 && ahead<90 && lateral<28;
                });
                return item && item.bearCrack;
            };

            /** Transfer a large canvas flake to a real strand just as it crosses the middle of the web. */
            window.funnyWeather.catchWebFlake=function (c) {
                if (!window.funnyWeather.visible() || !canvas || weather.indexOf('snow')<0) return null;
                var dx=c.toX-c.x,dy=c.toY-c.y;
                if (Math.abs(dx)<12) return null;
                for (var i=0;i<particles.length;i++) {
                    var p=particles[i], t=(p.x-c.x)/dx;
                    if (!p.snow || p.size<2.5 || t<.24 || t>.76) continue;
                    var y=c.y+t*dy+5;
                    if (p.y>y || p.y<y-8) continue;
                    var hit={x:p.x,y:y,t:t}; resetParticle(p);return hit;
                }
                return null;
            };

            /** Sample the two rendered cloud puffs only while a vampire is watching the sun. */
            window.funnyWeather.sunCovered=function () {
                if (!window.funnyWeather.visible() || !clouds || !sun || !skyState || options.icon!=='partly-cloudy-day') return null;
                return ['::before','::after'].some(function (lane) {
                    var s=window.getComputedStyle(clouds,lane);
                    if (!window.DOMMatrixReadOnly || !s.transform || s.transform==='none') return false;
                    var m=new window.DOMMatrixReadOnly(s.transform), w=parseFloat(s.width), h=parseFloat(s.height);
                    var x=parseFloat(s.left)+(parseFloat(s.marginLeft)||0)+w/2+m.e;
                    var y=parseFloat(s.top)+(parseFloat(s.marginTop)||0)+h/2+m.f;
                    return Math.hypot((skyState.x-x)/(w*m.a/2+17),(skyState.y-y)/(h*m.d/2+17))<1;
                });
            };

            /** Lend the next runoff bead from a wet edge before it falls, within the weather detail budget. */
            window.funnyWeather.hangingDropNear=function (x,y,radius) {
                if (!window.funnyWeather.visible() || weather.indexOf('rain')<0) return null;
                var nearest=radius,bank=null,px=0;
                banks.forEach(function (b) {
                    if (b.amount<.35 || b.bead || b.dripAt-elapsed>2600 || b.right-b.left<30) return;
                    var edge=x<(b.left+b.right)/2?b.left+4:b.right-4, gap=Math.hypot(edge-x,b.top-y);
                    if (gap<nearest) {nearest=gap;px=edge;bank=b;}
                });
                if (!bank) return null;
                var node=detail('collar-bead',px,bank.top,3600);
                if (!node) return null;
                var top=bank.top,left=bank.left,right=bank.right, item=details[details.length-1];
                bank.bead=node;
                function release() {
                    if (bank.bead!==node) return;
                    bank.bead=null;node.remove();var index=details.indexOf(item);if (index>=0) details.splice(index,1);
                }
                item.clean=function () { if (bank.bead===node) bank.bead=null; };
                return {x:px,y:top,left:left,right:right,release:release,valid:function () {
                    return window.funnyWeather.visible() && bank.bead===node && bank.target.isConnected && banks.indexOf(bank)>=0 &&
                        bank.left===left && bank.right===right && bank.top===top && details.indexOf(item)>=0;
                },move:function (xx,yy) {node.style.left=xx+'px';node.style.top=yy+'px';},
                spill:function () {bank.dripAt=elapsed+8000;release();}};
            };

            /** A cat can borrow one actual falling drop without renewing its original deadline. */
            window.funnyWeather.dripNear = function (x, y, radius) {
                if (!layer || !active() || weather.indexOf('rain') < 0) return null;
                var now = performance.now(), item = details.filter(function (d) {
                    return d.drip && !d.borrowed && d.until-now>250 && Math.hypot(d.drip.x-x,d.drip.y+d.drip.fall*Math.pow(Math.min(1,(now-d.drip.born)/1200),2)-y)<radius;
                })[0];
                if (!item) return null;
                var borrowed = false;
                function valid() { return !!layer && active() && details.indexOf(item)>=0 && performance.now()<item.until; }
                return {bottom:item.drip.y+item.drip.fall,valid:valid,reserve:function () { if (item.borrowed || !valid()) return false; item.borrowed=borrowed=true; return true; },
                    position:function () { return {x:item.drip.x,y:item.drip.y+item.drip.fall*Math.pow(Math.min(1,(performance.now()-item.drip.born)/1200),2)}; },
                    catch:function () { if (!borrowed || !valid()) return false; item.node.remove(); details.splice(details.indexOf(item),1); return true; },
                    release:function () { item.borrowed=borrowed=false; }};
            };
            /** Lend an airborne autumn leaf at its rendered position and resume its flight from the antlers. */
            window.funnyWeather.flyingLeafNear = function (x,y,radius) {
                if (!layer || !active() || wind.speed < 10) return null;
                var now=performance.now();
                var item=details.find(function (d) {
                    if (d.airborneFrom===undefined || now<d.airborneFrom+300 || d.until-now<1900 || d.borrowed || d.kicked ||
                        (d.rest && now>=d.rest.from && now<d.rest.to)) return false;
                    var r=d.node.children[0].getBoundingClientRect();
                    return Math.hypot((r.left+r.right)/2-x,(r.top+r.bottom)/2-y)<=radius;
                });
                if (!item) return null;
                var node=item.node;
                item.borrowed=true;
                node.style.animation='none'; node.classList.add('funny-weather-snagged');
                function valid() { return !!layer && active() && item.borrowed && details.indexOf(item)>=0 && performance.now()<item.until; }
                function move(px,py) {
                    if (!valid()) return false;
                    node.style.left=(px-6)+'px'; node.style.top=(py-8)+'px'; return true;
                }
                move(x,y);
                return {valid:valid,move:move,release:function () {
                    if (!item.borrowed) return;
                    item.borrowed=false; item.kicked=true; node.classList.remove('funny-weather-snagged','funny-weather-resting');
                    var life=Math.min(1900,Math.max(0,item.until-performance.now()));
                    node.style.animation='';
                    node.style.animationDelay='0ms'; node.style.setProperty('--gust-duration',life+'ms');
                    node.style.setProperty('--travel',wind.x*(60+wind.speed*3)+'px'); node.style.setProperty('--lift',(wind.y*75+12)+'px');
                    node.classList.add('funny-weather-kicked'); item.until=performance.now()+life;
                }};
            };
            /** Resting leaves allow one paw kick or one boat ride without adding timers. */
            window.funnyWeather.leafNear = function (x, y) {
                if (!layer || !active()) return null;
                var now = performance.now(), item = details.filter(function (d) {
                    return d.rest && !d.borrowed && !d.kicked && now >= d.rest.from && now < d.rest.to && Math.hypot(d.rest.x - x, d.rest.y - y) < 170;
                })[0];
                if (!item) return null;
                var borrowed = false;
                function valid() { return !!layer && active() && details.indexOf(item) >= 0 && !item.kicked &&
                    (borrowed ? item.borrowed && performance.now() < item.until : !item.borrowed && performance.now() < item.rest.to); }
                return {x:item.rest.x,y:item.rest.y,valid:valid,reserve:function () {
                    if (borrowed || !valid() || item.until - performance.now() < 4500) return false;
                    borrowed = item.borrowed = true; item.node.classList.add('funny-weather-borrowed');
                    item.node.style.animation = 'none'; return true;
                },move:function (x, y) {
                    if (!borrowed || !valid()) return false;
                    item.node.style.left = (x - 24) + 'px'; item.node.style.top = (y - 8) + 'px'; return true;
                },flatten:function () {
                    if (borrowed && valid()) item.node.classList.add('funny-weather-grounded-leaf');
                },release:function () {
                    if (!borrowed) return;
                    borrowed = item.borrowed = false; item.kicked = true; item.node.remove();
                    if (details.indexOf(item) >= 0) details.splice(details.indexOf(item), 1);
                },kick:function () {
                    if (!valid() || item.borrowed) return false;
                    item.kicked = true; item.node.classList.remove('funny-weather-resting');
                    item.node.style.left = item.rest.x + 'px'; item.node.style.top = item.rest.y + 'px';
                    item.node.style.animationDelay = '0ms'; item.node.style.setProperty('--travel', wind.x * 200 + 'px');
                    item.node.style.setProperty('--lift', wind.y * 100 - 30 + 'px'); item.node.style.setProperty('--gust-duration', '1800ms');
                    item.node.classList.add('funny-weather-kicked'); item.until = performance.now() + 1800; return true;
                }};
            };
            window.funnyWeather.trace = trace;
            window.funnyWeather.trigger = start;
            window.funnyWeather.wind = function () { return active() ? wind : {x:0,y:0,speed:0}; };
            inputs.forEach(function (name) { document.addEventListener(name, activity, {passive: true, capture: true}); });
            document.addEventListener('pointerdown', unlock, true);
            document.addEventListener('keydown', unlock, true);
            document.addEventListener('visibilitychange', focusChanged);
            window.addEventListener('blur', focusChanged);
            window.addEventListener('focus', focusChanged);
            window.addEventListener('resize', focusChanged);
            window.addEventListener('pagehide', focusChanged);
            window.addEventListener('pageshow', focusChanged);
            window.addEventListener('beforeprint', function () { printing = true; stop(); });
            window.addEventListener('afterprint', function () { printing = false; focusChanged(); });
            if (scene && scene.onLayout) scene.onLayout(panelGust);
            if (scene) scene.subscribe(focusChanged);
            if (reduced.addEventListener) reduced.addEventListener('change', focusChanged);
            schedule();
        }
    };
}(window, document));
