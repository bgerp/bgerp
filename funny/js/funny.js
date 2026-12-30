(function (window, document) {
    'use strict';

    if (window.funnyEffects) return;
    var started = false;

    window.funnyEffects = {
        /** Weather may run independently of the character controller. */
        lightning: function () {},
        /** Starts one effects controller per page, using the resolved personal settings. */
        init: function (options) {
            var charactersEnabled = options.mode !== 'off' && options.frequency !== 'off';
            if (started || (!charactersEnabled && !window.funnyWeather) || window.top !== window.self) return;
            started = true;

            var scene = window.funnyScene;
            if (scene) scene.init(options);
            var area = scene && scene.area(), stage = scene ? scene.stage() : document.body;
            var content = area ? scene.content() : document;
            var recentCharacters = [], recentTricks = [], voices = [], sceneTurns = [];
            var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
            var trailKinds = {ghost:'mist',ghostgirl:'mist',ghostplay:'mist',casper:'mist',zombie:'dust',sleigh:'runners',elf:'boots',snowmaiden:'magic',deer:'hooves',pumpkin:'seeds',bat:'echo',spiderweb:'web',cat:'paws',blackcat:'paws',wolf:'paws',imp:'paws',witch:'magic',snowman:'snow',martenitsa:'thread',stork:'feather',bunny:'paws',chick:'bird',butterfly:'pollen',firefly:'glow',polarbear:'paws',penguin:'slide',mouse:'paws',squirrel:'paws',snail:'slime',robin:'bird',hedgehog:'paws'};
            var pursuitPartners = {polarbear:['penguin'],cat:['mouse','fly','spiders','butterfly'],blackcat:['mouse','fly','spiders','butterfly'],bunny:['butterfly'],imp:['butterfly','firefly'],stork:['mosquito'],ghost:['ghostgirl'],casper:['ghostgirl']};
            // Pairs with a shared scene in the rendered forecast. Both directions use the same weight.
            var forecastPairs = {
                snow:[['sleigh','penguin'],['sleigh','deer'],['sleigh','elf'],['deer','elf'],['deer','snowman'],['snowmaiden','snowman'],['cat','mouse']],
                rain:[['elf','imp'],['elf','bunny'],['elf','chick'],['wolf','cat'],['stork','chick']],
                fog:[['deer','sleigh'],['firefly','pumpkin'],['firefly','bunny'],['wolf','ghost']],
                sun:[['cat','stork'],['cat','fly'],['stork','frog']], moon:[['bat','mosquito'],['firefly','pumpkin']],
                wind:[['witch','muncher'],['elf','snowman']], cold:[['polarbear','penguin'],['robin','deer']]
            };
            var faceAnchors = {ghost:[60,44,1.1],ghostgirl:[60,45,1],ghostplay:[60,32,.85],casper:[63,31,.9],zombie:[61,34,1],sleigh:[33,29,.55],elf:[60,33,.8],snowmaiden:[60,29,.7],deer:[92,27,.5],pumpkin:[60,48,1.2],vampire:[60,31,.8],bat:[60,45,.6],spiderweb:[61,59,.45],spiders:[60,50,.5],cat:[50,41,.7],blackcat:[60,37,.75],witch:[62,39,.55],muncher:[60,34,.75],wolf:[60,30,.85],imp:[60,35,.9],snowman:[60,34,.7],martenitsa:[39,35,.5],stork:[85,19,.45],bunny:[60,47,.85],chick:[60,49,.8],butterfly:[60,34,.35],firefly:[60,32,.4],polarbear:[72,31,.85],penguin:[60,30,.6],mouse:[73,45,.5],snail:[92,23,.9],squirrel:[77,35,.55],robin:[79,38,.58],frog:[64,40,.64]};
            var ghostKinds = ['ghost', 'ghostgirl', 'ghostplay', 'casper'];
            var seasonalPool = [], christmasCharacters = ['sleigh', 'elf', 'snowmaiden', 'deer', 'snowman'];
            var coarsePointer = window.matchMedia('(hover: none) and (pointer: coarse)');
            var pointer = {x: window.innerWidth / 2, y: window.innerHeight / 2};
            var visitors = [], portals = [], marks = [], surfaceEffects = [], departures = [], frame = 0, timer = 0;
            var bursts = [], restorations = [], peeker = null, peeked = false, weather = '', weatherAt = -Infinity, wind = {x:0,y:0,speed:0};
            var themePause = null;
            var skyBottom = 0, curiousAboutPanel = area && area.aida;
            var stats = null, caughtLabel = null, escapedLabel = null, bestLabel = null, caughtCount = 0, escapedCount = 0, bestCount = 0;
            var gentle = options.strength === 'gentle';
            var IMP_LIMIT = 50, MAX_VISITOR_AGE = 180000;
            var labels = options.labels || {caught: 'Уцелени', escaped: 'Избягали'};
            var frequent = options.frequency === 'frequent';
            var minimumIdle = frequent ? 10000 : 60000;
            var appearedSinceActivity = false, lastAppearance = -Infinity, lastActivityPointer = null, lastKnock = -Infinity, lastHowl = -Infinity;
            var remaining = nextDelay();
            var audio = null, printing = false, focused = document.hasFocus();
            var idleSince = active() ? performance.now() : Infinity;
            var touchStart = null, lastTap = null, lastTouch = -Infinity, lastFrame = 0;
            var pointerSeen = false, pointerHeat = null, lastHeat = -Infinity;
            var counter = document.getElementById('nCntLink');
            var lastCount = counter ? parseInt(counter.textContent, 10) || 0 : null;
            var lastNotifyTime = null;
            var automatic = charactersEnabled && (options.trigger === 'random' || options.trigger === 'both');
            var notifications = charactersEnabled && (options.trigger === 'notification' || options.trigger === 'both');
            var soundEnabled = charactersEnabled && (options.sound === true || options.sound === 'yes' || options.sound === 'scary');

            function random(min, max) { return min + Math.random() * (max - min); }
            function clamp(value, min, max) { return Math.max(min, Math.min(max, value)); }

            /** Nearby actors take turns; distant groups may play independently without a global queue. */
            function sceneAvailable(v, now, shared) {
                sceneTurns = sceneTurns.filter(function (turn) { return now < turn.until + 2500; });
                return !sceneTurns.some(function (turn) {
                    return turn!==shared && turn.actors.some(function (actor) { return actor === v || Math.hypot(actor.x - v.x, actor.y - v.y) < 240; });
                });
            }

            /** A shared reservation covers companions as well as their leader until the same deadline. */
            function reserveScene(actors, now, duration) {
                var turn = {actors:actors,until:now + duration};
                sceneTurns.push(turn);
                return turn;
            }

            /** Interrupted scenes also leave a short quiet interval, without keeping any timers alive. */
            function releaseScene(turn) {
                if (turn) turn.until = Math.min(turn.until, performance.now());
            }

            /** Bound crowding by visible area, including manual groups and rain-born copies. */
            function visitorLimit() {
                return clamp(Math.floor((area ? area.width * area.height : window.innerWidth * window.innerHeight) / 40000 * (gentle ? 0.5 : 1) * (scene ? scene.quality() : 1)), 4, IMP_LIMIT);
            }

            /** Distance to a complete movement segment, including fast pointer sweeps. */
            function segmentDistance(x, y, fromX, fromY, toX, toY) {
                var dx = toX - fromX, dy = toY - fromY, length = dx * dx + dy * dy;
                var t = length ? clamp(((x - fromX) * dx + (y - fromY) * dy) / length, 0, 1) : 0;
                return Math.hypot(x - fromX - t * dx, y - fromY - t * dy);
            }

            function active() {
                return focused && document.visibilityState === 'visible' && document.hasFocus() &&
                    !(document.activeElement && document.activeElement.tagName === 'IFRAME') &&
                    !printing && !reducedMotion.matches && !(scene && scene.paused());
            }

            /** Reuse the page snapshot; the day interval matches the decorative sun's existing arc. */
            function climate() {
                var saved = options.forecast || {}, fresh = saved.expires > Date.now();
                var icon = fresh ? saved.icon || '' : '', hour = new Date().getHours();
                var sunny = weather ? weather.indexOf('sun') >= 0 : /^(clear|partly-cloudy|showers|snow-showers)-day$/.test(icon);
                return {sun:sunny && hour >= 6 && hour < 18,
                    rain:weather ? weather.indexOf('rain') >= 0 : /^(rain|showers|sleet|thunder)/.test(icon),
                    snow:weather ? weather.indexOf('snow') >= 0 : /^(snow|sleet)/.test(icon),
                    temperature:fresh && typeof saved.temperature === 'number' && Number.isFinite(saved.temperature) ? saved.temperature : null,
                    warm:fresh && typeof saved.temperature === 'number' && saved.temperature > 0};
            }

            /** Weather changes only our decorative traces, never the content underneath them. */
            function weatherTrace(node, material, lifetime) {
                var sky = climate(), effect = sky.snow && ['paws','blood','cloth','feather','fur','meal-remains'].indexOf(material) >= 0 ? 'cover' :
                    sky.rain && ['dust','crumbs','blood','paws'].indexOf(material) >= 0 ? 'wash' :
                    (material === 'puddle' || material === 'slime') && sky.sun && !sky.rain ? 'dry' : material === 'snow' && sky.warm ? 'thaw' : '';
                if (!effect) return lifetime;
                var duration = effect === 'wash' ? 6000 : effect === 'dry' ? 7000 : 12000;
                node.setAttribute('data-weathering', effect);
                node.style.setProperty('--funny-weathering-duration', Math.min(lifetime || duration, duration) + 'ms');
                if (lifetime && effect !== 'thaw' && effect !== 'cover') {
                    lifetime = Math.min(lifetime, duration);
                    node.style.animationDuration = lifetime + 'ms';
                }
                return lifetime;
            }

            /** Seasonal dates use the framework's Orthodox Easter calendar; manual choices ignore dates. */
            function characters() {
                if (options.mode === 'auto') {
                    var now = new Date(), pool = seasonalCharacters(now), forecast = options.forecast || {};
                    seasonalPool = pool.slice();
                    if (pool.indexOf('spiders') < 0) pool.push('spiders');
                    if (pool.indexOf('wolf') < 0) pool.push('wolf');
                    pool.push('mouse');
                    ['imp','muncher'].forEach(function (name) { if (pool.indexOf(name) < 0) pool.push(name); });
                    var month = now.getMonth() + 1, flySeason = month >= 4 && month <= 10, mosquitoSeason = month >= 6 && month <= 8;
                    // At most 2% of holiday groups can contain a present, including manual summons.
                    if ((month === 12 || (month === 1 && now.getDate() <= 7)) &&
                        !visitors.some(function (v) { return v.character === 'present'; }) && Math.random() < 0.02) {
                        pool.push('present'); seasonalPool.push('present');
                    }
                    var fresh = forecast.expires > now.getTime() && typeof forecast.temperature === 'number';
                    var warm = fresh && forecast.temperature > 10;
                    if (fresh && forecast.temperature>12 && frogPool()) pool.push('frog');
                    if (fresh && forecast.temperature <= 8) pool.push('robin');
                    if (fresh && forecast.temperature > 0 && /^(rain|showers|thunder)/.test(forecast.icon || '')) pool.push('snail');
                    if (month >= 9 && month <= 11 && pool.indexOf('squirrel') < 0) pool.push('squirrel', 'hedgehog');
                    if (fresh && forecast.temperature < 0) { pool.push('polarbear', 'penguin'); seasonalPool.push('polarbear', 'penguin'); }
                    // Gate rare out-of-season visitors before sampling, regardless of group size.
                    if (fresh && forecast.temperature > 9 && ['clear-day', 'partly-cloudy-day'].indexOf(forecast.icon) !== -1 &&
                        (flySeason || (warm && Math.random() < 0.1))) {
                        pool.push('fly');
                        if (flySeason) seasonalPool.push('fly');
                    }
                    if (mosquitoSeason || (warm && Math.random() < 0.1)) {
                        pool.push('mosquito');
                        if (mosquitoSeason) seasonalPool.push('mosquito');
                    }
                    // Occasional guests must stay rare even when every eligible character fits in a group.
                    return pool.filter(function (name) { return seasonalPool.indexOf(name) >= 0 || Math.random() < (name === 'imp' || name === 'muncher' ? 0.04 : 0.15); });
                }
                return (options.characters || []).filter(function (name, index, pool) {
                    return ['ghost', 'ghostgirl', 'ghostplay', 'casper', 'zombie', 'sleigh', 'elf', 'snowmaiden', 'deer', 'pumpkin', 'vampire', 'bat', 'spiderweb', 'spiders', 'cat', 'blackcat', 'witch', 'muncher', 'wolf', 'imp', 'snowman', 'martenitsa', 'stork', 'bunny', 'chick', 'butterfly', 'firefly', 'fly', 'mosquito', 'polarbear', 'penguin', 'mouse', 'snail', 'squirrel', 'robin', 'frog', 'hedgehog'].indexOf(name) !== -1 && pool.indexOf(name) === index;
                });
            }

            /** Keep holiday precedence while weather-dependent insects join the current season. */
            function seasonalCharacters(now) {
                var month = now.getMonth() + 1, day = now.getDate();
                if ((month === 10 && day >= 15) || (month === 11 && day <= 2)) return ['ghost', 'ghostgirl', 'ghostplay', 'casper', 'zombie', 'pumpkin', 'vampire', 'bat', 'spiderweb', 'spiders', 'blackcat', 'witch', 'muncher', 'imp'];
                if (month === 12 || (month === 1 && day <= 7)) return christmasCharacters.slice();
                if (month <= 2) return ['snowman', 'casper'];
                var easter = options.easterDates && options.easterDates[now.getFullYear()];
                if (easter) {
                    var today = Date.UTC(now.getFullYear(), month - 1, day);
                    var parts = easter.split('-');
                    var days = (today - Date.UTC(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]))) / 86400000;
                    if (days >= -14 && days <= 7) return ['bunny', 'chick', 'butterfly'];
                }
                if (month === 3) return ['martenitsa', 'stork'];
                if (month <= 5) return ['stork', 'butterfly', 'chick'];
                if (month <= 8) return ['butterfly', 'firefly'];
                return ['ghost', 'ghostgirl', 'ghostplay', 'casper', 'cat', 'squirrel', 'hedgehog'];
            }

            /** A partner nudges only the remaining draws; several matches never stack. */
            function companionWeight(name, group, pairs) {
                if (!group.length) return 1;
                if (pairs.some(function (pair) {
                    return pair[0]===name && group.indexOf(pair[1])>=0 || pair[1]===name && group.indexOf(pair[0])>=0;
                })) return 1.3;
                var compatible = group.some(function (other) {
                    return (pursuitPartners[name] || []).indexOf(other)>=0 || (pursuitPartners[other] || []).indexOf(name)>=0 ||
                        (name==='snail' && other==='zombie' || name==='zombie' && other==='snail');
                });
                return compatible ? 1.15 : 1;
            }

            /** The first draw keeps the seasonal or personal distribution; all draws are without replacement. */
            function chooseCharacter(pool, group, pairs) {
                var hour = new Date().getHours();
                var weights = pool.map(function (name) {
                    var affinity = companionWeight(name, group, pairs);
                    if (options.mode !== 'auto') return affinity;
                    var weight = seasonalPool.indexOf(name) >= 0 ? 6 : 1;
                    if (weight === 1 && (name === 'imp' || name === 'muncher')) weight *= 0.25;
                    if (name === 'frog') weight *= 0.15;
                    if (name === 'fly') weight *= hour >= 8 && hour < 18 ? 3 : 0.5;
                    if (name === 'mosquito') weight *= hour >= 18 && hour < 23 ? 3 : 1;
                    return weight * (recentCharacters.indexOf(name) >= 0 ? 0.3 : 1) * affinity;
                });
                var pick = Math.random() * weights.reduce(function (sum, weight) { return sum + weight; }, 0);
                for (var i = 0; i < pool.length - 1; i++) { pick -= weights[i]; if (pick < 0) break; }
                var chosen = pool.splice(i, 1)[0];
                if (options.mode === 'auto') { recentCharacters.push(chosen); if (recentCharacters.length > 3) recentCharacters.shift(); }
                return chosen;
            }

            /** Every group draws a fresh idle delay from the selected frequency. */
            function nextDelay() {
                return random(minimumIdle, frequent ? 24000 : 120000);
            }

            /** Counts focused idle time and keeps automatic appearances out of manual groups. */
            function schedule() {
                if (!automatic || timer || visitors.length || portals.length || peeker || pointerHeat || !active()) return;
                timer = window.setTimeout(function () {
                    timer = 0;
                    remaining = 1000;
                    if (appearedSinceActivity && performance.now() > 90000 && !peeked && Math.random() < 0.25 && showPeek()) return;
                    if (!summon('random')) schedule();
                }, remaining);
            }

            /** Editing also cancels visitors still waiting to come out of an open portal. */
            function activity(event) {
                if (!active()) return;
                if (event.type === 'pointermove') {
                    var unchanged = lastActivityPointer && lastActivityPointer.x === event.clientX && lastActivityPointer.y === event.clientY;
                    lastActivityPointer = {x: event.clientX, y: event.clientY};
                    if (unchanged) return;
                }
                if ((visitors.length || portals.length || peeker || pointerHeat) &&
                    /^(focusin|keydown|beforeinput|input|compositionstart|paste|cut|drop)$/.test(event.type) &&
                    event.target instanceof Element && event.target.closest('input,textarea,[role="textbox"],[contenteditable]:not([contenteditable="false"])')) {
                    clearVisitors();
                    stopSound();
                }
                idleSince = performance.now();
                if (!automatic) return;
                coolPointerHeat();
                appearedSinceActivity = false;
                remaining = nextDelay();
                window.clearTimeout(timer); timer = 0;
                schedule();
            }

            /** A rare idle lottery shares the normal scheduler; touch and unknown cursor positions never heat up. */
            function startPointerHeat() {
                var now = performance.now();
                if (!automatic || pointerHeat || !pointerSeen || !document.elementFromPoint || coarsePointer.matches || !active() ||
                    pointer.x < 0 || pointer.y < 0 || pointer.x >= window.innerWidth || pointer.y >= window.innerHeight ||
                    now - lastTouch < 10000 || now - lastHeat < 600000 || Math.random() >= 0.03) return;
                var node = document.createElement('div'); node.className = 'funny-pointer-heat'; node.setAttribute('aria-hidden', 'true');
                stage.appendChild(node);
                pointerHeat = {node:node,born:now,power:0,traceAt:0,steamAt:0,until:now+random(20000,30000),coolAt:0,coolingBonus:0,moveAt:now};
                lastHeat = now;
            }

            /** Movement starts one bounded cooldown; subsequent events cannot keep the cursor glowing. */
            function coolPointerHeat() {
                if (!pointerHeat || pointerHeat.coolAt) return;
                pointerHeat.coolAt = performance.now(); pointerHeat.coolDuration = random(15000,25000); pointerHeat.coolPower = pointerHeat.power;
                pointerHeat.node.setAttribute('data-cooling', 'true');
            }

            /** All decoration is disposable; application content, styles and hit testing stay intact. */
            function clearPointerHeat() {
                if (pointerHeat) {
                    pointerHeat.node.remove();
                    if (pointerHeat.soundGain && audio) {
                        if (scene) scene.fade(pointerHeat.soundGain.gain, audio.currentTime);
                        else { pointerHeat.soundGain.gain.cancelScheduledValues(audio.currentTime); pointerHeat.soundGain.gain.setValueAtTime(0, audio.currentTime); }
                    }
                }
                pointerHeat = null;
            }

            /** Sample only the visible hit surface, clipping each small scorch to its current rectangle. */
            function scorchPointer(power) {
                var offsets = gentle ? [[0,0]] : [[0,0],[-32,0],[32,0],[0,-32],[0,32]];
                offsets.forEach(function (offset) {
                    var x = pointer.x+offset[0], y = pointer.y+offset[1], el = document.elementFromPoint(x,y);
                    if (!el || el === document.body || (area && !content.contains(el)) || /^(HTML|IFRAME|CANVAS|VIDEO)$/.test(el.tagName) || el.closest('[aria-hidden="true"],.funny-controls,.funny-stats') ||
                        (el === document.activeElement && /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName)) || el.closest('[contenteditable]:not([contenteditable="false"])')) return;
                    var r = el.getBoundingClientRect();
                    if (r.width < 4 || r.height < 4) return;
                    var prior = marks.filter(function (mark) { return mark.contact && mark.contact.kind === 'scorch' && mark.target === el && Math.hypot(mark.contact.x-x,mark.contact.y-y) < 28; })[0];
                    if (prior) { prior.node.style.setProperty('--funny-burn', String(Math.max(prior.power, power))); prior.power = Math.max(prior.power, power); return; }
                    var scorches = marks.filter(function (mark) { return mark.contact && mark.contact.kind === 'scorch'; });
                    if (scorches.length >= (gentle ? 4 : 10)) removeMark(scorches[0]);
                    var node = document.createElement('div'), size = 88, half = size/2;
                    node.className = 'funny-heat-scorch'; node.style.left = x-half+'px'; node.style.top = y-half+'px';
                    node.style.clipPath = 'inset('+Math.max(0,r.top-y+half)+'px '+Math.max(0,x+half-r.right)+'px '+Math.max(0,y+half-r.bottom)+'px '+Math.max(0,r.left-x+half)+'px)';
                    node.style.setProperty('--funny-burn', String(power));
                    var mark = addMark(node, 10000, {kind:'scorch',x:x,y:y}); mark.target = el; mark.power = power;
                });
            }

            /** Heat and cooling use the existing RAF; rain and snow quench it and release a little steam. */
            function animatePointerHeat(now) {
                var heat = pointerHeat;
                if (!heat) return;
                if (now >= heat.until && !heat.coolAt) coolPointerHeat();
                var sky = climate(), wet = sky.rain || sky.snow;
                var cooling = heat.coolAt ? (now-heat.coolAt+heat.coolingBonus)/heat.coolDuration : 0;
                heat.power = heat.coolAt ? heat.coolPower * Math.max(0,1-cooling) : Math.min(1,(now-heat.born)/2200) * (sky.snow ? 0.5 : sky.rain ? 0.65 : 1);
                if (cooling >= 1) { clearPointerHeat(); schedule(); return; }
                heat.node.style.transform = 'translate('+pointer.x+'px,'+pointer.y+'px)';
                heat.node.style.setProperty('--funny-heat', heat.power.toFixed(3));
                heat.node.setAttribute('data-wet', sky.snow ? 'snow' : sky.rain ? 'rain' : '');
                // Leave room for the arrival cue; a rejected sound is never queued or retried.
                if (!heat.heatSound && heat.power > 0.15 && now-heat.born >= 1900) {
                    heat.heatSound = true; playSound('heat');
                }
                if (heat.power > 0.12 && now >= heat.traceAt) {
                    heat.traceAt = now + 250;
                    scorchPointer(heat.power);
                    if (window.funnyWeather && window.funnyWeather.heat) window.funnyWeather.heat(pointer.x,pointer.y,90,heat.power);
                }
                if (wet && heat.power > 0.15 && now >= heat.steamAt) {
                    heat.steamAt = now + 1000;
                    interactionEffect('heat-steam',pointer.x,pointer.y,[{x:pointer.x-12,y:pointer.y-30},{x:pointer.x+15,y:pointer.y-45}],1400);
                    if (!heat.hissSound && now-heat.born >= 4200) { heat.hissSound = true; playSound('heat-hiss'); }
                }
                if (heat.power <= 0.12) return;
                visitors.forEach(function (v) {
                    if (v.heatFlee || v.launched || v.leaving || v.character === 'present') return;
                    if (v.pursuit) { var other = v.pursuit.other; other.pursuit = null; encounterState(other,''); v.pursuit = null; }
                    interruptTrick(v); releaseThread(v); takeOff(v,now); v.fleeUntil = 0; v.fear = null;
                    v.heatFlee = true; v.node.setAttribute('data-heat-flee','true'); encounterState(v,'');
                    var distance = Math.hypot(v.x-pointer.x,v.y-pointer.y);
                    if (!heat.helped && v.character === 'snowmaiden' && distance >= 150 && distance <= 420 && sceneAvailable(v,now)) {
                        heat.helped = true; reserveScene([v],now,1200); coolPointerHeat(); heat.coolingBonus += heat.coolDuration * 0.24;
                        v.node.setAttribute('data-heat-help','true');
                        interactionEffect('cooling-throw',v.x,v.y,[{x:pointer.x-10,y:pointer.y},{x:pointer.x+9,y:pointer.y-9},{x:pointer.x,y:pointer.y+8}],1100);
                        interactionEffect('heat-steam',pointer.x,pointer.y,[{x:pointer.x,y:pointer.y-35}],1400);
                    }
                    if (v.character !== 'mouse') v.exiting = true;
                });
            }

            /** Silence scheduled foreground notes without closing the unlocked audio context. */
            function hushVoices() {
                voices.forEach(function (gain) {
                    if (!audio) return;
                    if (scene) scene.fade(gain.gain, audio.currentTime);
                    else { gain.gain.cancelScheduledValues(audio.currentTime); gain.gain.setValueAtTime(0, audio.currentTime); }
                });
                voices = [];
            }

            function stopSound() {
                voices = [];
                if (audio) {
                    // Closing discards scheduled notes; resuming a tab never replays old sound.
                    audio.close().catch(function () {});
                    audio = null;
                }
            }

            function unlockSound() {
                if (!soundEnabled || !active() || audio) return;
                var AudioContext = window.AudioContext || window.webkitAudioContext;
                if (!AudioContext) return;
                try {
                    audio = new AudioContext();
                    audio.resume().catch(function () {});
                } catch (error) { audio = null; }
            }

            /** Sharp attacks and short, inharmonic resonances suggest a fingertip tapping glass. */
            function playGlassKnock() {
                var now = audio.currentTime + 0.025;
                [0, 0.26].forEach(function (delay, index) {
                    [[640, 0.07, 0.038], [1510, 0.13, 0.022], [2630, 0.045, 0.013]].forEach(function (partial) {
                        var start = now + delay, end = start + partial[1];
                        var oscillator = audio.createOscillator(), gain = audio.createGain(); voices.push(gain);
                        gain.gain.value = 0;
                        oscillator.type = 'sine';
                        oscillator.frequency.setValueAtTime(partial[0] * (index ? 0.97 : 1), start);
                        gain.gain.setValueAtTime(0, start);
                        gain.gain.linearRampToValueAtTime(partial[2] * (gentle ? 0.5 : 1) * (index ? 0.9 : 1), start + 0.002);
                        gain.gain.exponentialRampToValueAtTime(0.0001, end);
                        oscillator.connect(gain);
                        gain.connect(audio.destination);
                        oscillator.start(start);
                        oscillator.stop(end);
                        oscillator.onended = function () { oscillator.disconnect(); gain.disconnect(); voices = voices.filter(function (item) { return item !== gain; }); };
                    });
                });
            }

            /** Uneven noise bursts suggest crumpling paper without a tonal beep or a sustained hiss. */
            function playPaperCrumple() {
                var duration = 0.55, start = audio.currentTime + 0.025;
                var buffer = audio.createBuffer(1, Math.ceil(audio.sampleRate * duration), audio.sampleRate);
                var data = buffer.getChannelData(0), envelope = 0, next = 0;
                var decay = Math.exp(-1 / (audio.sampleRate * 0.009));
                for (var i = 0; i < data.length; i++) {
                    if (i >= next) { envelope = random(0.35, 1); next = i + Math.floor(audio.sampleRate * random(0.012, 0.05)); }
                    data[i] = (Math.random() * 2 - 1) * envelope;
                    envelope *= decay;
                }
                var source = audio.createBufferSource(), filter = audio.createBiquadFilter(), gain = audio.createGain();
                source.buffer = buffer;
                filter.type = 'bandpass'; filter.frequency.value = 1800; filter.Q.value = 0.7;
                voices.push(gain); gain.gain.value = 0;
                gain.gain.setValueAtTime(0, start);
                gain.gain.linearRampToValueAtTime(gentle ? 0.0275 : 0.055, start + 0.025);
                gain.gain.setValueAtTime(gentle ? 0.0275 : 0.055, start + 0.32);
                gain.gain.linearRampToValueAtTime(0, start + duration);
                source.connect(filter); filter.connect(gain); gain.connect(audio.destination);
                source.start(start); source.stop(start + duration);
                source.onended = function () {
                    source.disconnect(); filter.disconnect(); gain.disconnect();
                    voices = voices.filter(function (item) { return item !== gain; });
                };
            }

            /** Filtered noise suggests warm crackling or cooling steam without a sustained hiss. */
            function playHeatSound(hiss) {
                var duration = hiss ? 0.8 : 0.65, start = audio.currentTime + 0.025;
                var buffer = audio.createBuffer(1, Math.ceil(audio.sampleRate*duration), audio.sampleRate), data = buffer.getChannelData(0);
                // A local noise stream does not consume thousands of character-lottery draws.
                var seed = Math.floor(Math.random()*2147483646)+1, low = 0;
                for (var i = 0; i < data.length; i++) {
                    seed = seed*16807%2147483647;
                    var white = (seed-1)/1073741823-1;
                    low = (low+white*0.12)/1.12;
                    data[i] = hiss ? white*0.65 : low*2.3*(0.65+0.35*Math.sin(i/audio.sampleRate*55));
                }
                var source = audio.createBufferSource(), filter = audio.createBiquadFilter(), gain = audio.createGain();
                source.buffer = buffer; filter.type = hiss ? 'bandpass' : 'lowpass'; filter.frequency.value = hiss ? 1800 : 800; filter.Q.value = 0.6;
                voices.push(gain); gain.gain.value = 0;
                if (pointerHeat) pointerHeat.soundGain = gain;
                gain.gain.setValueAtTime(0, start);
                gain.gain.linearRampToValueAtTime((gentle ? 0.5 : 1)*(hiss ? 0.028 : 0.035), start+(hiss ? 0.015 : 0.04));
                gain.gain.exponentialRampToValueAtTime(0.0001, start+duration);
                source.connect(filter); filter.connect(gain); gain.connect(audio.destination);
                source.start(start); source.stop(start+duration);
                source.onended = function () {
                    source.disconnect(); filter.disconnect(); gain.disconnect();
                    voices = voices.filter(function (item) { return item !== gain; });
                    if (pointerHeat && pointerHeat.soundGain === gain) pointerHeat.soundGain = null;
                };
            }

            /** Plays one short character cue; the caller suppresses notification and group duplicates. */
            function playSound(character) {
                if (!soundEnabled || !active() || !audio || audio.state !== 'running') return;
                if (scene && !scene.cue(character === 'knock' ? 3 : /^(pop|munch|startle)$/.test(character) ? 2 : 1, 1000, hushVoices, character)) return;
                if (character === 'knock') { playGlassKnock(); return; }
                if (character === 'paper') { playPaperCrumple(); return; }
                if (character === 'heat' || character === 'heat-hiss') { playHeatSound(character === 'heat-hiss'); return; }
                var sounds = {
                    ghost: {notes: [330], duration: 0.75, spacing: 0, pitch: 0.55, wave: 'triangle', vibrato: true},
                    casper: {notes: [660, 880], duration: 0.22, spacing: 0.18, pitch: 1.15, wave: 'sine'},
                    ghostgirl: {notes: [784, 1047], duration: 0.2, spacing: 0.16, pitch: 1.25, wave: 'sine'},
                    ghostplay: {notes: [880, 1175, 1397, 1175], duration: 0.1, spacing: 0.11, pitch: 1.3, wave: 'triangle', volume: 0.65},
                    zombie: {notes: [110, 80], duration: 0.28, spacing: 0.23, pitch: 0.6, wave: 'sawtooth', low: true},
                    sleigh: {notes: [135, 125, 115], duration: 0.20, spacing: 0.25, pitch: 0.7, wave: 'sawtooth', voice: true},
                    elf: {notes: [784, 988, 784], duration: 0.13, spacing: 0.14, pitch: 1.08, wave: 'triangle'},
                    snowmaiden: {notes: [1047, 1319, 1568], duration: 0.14, spacing: 0.15, pitch: 1.1, wave: 'sine', volume: 0.75},
                    deer: {notes: [180, 240, 180, 240], duration: 0.09, spacing: 0.13, pitch: 0.35, wave: 'triangle'},
                    pumpkin: {notes: [220, 165], duration: 0.24, spacing: 0.25, pitch: 0.5, wave: 'triangle'},
                    vampire: {notes: [155, 130], duration: 0.3, spacing: 0.24, pitch: 0.65, wave: 'sawtooth', voice: true},
                    bat: {notes: [1300, 1000, 1500], duration: 0.08, spacing: 0.12, pitch: 0.5, wave: 'sine', volume: 0.55},
                    spiderweb: {notes: [392, 370, 349], duration: 0.17, spacing: 0.17, pitch: 0.8, wave: 'triangle'},
                    spiders: {notes: [523, 494, 523, 494, 523], duration: 0.06, spacing: 0.07, pitch: 1.1, wave: 'triangle', volume: 0.55},
                    cat: {notes: [620, 860], duration: 0.24, spacing: 0.17, pitch: 0.7, wave: 'sawtooth', voice: true},
                    blackcat: {notes: [520, 740], duration: 0.28, spacing: 0.2, pitch: 0.65, wave: 'sawtooth', voice: true},
                    witch: {notes: [700, 880, 700, 880, 1047], duration: 0.09, spacing: 0.1, pitch: 1.2, wave: 'triangle', vibrato: true, volume: 0.65},
                    muncher: {notes: [196, 262, 196], duration: 0.16, spacing: 0.15, pitch: 0.8, wave: 'square', low: true},
                    munch: {notes: [150, 120, 150], duration: 0.06, spacing: 0.08, pitch: 0.5, wave: 'square', low: true},
                    howl: {notes:[220,290],duration:0.5,spacing:0.35,pitch:0.8,wave:'sine',volume:0.35,vibrato:true,voice:true},
                    wolf: {notes: [220, 330, 294], duration: 0.34, spacing: 0.3, pitch: 0.6, wave: 'sawtooth', voice: true, vibrato: true},
                    startle: {notes: [740, 440], duration: 0.1, spacing: 0.08, pitch: 0.6, wave: 'sine', volume: 0.35},
                    hiccup: {notes: [180], duration: 0.16, spacing: 0, pitch: 1.8, wave: 'triangle', volume: 0.35},
                    imp: {notes: [988, 1175, 1319, 1175], duration: 0.07, spacing: 0.08, pitch: 1.2, wave: 'triangle'},
                    present: {notes: [1319, 1568, 2093], duration: 0.12, spacing: 0.13, pitch: 1, wave: 'sine', volume: 0.6},
                    burp: {notes: [120, 95], duration: 0.3, spacing: 0.22, pitch: 0.6, wave: 'sawtooth', low: true},
                    snowman: {notes: [523, 784], duration: 0.26, spacing: 0.22, pitch: 1, wave: 'sine'},
                    martenitsa: {notes: [587, 740, 880], duration: 0.16, spacing: 0.15, pitch: 1, wave: 'triangle'},
                    stork: {notes: [420, 360, 420], duration: 0.06, spacing: 0.11, pitch: 0.3, wave: 'triangle'},
                    bunny: {notes: [330, 660], duration: 0.15, spacing: 0.19, pitch: 1.8, wave: 'sine'},
                    chick: {notes: [1500, 1800], duration: 0.09, spacing: 0.14, pitch: 1.2, wave: 'sine', volume: 0.55},
                    butterfly: {notes: [880, 1175, 1568], duration: 0.12, spacing: 0.13, pitch: 1.02, wave: 'sine'},
                    firefly: {notes: [1047, 1568], duration: 0.3, spacing: 0.27, pitch: 0.98, wave: 'sine'},
                    fly: {notes: [185], duration: 0.55, spacing: 0, pitch: 1.15, wave: 'sawtooth', vibrato: true, low: true, volume: 0.3},
                    mosquito: {notes: [620], duration: 0.65, spacing: 0, pitch: 0.85, wave: 'sine', vibrato: true, volume: 0.25},
                    polarbear: {notes: [145, 110], duration: 0.22, spacing: 0.25, pitch: 0.8, wave: 'triangle'},
                    frog: {notes:[340,265],duration:.09,spacing:.105,pitch:.60,wave:'triangle',volume:.30},
                    'silk-pluck': {notes:[650],duration:.09,spacing:0,pitch:.52,wave:'sine',volume:.23},
                    'paw-drop': {notes:[720],duration:.075,spacing:0,pitch:.43,wave:'sine',volume:.22},
                    'wood-tap': {notes:[405],duration:.075,spacing:0,pitch:.35,wave:'triangle',volume:.33},
                    robin: {notes:[1640,2020],duration:0.075,spacing:0.10,pitch:1.12,wave:'sine',volume:0.3},
                    snail: {notes:[440,550],duration:0.1,spacing:0.14,pitch:0.9,wave:'sine',volume:0.25},
                    squirrel: {notes:[1100,1350,1050],duration:0.055,spacing:0.09,pitch:0.85,wave:'sine',volume:0.35},
                    mouse: {notes: [1250, 1550], duration: 0.07, spacing: 0.11, pitch: 0.85, wave: 'sine', volume: 0.4},
                    penguin: {notes: [740, 520], duration: 0.10, spacing: 0.15, pitch: 1.1, wave: 'sine'},
                    sneeze: {notes: [210, 480], duration: 0.16, spacing: 0.14, pitch: 0.32, wave: 'triangle', voice: true, volume: 0.35},
                    'static-click': {notes:[1300],duration:0.044,spacing:0,pitch:0.32,wave:'triangle',volume:0.27},
                    'sleigh-bell': {notes:[1568,2093],duration:0.15,spacing:0.105,pitch:0.99,wave:'sine',volume:0.32},
                    'ice-chime': {notes:[988,740], duration:0.17, spacing:0.35, pitch:1, wave:'sine', volume:0.38},
                    pop: {notes: [380], duration: 0.09, spacing: 0, pitch: 0.25, wave: 'triangle'}
                };
                var sound = sounds[character];
                if (options.sound === 'scary' && character !== 'pop' && character !== 'ice-chime' && character !== 'static-click' && character !== 'sleigh-bell' && character !== 'wood-tap' && character !== 'silk-pluck' && character !== 'paw-drop') {
                    sound = Object.assign({}, sound, {notes: sound.notes.map(function (note) { return note * 0.65; }),
                        wave: 'sawtooth', pitch: 0.35, vibrato: true, low: true, voice: false});
                }
                var chimeGains = character === 'ice-chime' ? [] : null;
                sound.notes.forEach(function (frequency, index) {
                    var start = audio.currentTime + 0.025 + index * sound.spacing;
                    var duration = sound.duration;
                    var oscillator = audio.createOscillator(), gain = audio.createGain(); voices.push(gain);
                    if (chimeGains) chimeGains.push(gain);
                    gain.gain.value = 0;
                    oscillator.type = sound.wave;
                    oscillator.frequency.setValueAtTime(frequency, start);
                    oscillator.frequency.exponentialRampToValueAtTime(frequency * sound.pitch, start + duration);
                    gain.gain.setValueAtTime(0, start);
                    gain.gain.linearRampToValueAtTime((gentle ? 0.033 : 0.065) * (sound.volume || 1), start + 0.025);
                    gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);
                    var extraNodes = [];
                    if (sound.voice || sound.low) {
                        // Two vowel formants give Santa a short synthesized "ho-ho-ho".
                        (sound.voice ? [500, 900] : [450]).forEach(function (frequency) {
                            var filter = audio.createBiquadFilter();
                            filter.type = sound.voice ? 'bandpass' : 'lowpass';
                            filter.frequency.value = frequency;
                            filter.Q.value = sound.voice ? 3 : 0.7;
                            oscillator.connect(filter);
                            filter.connect(gain);
                            extraNodes.push(filter);
                        });
                    } else oscillator.connect(gain);
                    var vibrato = null;
                    if (sound.vibrato) {
                        vibrato = audio.createOscillator();
                        var depth = audio.createGain();
                        vibrato.frequency.value = 6;
                        depth.gain.value = 22;
                        vibrato.connect(depth);
                        depth.connect(oscillator.frequency);
                        vibrato.start(start);
                        vibrato.stop(start + duration);
                        extraNodes.push(vibrato, depth);
                    }
                    gain.connect(audio.destination);
                    oscillator.start(start);
                    oscillator.stop(start + duration);
                    oscillator.onended = function () {
                        oscillator.disconnect();
                        gain.disconnect(); voices = voices.filter(function (item) { return item !== gain; });
                        extraNodes.forEach(function (node) { node.disconnect(); });
                    };
                });
                if (chimeGains) return function () { chimeGains.forEach(function (gain) { gain.disconnect(); }); };
            }

            /** A group opens its portal before the weather starts drawing the same scene. */
            function readSkyBottom(upcoming) {
                var api = window.funnyWeather;
                return (api && api.skyBottom ? api.skyBottom(upcoming) : 0) || (area ? area.top : 0);
            }

            /** Centre height that clears the sky, including the sprite's bob and any raised umbrella. */
            function minimumY(height, outfit) {
                return skyBottom ? skyBottom + height * (outfit === 'umbrella' ? 0.95 : 0.5) + 6 : 0;
            }

            /** Ignore targets covered by the fixed header or either side panel. */
            function outsideWorkspace(x, y, margin) {
                return area && (x < area.left + margin || x > area.right - margin || y < area.top);
            }

            /** Finds a destination near the pointer, proportional to the viewport and apart from other visitors. */
            function safePosition(width, height, origin, outfit) {
                var marginX = width / 2 + 20, marginY = height / 2 + 20;
                var top = Math.max(marginY, minimumY(height, outfit));
                var left = area ? area.left : 0, right = area ? area.right : window.innerWidth;
                if (right-left < width + 80 || window.innerHeight < height + 100 || top > window.innerHeight - marginY) return null;
                var size = area ? Math.min(area.width,area.height) : Math.min(window.innerWidth, window.innerHeight);
                var best = null, bestGap = -1;
                // A nearby ring scales with the viewport; never push the visitor to a far corner.
                for (var i = 0; i < 24; i++) {
                    var angle = random(0, Math.PI * 2), radius = origin ? random(size * 0.07, size * 0.14) : random(size * 0.23, size * 0.34);
                    var center = origin || pointer;
                    var x = clamp(center.x + Math.cos(angle) * radius, left + marginX, right - marginX);
                    var y = clamp(center.y + Math.sin(angle) * radius, top, window.innerHeight - marginY);
                    var distance = Math.hypot(x - pointer.x, y - pointer.y);
                    if (distance < Math.max(width, size * 0.20)) continue;
                    var gap = visitors.reduce(function (min, v) {
                        return Math.min(min, Math.hypot(x - v.destination.x, y - v.destination.y));
                    }, Infinity);
                    if (gap > width + 24) return {x: x, y: y};
                    if (gap > bestGap) { best = {x: x, y: y}; bestGap = gap; }
                }
                return best;
            }

            /** First-catch focused-session score with a separate per-user browser record. */
            function updateStats() {
                if (!active()) return;
                var previousBest = bestCount;
                // Storage is local to this origin, application and user; blocked/quota-full storage is optional.
                if (options.scoreKey) {
                    try {
                        var stored = Number(window.localStorage.getItem(options.scoreKey));
                        if (!Number.isSafeInteger(stored) || stored < 0) stored = 0;
                        previousBest = Math.max(previousBest, stored);
                        if (caughtCount > stored) window.localStorage.setItem(options.scoreKey, String(caughtCount));
                    } catch (ignore) {}
                }
                bestCount = Math.max(previousBest, caughtCount);
                if (scene && scene.score(caughtCount, escapedCount, bestCount, caughtCount > previousBest)) return;
                if (!stats) {
                    stats = document.createElement('div');
                    stats.className = 'funny-stats';
                    caughtLabel = document.createElement('span');
                    caughtLabel.className = 'funny-stats-caught';
                    escapedLabel = document.createElement('span');
                    escapedLabel.className = 'funny-stats-escaped';
                    bestLabel = document.createElement('span');
                    bestLabel.className = 'funny-stats-best';
                    stats.appendChild(caughtLabel);
                    stats.appendChild(escapedLabel);
                    stats.appendChild(bestLabel);
                    document.body.appendChild(stats);
                }
                caughtLabel.textContent = labels.caught + ': ' + caughtCount;
                escapedLabel.textContent = labels.escaped + ': ' + escapedCount;
                bestLabel.textContent = (labels.best || 'Рекорд') + ': ' + bestCount;
            }

            /** Leaving the active tab ends this score, while the personal record survives. */
            function resetStats() {
                if (scene) scene.score(0);
                if (stats) stats.remove();
                stats = caughtLabel = escapedLabel = bestLabel = null;
                caughtCount = escapedCount = 0;
            }

            function removeVisitor(v, escaped, depart) {
                if (v.lightUntil) clearLight(v);
                if (v.tag && v.tag.owner) endWeatherAct(v.tag.owner);
                endWeatherAct(v);
                if (v.staticUntil) { v.staticUntil = 0; v.node.setAttribute('data-static',''); }
                endPair(v);
                marks.forEach(function (mark) { if (mark.reflectionActor === v && mark.reflection) { mark.reflection.remove(); mark.reflection = null; } });
                restoreEaten(v,escaped);
                releaseSeeds(v);
                releaseThread(v);
                if (escaped && active() && caughtCount > 0) { escapedCount++; updateStats(); }
                if (depart && !v.leaving) departVisitor(v);
                else v.node.remove();
                visitors.splice(visitors.indexOf(v), 1);
                if (area && v.character === 'wolf') scene.wolf(visitors.some(function (other) { return other.character === 'wolf'; }));
                if (!visitors.length) {
                    remaining = nextDelay();
                    schedule();
                }
            }

            /** Ordinary groups and presents share portal cleanup, including delayed arrivals. */
            function createPortal(origin, present) {
                var node = document.createElement('div');
                node.className = present ? 'funny-present-open' : 'funny-portal';
                node.setAttribute('aria-hidden', 'true');
                node.style.left = (present ? present.x - present.width / 2 : origin.x) + 'px';
                node.style.top = (present ? present.y - present.height / 2 : origin.y) + 'px';
                if (present) {
                    node.style.width = present.width + 'px'; node.style.height = present.height + 'px';
                    node.appendChild(sprite('present-open'));
                    var lid = sprite('present-lid'); lid.setAttribute('class', 'funny-present-lid'); node.appendChild(lid);
                }
                stage.appendChild(node);
                var portal = {node:node,timers:[],gift:present && {x:origin.x,y:present.y+present.height*.35}};
                portals.push(portal);
                return portal;
            }

            /** Keep the opening through the last arrival and allow its closing animation to finish. */
            function closePortal(portal, delay, duration, sound) {
                var closingAt = performance.now() + delay + 350;
                portal.timers.push(window.setTimeout(function () {
                    portal.node.classList.add('funny-portal-closing');
                    if (sound && performance.now() - closingAt < 500) playSound(sound);
                }, delay + 350));
                portal.timers.push(window.setTimeout(function () {
                    if (portal.gift && active() && performance.now()-closingAt < duration+500) {
                        winterMark('gift-ribbon',portal.gift.x,portal.gift.y,10500);
                    }
                    removePortal(portal);
                }, delay + 350 + (duration || 200)));
            }

            /** Cancels delayed launches as well as their portal, so they cannot reappear after blur. */
            function removePortal(portal) {
                portal.timers.forEach(function (id) { window.clearTimeout(id); });
                portal.node.remove();
                portals.splice(portals.indexOf(portal), 1);
                schedule();
            }

            function clearVisitors(depart) {
                clearPointerHeat();
                window.cancelAnimationFrame(frame);
                frame = 0;
                departures.slice().forEach(clearDeparture);
                if (!active()) restorations.slice().forEach(finishRestore);
                removePeek();
                bursts.slice().forEach(removeBurst);
                marks.slice().forEach(removeMark);
                surfaceEffects.slice().forEach(clearSurface);
                portals.slice().forEach(removePortal);
                visitors.slice().forEach(function (v) { removeVisitor(v, false, depart === true); });
                sceneTurns = [];
            }

            function clearDeparture(departure) {
                window.clearTimeout(departure.timer); departure.node.remove();
                departures.splice(departures.indexOf(departure), 1);
            }

            /** A visible blur gets a brief CSS exit, with no live visitor, sound, score or background RAF. */
            function departVisitor(v) {
                if (departures.length >= 16) clearDeparture(departures[0]);
                var dx = v.x - pointer.x, dy = v.y - pointer.y;
                if (!dx && !dy) dy = -1;
                var tx = dx ? ((dx > 0 ? window.innerWidth + v.width : -v.width) - v.x) / dx : Infinity;
                var ty = dy ? ((dy > 0 ? window.innerHeight + v.height : -v.height) - v.y) / dy : Infinity;
                var distance = Math.min(tx, ty);
                v.node.classList.remove('funny-visitor');
                v.node.classList.add('funny-departing');
                v.node.style.transform = 'translate(' + (v.x + dx * distance - v.width / 2) + 'px,' + (v.y + dy * distance - v.height / 2) + 'px)';
                var departure = {node:v.node,timer:window.setTimeout(function () { clearDeparture(departure); }, 450)};
                departures.push(departure);
            }

            /** Count all active gremlins, including copies and visitors still leaving their portal. */
            function impCount() {
                return visitors.filter(function (v) { return v.character === 'imp' && !v.leaving; }).length;
            }

            /** Clicks and rain share the cap, notification silence and the original family's deadline. */
            function multiplyImp(imp, now, rain, quiet) {
                if (impCount() >= IMP_LIMIT || now >= imp.deadline - 2000) return false;
                if (!show('copy', true, 'imp', {x:imp.x,y:imp.y,silent:imp.silent,deadline:imp.deadline,rain:rain})) return false;
                imp.splitAfter = visitors[visitors.length - 1].splitAfter = now + 400;
                imp.rainSplitAfter = now + random(12000, 18000);
                burst(imp, rain ? 'bubble' : 'star');
                if (!quiet && !imp.silent) playSound('imp');
                return true;
            }

            /** Only deliberate blank-space clicks/taps split; controls and scroll gestures stay untouched. */
            function splitImp(event) {
                if (!active() || event.button !== 0 || event.ctrlKey || event.altKey || event.metaKey || event.shiftKey || !isBlank(event.target)) return false;
                var now = performance.now();
                var imp = visitors.filter(function (v) {
                    return v.character === 'imp' && !v.leaving && !v.exiting && !v.launched && now - v.born < v.lifetime && now >= (v.splitAfter || 0) &&
                        Math.hypot(v.x - event.clientX, v.y - event.clientY) < v.width / 2 + 10;
                })[0];
                if (!imp) return false;
                if (impCount() >= IMP_LIMIT) catchVisitor(imp, true);
                else multiplyImp(imp, now);
                return true;
            }

            /** Double-click coordinate hits leave underlying controls, text and touch scrolling untouched. */
            function openPresent(event) {
                if (!active() || event.button !== 0 || event.ctrlKey || event.altKey || event.metaKey || event.shiftKey || !isBlank(event.target)) return false;
                var now = performance.now();
                var present = visitors.filter(function (v) {
                    return v.character === 'present' && !v.launched && !v.leaving &&
                        Math.abs(v.x - event.clientX) <= v.width / 2 && Math.abs(v.y - event.clientY) <= v.height / 2;
                })[0];
                if (!present) return false;
                var origin = {x:present.x,y:present.y - present.height * 0.06,silent:present.silent,deadline:now + MAX_VISITOR_AGE};
                burst(present);
                removeVisitor(present, false);
                var count = Math.min(visitorLimit() - visitors.length, gentle ? Math.floor(random(3, 6)) : Math.floor(random(10, 17)));
                var holiday = christmasCharacters.slice(), delay = 350, portal = createPortal(origin, present);
                for (var i = 0; i < count; i++) {
                    // Alternate holiday guests with gremlins; every group with room for two is mixed.
                    var character = i % 3 === 1 ? holiday.splice(Math.floor(random(0, holiday.length)), 1)[0] : 'imp';
                    if (!holiday.length) holiday = christmasCharacters.slice();
                    if (i) delay += random(650, 900);
                    (function (selected, due) {
                        portal.timers.push(window.setTimeout(function () {
                            // Skip stale arrivals after a stalled tab instead of replaying the queue at once.
                            if (performance.now() - due < 500) show('present', true, selected, origin);
                        }, delay));
                    }(character, now + delay));
                }
                // The final visitor needs its full launch animation before the empty box collapses.
                closePortal(portal, delay + 650, 1000, present.silent ? null : 'paper');
                if (!present.silent) playSound('present');
                return true;
            }

            function catchVisitor(v, force) {
                if (!active() || v.leaving || (v.weatherAct && v.weatherAct.step === 'avatar-peek')) return;
                // Gremlins and presents need an explicit click; hovering must not undo the last split.
                if ((v.character === 'imp' || v.character === 'present') && !force) return;
                v.leaving = performance.now();
                if (v.heatFlee) v.node.setAttribute('data-heat-flee', '');
                releaseThread(v);
                caughtCount++;
                updateStats();
                if (v.insect || v.feeds) {
                    v.perch = null;
                    v.node.setAttribute('data-perched', '');
                    v.node.setAttribute('data-insect', '');
                    while (v.node.firstChild) v.node.firstChild.remove();
                    v.accessory = null;
                    if (v.feeds && v.blood > 0) {
                        var blood = sprite('blood-splat'); blood.setAttribute('class', 'funny-insect-blood');
                        v.node.style.setProperty('--funny-blood-scale', String(0.25 + v.blood * 0.85));
                        v.node.style.setProperty('--funny-blood-opacity', String(0.3 + v.blood * 0.5));
                        v.node.appendChild(blood);
                    }
                    v.node.appendChild(sprite(v.character + '-splat'));
                    v.node.classList.add('funny-squashed');
                    v.splatDuration = random(2200, 3500);
                    if (!v.silent) playSound('pop');
                    return;
                }
                if (v.character === 'snowman') {
                    // Keep the current bob position while the body sinks into its puddle.
                    v.y += Math.sin((v.leaving - v.born) / 380) * 3;
                    v.node.classList.add('funny-melting');
                    v.splatDuration = 1400;
                    var puddle = document.createElement('div'); puddle.className = 'funny-melt-puddle';
                    puddle.style.left = v.x + 'px'; puddle.style.top = (v.y + v.height * 0.4) + 'px';
                    puddle.style.setProperty('--funny-track-opacity', gentle ? '0.35' : '0.6');
                    addMark(puddle, 12000, {kind:'puddle',x:v.x,y:v.y + v.height * 0.4});
                    if (!v.silent) playSound('pop');
                    return;
                }
                v.node.classList.add('funny-leaving');
                burst(v);
                if (!v.silent) playSound('pop');
            }

            /** Uses the same sprite sheet for characters and their small weather accessories. */
            function sprite(name) {
                var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                var use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
                svg.setAttribute('viewBox', '0 0 120 100');
                use.setAttribute('href', options.spriteUrl + '#' + name);
                svg.appendChild(use);
                return svg;
            }

            /** Accessories use the same hourly snapshot as the page's weather effects. */
            function dress(v) {
                if (v.insect || v.leaving || v.character === 'hedgehog' || v.character === 'present') return;
                var kind = weather.indexOf('rain') !== -1 ? 'umbrella' : /snow|cold|wind/.test(weather) ? 'scarf' : weather.indexOf('sun') !== -1 ? 'glasses' : '';
                if ((/rain|fog/.test(weather) && v.outfit === 'glasses' && !v.glassesWiped) || /sun/.test(weather) && /rain/.test(weather) && !v.glassesWiped) kind = 'glasses';
                if (v.sunHide) kind = '';
                if (v.outfit === kind) return;
                if (v.accessory) { v.accessory.remove(); v.accessory = null; }
                v.outfit = kind;
                v.node.setAttribute('data-weather', kind);
                if (!kind) return;
                var accessory = sprite('accessory-' + kind);
                accessory.setAttribute('class', 'funny-accessory');
                if (kind !== 'umbrella') {
                    // Face centers are in the sprite's 120 x 100 coordinate space.
                    var face = faceAnchors[v.character];
                    // The round monster's neck is below its wide mouth, rather than just below its eyes.
                    if (v.character === 'muncher') face = kind === 'scarf' ? [60,64,.65] : [60,31,1.1];
                    if (v.character === 'snail' && kind === 'scarf') face = [90,48,.55];
                    if (v.character === 'blackcat' && kind === 'glasses') face = [60,33,.75];
                    accessory.firstChild.setAttribute('transform', 'translate(' + face[0] + ' ' + face[1] + ') scale(' + face[2] + ') translate(-60 -32)');
                }
                v.node.appendChild(accessory);
                v.accessory = accessory;
            }

            /** Remember completed tricks locally, without changing notification or seasonal eligibility. */
            function rememberTrick(v) {
                v.trickDone = true; recentTricks.push(v.character);
                if (recentTricks.length > 3) recentTricks.shift();
            }

            /** Shared props reserve two free actors; neither participant can prolong the other's lifetime. */
            function startPairOrLeaf(v, now) {
                if (v.weatherAct || v.perch || v.pair || v.fear || v.pursuit || !sceneAvailable(v, now)) return false;
                var sky = climate(), kind = v.character === 'elf' && sky.rain ? 'share' : v.character === 'snowmaiden' && sky.snow ? 'snowball' : '';
                if (kind) {
                    var other = visitors.filter(function (actor) {
                        return (kind === 'share' ? ['bunny','chick'].indexOf(actor.character) >= 0 : actor.character === 'snowman') &&
                            !actor.weatherAct && !actor.pair && !actor.trickDone && !actor.pursuit && !actor.fear && !actor.perch && !actor.reactionUntil &&
                            availableForEncounter(actor, now) && sceneAvailable(actor, now) && Math.hypot(actor.x - v.x, actor.y - v.y) < 210 &&
                            segmentDistance(pointer.x, pointer.y, v.x, v.y, actor.x, actor.y) > 120;
                    })[0];
                    if (!other) return false;
                    var pair = {host:v,guest:other,kind:kind,born:now,until:now + (kind === 'share' ? 4500 : 2100)};
                    pair.turn = reserveScene([v, other], now, pair.until - now);
                    v.pair = other.pair = pair; other.trickDone = true;
                    v.node.setAttribute('data-pair', kind); other.node.setAttribute('data-pair', kind === 'share' ? 'guest' : 'snowball');
                    if (kind === 'snowball') {
                        pair.duck = Math.random() < 0.5;
                        interactionEffect('snowball', v.x, v.y, [{x:other.x,y:other.y}], 850);
                        react(v, 'throw', now);
                    }
                    return true;
                }
                if ((v.character === 'cat' || v.character === 'blackcat') && window.funnyWeather && window.funnyWeather.leafNear) {
                    var leaf = window.funnyWeather.leafNear(v.x, v.y);
                    if (leaf && segmentDistance(pointer.x, pointer.y, v.x, v.y, leaf.x, leaf.y) > 120) {
                        v.leaf = leaf; v.leafUntil = now + 2600; v.leafTurn = reserveScene([v], now, 2600); v.node.setAttribute('data-leaf-play', 'stalking'); return true;
                    }
                }
                return false;
            }

            function pairActive(pair, now) {
                return now < pair.until && [pair.host, pair.guest].every(function (actor) { return availableForEncounter(actor, now) && !actor.pursuit && !actor.fear; }) && (pair.kind === 'share' ? climate().rain : climate().snow);
            }

            function endPair(v) {
                var pair = v.pair;
                if (!pair) return;
                releaseScene(pair.turn);
                [pair.host, pair.guest].forEach(function (actor) { actor.pair = null; actor.node.setAttribute('data-pair', ''); });
            }

            /** Companions share a short walk; snowball partners stay still until the single throw lands. */
            function pairMotion(v, now, delta) {
                var pair = v.pair, a = pair.host, b = pair.guest;
                if (!pairActive(pair, now)) { endPair(v); return false; }
                if (pair.kind === 'share') {
                    var x = v === a ? v.x + (wind.x < 0 ? -1 : 1) * 25 * delta : a.x + (a.width + b.width) * 0.34;
                    var y = v === a ? v.y : a.y + (a.height - b.height) / 2;
                    var dx = x - v.x, dy = y - v.y, distance = Math.hypot(dx, dy) || 1, step = Math.min(distance, 95 * delta);
                    if (segmentDistance(pointer.x, pointer.y, v.x, v.y, x, y) > 120) { v.x += dx / distance * step; v.y += dy / distance * step; }
                } else if (!pair.landed && now - pair.born >= 750) {
                    pair.landed = true; react(b, pair.duck ? 'duck' : 'thanks', now);
                    interactionEffect('snow-shower', b.x, b.y, [{x:b.x - 15,y:b.y + 24},{x:b.x + 14,y:b.y + 20},{x:b.x,y:b.y + 32}], 2400);
                }
                return true;
            }

            /** A cat may nudge an existing resting leaf once; disappearance or input cancels its approach. */
            function leafMotion(v, now, delta) {
                var leaf = v.leaf;
                if (v.pursuit || v.fear || !availableForEncounter(v, now) || now >= v.leafUntil || (!v.leafKicked && !leaf.valid())) {
                    releaseScene(v.leafTurn); v.leaf = null; v.node.setAttribute('data-leaf-play', ''); return false;
                }
                var dx = leaf.x - v.x, dy = leaf.y - v.y - v.height * 0.3, distance = Math.hypot(dx, dy) || 1;
                if (distance < 35 && !v.leafKicked) {
                    v.leafKicked = leaf.kick(); v.node.setAttribute('data-leaf-play', 'pounce');
                    react(v, 'jump', now); leaf.x += wind.x * 140; leaf.y += wind.y * 70 - 20;
                }
                var step = Math.min(distance, (v.leafKicked ? 80 : 65) * delta);
                v.x += dx / distance * step; v.y += dy / distance * step;
                return true;
            }

            /** Only our own web and water marks get dew or one nearby silhouette; no page elements are cloned. */
            function decorateMarks(now) {
                marks.forEach(function (mark) {
                    var c = mark.contact;
                    if (!c || mark.ending) return;
                    if (c.kind === 'web') {
                        var wet = /rain|fog/.test(weather);
                        if (wet && !mark.dew) {
                            mark.dew = document.createElement('span'); mark.dew.className = 'funny-web-dew';
                            for (var i = 0; i < (gentle ? 2 : 4); i++) { var drop = document.createElement('i'); drop.style.left = (15 + i * 22) + '%'; drop.style.animationDelay = i * 0.4 + 's'; mark.dew.appendChild(drop); }
                            mark.node.appendChild(mark.dew);
                        }
                        if (mark.dew) { mark.dew.style.opacity = wet ? '1' : '0'; mark.dew.setAttribute('data-gust', wind.speed >= 20 ? 'true' : ''); }
                        if (mark.woven && !mark.broken && wind.speed >= 24 && now - mark.born >= 4500 && mark.expires - now > 5000) {
                            mark.broken = true; mark.node.setAttribute('data-web-repair', 'broken');
                            mark.node.firstChild.firstChild.setAttribute('href', options.spriteUrl + '#spider-thread-broken');
                        }
                    }
                    if (mark.cover && (wind.speed >= 24 || !mark.cover.valid())) { mark.cover.release(); mark.cover = null; mark.node.setAttribute('data-uncovered', 'true'); }
                    if (c.kind === 'hole') mark.node.setAttribute('data-rain-roof', mark.cover && climate().rain ? 'true' : '');
                    if (c.kind==='snow-hat' && mark.edge && !mark.edge.valid()) { removeMark(mark); return; }
                    if (mark.winterSurface && (!visibleForecast() || !mark.winterSurface.valid())) { removeMark(mark); return; }
                    if (c.kind === 'snow-groove' && (!mark.surface.valid() || !climate().snow)) { removeMark(mark); return; }
                    if (c.kind !== 'puddle') return;
                    var actor = visitors.filter(function (v) { return !v.launched && !v.leaving && ghostKinds.indexOf(v.character) < 0 && v.character !== 'vampire' && Math.hypot(v.x - c.x, v.y + v.height / 2 - c.y) < 70; })[0];
                    if (actor && actor.weatherAct && /^(pool-light|moon-paw)$/.test(actor.weatherAct.kind) && actor.weatherAct.surface.mark === mark) actor = null;
                    if (mark.reflection && (!actor || mark.reflected !== actor.character)) { mark.reflection.remove(); mark.reflection = null; }
                    if (actor && !mark.reflection) {
                        var reflection = sprite(actor.character); reflection.setAttribute('class', 'funny-reflection');
                        reflection.style.transform = 'rotate(' + (-Math.atan2((c.toY || c.y) - c.y, (c.toX || c.x) - c.x)) + 'rad) scaleY(-0.45)';
                        mark.node.appendChild(reflection); mark.reflection = reflection; mark.reflected = actor.character; mark.reflectionActor = actor;
                    }
                });
            }

            /** Local time and the cached forecast drive shadows, cold breath and two small spring blooms. */
            function skyProps(v, now) {
                if (v.launched || v.leaving) return;
                var sky = climate(), solid = ghostKinds.indexOf(v.character) < 0 && !v.insect;
                if (solid && sky.sun && !v.shadow) { v.shadow = sprite('accessory-shadow'); v.shadow.setAttribute('class', 'funny-sun-shadow'); v.node.appendChild(v.shadow); }
                if (v.shadow) {
                    var hour = new Date().getHours() + new Date().getMinutes() / 60, offset = clamp((12 - hour) / 6, -1, 1);
                    v.shadow.style.opacity = sky.sun ? (/clouds/.test(weather) ? '0.10' : '0.22') : '0';
                    v.shadowOffset = -offset * 25;
                    v.shadow.style.transform = 'translateX(' + v.shadowOffset + 'px) scaleX(' + (1 + Math.abs(offset) * 1.4) + ')';
                    if (!sky.sun) { v.shadow.remove(); v.shadow = null; }
                }
                if (sky.temperature !== null && sky.temperature < 0 && ['cat','blackcat','wolf','elf','snowmaiden','deer','bunny','chick','polarbear','penguin','mouse'].indexOf(v.character) >= 0) {
                    if (!v.breathAt) v.breathAt = now + random(2000, 5000);
                    if (now >= v.breathAt) {
                        v.breathAt = now + random(3500, 6500) / (scene ? scene.quality() : 1);
                        var face = faceAnchors[v.character], x = v.x + (face[0] - 60) / 120 * v.width, y = v.y + (face[1] - 50) / 100 * v.height + 7;
                        interactionEffect('cold-breath', x, y, [{x:x + wind.x * 20,y:y - 16 + wind.y * 10}], 1500);
                    }
                }
                var month = new Date().getMonth() + 1;
                if (v.character === 'butterfly' && !v.exiting && month >= 3 && month <= 5 && sky.sun && sky.temperature > 10 && (v.flowers || 0) < 2) {
                    if (!v.flowerAt) v.flowerAt = now + random(3000, 6000);
                    if (now >= v.flowerAt) { v.flowers = (v.flowers || 0) + 1; v.flowerAt = now + 6000; interactionEffect('spring-flower', v.x, v.y + 15, [{x:v.x,y:v.y + 15}], 9000); }
                }
            }

            /** Mice leave tiny tooth marks, without hiding or changing the element they visit. */
            function gnaw(v, now, elapsed) {
                var p = v.perch;
                if (p.gnawed || elapsed < 1100) return;
                p.gnawed = true; v.nibbles = (v.nibbles || 0) + 1;
                if (!v.holeAfter) v.holeAfter = Math.floor(random(3, 6));
                var x = v.x + v.contact.x, y = v.y + v.contact.y;
                var points = [], teeth = Math.floor(random(2, 5));
                for (var i = 0; i < teeth; i++) points.push({x:x + i * 3,y:y + random(-2, 2)});
                interactionEffect('nibbles', x, y, points, 14000); p.until = now + 500;
                if (v.nibbles < v.holeAfter) return;
                openMouseHole(v, now);
            }

            /** A bounded fallback also lets mice escape from pages with no suitable gnawing surface. */
            function openMouseHole(v, now, menu) {
                var x = menu ? area.left + 10 : v.x + v.contact.x, y = menu ? v.y : v.y + v.contact.y;
                var hole = document.createElement('div'); hole.className = 'funny-mouse-hole'; hole.style.left = x + 'px'; hole.style.top = y + 'px';
                var mark = addMark(hole, 10000, {kind:'hole',x:x,y:y});
                if (menu) { mark.menuHole = true; hole.classList.add('funny-menu-hole'); }
                if (climate().snow) { mark.snowCovered = true; hole.setAttribute('data-snow-covered', 'true'); }
                enterMouseHole(v, {x:x,y:y}, now);
            }

            function enterMouseHole(v, point, now) {
                v.holeEscaped = true; v.leaving = now; v.leaveDuration = 700; v.node.classList.add('funny-burrowing');
                v.node.setAttribute('data-hole-running', '');
                v.node.style.setProperty('--hole-x', point.x - v.x + 'px'); v.node.style.setProperty('--hole-y', point.y - v.y + 'px');
            }

            /** All mice prefer the nearest existing hole; pursuit continues until they actually enter it. */
            function mouseExit(v, now, delta) {
                // A blocked or crowded route must still finish through a hole before the hard cleanup.
                if (now - v.born >= v.lifetime + 7000) { openMouseHole(v, now); return true; }
                var digging = v.heatFlee || now - v.born >= v.lifetime - 2500;
                if (now < v.fleeUntil && !digging) return false;
                var hole = null, nearest = Infinity;
                marks.forEach(function (mark) {
                    if (!mark.contact || mark.contact.kind !== 'hole') return;
                    if (pointerHeat && Math.hypot(mark.contact.x-pointer.x,mark.contact.y-pointer.y) < 140) return;
                    var distance = Math.hypot(v.x - mark.contact.x, v.y - mark.contact.y);
                    if (mark.expires - now < distance / 165 * 1000 + 800) return;
                    if (distance < nearest) { nearest = distance; hole = mark; }
                });
                v.holeTarget = hole;
                var current = v.weatherAct;
                if ((hole || digging) && current && !(/^(hidden-tracks|snow-tunnel)$/.test(current.kind) && current.hole === hole) &&
                    !(/^(snow-hole|rain-roof)$/.test(current.kind) && current.mark === hole)) endWeatherAct(v);
                if (!hole) {
                    v.node.setAttribute('data-hole-running', '');
                    if (!digging) return false;
                    if (v.perch) takeOff(v, now);
                    // Reach a cool patch before digging; mice still never escape through a screen edge.
                    var hotX = v.x-pointer.x, hotY = v.y-pointer.y, hotGap = Math.hypot(hotX,hotY);
                    if (pointerHeat && v.heatFlee && hotGap < 145) {
                        v.x = clamp(v.x+(hotX || 1)/(hotGap || 1)*180*delta,v.width/2,window.innerWidth-v.width/2);
                        v.y = clamp(v.y+hotY/(hotGap || 1)*180*delta,v.height/2,window.innerHeight-v.height/2);
                        return true;
                    }
                    if (!v.digStarted) { v.digStarted = now; v.node.setAttribute('data-insect', 'gnawing'); }
                    if (now - v.digStarted >= 1100) openMouseHole(v, now);
                    return true;
                }
                if (v.perch) { takeOff(v, now); v.fleeUntil = 0; }
                v.digStarted = 0; v.node.setAttribute('data-insect', '');
                v.node.setAttribute('data-hole-running', 'true');
                if (hideMouseTracks(v,hole,now,delta) || snowTunnel(v,hole,nearest,now,delta)) return true;
                var dx = hole.contact.x - v.x, dy = hole.contact.y - v.y, step = Math.min(nearest, 165 * delta);
                if (nearest < 45 && (clearMouseSnow(v, hole, now) || coverMouseHole(v, hole, now))) return true;
                if (nearest < (hole.menuHole ? v.width / 2 + 5 : 18)) { enterMouseHole(v, hole.contact, now); return true; }
                var px = v.x - pointer.x, py = v.y - pointer.y, pointerDistance = Math.hypot(px, py);
                dx /= nearest; dy /= nearest;
                if (pointerDistance < 115 && dx * px + dy * py < 0) {
                    var side = dx * -py + dy * px < 0 ? -1 : 1;
                    dx = (px - py * side) / (pointerDistance || 1); dy = (py + px * side) / (pointerDistance || 1);
                }
                var length = Math.hypot(dx, dy) || 1;
                v.x += dx / length * step; v.y += dy / length * step;
                return true;
            }

            /** One mouse clears the entrance for everyone; danger and the original expiry always win. */
            function clearMouseSnow(v, hole, now) {
                if (!hole.snowCovered || now - hole.born < 1200) return false;
                if (!climate().snow || v.pursuit || !availableForEncounter(v, now) || hole.expires - now < 2200 || (!hole.clearer && !sceneAvailable(v, now))) {
                    hole.snowCovered = false; hole.node.setAttribute('data-snow-covered', '');
                    if (hole.clearer) endWeatherAct(hole.clearer);
                    return false;
                }
                if (hole.clearer && hole.clearer !== v) return true;
                if (!v.weatherAct) {
                    hole.clearer = v; hole.reserved = true;
                    beginWeatherAct(v, 'snow-hole', now, 1600, {mark:hole});
                }
                var act = v.weatherAct, elapsed = now - act.born;
                hole.node.style.setProperty('--funny-hole-snow', String(Math.max(0, 1 - elapsed / 1200)));
                if (!act.sprayed && elapsed >= 450) {
                    act.sprayed = true;
                    interactionEffect('snow-clearing', hole.contact.x, hole.contact.y, [{x:hole.contact.x-14,y:hole.contact.y-10},{x:hole.contact.x+13,y:hole.contact.y-8}], 1800);
                    interactionEffect('tiny-snow-steps', v.x, v.y + v.height / 2, [{x:v.x-4,y:v.y+v.height/2},{x:v.x+4,y:v.y+v.height/2-3}], 2500);
                }
                if (elapsed >= 1200) { hole.snowCovered = false; hole.node.setAttribute('data-snow-covered', ''); endWeatherAct(v); return false; }
                return true;
            }

            /** Cat meals stay brief and decorative, without wolf hunger, fear or score side effects. */
            function eatMouse(cat, mouse, now) {
                cat.pursuit = mouse.pursuit = null; cat.chaseAfter = now + 9000; encounterState(cat, ''); encounterState(mouse, '');
                mouse.leaving = now; mouse.leaveDuration = 650; mouse.node.classList.add('funny-burrowing');
                mouse.node.style.setProperty('--hole-x', cat.x - mouse.x + 'px'); mouse.node.style.setProperty('--hole-y', cat.y - mouse.y + 'px');
                react(cat, 'gulp', now); if (!cat.silent) playSound('munch');
            }

            /** Sidebar drafts and forecast gusts share one reversible umbrella pose. */
            function flipUmbrella(v, now, direction) {
                v.gustDone = v.umbrellaInverted = true;
                v.accessory.firstChild.setAttribute('href', options.spriteUrl + '#accessory-umbrella-flipped');
                v.node.style.setProperty('--funny-gust-angle', (direction * (gentle ? 8 : 15)) + 'deg');
                react(v, 'umbrella', now);
                reserveScene([v], now, v.reactionUntil - now);
            }

            /** Weather props share the actor's frame and lifetime; danger always cancels their poses. */
            function weatherProps(v, now, delta) {
                var fogGlow = !v.leaving && weather.indexOf('fog') >= 0;
                if (v.character === 'firefly' && v.fogGlow !== fogGlow) {
                    v.fogGlow = fogGlow;
                    v.node.setAttribute('data-fog-glow', fogGlow ? 'true' : '');
                }
                if (v.umbrellaInverted && v.reaction !== 'umbrella') {
                    if (v.outfit === 'umbrella' && v.accessory) v.accessory.firstChild.setAttribute('href', options.spriteUrl + '#accessory-umbrella');
                    v.umbrellaInverted = false;
                }
                if (v.launched || v.leaving || v.exiting) return;
                var free = !v.weatherAct && !v.pair && !v.pursuit && !v.fear && !v.perch && !v.eating && !v.munchTarget && !v.reactionUntil && availableForEncounter(v, now) && sceneAvailable(v, now);
                if (v.outfit === 'umbrella' && wind.speed >= 20 && !v.gustDone) {
                    if (!v.gustAfter) v.gustAfter = now + random(7000, 12000);
                    if (free && now >= v.gustAfter) {
                        flipUmbrella(v, now, wind.x);
                    }
                } else v.gustAfter = 0;
                if (v.insect || !faceAnchors[v.character]) return;
                var snowing = weather.indexOf('snow') >= 0 && v.outfit !== 'umbrella';
                v.snowAmount = clamp((v.snowAmount || 0) + delta * (snowing ? (gentle ? 0.045 : 0.075) : -0.3), 0, 1);
                if (v.snowAmount > 0 && !v.snowCover) {
                    var ears = v.character === 'cat' || v.character === 'blackcat';
                    v.snowCover = sprite(v.character === 'imp' ? 'accessory-snow-imp' : ears ? 'accessory-snow-ears' : 'accessory-snow');
                    v.snowCover.setAttribute('class', 'funny-snow-cover');
                    var face = faceAnchors[v.character];
                    if (v.character !== 'imp') v.snowCover.firstChild.setAttribute('transform', 'translate(' + face[0] + ' ' + face[1] + ') scale(' + face[2] + ') translate(-60 -32)');
                    v.node.appendChild(v.snowCover);
                }
                if (snowing && v.snowAmount >= 0.8 && !v.snowShaken && free && !v.reactionUntil) {
                    v.snowShaken = true; v.snowAmount = 0.08;
                    react(v, 'snowshake', now);
                    reserveScene([v], now, v.reactionUntil - now);
                    interactionEffect('snow-shower', v.x, v.y + v.height * 0.4,
                        [{x:v.x - 16,y:v.y + v.height * 0.8},{x:v.x + 3,y:v.y + v.height},{x:v.x + 18,y:v.y + v.height * 0.7}], 2400);
                }
                if (v.snowCover) v.snowCover.style.opacity = v.snowAmount.toFixed(3);
                if (!v.snowAmount && v.snowCover) { v.snowCover.remove(); v.snowCover = null; }
            }

            /** Weather scenes borrow existing actors and marks, without timers or renewed lifetimes. */
            function beginWeatherAct(v, kind, now, duration, props) {
                v.weatherDone = true;
                v.weatherAct = Object.assign({kind:kind,born:now,until:now + duration}, props || {});
                var members = v.weatherAct.group || [v], shared = members.filter(function (actor) { return actor.weatherAct && actor.weatherAct.turn; })[0];
                v.weatherAct.turn = v.weatherAct.turn || (shared ? shared.weatherAct.turn : reserveScene(members, now, duration));
                v.node.setAttribute('data-weather-act', kind);
            }

            /** Release shared actors and borrowed props even when a trace has already expired. */
            function endWeatherAct(v) {
                var act = v.weatherAct;
                if (!act) return;
                releaseScene(act.turn);
                v.weatherAct = null; v.node.setAttribute('data-weather-act', '');
                if (act.kind === 'sun-bat') {
                    v.node.firstChild.firstChild.setAttribute('href', options.spriteUrl + '#vampire');
                    v.sunHide = 0; v.node.setAttribute('data-sun-hiding', '');
                    if (v.cloak) { v.cloak.remove(); v.cloak = null; }
                    dress(v);
                }
                if (act.kind === 'guard' || act.kind === 'silk-bridge') v.node.style.removeProperty('--funny-tail-turn');
                if (act.kind === 'tab-paint') v.node.style.removeProperty('--tab-paint');
                if (act.kind === 'balance') { v.node.style.removeProperty('--funny-tail-turn'); v.node.style.removeProperty('--funny-balance'); v.node.style.removeProperty('--funny-carry-acorn'); }
                if (act.kind === 'wipe-glasses') { v.glassesWiped = true; v.glassesWet = 0; v.node.style.removeProperty('--funny-lens-wet'); v.node.style.removeProperty('--funny-glasses-wipe'); v.node.style.removeProperty('--funny-wipe-x'); dress(v); }
                if (act.kind === 'rain-roof') act.mark.roofer = null;
                if (act.kind==='wet-hole' && act.drop) act.drop.release();
                if (act.kind==='gift-label') { act.gift.tag.owner=null;act.gift.tag.carried=false; }
                if (act.kind==='lantern-reply') v.node.style.removeProperty('--belly-light');
                if (act.kind==='drift-roll') v.node.style.removeProperty('--drift-turn');
                if (act.kind==='dust-crossing') v.node.setAttribute('data-dust-nose','');
                if (act.kind==='collar-drop' && !act.spilled) act.bead.release();
                if (act.kind === 'drip-watch') { act.drop.release(); v.node.style.removeProperty('--funny-drop-side'); v.node.style.removeProperty('--funny-cat-blink'); }
                if (act.kind === 'shell-drop') {
                    act.drop.release(); v.node.setAttribute('data-shell','');
                    if (act.bead) act.bead.remove();
                }
                if (act.kind === 'runner-ride') {
                    v.node.style.removeProperty('--runner-tail'); v.node.style.removeProperty('--runner-facing');
                }
                if (act.kind === 'robin-perch') v.node.setAttribute('data-robin-face','');
                if (act.kind === 'wind-rest') { v.windRestAfter=performance.now()+6000; v.perchAfter=performance.now()+1800; }
                if (act.kind === 'save-hat') act.mark.node.setAttribute('data-carried','');
                if (act.kind === 'towel') v.node.style.removeProperty('--funny-towel-side');
                if (act.kind === 'lantern') v.node.style.setProperty('--funny-lantern', '0');
                if (act.kind === 'hang-tassels' || act.kind === 'tassels') {
                    ['--funny-thread-stretch','--funny-pizho-x','--funny-penda-x','--funny-pizho-turn','--funny-penda-turn'].forEach(function (key) { v.node.style.removeProperty(key); });
                }
                if (act.kind === 'shade') v.node.setAttribute('data-shade', '');
                if (act.kind === 'wind-ghost') ['--funny-ghost-stretch','--funny-ghost-face-scale','--funny-ghost-angle'].forEach(function (key) { v.node.style.removeProperty(key); });
                if (act.kind === 'dry-wings') v.perchAfter = performance.now() + 2500;
                if (act.mark) {
                    act.mark.reserved = false;
                    if (act.kind === 'snow-hole') { act.mark.clearer = null; act.mark.node.style.removeProperty('--funny-hole-snow'); }
                    if (act.kind === 'web-shake') act.mark.node.setAttribute('data-web-shake', '');
                    if (act.kind === 'hat' && marks.indexOf(act.mark) >= 0) removeMark(act.mark);
                    if (act.kind === 'mend' && !act.mark.ending) act.mark.node.setAttribute('data-web-repair', act.mark.repaired ? 'done' : 'broken');
                }
                if (act.leaf) act.leaf.release();
                if (act.kind==='snowy-web') {
                    act.mark.node.setAttribute('data-web-flake','');act.mark.node.style.removeProperty('--flake-at');
                }
                if (act.kind==='ribbon-paw') {
                    act.mark.node.setAttribute('data-pinned',''); act.mark.node.style.removeProperty('--ribbon-width');
                    act.mark.node.style.removeProperty('--ribbon-flip'); act.mark.node.style.removeProperty('--tip-height');
                }
                if (act.kind==='meteor-watch') v.node.style.removeProperty('--star-look');
                if (act.kind === 'snow-run') v.node.style.removeProperty('--belly-turn');
                if (act.kind === 'web-signal') {
                    if (act.drop) act.drop.release();
                    if (act.mark) act.mark.node.setAttribute('data-signal','');
                }
                if (act.chimes) {
                    act.chimes.release();
                    v.node.style.removeProperty('--funny-wand-length'); v.node.style.removeProperty('--funny-wand-angle');
                    if (act.step === 'tap-short' && act.cancelChime) act.cancelChime();
                }
                if (act.kind === 'frost-star') {
                    v.node.style.removeProperty('--finger-x'); v.node.style.removeProperty('--finger-y');
                }
                if (act.kind === 'snow-tunnel') v.node.style.removeProperty('--mound-y');
                if (act.kind === 'fog-bell') v.node.style.removeProperty('--bell-ear');
                if (act.prints && act.kind==='bear-steps') act.prints.forEach(function (m) { m.reserved=false; });
                if (act.kind === 'snow-angel') v.node.style.removeProperty('--flipper-turn');
                if (act.kind === 'gift-ribbon' && act.mark && !act.finished && marks.indexOf(act.mark)>=0) removeMark(act.mark);
                if (act.kind === 'carrot-nudge') v.node.style.removeProperty('--funny-deer-face');
                if (act.kind === 'bird-bath') v.node.style.removeProperty('--funny-chick-flap');
                if (act.kind === 'ear-spark') { v.staticUntil = 0; v.node.setAttribute('data-static',''); }
                if (act.step) v.node.setAttribute('data-scene-step', '');
                if (act.boat) act.boat.release();
                if (act.kind === 'shell' || act.kind === 'snail-nudge') v.node.setAttribute('data-shell', '');
                if (act.wings) act.wings.remove();
                if (act.prop && marks.indexOf(act.prop) >= 0) removeMark(act.prop);
                if (act.kind === 'hat') v.node.style.setProperty('--funny-elf-hat-opacity', '1');
                if (act.group) act.group.forEach(function (actor) { if (actor.weatherAct && actor.weatherAct.group === act.group) endWeatherAct(actor); });
            }

            /** Optional scenes cannot take over an existing encounter, perch or gesture. */
            function freeForWeather(v, now, allowHole) {
                return availableForEncounter(v, now) && !v.pair && !v.leaf && !v.pursuit && !v.fear && !v.perch && (allowHole || !v.holeTarget) && !v.reactionUntil;
            }

            /** Huddles disperse before a bear chooses its target, so friends flee in distinct directions. */
            function updateHuddles(now) {
                visitors.forEach(function (v) {
                    var act = v.weatherAct;
                    if (!act || act.kind !== 'huddle') return;
                    var group = act.group, bear = visitors.filter(function (other) {
                        return other.character === 'polarbear' && !other.launched && !other.leaving && Math.hypot(other.x - act.x, other.y - act.y) < 240;
                    })[0];
                    if (bear) {
                        var angle = Math.atan2(act.y - bear.y, act.x - bear.x);
                        endWeatherAct(v);
                        group.forEach(function (actor, i) {
                            var direction = angle + (i - (group.length - 1) / 2) * 0.9;
                            beginWeatherAct(actor, 'scatter', now, 1500, {dx:Math.cos(direction),dy:Math.sin(direction)});
                        });
                    } else if (!climate().snow || wind.speed < 24 || group.some(function (actor) { return !freeForWeather(actor, now); }) || now >= act.until) endWeatherAct(v);
                });
            }

            /** A single nearby snow, ice, web or hat scene yields to normal danger and input handling. */
            function weatherScenes(v, now, delta) {
                var sky = climate(), act = v.weatherAct;
                if (v.character === 'snowman' && sky.warm && v.repairAmount === undefined && v.shadeMelt === undefined) v.shadeMelt = 0;
                if (v.outfit === 'glasses') {
                    v.glassesWet = clamp((v.glassesWet || 0) + delta * (/rain|fog/.test(weather) ? 0.2 : -0.5), 0, 1);
                    v.node.style.setProperty('--funny-lens-wet', v.glassesWet.toFixed(3));
                }
                if (v.character === 'snowman' && (sky.snow || v.noseSnow)) {
                    var brushed = act && act.kind === 'carrot-nudge' && act.leader && act.leader.weatherAct && act.leader.weatherAct.step;
                    var snow = sky.snow && !brushed ? Math.min(1,(v.noseSnow || 0)+delta/5) : 0;
                    if (snow !== v.noseSnow) v.node.style.setProperty('--funny-carrot-snow',snow.toFixed(2));
                    v.noseSnow = snow;
                }
                if (v.staticUntil && (now >= v.staticUntil || !visibleForecast() || !availableForEncounter(v,now))) {
                    v.staticUntil = 0; v.node.setAttribute('data-static','');
                }
                if (sky.rain && (v.character === 'wolf' || v.character === 'butterfly')) v.rainExposure = (v.rainExposure || 0) + delta;
                else v.rainExposure = 0;
                var shaded = act && act.kind === 'shade' && act.arrived;
                if (v.shadeMelt !== undefined) v.shadeMelt = clamp(v.shadeMelt + delta * (sky.warm ? (now < v.cooledUntil ? 0 : shaded ? 0.0007 : 0.004) : -0.01), 0, 0.1);
                if (v.repairAmount !== undefined) {
                    if (sky.warm && !(now < v.cooledUntil)) v.repairAmount = Math.max(0, v.repairAmount - delta / 8 * (shaded ? 0.2 : 1));
                    v.repairPatch.style.opacity = v.repairAmount.toFixed(3);
                }
                if (v.repairAmount !== undefined || v.shadeMelt !== undefined) v.node.style.setProperty('--funny-snow-body', ((v.repairAmount === undefined ? 1 : 0.88 + v.repairAmount * 0.12) * (1 - (v.shadeMelt || 0))).toFixed(3));
                if (act && act.kind==='boat' && act.boarded && !act.grounded && act.surface.drained && act.surface.drained()) {
                    act.grounded=true;act.until=Math.min(v.born+v.lifetime,now+1900);act.turn.until=act.until;
                }
                if (act && (now >= act.until || (act.valid && !act.valid()) || !availableForEncounter(v, now) || v.fear || v.pair ||
                    (v.pursuit && !/^(slide|brake|ice-wary)$/.test(act.kind)) ||
                    (act.surface && !act.collected && !act.surface.valid() && !(act.grounded && act.surface.drained())) ||
                    ((act.kind === 'gather' || act.kind === 'plow' || act.kind === 'snow-follow' || act.kind === 'stuck' || act.kind === 'tow') && !sky.snow) ||
                    (act.boat && ((act.kind === 'boat' && !sky.rain) || !act.boat.valid())) ||
                    (act.group && act.kind !== 'huddle' && act.group.some(function (actor) { return !freeForWeather(actor, now); })) ||
                    (/^(guide|guided)$/.test(act.kind) && (weather.indexOf('fog') < 0 || !window.funnyWeather.visible())) ||
                    (act.kind === 'thermal' && (!sky.sun || sky.temperature < 15 || !window.funnyWeather.sky())) ||
                    (act.kind === 'howl' && (!window.funnyWeather || !window.funnyWeather.sky || !window.funnyWeather.sky() || window.funnyWeather.sky().kind !== 'moon')) ||
                    (act.kind === 'hat' && wind.speed < 24) ||
                    (/^(broom|tassels)$/.test(act.kind) && wind.speed < 18) ||
                    (act.kind === 'shade' && (!sky.sun || !sky.warm || !window.funnyWeather.sky())) ||
                    (/^(lantern|lantern-fly)$/.test(act.kind) && !lanternWeather()) ||
                    (/^(wet-shake|sprayed|dry-wings|web-shake|drip-wait)$/.test(act.kind) && !sky.rain) ||
                    (/^(sneeze|sneeze-slide|snow-hole)$/.test(act.kind) && !sky.snow) ||
                    (act.kind === 'wind-ghost' && wind.speed < 20) ||
                    (act.kind === 'sun-bat' && !sky.sun) ||
                    (act.kind === 'balance' && wind.speed < 20) ||
                    (/^(towel|toweled|rain-roof)$/.test(act.kind) && !sky.rain) ||
                    (/^(windbreak|lee-chick)$/.test(act.kind) && (!sky.snow || wind.speed < 24)) ||
                    (act.kind === 'rain-roof' && (marks.indexOf(act.mark) < 0 || act.mark.ending)) ||
                    (/^(web-shake|snow-hole)$/.test(act.kind) && (marks.indexOf(act.mark) < 0 || act.mark.ending)) ||
                    (/^(save-hat|return-hat)$/.test(act.kind) && (marks.indexOf(act.mark)<0 || act.mark.ending)) ||
                    (/^(night-hunt|night-prey)$/.test(act.kind) && !nightHunting()) ||
                    (act.kind === 'drip-watch' && !act.splashed && (!sky.rain || !act.drop.valid())) ||
                    (act.kind === 'wind-rest' && (wind.speed<24 || wind.x*act.wind.x+wind.y*act.wind.y<0.6)) ||
                    (act.kind === 'mend' && (marks.indexOf(act.mark) < 0 || act.mark.ending)))) {
                    endWeatherAct(v); act = null;
                }
                if (v.character==='penguin' && sky.temperature!==null && sky.temperature<0 && (!act || act.kind==='slide') && !v.pursuit && !v.fear && !v.reactionUntil &&
                    availableForEncounter(v,now) && now>=(v.iceProbe || 0) && visibleForecast() && window.funnyWeather.crackAhead && (act || !v.weatherDone)) {
                    v.iceProbe=now+180;
                    var previous=v.icePosition;
                    v.icePosition={x:v.x,y:v.y};
                    var dx=act?act.dx:previous?v.x-previous.x:0;
                    var dy=act?act.dy:previous?v.y-previous.y:0;
                    var length=Math.hypot(dx,dy), foot=v.y+v.height*.42;
                    var crack=length>.1 && window.funnyWeather.crackAhead(v.x,foot,dx/length,dy/length);
                    if (crack && crack.valid() && sceneAvailable(v,now,act?act.turn:crack.turn)) {
                        var sign=v.x<crack.x?-1:1, above=foot<=crack.y?-1:1;
                        var round=clamp(crack.x+sign*50,32,window.innerWidth-32);
                        if (Math.abs(round-crack.x)<40) round=crack.x-sign*50;
                        var edgeY=crack.y+above*13-v.height*.42, beyond=crack.y-above*20-v.height*.42;
                        if (edgeY>30 && beyond>30 && segmentDistance(pointer.x,pointer.y,v.x,v.y,round,beyond)>145) {
                            if (act) endWeatherAct(v);
                            beginWeatherAct(v,'crack-detour',now,3300,{turn:crack.turn,edgeX:clamp(v.x,crack.x-30,crack.x+30),edgeY:edgeY,
                                aroundX:round,beyondY:beyond,valid:function () { return visibleForecast() && crack.valid(); },motion:bypassCrack});
                        }
                    }
                }
                updateSnowHat(v,now,sky); act=v.weatherAct;
                if (!act && !sceneAvailable(v, now)) return;
                if (!act && !v.weatherDone && availableForEncounter(v, now) && (startWeatherDetail(v, now, sky) || startEdgeScene(v, now, sky) || startCycleAct(v,now,sky) || startShelterAct(v, now, sky) || startGardenAct(v, now, sky) || startWeatherTrick(v, now, sky) || startSeasonAct(v, now, sky) || startNatureAct(v, now, sky))) return;
                if (act || v.weatherDone || !availableForEncounter(v, now) || ['penguin','snowman','wolf','spiders','elf'].indexOf(v.character) < 0) return;
                var surfaces = window.funnyWeather && window.funnyWeather.surfaceNear;
                if (v.character === 'snowman' && (!sky.snow || !surfaces) ||
                    v.character === 'penguin' && !(sky.snow && wind.speed >= 24) && !(surfaces && sky.temperature !== null && sky.temperature < 0) ||
                    (v.character === 'elf' || v.character === 'spiders') && wind.speed < 24 || v.character === 'wolf' && !v.lostPrey) return;
                if (!v.weatherAfter) v.weatherAfter = v.character === 'wolf' ? now : now + random(4500, 7500);
                if (now < v.weatherAfter) return;
                v.weatherAfter = now + 500;
                var free = freeForWeather(v, now), surface;
                if (v.character === 'penguin' && free && sky.snow && wind.speed >= 24) {
                    var group = [v].concat(visitors.filter(function (other) {
                        return other !== v && other.character === 'penguin' && !other.weatherDone && !other.weatherAct && freeForWeather(other, now) && sceneAvailable(other, now) &&
                            Math.hypot(other.x - v.x, other.y - v.y) < 230 && segmentDistance(pointer.x, pointer.y, v.x, v.y, other.x, other.y) > 130;
                    }).slice(0, 2));
                    if (group.length > 1 && !visitors.some(function (other) { return other.character === 'polarbear' && Math.hypot(other.x - v.x, other.y - v.y) < 260; })) {
                        var cx = group.reduce(function (sum, actor) { return sum + actor.x; }, 0) / group.length;
                        var cy = group.reduce(function (sum, actor) { return sum + actor.y; }, 0) / group.length;
                        group.forEach(function (actor, i) { beginWeatherAct(actor, 'huddle', now, 4600, {group:group,x:cx,y:cy,slot:i}); });
                        return;
                    }
                    if (visitors.some(function (other) { return other !== v && other.character === 'penguin' && !other.weatherDone && !other.leaving && !other.exiting; })) return;
                }
                if (v.character === 'penguin' && !v.fear && !v.pair && !v.perch && !v.reactionUntil && sky.temperature < 0 && sky.temperature !== null && window.funnyWeather && window.funnyWeather.surfaceNear) {
                    surface = window.funnyWeather.surfaceNear(v.x, v.y + v.height / 2, 'frost', 45);
                    if (surface) {
                        var hunter = v.pursuit && v.pursuit.other;
                        var direction = hunter ? Math.atan2(v.y - hunter.y, v.x - hunter.x) : Math.atan2(v.y - pointer.y, v.x - pointer.x);
                        beginWeatherAct(v, 'slide', now, 1500, {surface:surface,dx:Math.cos(direction),dy:Math.sin(direction)});
                        v.node.style.setProperty('--funny-slide-angle', Math.cos(direction) < 0 ? '65deg' : '-65deg');
                        if (hunter && hunter.character === 'polarbear' && !hunter.weatherDone) {
                            var ice=window.funnyWeather.surfaceNear(v.x,v.y+v.height/2,'ice',50);
                            beginWeatherAct(hunter,ice && ice.crack ? 'ice-wary' : 'brake',now,ice && ice.crack ? 3200 : 1100,{turn:v.weatherAct.turn,surface:ice && ice.crack ? ice : null});
                        }
                        return;
                    }
                }
                if (v.character === 'spiders' && v.perch && !v.pursuit && !v.fear && !v.reactionUntil && marks.some(function (mark) { return mark.owner === v && mark.broken && !mark.repaired && !mark.ending; })) {
                    takeOff(v, now); v.fleeUntil = 0; free = true;
                }
                if (!free) return;
                if (v.character === 'snowman' && sky.snow && window.funnyWeather && window.funnyWeather.surfaceNear) {
                    surface = window.funnyWeather.surfaceNear(v.x, v.y + v.height / 2, 'snow', 135);
                    if (!surface || segmentDistance(pointer.x, pointer.y, v.x, v.y, surface.x, surface.y - v.height / 2) < 130) return;
                    beginWeatherAct(v, 'gather', now, 4800, {surface:surface});
                } else if (v.character === 'wolf' && v.lostPrey && !v.sated) {
                    var track = scentNear(v,v.lostPrey,null,now,wind.speed >= 12);
                    if (wind.speed >= 12 && (track || visitors.indexOf(v.lostPrey) >= 0)) {
                        var source = visitors.indexOf(v.lostPrey) >= 0 ? v.lostPrey : track.contact;
                        beginWeatherAct(v,'wind-scent',now,5600,{track:track,origin:{x:source.x,y:source.y},motion:windScent});
                    } else if (track) beginWeatherAct(v, 'scent', now, 5000, {mark:track,prey:v.lostPrey});
                    v.lostPrey = null;
                } else if (v.character === 'spiders') {
                    var web = marks.filter(function (mark) { return mark.owner === v && mark.broken && !mark.repaired && !mark.ending && mark.expires > now + 2800 && distanceToMark(mark.contact, v.x, v.y) < 180; })[0];
                    if (web) { web.reserved = true; beginWeatherAct(v, 'mend', now, 4200, {mark:web}); }
                } else if (v.character === 'elf' && wind.speed >= 24 && !v.umbrellaInverted) {
                    var x = clamp(v.x + wind.x * 110, v.width, window.innerWidth - v.width);
                    var y = clamp(v.y + wind.y * 35 + 30, v.height, window.innerHeight - v.height);
                    if (segmentDistance(pointer.x, pointer.y, v.x, v.y, x, y) < 130) return;
                    var node = document.createElement('div'); node.className = 'funny-wind-hat';
                    var hat = sprite('elf-hat'); hat.setAttribute('viewBox', '25 0 70 34'); node.appendChild(hat);
                    hat.firstChild.setAttribute('width', '120'); hat.firstChild.setAttribute('height', '100');
                    var mark = addMark(node, 5000, {kind:'hat',x:v.x,y:v.y - v.height * 0.3}); mark.reserved = true;
                    beginWeatherAct(v, 'hat', now, 4800, {mark:mark,x:x,y:y,fromX:v.x,fromY:v.y - v.height * 0.3});
                    v.node.style.setProperty('--funny-elf-hat-opacity', '0');
                }
            }

            /** Only ordinary bats hunt on warm, calm nights; the vampire keeps its own identity. */
            function nightHunting() {
                var sky=climate(), hour=new Date().getHours();
                return (hour<6 || hour>=18) && sky.temperature!==null && sky.temperature>10 && !sky.rain && !sky.snow && wind.speed<24;
            }

            /** Nearby partners share the same deadline and release each other on interruption. */
            function startForecastPair(v, other, kind, now, duration, props) {
                var group = [v,other];
                beginWeatherAct(v,kind,now,duration,Object.assign({group:group,other:other},props));
                beginWeatherAct(other,kind,now,duration,{group:group,leader:v,motion:props.motion});
            }

            /** Decorations requiring visible fog or a thunder flash stop with the weather layer. */
            function visibleForecast() {
                return window.funnyWeather && window.funnyWeather.visible && window.funnyWeather.visible();
            }

            /** Borrow an existing edge, pool or companion after the usual foreground and crowd checks. */
            function forecastEncounter(v, now, sky) {
                var kind = v.character, other, edge;
                if (kind === 'martenitsa' && new Date().getMonth() === 2 && sky.sun) {
                    other = natureCompanions(v,['stork'],now,215,1)[0];
                    if (!other) return false;
                    edge = shadeSpot(v);
                    if (!edge) return false;
                    startForecastPair(v,other,'hang-tassels',now,6500,{surface:edge,motion:tasselFlight,valid:function () { return climate().sun; }});
                } else if (kind === 'chick' && sky.rain && !sky.snow && wind.speed < 18 && now-v.born >= 2600) {
                    var pool = wetSpot(v,now);
                    if (!pool || !pool.valid() || !(pool.right-pool.left >= 36 || pool.mark) ||
                        segmentDistance(pointer.x,pointer.y,v.x,v.y,pool.x,pool.y-v.height*0.43) < 140) return false;
                    other = natureCompanions(v,['chick'],now,185,1)[0];
                    var props = {surface:pool,mark:pool.mark,motion:birdBath,valid:function () { return climate().rain; }};
                    if (pool.mark) pool.mark.reserved = true;
                    if (other) startForecastPair(v,other,'bird-bath',now,4800,props);
                    else beginWeatherAct(v,'bird-bath',now,4800,props);
                } else if (kind === 'bat' && weather.indexOf('fog') >= 0 && visibleForecast()) {
                    edge = shadeSpot(v,'top');
                    if (!edge || v.y > edge.y+3) return false;
                    var half = v.width/2+8;
                    var sides = [edge.rect.left-half,edge.rect.right+half].sort(function (a,b) { return Math.abs(a-v.x)-Math.abs(b-v.x); });
                    var opening = sides.find(function (x) {
                        var hit = document.elementFromPoint && document.elementFromPoint(x,(edge.rect.top+edge.rect.bottom)/2);
                        var obstacle = hit && hit.closest('button,input,select,textarea,[id^="blockPortal_"],.listTable');
                        if (obstacle && !obstacle.contains(edge.node)) return false;
                        return x > half && x < window.innerWidth-half && Math.abs(x-edge.x) < 200 &&
                            segmentDistance(pointer.x,pointer.y,edge.x,edge.y,x,edge.y) > 140;
                    });
                    if (opening === undefined) return false;
                    beginWeatherAct(v,'echo-turn',now,4800,{surface:edge,opening:opening,motion:batEcho,valid:function () { return weather.indexOf('fog') >= 0 && visibleForecast(); }});
                } else if (kind === 'deer' && sky.snow) {
                    other = natureCompanions(v,['snowman'],now,205,1)[0];
                    if (!other || !(other.noseSnow > 0.22)) return false;
                    startForecastPair(v,other,'carrot-nudge',now,5700,{motion:carrotNudge,valid:function () { return climate().snow; }});
                } else if (kind === 'imp' && now < v.staticUntil) {
                    other = natureCompanions(v,['imp'],now,145,1)[0];
                    if (!other) return false;
                    startForecastPair(v,other,'ear-spark',now,Math.min(2200,v.staticUntil-now),{motion:sparkMotion,sign:v.x < other.x ? 1 : -1,valid:visibleForecast});
                } else return false;
                return true;
            }

            /** A detail may borrow an edge only if the actor can reach it below the sky and away from the pointer. */
            function detailReachable(v, x, y) {
                return x >= v.width/2 && x <= window.innerWidth-v.width/2 && y >= Math.max(v.height/2,minimumY(v.height,v.outfit)) &&
                    y <= window.innerHeight-v.height/2 && segmentDistance(pointer.x,pointer.y,v.x,v.y,x,y)>130;
            }

            /** Sample nearby scenery on the shared encounter clock. Each participant uses its ordinary scene turn. */
            function startWeatherDetail(v, now, sky) {
                if (now-v.born<1600 || now<(v.detailProbe || 0) || v.fear || v.pursuit || v.pair || v.reactionUntil) return false;
                var kind=v.character, api=window.funnyWeather;
                if (['casper','sleigh','penguin','cat','blackcat','muncher','butterfly','snail'].indexOf(kind)<0) return false;
                v.detailProbe=now+350;
                var perched=v.perch && v.perch.arrived;
                if (kind==='snail') return perched && startDustCrossing(v,now);
                if ((!freeForWeather(v,now) && !(kind==='butterfly' && perched)) || !visibleForecast()) return false;
                if (kind==='casper' && sky.rain) {
                    var escapeX=v.x+(v.x<window.innerWidth/2?58:-58);
                    if (!detailReachable(v,escapeX,v.y)) return false;
                    beginWeatherAct(v,'rain-outline',now,3400,{x:escapeX,y:v.y,valid:function () { return visibleForecast() && climate().rain; },motion:rainOutline});
                } else if (kind==='sleigh' && sky.snow && api.surfaceNear) {
                    return startSnowdrift(v,now);
                } else if (kind==='penguin' && sky.snow) {
                    return startDriftRoll(v,now);
                } else if ((kind==='cat' || kind==='blackcat') && api.sky) {
                    var moon=api.sky();
                    if (!moon || moon.kind!=='moon' || !Number.isFinite(moon.phase) || moon.phase<0.05 || moon.phase>0.95) return false;
                    var pool=wetSpot(v,now), side=pool && v.x<pool.x?-1:1;
                    if (!pool || !pool.valid() || !detailReachable(v,pool.x+side*13,pool.y-v.height*.38)) return false;
                    if (pool.mark) pool.mark.reserved=true;
                    beginWeatherAct(v,'moon-paw',now,4600,{surface:pool,mark:pool.mark,side:side,phase:moon.phase,
                        valid:function () { var light=api.sky(); return visibleForecast() && light && light.kind==='moon'; },motion:moonPaw});
                } else if (kind==='muncher' && !v.eating && sky.temperature!==null && sky.temperature<0 && api.iciclesNear) {
                    var ice=api.iciclesNear(v.x,v.y-15,105);
                    if (!ice || !ice.canBite || !ice.canBite()) return false;
                    var tip=ice.tips[1], mouth=v.height*.13;
                    if (tip.y>v.y+4 || !detailReachable(v,tip.x,tip.y-mouth)) return false;
                    beginWeatherAct(v,'ice-bite',now,3700,{surface:ice,x:tip.x,y:tip.y-mouth,mouth:mouth,motion:biteIcicle});
                } else if (kind==='butterfly' && sky.sun && !sky.rain && api.sunCovered && api.sunCovered()===false) {
                    var edge=shadeSpot(v,'top');
                    if (!edge || !detailReachable(v,edge.x,edge.y)) return false;
                    beginWeatherAct(v,'sun-wings',now,32000,{surface:edge,valid:function () { return visibleForecast() && climate().sun; },motion:sunWings});
                } else return false;
                return true;
            }

            /** Let beads trace the stationary head and shoulders before Casper slips out of the outline. */
            function rainOutline(v,act,now) {
                if (!act.step) {
                    act.prop=winterMark('rain-outline',v.x,v.y,3300);
                    act.prop.node.appendChild(sprite('rain-outline'));
                    edgePose(v,act,'gather-drops',now);
                }
                if (act.step==='gather-drops' && now-act.since>1000) {
                    act.prop.node.setAttribute('data-empty','true');
                    edgePose(v,act,'leave-outline',now);
                }
                if (act.step==='leave-outline') {
                    var move=walkTo(v,act.x,act.y,95);
                    if (move) return move;
                    if (now-act.since>1500) endWeatherAct(v);
                }
                return {};
            }

            /** Two consecutive runner positions must actually cross the same strip of accumulated snow. */
            function startSnowdrift(v,now) {
                var foot=v.y+v.height*.26, bank=window.funnyWeather.surfaceNear(v.x,foot,'snow',12), prior=v.snowContact;
                v.snowContact=null;
                if (!bank || !bank.collect || !bank.edgeValid || !bank.valid() || v.x<bank.left || v.x>bank.right) return false;
                v.snowContact={x:v.x,y:bank.y,left:bank.left,right:bank.right,at:now};
                if (!prior || now-prior.at>700 || prior.y!==bank.y || prior.left!==bank.left || prior.right!==bank.right || Math.abs(v.x-prior.x)<1) return false;
                var sign=v.x>prior.x?1:-1, to=v.x+sign*32;
                if (to<bank.left+8 || to>bank.right-8 || !detailReachable(v,to,bank.y-v.height*.26)) return false;
                beginWeatherAct(v,'push-drift',now,2000,{surface:bank,x:to,y:bank.y-v.height*.26,
                    valid:function () { return visibleForecast() && bank.edgeValid(); },motion:pushDrift});
                return true;
            }

            /** Snow moves from the deposit to the end of the runners' track and outlives the sleigh's turn. */
            function pushDrift(v,act,now) {
                if (!act.step) {
                    if (!act.surface.collect()) { endWeatherAct(v); return {}; }
                    act.collected=true;
                    act.prop=winterMark('runner-drift',v.x,act.surface.y,14000,{valid:act.surface.edgeValid});
                    act.prop.reserved=true;
                    edgePose(v,act,'push-snow',now);
                }
                act.prop.contact.x=v.x;
                act.prop.node.style.left=v.x+'px';
                act.prop.node.style.transform='scale('+clamp(1-Math.abs(act.x-v.x)/45,.35,1)+')';
                var move=walkTo(v,act.x,act.y,48);
                if (move) return move;
                act.prop.reserved=false;
                act.prop=null;
                endWeatherAct(v);
                return {};
            }

            /** A later penguin may use a nearby intact pile once, within its original expiry. */
            function startDriftRoll(v,now) {
                var pile=marks.find(function (m) {
                    return m.contact && m.contact.kind==='runner-drift' && !m.reserved && !m.used && m.expires>now+2800 &&
                        m.winterSurface.valid() && Math.hypot(m.contact.x-v.x,m.contact.y-v.y-v.height*.4)<135;
                });
                if (!pile) return false;
                var x=pile.contact.x, y=pile.contact.y-v.height*.4, side=v.x<x?1:-1;
                if (!detailReachable(v,x-side*28,y) || !detailReachable(v,x+side*38,y)) return false;
                pile.reserved=true;
                beginWeatherAct(v,'drift-roll',now,3500,{mark:pile,x:x,y:y,side:side,valid:function () {
                    return visibleForecast() && marks.indexOf(pile)>=0 && pile.winterSurface.valid();
                },motion:rollDrift});
                return true;
            }

            /** Split the pile only on contact, then slide out on the opposite side. */
            function rollDrift(v,act,now) {
                if (!act.step) edgePose(v,act,'drift-runup',now);
                var offset=act.step==='drift-runup'?-28:act.step==='drift-tumble'?0:38;
                var move=walkTo(v,act.x+act.side*offset,act.y,act.step==='drift-belly'?85:145);
                if (move) return move;
                if (act.step==='drift-runup') {
                    v.node.style.setProperty('--drift-turn',(act.side*145)+'deg');
                    edgePose(v,act,'drift-tumble',now);
                } else if (act.step==='drift-tumble') {
                    act.mark.used=true; act.mark.node.setAttribute('data-gap','true');
                    edgePose(v,act,'drift-belly',now);
                } else endWeatherAct(v);
                return {};
            }

            /** Project the current lunar phase onto existing water, break it with a paw and let it settle. */
            function moonPaw(v,act,now) {
                var water=act.surface;
                if (!act.step) {
                    act.prop=winterMark('moon-glint',water.x,water.y,4600);
                    var curve=Math.cos(act.phase*Math.PI*2);
                    act.prop.node.style.setProperty('--lit-side',act.phase<.5?'50%':'0%');
                    act.prop.node.style.setProperty('--lit-curve',Math.abs(curve).toFixed(3));
                    act.prop.node.style.setProperty('--lit-fill',curve>=0?'#718398':'#fff9ce');
                    edgePose(v,act,'watch-moon',now);
                }
                if (act.step==='watch-moon') {
                    var move=walkTo(v,water.x+act.side*13,water.y-v.height*.38,105);
                    if (move) return move;
                    act.prop.node.setAttribute('data-ripple','true');
                    interactionEffect('pool-ripple',water.x,water.y,[{x:water.x,y:water.y}],800);
                    edgePose(v,act,'tap-moon',now);
                } else if (act.step==='tap-moon' && now-act.since>400) edgePose(v,act,'inspect-paw',now);
                else if (act.step==='inspect-paw') {
                    if (now-act.since>1350) endWeatherAct(v);
                    else {
                        var back=clamp(water.x+act.side*40,v.width/2,window.innerWidth-v.width/2);
                        return walkTo(v,back,v.y,80) || {};
                    }
                }
                return {};
            }

            /** Only the real tip at the mouth can be bitten, and a cold pause precedes ordinary meals. */
            function biteIcicle(v,act,now) {
                if (!act.step) edgePose(v,act,'reach-ice',now);
                if (act.step==='reach-ice') {
                    var move=walkTo(v,act.x,act.y,95);
                    if (move) return move;
                    if (!act.surface.biteTip(v.x,v.y+act.mouth)) { endWeatherAct(v); return {}; }
                    edgePose(v,act,'nibble-ice',now);
                } else if (act.step==='nibble-ice' && now-act.since>350) edgePose(v,act,'cold-teeth',now);
                else if (act.step==='cold-teeth') {
                    if (now-act.since>1100) endWeatherAct(v);
                    else {
                        var back=clamp(act.x+(act.x>pointer.x?38:-38),v.width/2,window.innerWidth-v.width/2);
                        return walkTo(v,back,Math.min(window.innerHeight-v.height/2,act.y+18),110) || {};
                    }
                }
                return {};
            }

            /** Watch the drawn cloud lanes while perched. A sunny spell opens the wings for take-off. */
            function sunWings(v,act,now) {
                if (!act.step) {
                    var move=walkTo(v,act.surface.x,act.surface.y,90);
                    if (move) return move;
                    edgePose(v,act,'bask-folded',now);
                }
                if (act.step==='sun-takeoff') {
                    if (now-act.since>600) {
                        if (v.perch) takeOff(v,now);
                        v.perchAfter=now+2500;
                        endWeatherAct(v);
                        return {};
                    }
                    return {dx:14,dy:-12,speed:45,cruise:true};
                }
                if (now<(act.checkAt || 0)) return {};
                act.checkAt=now+200;
                var covered=window.funnyWeather.sunCovered();
                if (covered===null) endWeatherAct(v);
                else if (covered && act.step!=='bask-shade') edgePose(v,act,'bask-shade',now);
                else if (!covered && (act.step==='bask-shade' || now-act.since>6000)) edgePose(v,act,'sun-takeoff',now);
                return {};
            }

            /** Match a zombie's actual dust with the snail's current ledge and walking height. */
            function startDustCrossing(v,now) {
                var p=v.perch, foot=v.y+v.height*.30;
                var dust=marks.find(function (m) {
                    var c=m.contact;
                    return c && c.kind==='dust' && m.owner && m.owner.character==='zombie' && !m.reserved && !m.wiped &&
                        m.expires>now+2400 && Math.abs(c.y-foot)<9 && Math.abs(c.x-v.x)<43 && c.x>=p.left+20 && c.x<=p.right-20;
                });
                if (!dust) return false;
                var sign=v.x<dust.contact.x?1:-1, to=dust.contact.x+sign*15;
                if (!detailReachable(v,to,v.y)) return false;
                dust.reserved=true;
                var hadWeather=visibleForecast();
                beginWeatherAct(v,'dust-crossing',now,3800,{mark:dust,x:to,y:v.y,side:sign,valid:function () {
                    if (v.perch!==p || !p.block.isConnected || performance.now()>=p.until || marks.indexOf(dust)<0 || (hadWeather && !visibleForecast())) return false;
                    if (performance.now()>=p.checkAt) {
                        p.checkAt=performance.now()+350;
                        var edge=p.block.getBoundingClientRect();
                        if (edge.left!==p.left || edge.top!==p.top || edge.width!==p.width || edge.height!==p.height) return false;
                    }
                    return true;
                },motion:wipeDust});
                return true;
            }

            /** Leave the clean slit on the track; the grey speck stays with the snail until it shakes. */
            function wipeDust(v,act,now) {
                if (!act.step) edgePose(v,act,'cross-dust',now);
                if (act.step==='cross-dust') {
                    var c=act.mark.contact;
                    if (!act.mark.wiped && (v.x-c.x)*act.side>=-5) {
                        act.mark.wiped=true;
                        act.mark.node.style.setProperty('--dust-angle',(-Math.atan2(c.toY-c.y,c.toX-c.x))+'rad');
                        act.mark.node.setAttribute('data-wiped','true');
                        v.node.setAttribute('data-dust-nose','true');
                    }
                    var move=walkTo(v,act.x,act.y,23);
                    if (move) return move;
                    edgePose(v,act,'shake-dust',now);
                } else if (now-act.since>680) endWeatherAct(v);
                return {};
            }

            /** Winter props share the normal trace budget, deadlines and page cleanup. */
            function winterMark(kind,x,y,life,surface) {
                var node=document.createElement('div');
                node.className='funny-winter-mark funny-'+kind;
                node.style.left=x+'px'; node.style.top=y+'px';
                if (kind==='frost-drawing' || kind==='angel-print') node.appendChild(sprite(kind));
                var mark=addMark(node,life,{kind:kind,x:x,y:y});
                mark.winterSurface=surface;
                return mark;
            }

            /** A buried mouse follows actual snow to an existing entrance; a watching cat strikes behind it. */
            function snowTunnel(v,hole,distance,now,delta) {
                var act=v.weatherAct, target=hole.contact;
                if (!act) {
                    if (v.weatherDone || now<v.tunnelProbe || distance<62 || distance>230 || !climate().snow ||
                        !visibleForecast() || !availableForEncounter(v,now) || !sceneAvailable(v,now) ||
                        (v.pursuit && !/^(cat|blackcat)$/.test(v.pursuit.other.character)) ||
                        segmentDistance(pointer.x,pointer.y,v.x,v.y,target.x,target.y)<140) return false;
                    v.tunnelProbe=now+350;
                    var api=window.funnyWeather, bank=api.surfaceNear && api.surfaceNear(v.x,v.y,'snow',38);
                    if (!bank || !bank.valid() || Math.abs(bank.y-target.y)>25 || Math.abs(v.y-bank.y)>35 ||
                        Math.min(v.x,target.x)<bank.left || Math.max(v.x,target.x)>bank.right || hole.expires-now<distance/65*1000+1000) return false;
                    var cat=v.pursuit ? v.pursuit.other : natureCompanions(v,['cat','blackcat'],now,220,1)[0];
                    if (v.pursuit) {
                        v.pursuit=cat.pursuit=null; encounterState(v,''); encounterState(cat,'');
                    }
                    beginWeatherAct(v,'snow-tunnel',now,4700,{hole:hole,surface:bank,valid:function () {
                        return visibleForecast() && climate().snow && marks.indexOf(hole)>=0;
                    }});
                    act=v.weatherAct; edgePose(v,act,'under-snow',now);
                    if (cat) {
                        var sign=target.x>v.x?1:-1;
                        beginWeatherAct(cat,'snow-pounce',now,3000,{turn:act.turn,mouse:v,x:v.x+sign*14,y:bank.y-cat.height*.38,motion:snowPounce,
                            valid:function () { return visibleForecast() && bank.valid() && v.weatherAct===act; }});
                    }
                }
                if (act.kind!=='snow-tunnel' || act.hole!==hole) return false;
                if (distance<12) {
                    if (act.step!=='tail-at-hole') edgePose(v,act,'tail-at-hole',now);
                    else if (now-act.since>=460) { endWeatherAct(v); enterMouseHole(v,target,now); v.node.setAttribute('data-snow-tail','true'); }
                } else {
                    var step=Math.min(distance,86*delta);
                    v.x+=(target.x-v.x)/distance*step; v.y+=(target.y-v.y)/distance*step;
                    v.node.style.setProperty('--mound-y',(act.surface.y-v.y)+'px');
                }
                return true;
            }

            /** Wait for the mound to move beyond the paw before striking its last position. */
            function snowPounce(v,act,now) {
                var move=walkTo(v,act.x,act.y,155);
                if (!act.step) edgePose(v,act,'watch-mound',now);
                if (act.step==='watch-mound' && move) return move;
                if (act.step==='watch-mound' && Math.abs(act.mouse.x-act.x)>17) edgePose(v,act,'miss-mound',now);
                if (act.step==='miss-mound' && now-act.since>680) endWeatherAct(v);
                return {};
            }

            /** Borrow the real gift ribbon once, or let a nearby cat watch the gremlin carrying it. */
            function playRibbon(v,act,now) {
                var ribbon=act.mark, c=ribbon.contact;
                var gust=clamp((now-act.born)/640,0,1)*24*act.side;
                var tip=c.x+gust;
                ribbon.node.style.setProperty('--ribbon-width',(17+Math.abs(gust))+'px');
                ribbon.node.style.setProperty('--ribbon-flip',String(act.side));
                if (!act.step) {
                    var move=walkTo(v,tip+v.width*.18,c.y-v.height*.33,140);
                    if (move) return move;
                    edgePose(v,act,'pin-ribbon',now);
                }
                if (act.step==='pin-ribbon' && now-act.since>520) {
                    ribbon.node.setAttribute('data-pinned','true');
                    ribbon.node.style.setProperty('--tip-height',Math.max(8, c.y-v.y+v.height*.09)+'px');
                    edgePose(v,act,'tickled-nose',now);
                }
                if (act.step==='tickled-nose' && now-act.since>920) endWeatherAct(v);
                return {};
            }

            /** Cross a deposited snow edge before the elf braces the actual box on the sleigh. */
            function steadyParcel(v,act,now) {
                if (act.leader) {
                    var sled=act.leader, trip=sled.weatherAct;
                    if (trip && trip.step==='tilted-box') {
                        var move=walkTo(v,sled.x+sled.width*.27,sled.y+v.height*.26,145);
                        if (!move && !trip.braced) {
                            trip.braced=now;
                            edgePose(v,act,'brace-box',now);
                        }
                        return move || {};
                    }
                    return {};
                }
                if (!act.step) {
                    var to=walkTo(v,act.surface.x,act.surface.y-v.height*.26,100);
                    if (to) return to;
                    edgePose(v,act,'tilted-box',now);
                }
                if (act.braced && act.step==='tilted-box' && now-act.braced>=520) {
                    edgePose(v,act,'box-secure',now);
                    edgePose(act.other,act.other.weatherAct,'tap-sleigh',now);
                    if (!v.silent && !act.other.silent) playSound('wood-tap');
                }
                if (act.step==='box-secure' && now-act.since>720) {
                    var roll=walkTo(v,act.surface.x+28,act.surface.y-v.height*.26,70);
                    if (roll) return roll;
                    endWeatherAct(v);
                }
                return {};
            }

            /** Perch on the sheltered antler until the deer's first step sends the bird aloft. */
            function antlerPerch(v,act,now) {
                if (act.leader) {
                    var bird=act.leader, visit=bird.weatherAct;
                    if (!visit) return {};
                    if (visit.step==='on-antler' && now-visit.since>1100) {
                        edgePose(v,act,'deer-step',now); edgePose(bird,visit,'leave-antler',now);
                    }
                    return act.step==='deer-step' ? walkTo(v,visit.deerX+12,visit.deerY,40) || {} : {};
                }
                var deer=act.other;
                var x=deer.x+(act.side>0?.29:.12)*deer.width, y=deer.y-deer.height*.38-v.height*.33;
                if (!act.step) {
                    var approach=walkTo(v,x,y,145);
                    if (approach) return approach;
                    v.x=x;v.y=y;act.deerX=deer.x;act.deerY=deer.y;
                    edgePose(v,act,'on-antler',now);edgePose(deer,deer.weatherAct,'eyes-up',now);
                }
                if (act.step==='leave-antler') {
                    var away=walkTo(v,act.deerX+act.side*85,act.deerY-105,150);
                    if (away) return away;
                    endWeatherAct(v);
                }
                return {};
            }

            /** The weather reports only a meteor actually drawn in a clear sky. */
            window.funnyEffects.meteor=function (x,y,travel) {
                if (!active() || !visibleForecast()) return;
                var now=performance.now(), watcher=visitors.find(function (v) {
                    return v.character==='casper' && !v.weatherAct && !v.weatherDone && freeForWeather(v,now) &&
                        sceneAvailable(v,now) && v.y>y && v.x>=x-150 && v.x<=x+travel+150;
                });
                if (!watcher) return;
                beginWeatherAct(watcher,'meteor-watch',now,3200,{x:x,travel:travel,motion:catchStarlight,valid:visibleForecast});
                edgePose(watcher,watcher.weatherAct,'follow-star',now);
            };

            /** Casper follows the streak, closes both hands, then checks the empty palms. */
            function catchStarlight(v,act,now) {
                var time=now-act.born, dx=act.x+act.travel*Math.min(1,time/2400)-v.x;
                v.node.style.setProperty('--star-look',clamp(dx/20,-8,8)+'deg');
                if (act.step==='follow-star' && time>=1400) edgePose(v,act,'catch-star',now);
                if (act.step==='catch-star' && time>=2150) edgePose(v,act,'empty-palms',now);
                return {};
            }

            /** Only a completed chase at a frozen edge can leave a patch of wolf breath. */
            function pantOnFrost(v,now) {
                var api=window.funnyWeather, sky=climate();
                if (v.weatherAct || v.weatherDone || !sceneAvailable(v,now) || !visibleForecast() ||
                    sky.temperature===null || sky.temperature>=0 || !api.surfaceNear) return false;
                var x=v.x, y=v.y-v.height*.12, frost=api.surfaceNear(x,y,'frost',42);
                if (!frost || !frost.thaw || !frost.thaw()) return false;
                interactionEffect('cold-breath',x,y,[{x:frost.x,y:frost.y}],1100);
                beginWeatherAct(v,'wolf-breath',now,1700,{surface:frost,valid:visibleForecast,motion:function () { return {}; }});
                edgePose(v,v.weatherAct,'warm-frost',now);
                return true;
            }

            /** Choose an existing rain deposit away from the pointer, using the current page snapshot. */
            function frogPool() {
                var sky=climate(), api=window.funnyWeather;
                if (!sky.rain || sky.temperature===null || sky.temperature<=12 || !visibleForecast() || !api.surfaceNear) return null;
                var x=pointer.x<window.innerWidth/2?window.innerWidth*.75:window.innerWidth*.25;
                var pond=api.surfaceNear(x,window.innerHeight*.55,'water',Math.hypot(window.innerWidth,window.innerHeight));
                // At a rainy edge leave room for the frog and its umbrella above the waterline.
                if (!pond || !pond.valid() || pond.right-pond.left<28 || pond.y<(skyBottom ? skyBottom+65 : 55)) return null;
                var at=clamp(pond.x,Math.max(28,pond.left+12),Math.min(window.innerWidth-28,pond.right-12));
                if (Math.hypot(at-pointer.x,pond.y-pointer.y)<165 || !sceneAvailable({x:at,y:pond.y},performance.now())) return null;
                return {x:at,y:pond.y,valid:pond.valid};
            }

            /** One tongue strike tracks its original point. A moving or departed mosquito can escape. */
            function frogHunt(v,act,now) {
                if (hideFromStork(v,act,now)) return {};
                var age=now-act.since;
                if (act.step==='pond-eyes' && age>=650) edgePose(v,act,'pond-wait',now);
                if (act.step==='pond-wait' && now>=(act.probeAt || 0)) {
                    act.probeAt=now+120;
                    var bug=visitors.find(function (p) {
                        return p.character==='mosquito' && !p.weatherAct && !p.pursuit && availableForEncounter(p,now) &&
                            Math.hypot(p.x-v.x,p.y-v.y)<=105 && segmentDistance(pointer.x,pointer.y,v.x,v.y,p.x,p.y)>125;
                    });
                    if (bug) {
                        act.struck=true;act.bug=bug;act.tip={x:bug.x,y:bug.y};
                        var dx=bug.x-v.x,dy=bug.y-v.y;
                        v.node.style.setProperty('--tongue-angle',Math.atan2(dy,dx)+'rad');
                        v.node.style.setProperty('--tongue-reach',Math.hypot(dx,dy)+'px');
                        edgePose(v,act,'tongue-strike',now);
                    } else if (age>5000) edgePose(v,act,'pond-dive',now);
                } else if (act.step==='tongue-strike' && age>=230) {
                    var prey=act.bug;
                    var hit=availableForEncounter(prey,now) && !prey.pursuit && !prey.weatherAct && Math.hypot(prey.x-act.tip.x,prey.y-act.tip.y)<18;
                    if (hit) {
                        takeOff(prey,now);prey.leaving=now;prey.leaveDuration=350;
                        prey.node.classList.add('funny-caught-insect');
                    }
                    edgePose(v,act,hit?'frog-gulp':'pond-miss',now);
                } else if ((act.step==='frog-gulp' || act.step==='pond-miss') && age>=420) {
                    edgePose(v,act,'pond-dive',now);
                } else if (act.step==='pond-dive' && age>=550) {
                    if (area && !v.landmarkDone && (visitGutter(v,now) || pageRoute(v,now))) { v.landmarkDone = true; return {}; }
                    endWeatherAct(v);v.leaving=now;v.leaveDuration=180;v.pondEscaped=true;
                    v.node.classList.add('funny-pond-gone');
                }
                return {};
            }

            /** Pick up to three fresh prints in walking order, each closer to the same open hole. */
            function wolfPrintRoute(v,hole,now) {
                var goal=hole.contact, previous={x:v.x,y:v.y+v.height*.42};
                var route=[], owner=null;
                for (var i=0;i<3;i++) {
                    var best=null, nearest=i?92:100;
                    marks.forEach(function (m) {
                        var c=m.contact;
                        if (!c || c.kind!=='paws' || !m.owner || m.owner.character!=='wolf' ||
                            (owner && owner!==m.owner) || m.ending || !uncovered(m,now) || m.expires-now<1800) return;
                        var gap=Math.hypot(previous.x-c.x,previous.y-c.y);
                        if (gap>=nearest || (i && gap<12) || Math.hypot(c.x-goal.x,c.y-goal.y)+5>=Math.hypot(previous.x-goal.x,previous.y-goal.y) ||
                            segmentDistance(pointer.x,pointer.y,previous.x,previous.y,c.x,c.y)<135) return;
                        best=m;nearest=gap;
                    });
                    if (!best) break;
                    route.push(best);owner=best.owner;previous=best.contact;
                }
                return route;
            }

            /** A mouse can hide its small prints in an actual wolf's trail en route to its hole. */
            function hideMouseTracks(v,hole,now,delta) {
                var act=v.weatherAct;
                if (!act) {
                    if (v.weatherDone || now<(v.printProbe || 0) || !climate().snow || !visibleForecast() ||
                        !sceneAvailable(v,now) || !availableForEncounter(v,now) || v.fear || v.pair || v.reactionUntil ||
                        (v.pursuit && !/^(cat|blackcat)$/.test(v.pursuit.other.character)) || hole.expires-now<3500) return false;
                    v.printProbe=now+350;
                    var route=wolfPrintRoute(v,hole,now);
                    if (route.length<2) return false;
                    var small=marks.slice().reverse().find(function (m) {return m.owner===v && m.contact && m.contact.kind==='paws' && !m.ending;});
                    var kitten=v.pursuit?v.pursuit.other:natureCompanions(v,['cat','blackcat'],now,220,1)[0];
                    if (v.pursuit) {
                        v.pursuit=kitten.pursuit=null;encounterState(v,'');encounterState(kitten,'');
                    }
                    beginWeatherAct(v,'hidden-tracks',now,3200,{hole:hole,route:route,index:0});
                    act=v.weatherAct;edgePose(v,act,'step-in-print',now);
                    if (kitten) {
                        beginWeatherAct(kitten,'lost-tracks',now,3500,{turn:act.turn,small:small,big:route[0],motion:inspectTracks});
                    } else act.clue={small:small,until:now+4200};
                }
                if (act.kind!=='hidden-tracks') return false;
                var print=act.route[act.index];
                if (!visibleForecast() || marks.indexOf(print)<0 || !uncovered(print,now)) {endWeatherAct(v);return false;}
                var dx=print.contact.x-v.x,dy=print.contact.y-v.height*.42-v.y,dist=Math.hypot(dx,dy);
                if (dist>3) {
                    var step=Math.min(dist,delta*145);v.x+=dx/dist*step;v.y+=dy/dist*step;
                } else if (now>=(act.pauseUntil || 0)) {
                    if (!act.index && act.clue) print.hiddenMouse=act.clue;
                    act.index++;act.pauseUntil=now+140;
                    if (act.index===act.route.length) {endWeatherAct(v);v.trail=null;}
                }
                return true;
            }

            /** The cat investigates the last tiny paw marks and draws back from the larger print. */
            function inspectTracks(v,act,now) {
                if (act.big.ending || marks.indexOf(act.big)<0) {endWeatherAct(v);return {};}
                var small=act.small && marks.indexOf(act.small)>=0 && !act.small.ending && act.small.contact;
                if (!act.step || (act.step==='sniff-mouse-print' && !small)) {
                    var sniff=small && segmentDistance(pointer.x,pointer.y,v.x,v.y,small.x,small.y)>125;
                    edgePose(v,act,sniff?'sniff-mouse-print':'inspect-wolf-print',now);
                }
                if (act.step==='fold-paw') {if (now-act.since>550) endWeatherAct(v);return {};}
                var point=act.step==='sniff-mouse-print'?small:act.big.contact;
                var move=walkTo(v,point.x-v.width*.12,point.y-v.height*.36,145);
                if (move) return move;
                edgePose(v,act,act.step==='sniff-mouse-print'?'inspect-wolf-print':'fold-paw',now);return {};
            }

            /** A frog in a sun shower reacts to the moving footprint of a flying stork's rendered shadow. */
            function hideFromStork(v,act,now) {
                if (act.shadowSeen && !/^(sink-mouth|under-shadow|one-eye)$/.test(act.step)) return false;
                var shade=visitors.some(function (s) {
                    if (s.character!=='stork' || !s.shadow || s.launched || s.leaving || s.exiting || s.perch) return false;
                    var dx=(s.x+s.shadowOffset-act.surface.x)/(s.width*.44);
                    var dy=(s.y+s.height*.46-act.surface.y)/12;
                    return dx*dx+dy*dy<=1;
                });
                if (shade && !act.shadowSeen && /^(pond-eyes|pond-wait|tongue-strike)$/.test(act.step)) {
                    act.shadowSeen=true;act.bug=null;edgePose(v,act,'sink-mouth',now);
                }
                if (act.step==='sink-mouth' && now-act.since>280) edgePose(v,act,'under-shadow',now);
                if (act.step==='under-shadow' && !shade && now-act.since>300) edgePose(v,act,'one-eye',now);
                if (act.step==='one-eye' && now-act.since>380) edgePose(v,act,act.struck?'pond-dive':'pond-eyes',now);
                return /^(sink-mouth|under-shadow|one-eye)$/.test(act.step);
            }

            /** A weighted web dips until the owner tugs the flake off its strand. */
            function snowyWeb(v,act,now) {
                var web=act.mark,hit=act.hit;
                if (!act.step) edgePose(v,act,'snow-on-silk',now);
                if (act.step==='snow-on-silk') {
                    var move=walkTo(v,hit.x+v.width*.15,hit.y-v.height*.12,125);
                    if (move) return move;
                    if (now-act.since<440) return {};
                    web.node.setAttribute('data-web-flake','released');
                    edgePose(v,act,'silk-recoil',now);
                    if (!v.silent) playSound('silk-pluck');
                }
                if (now-act.since>850) endWeatherAct(v);
                return {};
            }

            /** A nearby elf reaches the scarf; a lone snowman lowers it with two distinct pulls. */
            function scarfGust(v,act,now) {
                if (act.leader) {
                    if (act.step==='tuck-scarf') return {};
                    var man=act.leader, move=walkTo(v,man.x+act.leader.weatherAct.side*42,man.y+3,130);
                    if (move) return move;
                    if (now-man.weatherAct.born>=600) {
                        edgePose(v,act,'tuck-scarf',now);edgePose(man,man.weatherAct,'scarf-clear',now);
                    }
                    return {};
                }
                if (!act.step) edgePose(v,act,'scarf-over-eyes',now);
                if (!act.other && act.step==='scarf-over-eyes' && now-act.since>580) edgePose(v,act,'first-tug',now);
                if (act.step==='first-tug' && now-act.since>480) edgePose(v,act,'scarf-clear',now);
                if (act.step==='scarf-clear' && now-act.since>650) endWeatherAct(v);
                return {};
            }

            /** A leaf can ground only on the same ledge after its visible deposit drains. */
            function groundedBoat(v,act,now) {
                if (!act.step) {
                    if (act.boat.flatten) act.boat.flatten();
                    edgePose(v,act,'last-paddle',now);
                }
                if (act.step==='last-paddle' && now-act.since>470) edgePose(v,act,'look-at-keel',now);
                if (act.step==='look-at-keel' && now-act.since>450) {
                    act.landX=clamp(v.x+(act.toX>act.x?32:-32),act.surface.left,act.surface.right);
                    edgePose(v,act,'step-ashore',now);
                }
                if (act.step==='step-ashore') {
                    var move=walkTo(v,act.landX,act.y-4,85);
                    if (move) return move;
                    v.perchAfter=now+500;endWeatherAct(v);
                }
                return {};
            }

            /** Brake before the visible crack, look down, then walk around its nearest end. */
            function bypassCrack(v,act,now) {
                if (!act.step) edgePose(v,act,'belly-brake',now);
                var x=act.edgeX,y=act.edgeY,speed=130;
                if (act.step==='peer-in-ice') {
                    if (now-act.since>420) edgePose(v,act,'waddle-around',now);
                    return {};
                }
                if (act.step==='waddle-around') {x=act.aroundX;y=act.edgeY;speed=90;}
                if (act.step==='past-crack') {x=act.aroundX;y=act.beyondY;speed=85;}
                var move=walkTo(v,x,y,speed);
                if (move) return move;
                if (act.step==='past-crack') endWeatherAct(v);
                else edgePose(v,act,act.step==='belly-brake'?'peer-in-ice':'past-crack',now);
                return {};
            }

            /** The first visible gust after a hedgehog peeks carries a single loose leaf. */
            window.funnyEffects.gust = function (direction) {
                if (!active() || direction.speed < 10) return;
                var now = performance.now();
                visitors.forEach(function (v) {
                    if (v.character !== 'hedgehog' || v.shedAt || v.coatPose !== 'peeking' || !availableForEncounter(v, now)) return;
                    v.shedAt = now;
                    v.node.setAttribute('data-shed', 'true');
                    v.node.style.setProperty('--coat-drift', (direction.x * 65) + 'px');
                    v.node.style.setProperty('--coat-rise', (direction.y * 38 - 16) + 'px');
                });
            };

            /** The walking pile uncovers its face, sheds a leaf downwind and curls when a wolf passes. */
            function leafCoat(v,now) {
                var age=now-v.born, safe=availableForEncounter(v,now) && !v.pursuit && !v.fear;
                var wolf=safe && visitors.some(function (w) {
                    return w.character==='wolf' && !w.launched && !w.leaving && !w.exiting && Math.hypot(w.x-v.x,w.y-v.y)<155;
                });
                var pose=wolf?'curled':age<2000?'pile':'peeking';
                if (!wolf && v.shedAt) pose=now-v.shedAt<850?'windblown':'one-leaf';
                if (v.coatPose!==pose) {v.coatPose=pose;v.node.setAttribute('data-leaf-coat',pose);}
                return !!wolf;
            }

            /** A vampire tests the light at a real ledge and crosses to a different ledge under a passing cloud. */
            function cloudCrossing(v,act,now) {
                if (!act.step) edgePose(v,act,'test-sun',now);
                if (act.step==='test-sun' && now-act.since>400) edgePose(v,act,'wait-cloud',now);
                if (now>=(act.probe || 0)) {act.probe=now+120;act.covered=window.funnyWeather.sunCovered();}
                if (act.step==='wait-cloud' && act.covered) edgePose(v,act,'cross-shade',now);
                if (act.step==='cross-shade' && act.covered===false) {
                    edgePose(v,act,'cloak-last-steps',now);
                    v.cloak=sprite('vampire-cloak');v.cloak.setAttribute('class','funny-vampire-cloak');v.node.appendChild(v.cloak);
                }
                if (act.step==='cross-shade' || act.step==='cloak-last-steps') {
                    var move=walkTo(v,act.target.x,act.target.y,act.covered?145:185);
                    if (move) return move;
                    v.sunShelter=act.target;edgePose(v,act,'next-shade',now);
                    if (v.cloak) {v.cloak.remove();v.cloak=null;}
                }
                if (act.step==='next-shade' && now-act.since>520) endWeatherAct(v);
                return {};
            }

            /** Borrow only a descending drop whose path actually reaches the hole or the waiting paw. */
            function dropAbove(x,y) {
                var api=window.funnyWeather, drop=api.dripNear && api.dripNear(x,y-20,55);
                if (!drop || !drop.valid()) return null;
                var p=drop.position();
                return Math.abs(x-p.x)<16 && p.y<=y && (!drop.bottom || drop.bottom>=y-3) && drop.reserve()?drop:null;
            }

            /** Two different drops make the false alarm; a returning mouse or a lost hole ends the wait. */
            function wetPaw(v,act,now) {
                var hole=act.mark.contact;
                if (act.step==='shake-wet-paw') {
                    if (now-act.since>420) edgePose(v,act,'look-at-drip',now);
                } else if (act.step==='look-at-drip') {
                    if (now-act.since>650) endWeatherAct(v);
                } else if (act.step==='listen-at-hole') {
                    var move=walkTo(v,hole.x+act.side*v.width*.23,hole.y-v.height*.30,140);
                    if (move) return move;
                    edgePose(v,act,'offer-paw',now);
                } else {
                    if (!act.drop && now>=(act.probe || 0)) {act.probe=now+100;act.drop=dropAbove(hole.x,hole.y);}
                    if (!act.drop) return {};
                    if (!act.drop.valid()) {act.drop.release();act.drop=null;return {};}
                    var pt=act.drop.position();
                    if (pt.y>=hole.y-3 && act.drop.catch()) {
                        act.drop.release();act.drop=null;
                        interactionEffect('pool-ripple',hole.x,hole.y,[{x:hole.x,y:hole.y}],480);
                        if (!act.step) edgePose(v,act,'listen-at-hole',now);
                        else {edgePose(v,act,'shake-wet-paw',now);if (!v.silent) playSound('paw-drop');}
                    }
                }
                return {};
            }

            /** Drift the detachable label from its original corner while the closed gift keeps its normal lifetime. */
            function giftTag(gift,now) {
                var tag = gift.tag;
                if (tag.done) return;
                if (!tag.free) {
                    if (wind.speed < 10 || now - gift.born <= 2000 || !visibleForecast()) return;
                    tag.free = now;
                    tag.fromX = gift.x + gift.width * .24;
                    tag.fromY = gift.y + gift.height * .08;
                    tag.dx = wind.x * 72;
                    tag.dy = wind.y * 30 - 18;
                    gift.node.setAttribute('data-tag', 'loose');
                }
                if (!tag.carried) {
                    var progress = clamp((now - tag.free) / 1200, 0, 1);
                    tag.x = clamp(tag.fromX + tag.dx * progress, 12, window.innerWidth - 12);
                    tag.y = clamp(tag.fromY + tag.dy * progress - 16 * Math.sin(progress * Math.PI), 10, window.innerHeight - 10);
                }
                tag.node.style.left = (tag.x - gift.x + gift.width / 2) + 'px';
                tag.node.style.top = (tag.y - gift.y + gift.height / 2) + 'px';
            }

            /** Carry the loose tag by hand and press all four corners without opening the gift. */
            function returnLabel(v,act,now) {
                var gift=act.gift,tag=gift.tag,x=gift.x+gift.width*.24,y=gift.y+gift.height*.08;
                if (!act.step) edgePose(v,act,'chase-tag',now);
                if (act.step==='chase-tag') {
                    var reach=walkTo(v,tag.x-v.width*.22,tag.y+5,150);if (reach) return reach;
                    tag.carried=true;edgePose(v,act,'carry-tag',now);
                }
                if (act.step==='carry-tag') {
                    tag.x=v.x+v.width*.22;tag.y=v.y-5;
                    var back=walkTo(v,x-v.width*.22,y+5,125);if (back) return back;
                    tag.done=true;tag.carried=false;
                    tag.node.style.removeProperty('left');tag.node.style.removeProperty('top');
                    gift.node.setAttribute('data-tag','attached');edgePose(v,act,'press-corners',now);
                }
                if (act.step==='press-corners') {
                    var corner=Math.min(3,Math.floor((now-act.since)/240));
                    tag.node.style.setProperty('--press-x',corner%2?'85%':'15%');
                    tag.node.style.setProperty('--press-y',corner<2?'15%':'85%');
                    if (now-act.since>960) {gift.node.setAttribute('data-tag','smooth');endWeatherAct(v);}
                }
                return {};
            }

            /** The two abdominal lanterns share one clock, with a call, a reply and one common pulse. */
            function lanternReply(v,act,now) {
                var host=act.leader?act.leader.weatherAct:act;
                if (!host) return {};
                var t=now-host.born,reply=!!act.leader;
                var lit=t<260 || (t>440 && t<700);
                if (reply) lit=t>900 && t<1580;
                if (t>1840 && t<2220) lit=true;
                var pose=t<800?'lantern-call':t<1700?'lantern-answer':t<2300?'lantern-together':'lantern-farewell';
                if (act.step!==pose) edgePose(v,act,pose,now);
                v.node.style.setProperty('--belly-light',lit?'1':'0.12');
                if (t<2300) return {};
                if (t>3150) {if (!reply) endWeatherAct(v);return {};}
                return {dx:reply?-host.side:host.side,dy:-.4,speed:57,cruise:true};
            }

            /** Poke a real hanging bead along its ledge and down the collar. Only an already-due rain split may follow. */
            function collarDrop(v,act,now) {
                var bead=act.bead;
                if (!act.step) {
                    var move=walkTo(v,act.x,bead.y+v.height*.42,145);
                    if (move) return move;
                    edgePose(v,act,'poke-bead',now);
                }
                var age=now-act.since;
                if (act.step==='poke-bead') {
                    var p=clamp(age/480,0,1);bead.move(bead.x+(act.back-bead.x)*p,bead.y+2);
                    if (p===1) edgePose(v,act,'down-collar',now);
                } else if (act.step==='down-collar') {
                    var fall=clamp(age/360,0,1);bead.move(act.back,bead.y+2+fall*v.height*.36);
                    if (fall===1) {
                        bead.spill();act.spilled=true;edgePose(v,act,'blame-ledge',now);
                        if (now>=v.rainSplitAfter && !(now<v.dryUntil) && climate().rain && multiplyImp(v,now,true,true)) {
                            var copy=visitors[visitors.length-1];
                            copy.from={x:v.x,y:v.y};copy.destination={x:clamp(v.x+act.side*42,32,window.innerWidth-32),y:v.y-5};
                            copy.collarCopy=true;copy.node.setAttribute('data-collar-copy','true');
                        } else if (now>=v.rainSplitAfter) v.rainSplitAfter=now+random(12000,18000);
                    }
                } else if (act.step==='blame-ledge' && age>1700) endWeatherAct(v);
                return {};
            }


            /** Keep each encounter tied to actors, traces and surfaces already on the page. */
            function weatherMeeting(v,now,sky) {
                var api=window.funnyWeather, kind=v.character;
                if ((kind==='cat' || kind==='blackcat') && sky.rain && visibleForecast()) {
                    var hole=marks.find(function (m) {
                        return m.contact && m.contact.kind==='hole' && !m.reserved && !m.ending && m.expires-now>1600 &&
                            Math.hypot(m.contact.x-v.x,m.contact.y-v.y)<160 &&
                            segmentDistance(pointer.x,pointer.y,v.x,v.y,m.contact.x,m.contact.y)>140;
                    });
                    var empty=function () {
                        return marks.indexOf(hole)>=0 && !hole.ending && !visitors.some(function (mouse) {
                            return mouse.character==='mouse' && Math.hypot(mouse.x-hole.contact.x,mouse.y-hole.contact.y)<50;
                        });
                    };
                    var drop=hole && empty() && dropAbove(hole.contact.x,hole.contact.y);
                    if (drop) {
                        hole.reserved=true;
                        beginWeatherAct(v,'wet-hole',now,Math.min(9000,hole.expires-now),{mark:hole,drop:drop,
                            side:v.x<hole.contact.x?-1:1,motion:wetPaw,valid:function () { return visibleForecast() && climate().rain && empty(); }});
                        return true;
                    }
                }
                if (kind==='imp' && sky.rain && visibleForecast() && api.hangingDropNear) {
                    var bead=api.hangingDropNear(v.x,v.y-v.height*.4,90);
                    if (bead) {
                        var inward=bead.x<(bead.left+bead.right)/2?1:-1, collar=bead.x+inward*15;
                        if (segmentDistance(pointer.x,pointer.y,v.x,v.y,collar,bead.y+v.height*.42)>140) {
                            beginWeatherAct(v,'collar-drop',now,4800,{bead:bead,x:collar,side:inward,back:clamp(collar+inward*10,bead.left,bead.right),
                                motion:collarDrop,valid:function () {return visibleForecast() && climate().rain && (v.weatherAct.spilled || bead.valid());}});
                            return true;
                        }
                        bead.release();
                    }
                }
                if (kind==='elf' && visibleForecast()) {
                    var gift=visitors.find(function (item) {
                        var tag=item.tag;
                        return tag && tag.free && !tag.done && !tag.owner && !item.leaving && item.born+item.lifetime-now>2200 &&
                            Math.hypot(tag.x-v.x,tag.y-v.y)<190 && segmentDistance(pointer.x,pointer.y,v.x,v.y,tag.x,tag.y)>140;
                    });
                    if (gift) {
                        gift.tag.owner=v;
                        beginWeatherAct(v,'gift-label',now,5300,{gift:gift,motion:returnLabel,valid:function () {return visibleForecast() && !gift.leaving && visitors.indexOf(gift)>=0;}});
                        return true;
                    }
                }
                if (kind==='firefly' && visibleForecast() && sky.temperature>=15 && !sky.rain && new Date().getHours()>=18) {
                    var friend=natureCompanions(v,['firefly'],now,220,1)[0];
                    if (friend) {
                        startForecastPair(v,friend,'lantern-reply',now,3450,{side:v.x<friend.x?-1:1,motion:lanternReply,valid:visibleForecast});
                        return true;
                    }
                }
                if ((kind==='cat' || kind==='blackcat') && sky.snow) {
                    var print=marks.find(function (m) { return m.hiddenMouse && m.hiddenMouse.until>now && !m.ending && uncovered(m,now) &&
                        Math.hypot(m.contact.x-v.x,m.contact.y-v.y)<205 && segmentDistance(pointer.x,pointer.y,v.x,v.y,m.contact.x,m.contact.y)>130; });
                    if (print) {
                        beginWeatherAct(v,'lost-tracks',now,2900,{big:print,small:print.hiddenMouse.small,motion:inspectTracks});
                        print.hiddenMouse=null;return true;
                    }
                }
                if (kind==='snowman' && v.outfit==='scarf' && wind.speed>=18 && Math.abs(wind.x)>.3 && visibleForecast()) {
                    var helper=natureCompanions(v,['elf'],now,165,1)[0], side=helper ? Math.sign(helper.x-v.x)||1 : Math.sign(wind.x);
                    // Let a nearby elf finish shivering before the snowman takes the solo turn.
                    if (!helper && visitors.some(function (elf) {
                        return elf.character==='elf' && elf.reaction==='shiver' && !elf.weatherDone && !elf.pursuit &&
                            Math.hypot(v.x-elf.x,v.y-elf.y)<165 && availableForEncounter(elf,now);
                    })) return false;
                    var props={side:side,motion:scarfGust,valid:visibleForecast};
                    if (helper) startForecastPair(v,helper,'scarf-gust',now,3900,props);
                    else beginWeatherAct(v,'scarf-gust',now,2600,props);
                    return true;
                }
                if (kind==='sleigh') {
                    if (sky.snow && visibleForecast() && api.surfaceNear) {
                        var elf=natureCompanions(v,['elf'],now,200,1)[0];
                        var bank=elf && api.surfaceNear(v.x+v.width*.19,v.y+v.height*.26,'snow',65);
                        if (bank && bank.valid() && segmentDistance(pointer.x,pointer.y,elf.x,elf.y,bank.x+v.width*.32,bank.y)>140) {
                            startForecastPair(v,elf,'loose-parcel',now,5200,{surface:bank,motion:steadyParcel,valid:visibleForecast});
                            return true;
                        }
                    }
                    var mouse=natureCompanions(v,['mouse'],now,160,1,true)[0];
                    if (!mouse) return false;
                    var hole=mouse.holeTarget && mouse.holeTarget.contact;
                    var sign=hole && Math.abs(hole.x-v.x)>20 ? Math.sign(hole.x-v.x) : (v.x>window.innerWidth/2?-1:1);
                    var x=clamp(v.x+sign*90,80,window.innerWidth-80);
                    var y=clamp(hole && Math.abs(hole.y-v.y)<80 ? hole.y : v.y+(v.y>window.innerHeight/2?-48:48),55,window.innerHeight-55);
                    if (segmentDistance(pointer.x,pointer.y,v.x,v.y,x,y)<145) return false;
                    mouse.holeTarget=null;
                    mouse.node.setAttribute('data-hole-running','');
                    v.node.style.setProperty('--runner-facing',String(sign)); mouse.node.style.setProperty('--runner-facing',String(sign));
                    startForecastPair(v,mouse,'runner-ride',now,6400,{x:x,y:y,sign:sign,motion:runnerRide});
                    return true;
                }
                if (kind==='robin') {
                    if (sky.temperature!==null && sky.temperature<=8 && wind.speed>=14 && Math.abs(wind.x)>=.3) {
                        var deer=natureCompanions(v,['deer'],now,180,1)[0];
                        if (deer && deer.y>110) {
                            var side=wind.x>0?1:-1;
                            startForecastPair(v,deer,'antler-perch',now,5400,{side:side,motion:antlerPerch,valid:function () {
                                return wind.speed>=14 && wind.x*side>.2;
                            }});
                            return true;
                        }
                    }
                    var edge=shadeSpot(v,'top');
                    if (!edge || visitors.some(function (p) { return p!==v && Math.hypot(p.x-edge.x,p.y-edge.y)<48; })) return false;
                    beginWeatherAct(v,'robin-perch',now,6100,{surface:edge,motion:robinPerch});
                    return true;
                }
                if ((kind!=='deer' && kind!=='penguin') || !visibleForecast()) return false;
                if (kind==='deer' && sky.snow && api.corniceNear) {
                    var snow=api.corniceNear(v.x+v.width*.16,v.y+v.height*.39,75);
                    if (!snow || segmentDistance(pointer.x,pointer.y,v.x,v.y,snow.x,snow.y)<140) return false;
                    beginWeatherAct(v,'cornice',now,3200,{surface:snow,motion:hoofCornice,valid:visibleForecast});
                    return true;
                }
                if (kind!=='penguin' || bearNear(v)) return false;
                var prints=marks.filter(function (m) {
                    return m.contact && m.owner && m.owner.character==='polarbear' && m.contact.kind==='paws' &&
                        !m.ending && !m.reserved && !m.followed && m.expires-now>=2400 && uncovered(m,now);
                });
                var trail=[];
                // A lone print from another bear cannot hide a complete trail behind it.
                for (var i=0;i<prints.length && trail.length<3;i++) {
                    trail=[];
                    for (var j=i;j<prints.length && trail.length<3;j++) {
                        var mark=prints[j], c=mark.contact, prev=trail.length ? trail[trail.length-1].contact : v;
                        if (mark.owner!==prints[i].owner) continue;
                        var gap=Math.hypot(prev.x-c.x,prev.y-c.y);
                        if (gap>(trail.length?110:145) || (trail.length && gap<12) ||
                            segmentDistance(pointer.x,pointer.y,prev.x,prev.y,c.x,c.y)<135) continue;
                        trail.push(mark);
                    }
                }
                if (trail.length!==3) return false;
                trail.forEach(function (m) { m.reserved=true; });
                beginWeatherAct(v,'bear-steps',now,5200,{prints:trail,index:0,motion:bearSteps,valid:function () {
                    var next=v.weatherAct.index;
                    return visibleForecast() && !bearNear(v) && trail.every(function (m,i) { return i<next || (marks.indexOf(m)>=0 && uncovered(m,performance.now())); });
                }});
                return true;
            }

            /** Snow covers a paw in nine seconds, matching its visible CSS transition. */
            function uncovered(mark,now) {
                return mark.node.getAttribute('data-weathering')!=='cover' || now-mark.born<9000;
            }

            /** Nearby bears keep priority for the ordinary chase. */
            function bearNear(v) {
                return visitors.some(function (p) { return p.character==='polarbear' && !p.leaving && Math.hypot(v.x-p.x,v.y-p.y)<230; });
            }

            /** The driver waits for boarding, turns once and lets a rider hop to a real open hole. */
            function runnerRide(v,act,now) {
                var driver=act.leader, move;
                if (driver) {
                    var trip=driver.weatherAct;
                    if (!trip) return {};
                    var x=driver.x-trip.sign*driver.width*.34, y=driver.y+driver.height*.26-v.height*.28;
                    if (trip.hole) {
                        if (trip.hole.ending || marks.indexOf(trip.hole)<0) { endWeatherAct(v); return {}; }
                        var c=trip.hole.contact;
                        move=walkTo(v,c.x,c.y,185);
                        if (move || now-act.since<460) return move || {};
                        endWeatherAct(v); enterMouseHole(v,c,now);
                        return {};
                    }
                    move=walkTo(v,x,y,trip.boarded?210:145);
                    if (!move && !trip.boarded) { trip.boarded=true; edgePose(v,act,'on-runner',now); }
                    return move || {};
                }
                if (act.boarded && act.step==='sled-turn') act.other.node.style.setProperty('--runner-tail',(Math.sin((now-act.since)/72)*23)+'deg');
                if (!act.boarded) return walkTo(v,act.x-act.sign*66,v.y,20) || {};
                if (act.hole) {
                    if (marks.indexOf(act.hole)<0 || act.hole.ending) endWeatherAct(v);
                    return {};
                }
                if (!act.step) {
                    move=walkTo(v,act.x,v.y,105);
                    if (move) return move;
                    edgePose(v,act,'sled-turn',now); edgePose(act.other,act.other.weatherAct,'tail-in-wind',now);
                }
                // Let the turn and the fluttering tail read before a nearby entrance takes over.
                if (now-act.since<460) return walkTo(v,act.x+act.sign*12,act.y,55) || {};
                act.hole=marks.find(function (m) {
                    return m.contact && m.contact.kind==='hole' && !m.ending && m.expires-now>900 &&
                        Math.hypot(act.other.x-m.contact.x,act.other.y-m.contact.y)<115 &&
                        segmentDistance(pointer.x,pointer.y,act.other.x,act.other.y,m.contact.x,m.contact.y)>135;
                });
                if (act.hole) { edgePose(act.other,act.other.weatherAct,'hop-to-hole',now); return {}; }
                move=walkTo(v,act.x+act.sign*20,act.y,74);
                if (move) return move;
                if (now-act.since>1200) endWeatherAct(v);
                return {};
            }

            /** The weight transfers only after the front hoof actually reaches this patch. */
            function hoofCornice(v,act,now) {
                if (!act.step) {
                    var move=walkTo(v,act.surface.x-v.width*.16,act.surface.y-v.height*.39,100);
                    if (move) return move;
                    edgePose(v,act,'hoof-down',now);
                }
                if (!act.collected && now-act.since>260) {
                    if (!act.surface.breakOff()) { endWeatherAct(v); return {}; }
                    act.collected=true; edgePose(v,act,'cornice-falls',now);
                } else if (act.collected && now-act.since>900) endWeatherAct(v);
                return {};
            }

            /** Follow the bear's own prints in order, with one jump and a belly landing at the third. */
            function bearSteps(v,act,now) {
                var poses=['long-step','second-step','belly-hop'];
                if (!act.step) edgePose(v,act,poses[0],now);
                if (act.index===3) {
                    if (now-act.since>650) endWeatherAct(v);
                    return {};
                }
                var c=act.prints[act.index].contact, move=walkTo(v,c.x,c.y-v.height*.4,act.index===2?118:84);
                if (move) return move;
                if (!act.footAt) act.footAt=now;
                if (now-act.footAt>190) {
                    act.prints[act.index].followed=true; act.index++; act.footAt=0;
                    edgePose(v,act,act.index===3?'belly-print':poses[act.index],now);
                }
                return {};
            }

            /** Follow one incoming drop to the shell. A near miss releases it to the forecast. */
            function startShellDrop(v,now) {
                var x=v.x-v.width*.14,y=v.y-v.height*.25,drop=window.funnyWeather.dripNear(x,y,58);
                if (!drop) return false;
                var pos=drop.position(), perch=v.perch;
                if (Math.abs(pos.x-x)>15 || pos.y>y+7 || !drop.reserve()) return false;
                beginWeatherAct(v,'shell-drop',now,3600,{drop:drop,perch:perch,motion:shellDrop,valid:function () {
                    if (!visibleForecast() || v.perch!==perch || !perch.block.isConnected || !climate().rain) return false;
                    var r=perch.block.getBoundingClientRect();
                    return r.left===perch.left && r.right===perch.right && r.top===perch.top && r.height===perch.height && performance.now()<perch.until;
                }});
                return true;
            }

            /** Roll from the shell to the nose, then over the nearest end of the same ledge. */
            function shellDrop(v,act,now) {
                var perch=act.perch;
                if (!act.step) {
                    if (!act.drop.valid()) { endWeatherAct(v); return {}; }
                    var pos=act.drop.position(), shell=v.y-v.height*.25;
                    if (pos.y<shell-6) return {};
                    if (pos.y>shell+15 || !act.drop.catch()) { endWeatherAct(v); return {}; }
                    act.bead=document.createElement('i'); act.bead.className='funny-shell-bead';
                    act.bead.setAttribute('aria-hidden','true');stage.appendChild(act.bead);
                    act.from=v.x; edgePose(v,act,'rain-on-shell',now);
                }
                var t=clamp((now-act.since)/850,0,1), x,y;
                if (act.step==='rain-on-shell') {
                    v.x=clamp(act.from+6*t,perch.left+12,perch.right-12);
                    x=v.x+v.width*(-.14+.46*t); y=v.y-v.height*.25-4*Math.sin(Math.PI*t);
                    if (t===1) {
                        act.noseX=x;act.noseY=y;act.edge=Math.abs(x-perch.right)<Math.abs(x-perch.left)?perch.right:perch.left;
                        v.node.setAttribute('data-shell','true'); edgePose(v,act,'wet-feelers',now);
                    }
                } else {
                    var travel=clamp((now-act.since)/680,0,1), fall=clamp((now-act.since-680)/450,0,1);
                    x=act.noseX+(act.edge-act.noseX)*travel;
                    y=act.noseY+(perch.block.getBoundingClientRect().top-act.noseY)*travel+36*fall*fall;
                    if (fall===1) { endWeatherAct(v); return {}; }
                }
                act.bead.style.left=x+'px';act.bead.style.top=y+'px';return {};
            }

            /** Settle on a free edge and take one still-visible crumb from a nearby bite. */
            function robinPerch(v,act,now) {
                var edge=act.surface,move;
                if (!act.step) {
                    move=walkTo(v,edge.x,edge.y+6,145);
                    if (move) return move;
                    edgePose(v,act,climate().temperature!==null && climate().temperature<=8?'puff-feathers':'perch-robin',now);
                }
                var facing=wind.speed>=16 && Math.abs(wind.x)>.2 ? (wind.x>0?'left':'right') : '';
                if ((v.node.getAttribute('data-robin-face') || '')!==facing) v.node.setAttribute('data-robin-face',facing);
                if (act.step==='peck-crumb') {
                    if (now-act.since>520) endWeatherAct(v);
                    return {};
                }
                if (now-act.since<600) return {};
                var food=act.food;
                if (!food || !food.node.isConnected || !food.node.children.length || food.node.getAttribute('data-swept')) {
                    if (now<act.searchAt) return {};
                    act.searchAt=now+300;
                    food=act.food=nearbyDebris(v,135,true).find(function (item) {
                        return item.node && item.node.isConnected && item.node.children.length && item.x>=edge.rect.left && item.x<=edge.rect.right &&
                            Math.abs(item.y-edge.rect.top)<35 && segmentDistance(pointer.x,pointer.y,v.x,v.y,item.x,item.y)>135;
                    });
                    if (!food) return {};
                }
                var x=food.x+(v.node.getAttribute('data-robin-face')==='left'?1:-1)*v.width*.34;
                move=walkTo(v,x,edge.y+6,110);
                if (move) return move;
                food.node.children[food.node.children.length-1].remove();
                if (!food.node.children.length) food.clear();
                edgePose(v,act,'peck-crumb',now);return {};
            }

            /** Select an existing festive prop or a pair of sufficiently wide, nearby banks. */
            function winterEncounter(v,now,sky) {
                var kind=v.character, other, api=window.funnyWeather;
                var cat=kind==='cat' || kind==='blackcat';
                if (kind==='imp' || (cat && wind.speed>=10 && Math.abs(wind.x)>.25)) {
                    var ribbon=marks.find(function (mark) {
                        return mark.contact && mark.contact.kind==='gift-ribbon' && !mark.reserved && mark.expires-now>2700 &&
                            Math.hypot(mark.contact.x-v.x,mark.contact.y-v.y)<255 &&
                            segmentDistance(pointer.x,pointer.y,v.x,v.y,mark.contact.x,mark.contact.y)>125;
                    });
                    if (!ribbon) return false;
                    // The visitor nearest the loose end reaches it first, regardless of spawn order.
                    var tip=ribbon.contact, distance=Math.hypot(v.x-tip.x,v.y-tip.y);
                    if (visitors.some(function (other) {
                        var canPlay=other.character==='imp' || (wind.speed>=10 && Math.abs(wind.x)>.25 &&
                            (other.character==='cat' || other.character==='blackcat'));
                        return other!==v && canPlay && !other.weatherDone && !other.weatherAct && freeForWeather(other,now) &&
                            Math.hypot(other.x-tip.x,other.y-tip.y)<distance && sceneAvailable(other,now) &&
                            segmentDistance(pointer.x,pointer.y,other.x,other.y,tip.x,tip.y)>125;
                    })) return false;
                    ribbon.reserved=true;
                    if (cat) {
                        beginWeatherAct(v,'ribbon-paw',now,5000,{mark:ribbon,side:wind.x>0?1:-1,motion:playRibbon,
                            valid:function () { return marks.indexOf(ribbon)>=0 && !ribbon.ending; }});
                        return true;
                    }
                    beginWeatherAct(v,'gift-ribbon',now,5500,{mark:ribbon,motion:unwrapRibbon,valid:function () { return marks.indexOf(ribbon)>=0; }});
                    return true;
                }
                if (!visibleForecast()) return false;
                if (kind==='deer' && weather.indexOf('fog')>=0) {
                    other=natureCompanions(v,['sleigh'],now,235,1)[0];
                    if (!other) return false;
                    startForecastPair(v,other,'fog-bell',now,5000,{motion:fogBell,valid:function () { return visibleForecast() && weather.indexOf('fog')>=0; }});
                    return true;
                }
                if (kind==='snowmaiden' && !sky.snow && sky.temperature!==null && sky.temperature<0) return startFrostStar(v,now);
                if (!sky.snow || !api.surfaceNear || (kind!=='elf' && kind!=='penguin') || wind.speed>=24) return false;
                var bank=api.surfaceNear(v.x,v.y+v.height*.4,'snow',82);
                if (!bank || !bank.valid() || segmentDistance(pointer.x,pointer.y,v.x,v.y,bank.x,bank.y)<140) return false;
                if (kind==='penguin') {
                    // Paired penguins keep their shared slide; a lone penguin needs room for both wings.
                    if (bank.right-bank.left<Math.max(145,v.width*1.65) || visitors.some(function (p) { return p!==v && p.character==='penguin' && !p.leaving && Math.hypot(p.x-v.x,p.y-v.y)<245; }) ||
                        marks.some(function (m) { return m.contact && m.contact.kind==='snow-groove' && !m.followed && Math.hypot(v.x-m.contact.x,v.y-m.contact.y)<150; })) return false;
                    if (v.prefersAngel===undefined) v.prefersAngel=Math.random()<0.55;
                    if (!v.prefersAngel) return false;
                    var x=clamp(bank.x,bank.left+v.width*.5,bank.right-v.width*.5);
                    beginWeatherAct(v,'snow-angel',now,5600,{surface:bank,x:x,motion:makeAngel,valid:visibleForecast});
                } else {
                    var dry=api.surfaceNear(bank.x,bank.y,'dry',110);
                    if (!dry || !dry.valid() || dry.right-dry.left<55 || Math.hypot(dry.x-bank.x,dry.y-bank.y)<15 ||
                        segmentDistance(pointer.x,pointer.y,bank.x,bank.y,dry.x,dry.y)<140) return false;
                    beginWeatherAct(v,'boot-clean',now,6200,{surface:bank,dry:dry,motion:cleanBoots,valid:function () { return visibleForecast() && dry.valid(); }});
                }
                return true;
            }

            /** Pull the visible ribbon from its original box until it springs onto the two ears. */
            function unwrapRibbon(v,act,now) {
                var c=act.mark.contact, sign=v.x<c.x?-1:1;
                if (!act.step) {
                    var move=walkTo(v,c.x+sign*12,c.y-v.height*.22,140);
                    if (move) return move;
                    act.sign=sign; edgePose(v,act,'pull-ribbon',now);
                }
                if (act.step==='pull-ribbon') {
                    var extension=clamp((now-act.since)/850,0,1)*32;
                    act.mark.node.style.setProperty('--ribbon-width',(16+extension)+'px');
                    act.mark.node.style.setProperty('--ribbon-flip',String(act.sign));
                    if (now-act.since<900) return walkTo(v,c.x+act.sign*(12+extension),c.y-v.height*.22,65) || {};
                    act.mark.node.style.visibility='hidden'; edgePose(v,act,'ribbon-ears',now);
                    var cat=visitors.find(function (p) { return (p.character==='cat' || p.character==='blackcat') && !p.weatherAct &&
                        freeForWeather(p,now) && Math.hypot(v.x-p.x,v.y-p.y)<210; });
                    if (cat) { cat.node.style.setProperty('--gaze-side',v.x<cat.x?'-1':'1');react(cat,'watch-ribbon',now); }
                } else if (now-act.since>1350) {
                    act.finished=true; removeMark(act.mark); endWeatherAct(v);
                }
                return {};
            }

            /** The deer follows one quiet bell on the actual sleigh and can read its swing in silent mode. */
            function fogBell(v,act,now) {
                if (act.leader) {
                    if (!act.step) {
                        edgePose(v,act,'swing-bell',now);
                        if (!v.silent && !act.leader.silent) playSound('sleigh-bell');
                    }
                    return {};
                }
                if (!act.step) {
                    v.node.style.setProperty('--bell-ear',act.other.x<v.x?'-28deg':'28deg');
                    edgePose(v,act,'listen-bell',now);
                }
                if (now-act.born<650) return {};
                var sled=act.other, dx=v.x-sled.x, dy=v.y-sled.y, gap=Math.hypot(dx,dy)||1;
                if (gap>(v.width+sled.width)*.43+6) return {dx:-dx,dy:-dy,speed:108};
                if (act.step!=='fog-peek') edgePose(v,act,'fog-peek',now);
                else if (now-act.since>700) endWeatherAct(v);
                return {};
            }

            /** Follow the five strokes with the mitten on a frosted edge. Cold slowly refills the groove. */
            function startFrostStar(v,now) {
                var api=window.funnyWeather, bank=visibleForecast() && api.surfaceNear && api.surfaceNear(v.x,v.y,'frost',105);
                if (!bank || !bank.valid() || bank.right-bank.left<40) return false;
                var x=clamp(bank.x,bank.left+19,bank.right-19), y=bank.y+8;
                if (segmentDistance(pointer.x,pointer.y,v.x,v.y,x-v.width*.28,y)<140) return false;
                beginWeatherAct(v,'frost-star',now,5500,{surface:bank,x:x,y:y,motion:drawStar,valid:visibleForecast});
                return true;
            }

            /** Move the mitten along the same pentagram that opens in the frost mask. */
            function drawStar(v,act,now) {
                if (act.step==='admire-star') {
                    var back=walkTo(v,act.x-v.width*.65,act.y-v.height*.16,66);
                    if (back) return back;
                    endWeatherAct(v);
                    return {};
                }
                if (!act.step) {
                    var move=walkTo(v,act.x-v.width*.28,act.y-v.height*.13,105);
                    if (move) return move;
                    act.prop=winterMark('frost-drawing',act.x,act.y,8200,act.surface);
                    edgePose(v,act,'trace-star',now);
                }
                if (marks.indexOf(act.prop)<0) { endWeatherAct(v); return {}; }
                var t=clamp((now-act.since)/1500,0,1), stroke=Math.min(4,Math.floor(t*5)), part=t*5-stroke;
                var from=(-90+stroke*144)*Math.PI/180, to=from+Math.PI*.8;
                v.node.style.setProperty('--finger-x',((Math.cos(from)*(1-part)+Math.cos(to)*part)*11*120/v.width)+'px');
                v.node.style.setProperty('--finger-y',((Math.sin(from)*(1-part)+Math.sin(to)*part)*11*100/v.height)+'px');
                act.prop.node.style.setProperty('--star-dash',String(1-t));
                if (t===1) {
                    act.prop.node.appendChild(sprite('refrost-stroke'));
                    act.prop.node.setAttribute('data-filled','true');
                    act.prop=null;
                    edgePose(v,act,'admire-star',now);
                }
                return {};
            }

            /** The flippers sweep twice; the penguin steps off its own print before snow covers it. */
            function makeAngel(v,act,now) {
                var y=act.surface.y-v.height*.36;
                if (!act.step) {
                    var move=walkTo(v,act.x,y,115);
                    if (move) return move;
                    edgePose(v,act,'angel-wings',now);
                }
                if (act.step==='angel-wings') {
                    var t=Math.min(1,(now-act.since)/1580);
                    v.node.style.setProperty('--flipper-turn',(Math.pow(Math.sin(t*Math.PI*2),2)*48)+'deg');
                    if (t===1) {
                        winterMark('angel-print',act.x,act.surface.y-4,8200,act.surface);
                        edgePose(v,act,'stand-up',now);
                    }
                } else {
                    var side=act.x-act.surface.left>act.surface.right-act.x?-1:1;
                    var exit=walkTo(v,act.x+side*v.width*.68,y-8,85);
                    if (exit) return exit;
                    endWeatherAct(v);
                }
                return {};
            }

            /** Three diminishing prints follow actual footfalls on the dry ledge. */
            function cleanBoots(v,act,now) {
                var dry=act.dry, move;
                if (!act.step) {
                    move=walkTo(v,act.surface.x,act.surface.y-v.height*.4,115);
                    if (move) return move;
                    act.sign=dry.x<=(dry.left+dry.right)/2?1:-1;
                    act.start=clamp(dry.x,dry.left+6+(act.sign<0?36:0),dry.right-6-(act.sign>0?36:0));
                    act.prints=0; edgePose(v,act,'wet-boots',now);
                }
                if (act.step==='wet-boots') {
                    var x=act.start+act.sign*act.prints*17;
                    move=walkTo(v,x,dry.y-v.height*.4,92);
                    if (move) return move;
                    var print=winterMark('wet-boot',x,dry.y+(act.prints%2)*2,3500,dry);
                    print.node.style.setProperty('--wet-ink',String(.85-act.prints*.26));
                    if (++act.prints===3) edgePose(v,act,'tap-boots',now);
                } else if (now-act.since>620) {
                    winterMark('boot-snow',v.x,dry.y-6,1200,dry); endWeatherAct(v);
                }
                return {};
            }

            /** Walk within broom reach before gathering, then hold still as the wind returns the crumbs. */
            function broomCrumbs(v,act,now) {
                var move=walkTo(v,act.crumbs.x+v.width*.38,act.crumbs.y-v.height*.32,100);
                if (move && Math.hypot(move.dx,move.dy)>32) return move;
                endWeatherAct(v);
                if (sweepDebris(v,now,true)) rememberTrick(v);
                return {};
            }

            /** Calm local nights let a firefly see its own light on existing water. */
            function quietNight() {
                var hour = new Date().getHours(), saved=options.forecast;
                return (hour >= 18 || hour < 6) && wind.speed < 12 && !(saved && saved.expires>Date.now() && /^thunder/.test(saved.icon));
            }

            /** Blink twice in sync with the reflected sprite, then touch the original waterline. */
            function poolLight(v, act, now) {
                var pool = act.surface, move;
                if (!act.step) {
                    move = walkTo(v,pool.x,pool.y-v.height*.55,98);
                    if (move) return move;
                    var image = document.createElement('div');
                    image.className = 'funny-pool-reflection funny-light-reflection';
                    image.style.left = pool.x+'px'; image.style.top = pool.y+'px'; image.appendChild(sprite(v.character));
                    act.prop = addMark(image,act.until-now,{kind:'reflection',x:pool.x,y:pool.y});
                    act.prop.reserved = true;
                    edgePose(v,act,'signal-pool',now);
                }
                if (act.step === 'signal-pool') {
                    if (now-act.since >= 1180) edgePose(v,act,'touch-pool',now);
                } else if (act.step === 'touch-pool') {
                    move = walkTo(v,pool.x,pool.y-v.height*.20,50);
                    if (move) return move;
                    if (marks.indexOf(act.prop)>=0) removeMark(act.prop);
                    act.prop = null;
                    interactionEffect('bath-ripple',pool.x,pool.y,[{x:pool.x,y:pool.y}],820);
                    edgePose(v,act,'broken-reflection',now);
                } else if (now-act.since >= 620) endWeatherAct(v);
                return {};
            }

            /** A sunny cat dozes while the ordinary fly lands, tickles one ear and takes off before the paw. */
            function noseFly(v, act, now) {
                var cat = act.leader || v, host = cat.weatherAct;
                if (!host) return {};
                var fly = host.other, ginger = cat.character === 'cat';
                var x = cat.x-(ginger ? .085 : 0)*cat.width, y = cat.y-(ginger ? .02 : .06)*cat.height;
                if (act.leader) {
                    if (!host.step || host.step === 'nap' || host.step === 'twitch-ear') return walkTo(v,x,y-v.height*.04,155) || {};
                    return walkTo(v,host.escapeX,host.escapeY,190) || {};
                }
                if (!act.step) edgePose(v,act,'nap',now);
                if (act.step === 'nap' && now-act.since>360 && Math.hypot(fly.x-x,fly.y+fly.height*.04-y)<6) {
                    edgePose(v,act,'twitch-ear',now);
                } else if (act.step === 'twitch-ear' && now-act.since>500) {
                    var away = Math.atan2(y-pointer.y,x-pointer.x);
                    act.escapeX = clamp(x+Math.cos(away)*90,fly.width,window.innerWidth-fly.width);
                    act.escapeY = clamp(y+Math.sin(away)*90,fly.height,window.innerHeight-fly.height);
                    edgePose(v,act,'fly-away',now);
                } else if (act.step === 'fly-away' && now-act.since>230) edgePose(v,act,'paw-on-nose',now);
                else if (act.step === 'paw-on-nose' && now-act.since>800) {
                    cat.chaseAfter = now+1500;
                    endWeatherAct(v);
                }
                return {};
            }

            /** Borrow the actual airborne leaf and release it from the same antler into the current wind. */
            function antlerLeaf(v,act,now) {
                if (!act.step) edgePose(v,act,'leaf-snag',now);
                var tilt = act.step === 'shake-antlers' ? Math.sin((now-act.since)/58)*5 : 0;
                act.leaf.move(v.x+v.width*.2+tilt,v.y-v.height*.33);
                if (act.step === 'leaf-snag' && now-act.since>500) edgePose(v,act,'shake-antlers',now);
                else if (act.step === 'shake-antlers' && now-act.since>650) endWeatherAct(v);
                return {};
            }

            /** Find a sufficiently long snowy ledge, or follow the first bird's real unfinished groove. */
            function startSnowRun(v,now) {
                var trail = marks.find(function (m) {
                    return m.contact && m.contact.kind==='snow-groove' && m.ready && !m.followed && m.expires-now>2200 && m.surface.valid() &&
                        Math.hypot(v.x-m.contact.x,v.y+v.height*.32-m.contact.y)<150;
                });
                var api = window.funnyWeather;
                var bank = trail ? trail.surface : api && api.surfaceNear && api.surfaceNear(v.x,v.y+v.height*.38,'snow',85);
                if (!bank || !bank.valid() || !(bank.right-bank.left>=100)) return false;
                var start = trail ? trail.contact.x : clamp(bank.x,bank.left+10,bank.right-10);
                var sign = trail ? trail.sign : (bank.right-start>=start-bank.left ? 1 : -1);
                var length = trail ? trail.length+18 : Math.min(85,(sign>0 ? bank.right-start : start-bank.left)-28);
                var y = bank.y-v.height*.32;
                if (length<40 || segmentDistance(pointer.x,pointer.y,v.x,v.y,start,y)<140 ||
                    segmentDistance(pointer.x,pointer.y,start,y,start+sign*(length+(trail?0:18)),y)<140) return false;
                if (trail) trail.followed = true;
                beginWeatherAct(v,'snow-run',now,4800,{surface:bank,motion:snowRun,trail:trail,follower:!!trail,x:start,y:y,sign:sign,length:length,
                    valid:function () { return climate().snow && (!trail || marks.indexOf(trail)>=0); }});
                return true;
            }

            /** Lengthen the visible groove only up to the belly, then let fresh snow cover it. */
            function snowRun(v,act,now) {
                var move;
                if (!act.step) {
                    move = walkTo(v,act.x,act.y,108);
                    if (move) return move;
                    if (!act.trail) {
                        var node = document.createElement('div'); node.className = 'funny-snow-groove';
                        node.style.left = act.x+'px'; node.style.top = act.surface.y+'px';
                        node.style.setProperty('--groove-side',String(act.sign));
                        act.trail = addMark(node,8500,{kind:'snow-groove',x:act.x,y:act.surface.y});
                        act.trail.surface=act.surface; act.trail.sign=act.sign; act.trail.length=act.length;
                    }
                    v.node.style.setProperty('--belly-turn',(act.sign*70)+'deg');
                    edgePose(v,act,act.follower?'follow-groove':'carve-groove',now);
                }
                if (marks.indexOf(act.trail)<0) { endWeatherAct(v); return {}; }
                var distance = Math.min(act.length,Math.abs(v.x-act.x));
                act.trail.node.style.width = Math.max(act.follower ? act.trail.length : 0,distance)+'px';
                move = walkTo(v,act.x+act.sign*act.length,act.y,act.follower?145:110);
                if (move) return move;
                act.trail.node.style.width=act.length+'px'; act.trail.ready=true;
                endWeatherAct(v);
                return {};
            }

            /** Detect a wingtip or a falling runoff drop touching one of this spider's woven strands. */
            function startWebSignal(v,now,sky) {
                if (v.fear || v.pair || v.pursuit || v.reactionUntil || wind.speed>=24) return false;
                var web = marks.find(function (m) { return m.owner===v && m.woven && !m.ending && !m.broken && !m.reserved && m.expires-now>2000; });
                if (!web || distanceToMark(web.contact,v.x,v.y)>225) return false;
                var c=web.contact, dx=c.toX-c.x, dy=c.toY-c.y, hit, drop;
                var checkAt=0, anchored=true;
                function intact() {
                    var at=performance.now();
                    if (at>=checkAt) {checkAt=at+300;anchored=webAnchorsStable(c);}
                    return marks.indexOf(web)>=0 && !web.broken && !web.ending && anchored;
                }
                var api=window.funnyWeather;
                if (sky.snow && visibleForecast() && api.catchWebFlake && intact() &&
                    segmentDistance(pointer.x,pointer.y,v.x,v.y,(c.x+c.toX)/2,(c.y+c.toY)/2)>160) {
                    hit=api.catchWebFlake(c);
                    if (hit) {
                        if (v.perch) {takeOff(v,now);v.fleeUntil=0;}
                        web.reserved=true;web.node.setAttribute('data-web-flake','caught');
                        web.node.style.setProperty('--flake-at',(hit.t*100)+'%');
                        beginWeatherAct(v,'snowy-web',now,3800,{mark:web,hit:hit,motion:snowyWeb,valid:function () {
                            return visibleForecast() && intact();
                        }});
                        return true;
                    }
                }
                var fly=visitors.find(function (f) { return f.character==='fly' && !f.weatherAct && !f.weatherDone &&
                    freeForWeather(f,now) && sceneAvailable(f,now) && distanceToMark(c,f.x,f.y)<115; });
                if (fly) {
                    var t=clamp(((fly.x-c.x)*dx+(fly.y-c.y)*dy)/(dx*dx+dy*dy),0,1);
                    hit={x:c.x+t*dx,y:c.y+t*dy};
                } else if (sky.rain && window.funnyWeather && window.funnyWeather.dripNear) {
                    drop=window.funnyWeather.dripNear((c.x+c.toX)/2,(c.y+c.toY)/2,95);
                    if (!drop || !drop.valid()) return false;
                    var p=drop.position();
                    if (p.x<Math.min(c.x,c.toX)-3 || p.x>Math.max(c.x,c.toX)+3) return false;
                    hit={x:p.x,y:Math.abs(dx)<1 ? Math.min(c.y,c.toY) : c.y+clamp((p.x-c.x)/dx,0,1)*dy};
                    if (p.y>hit.y+4 || hit.y-p.y>65) return false;
                } else return false;
                if (segmentDistance(pointer.x,pointer.y,v.x,v.y,hit.x,hit.y)<135 || (drop && !drop.reserve())) return false;
                if (v.perch) { takeOff(v,now); v.fleeUntil=0; }
                web.reserved=true;
                var props={mark:web,drop:drop,hit:hit,motion:webSignal,valid:function () {
                    return intact() && (!drop || climate().rain);
                }};
                if (fly) startForecastPair(v,fly,'web-signal',now,3200,props);
                else beginWeatherAct(v,'web-signal',now,3300,props);
                return true;
            }

            /** A drop earns a small pluck. A fly shakes the whole strand and flees as the spider rushes in. */
            function webSignal(v,act,now) {
                if (act.leader) {
                    var host=act.leader.weatherAct;
                    if (!host) return {};
                    if (!host.step) return walkTo(v,host.hit.x,host.hit.y,135) || {};
                    if (host.mark.contact.menu) {
                        if (now-host.since < 660) {
                            if (!act.step) edgePose(v,act,'snagged',now);
                            return {};
                        }
                        if (act.step === 'snagged') edgePose(v,act,'slip-free',now);
                    } else if (now-host.since<240) return {};
                    return walkTo(v,host.escapeX,host.escapeY,195) || {};
                }
                if (!act.step) {
                    if (act.drop) {
                        if (!act.drop.valid()) { endWeatherAct(v); return {}; }
                        if (act.drop.position().y<act.hit.y-3) return {};
                        if (!act.drop.catch()) { endWeatherAct(v); return {}; }
                    } else {
                        if (distanceToMark(act.mark.contact,act.other.x,act.other.y)>act.other.width*.40) return {};
                        var angle=Math.atan2(act.other.y-pointer.y,act.other.x-pointer.x);
                        act.escapeX=clamp(act.other.x+Math.cos(angle)*95,v.width,window.innerWidth-v.width);
                        act.escapeY=clamp(act.other.y+Math.sin(angle)*95,v.height,window.innerHeight-v.height);
                    }
                    var signal=act.drop?'test-strand':'rush-strand';
                    act.mark.node.setAttribute('data-signal',signal);
                    edgePose(v,act,act.drop?'rain-on-web':signal,now);
                }
                if (act.step === 'rain-on-web') {
                    var reach=walkTo(v,act.hit.x+v.width*.19,act.hit.y+v.height*.04,100);
                    if (reach) return reach;
                    edgePose(v,act,'test-strand',now);
                }
                if (!act.drop) {
                    var move=walkTo(v,act.hit.x,act.hit.y,175);
                    if (move) return move;
                }
                if (now-act.since>(act.drop?650:act.mark.contact.menu?1300:850)) endWeatherAct(v);
                return {};
            }

            /** A real stork carries the loop on its beak and hangs the two figures below a real edge. */
            function tasselFlight(v, act, now) {
                var ribbon = act.leader || v, host = ribbon.weatherAct;
                if (!host) return {};
                var bird = host.other, edge = host.surface, move;
                var beakX = bird.width*0.45, beakY = -bird.height*0.23, loopY = -ribbon.height*0.40;
                if (act.leader) {
                    if (!host.step) return walkTo(bird,ribbon.x-beakX,ribbon.y+loopY-beakY,150) || {};
                    if (host.step === 'on-beak') return walkTo(bird,edge.x-beakX,edge.rect.bottom-beakY,125) || {};
                    return walkTo(bird,edge.x-beakX-18,edge.rect.bottom-beakY-15,70) || {};
                }
                if (!act.step) {
                    move = walkTo(bird,v.x-beakX,v.y+loopY-beakY,150);
                    if (move) return {};
                    edgePose(v,act,'on-beak',now);
                }
                if (act.step === 'on-beak') {
                    move = walkTo(bird,edge.x-beakX,edge.rect.bottom-beakY,125);
                    v.x = bird.x+beakX; v.y = bird.y+beakY-loopY;
                    if (move) return {};
                    edgePose(v,act,'hanging',now);
                }
                v.x = edge.x; v.y = edge.rect.bottom-loopY;
                var swing = Math.sin((now-act.since)/280)*Math.min(10,wind.speed*0.4);
                v.node.style.setProperty('--funny-pizho-turn',(swing+wind.x*3)+'deg');
                v.node.style.setProperty('--funny-penda-turn',(swing*0.75+wind.x*4)+'deg');
                if (now-act.since > 1600) endWeatherAct(v);
                return {};
            }

            /** Splash twice at the original waterline; a second chick waits for both ripples. */
            function birdBath(v, act, now) {
                var leader = act.leader;
                if (leader) {
                    var host = leader.weatherAct;
                    if (!host || host.step !== 'bath-done') return {};
                    var side = v.x < leader.x ? -1 : 1;
                    if (!act.step) edgePose(v,act,'bath-turn',now);
                    return walkTo(v,host.surface.x+side*(v.width+leader.width)*0.38,host.surface.y-v.height*0.44,70) || {};
                }
                var pool = act.surface, move = walkTo(v,pool.x,pool.y-v.height*0.44,95);
                if (!act.step && move) return move;
                if (!act.step) edgePose(v,act,'dip-toe',now);
                var age = now-act.since;
                if (act.step === 'dip-toe' && age >= 500 || act.step === 'flap-once' && age >= 410) {
                    edgePose(v,act,act.step === 'dip-toe' ? 'flap-once' : 'flap-twice',now);
                    interactionEffect('bath-ripple',pool.x,pool.y,[{x:pool.x,y:pool.y}],820);
                    interactionEffect('shed-drops',pool.x,pool.y,[{x:pool.x-16,y:pool.y-15},{x:pool.x+19,y:pool.y-13}],550);
                } else if (act.step === 'flap-twice' && age >= 400) edgePose(v,act,'bath-done',now);
                else if (act.step === 'bath-done' && age >= 1100) endWeatherAct(v);
                if (act.step === 'flap-once' || act.step === 'flap-twice') {
                    var lift = Math.sin(Math.PI*clamp((now-act.since)/380,0,1));
                    v.node.style.setProperty('--funny-chick-flap',(1-1.85*lift).toFixed(2));
                }
                return {};
            }

            /** Two outward arcs and a single reflected arc travel between the bat and the block. */
            function batEcho(v, act, now) {
                var edge = act.surface, move;
                if (!act.step) {
                    move = walkTo(v,edge.x,edge.y-22,95);
                    if (move) return move;
                    edgePose(v,act,'send-echo',now);
                    interactionEffect('echo-out',v.x,v.y,[{x:edge.x,y:edge.rect.top},{x:edge.x,y:edge.rect.top}],600);
                } else if (act.step === 'send-echo' && now-act.since >= 530) {
                    edgePose(v,act,'hear-echo',now);
                    interactionEffect('echo-back',edge.x,edge.rect.top,[{x:v.x,y:v.y}],370);
                } else if (act.step === 'hear-echo' && now-act.since >= 350) {
                    edgePose(v,act,act.opening < v.x ? 'fold-left' : 'fold-right',now);
                } else if (act.step === 'fold-left' || act.step === 'fold-right') {
                    move = walkTo(v,act.opening,edge.y-12,130);
                    if (move) return move;
                    edgePose(v,act,'clear-edge',now);
                } else if (act.step === 'clear-edge') {
                    move = walkTo(v,act.opening,Math.min(window.innerHeight-v.height,edge.rect.bottom+12),115);
                    if (move) return move;
                    endWeatherAct(v);
                }
                return {};
            }

            /** Align the deer's muzzle with the carrot, brush off its cap, then let the snowman turn away. */
            function carrotNudge(v, act, now) {
                if (act.leader) return {};
                var man = act.other, x = man.x+man.width*0.14+v.width*0.40, y = man.y-man.height*0.10+v.height*0.16;
                v.node.style.setProperty('--funny-deer-face','-1');
                var move;
                if (!act.step || act.step === 'try-carrot') {
                    move = walkTo(v,x,y,100);
                    if (move) return move;
                    if (!act.step) {
                        man.noseSnow = 0; man.node.style.setProperty('--funny-carrot-snow','0');
                        edgePose(v,act,'brush-carrot',now);
                        interactionEffect('cooling-flakes',x-v.width*0.4,y-v.height*0.16,[{x:x-v.width*0.4,y:y+10}],650);
                    } else {
                        edgePose(v,act,'miss-carrot',now);
                        edgePose(man,man.weatherAct,'turn-head',now);
                    }
                } else if (act.step === 'brush-carrot' && now-act.since >= 300) {
                    move = walkTo(v,x+22,y-4,75);
                    if (move) return move;
                    edgePose(v,act,'try-carrot',now);
                } else if (act.step === 'miss-carrot' && now-act.since >= 850) endWeatherAct(v);
                return {};
            }

            /** Only a recent rendered lightning flash can charge fur; both ears must meet for one click. */
            function sparkMotion(v, act, now) {
                var leader = act.leader || v, host = leader.weatherAct;
                if (!host) return {};
                var sign = host.sign, other = host.other;
                if (host.step === 'discharge') {
                    if (now-host.since > 380) { endWeatherAct(v); return {}; }
                    return {dx:v === leader ? -sign : sign,dy:0,speed:55,cruise:true};
                }
                if (act.leader) return {};
                var move = walkTo(v,other.x-sign*(v.width+other.width)*0.46,other.y+(v.height-other.height)*0.16,110);
                if (move) return move;
                edgePose(v,act,'discharge',now);
                [v,other].forEach(function (actor) { actor.staticUntil = 0; actor.node.setAttribute('data-static',''); });
                var x = (v.x+sign*v.width*0.46+other.x-sign*other.width*0.46)/2, y = other.y-other.height*0.16;
                interactionEffect('ear-spark',x,y,[{x:x,y:y}],260);
                if (!v.silent && !other.silent) playSound('static-click');
                return {};
            }

            /** Read wind as the direction air travels: a source upwind sends scent towards the wolf. */
            function windScent(v, act, now) {
                var move;
                if (!act.step) edgePose(v,act,'nose-up',now);
                if (act.step === 'nose-up' && now-act.since >= 450) {
                    var dot = (v.x-act.origin.x)*wind.x+(v.y-act.origin.y)*wind.y;
                    act.x = v.x; act.y = v.y;
                    act.away = Math.atan2(v.y-pointer.y,v.x-pointer.x);
                    act.toX = clamp(v.x-wind.x*65,v.width,window.innerWidth-v.width);
                    act.toY = clamp(v.y-wind.y*65,v.height,window.innerHeight-v.height);
                    edgePose(v,act,dot > 0 ? 'upwind' : 'circle-scent',now);
                } else if (act.step === 'upwind') {
                    move = walkTo(v,act.toX,act.toY,75);
                    if (move) return move;
                    endWeatherAct(v);
                } else if (act.step === 'circle-scent') {
                    var t = Math.min(1,(now-act.since)/1150)*2*Math.PI;
                    if (t < 2*Math.PI) {
                        var outward = 12*(1-Math.cos(t)), sideways = 15*Math.sin(t);
                        return walkTo(v,act.x+outward*Math.cos(act.away)-sideways*Math.sin(act.away),
                            act.y+outward*Math.sin(act.away)+sideways*Math.cos(act.away),95) || {};
                    }
                    edgePose(v,act,'last-scent',now);
                } else if (act.step === 'last-scent') {
                    if (act.track && marks.indexOf(act.track) >= 0 && !act.track.ending) {
                        move = walkTo(v,act.track.contact.x,act.track.contact.y-v.height*0.42,100);
                        if (move) return move;
                    }
                    edgePose(v,act,'give-up',now);
                } else if (act.step === 'give-up' && now-act.since > 500) endWeatherAct(v);
                return {};
            }

            /** Probe only nearby actors and real props. All stages use the ordinary animation clock. */
            function startEdgeScene(v, now, sky) {
                if (now-v.born < 1800 || now < v.edgeProbeAt) return false;
                var kind = v.character;
                if (['cat','blackcat','spiders','zombie','snowmaiden','butterfly','martenitsa','chick','bat','deer','imp','firefly','penguin','witch','elf','sleigh','robin','snowman'].indexOf(kind) < 0) return false;
                v.edgeProbeAt = now + 350;
                if (kind === 'spiders') return startWebSignal(v,now,sky) || startSilkRide(v, now);
                if (!freeForWeather(v, now)) return false;
                if (weatherMeeting(v,now,sky) || forecastEncounter(v,now,sky) || winterEncounter(v,now,sky)) return true;
                if (kind === 'witch' && !v.trickDone && wind.speed>=8) {
                    var crumbs=nearbyDebris(v,190,true).find(function (item) {
                        return segmentDistance(pointer.x,pointer.y,v.x,v.y,item.x+v.width*.38,item.y-v.height*.32)>135;
                    });
                    if (crumbs) {
                        beginWeatherAct(v,'broom-crumbs',now,4800,{crumbs:crumbs,motion:broomCrumbs});
                        return true;
                    }
                }
                if (kind === 'deer' && wind.speed >= 10) {
                    var api = window.funnyWeather, leaf = api && api.flyingLeafNear && api.flyingLeafNear(v.x+v.width*.2,v.y-v.height*.33,22);
                    if (leaf) {
                        beginWeatherAct(v,'antler-leaf',now,2100,{leaf:leaf,valid:leaf.valid,motion:antlerLeaf});
                        return true;
                    }
                }
                if (kind === 'penguin' && sky.snow && wind.speed < 24) return startSnowRun(v,now);
                if (kind === 'firefly' && quietNight()) {
                    var water = wetSpot(v,now);
                    if (water && water.valid() && segmentDistance(pointer.x,pointer.y,v.x,v.y,water.x,water.y)>135) {
                        if (water.mark) water.mark.reserved = true;
                        beginWeatherAct(v,'pool-light',now,4600,{surface:water,mark:water.mark,motion:poolLight,valid:quietNight});
                        return true;
                    }
                }
                if ((kind === 'cat' || kind === 'blackcat') && sky.sun) {
                    var bird = visitors.find(function (other) {
                        return other.character === 'stork' && other.shadow && !other.perch && !other.pursuit &&
                            availableForEncounter(other, now) && sceneAvailable(other, now) && Math.hypot(other.x-v.x,other.y-v.y) < 230 &&
                            segmentDistance(pointer.x,pointer.y,v.x,v.y,other.x,other.y) > 140;
                    });
                    if (!bird) return false;
                    beginWeatherAct(v, 'shadow-hunt', now, 4500, {stork:bird,turn:reserveScene([v,bird],now,4500),
                        valid:function () { return !!bird.shadow && !bird.leaving && !bird.exiting && visitors.indexOf(bird) >= 0 && climate().sun; }});
                } else if (kind === 'zombie') {
                    var pool = wetSpot(v, now);
                    if (!pool || !pool.valid()) return false;
                    if (pool.mark) pool.mark.reserved = true;
                    beginWeatherAct(v,'lost-shoe',now,6000,{surface:pool,mark:pool.mark});
                } else if (kind === 'snowmaiden' && sky.snow && sky.temperature !== null && sky.temperature < 0) {
                    var api = window.funnyWeather, chimes = api && api.iciclesNear && api.iciclesNear(v.x,v.y,155);
                    if (!chimes) return startFrostStar(v,now);
                    beginWeatherAct(v,'ice-music',now,4600,{chimes:chimes,valid:chimes.valid});
                } else if (kind === 'butterfly' && sky.sun && sky.temperature > 10) {
                    var bloom = nearbyBloom(v);
                    if (!bloom) return false;
                    bloom.reserved = true;
                    beginWeatherAct(v,'pollinate',now,9500,{mark:bloom,valid:function () { return climate().sun; }});
                } else return false;
                return true;
            }

            /** Ride a silk attached to a real edge, or reel it in when the wind is too strong. */
            function startSilkRide(v, now) {
                if (!v.perch || !v.perch.arrived || !v.webTried || v.fear || v.pursuit || v.pair || v.reactionUntil || wind.speed < 12 || (wind.speed >= 24 && wind.speed < 32)) return false;
                var source = v.perch.block, gap;
                if (wind.speed >= 32) {
                    var r = source.getBoundingClientRect(), x = clamp(v.x+v.contact.x,r.left,r.right);
                    gap = {source:source,target:source,sourceRect:r,targetRect:r,x:x,y:r.top,toX:x,toY:r.top,angle:Math.atan2(wind.y,wind.x)};
                } else gap = webGap(source, true);
                if (!gap || Math.hypot(v.x-gap.x,v.y-gap.y) > 150) return false;
                takeOff(v, now); v.fleeUntil = 0;
                beginWeatherAct(v,'silk-ride',now,5600,{gap:gap});
                return true;
            }

            /** Old or already-open flowers cannot supply another load of pollen. */
            function nearbyBloom(v, first) {
                return marks.find(function (m) {
                    return m !== first && !m.reserved && !m.pollinated && !m.ending && m.contact && m.contact.kind === 'spring-flower' &&
                        (!first || Math.hypot(m.contact.x-first.contact.x,m.contact.y-first.contact.y) > 16) &&
                        Math.hypot(m.contact.x-v.x,m.contact.y-v.y) < 175 &&
                        segmentDistance(pointer.x,pointer.y,v.x,v.y,m.contact.x,m.contact.y) > 135;
                });
            }

            /** Pause an actual chase while the same ghost crosses behind the wolf under cover of fog. */
            function fogTrick(wolf, ghost, now) {
                var api = window.funnyWeather;
                if (!wolf.pursuit || wolf.pursuit.other !== ghost || !ghost.pursuit || wolf.weatherDone || ghost.weatherDone ||
                    !api || !api.visible || !api.visible() || weather.indexOf('fog') < 0 || !sceneAvailable(wolf,now) || !sceneAvailable(ghost,now)) return false;
                var behind = Math.atan2(wolf.y-ghost.y,wolf.x-ghost.x);
                var spot = [0,Math.PI/3,-Math.PI/3].map(function (angle) {
                    return {x:wolf.x+Math.cos(behind+angle)*74,y:wolf.y+Math.sin(behind+angle)*74};
                }).find(function (point) {
                    return point.x >= ghost.width/2 && point.y >= ghost.height/2 && point.x <= window.innerWidth-ghost.width/2 &&
                        point.y <= window.innerHeight-ghost.height/2 && segmentDistance(pointer.x,pointer.y,ghost.x,ghost.y,point.x,point.y) >= 140;
                });
                if (!spot) return false;
                var group = [wolf,ghost];
                group.forEach(function (actor) {
                    interruptTrick(actor); actor.pursuit = null; actor.chaseAfter = now+3200; encounterState(actor,'');
                });
                function foggy() { return api.visible() && weather.indexOf('fog') >= 0; }
                beginWeatherAct(wolf,'fog-search',now,3200,{group:group,valid:foggy});
                beginWeatherAct(ghost,'fog-vanish',now,3200,{group:group,x:spot.x,y:spot.y,wolf:wolf,valid:foggy});
                return true;
            }

            /** Record visible poses only when the stage actually changes. */
            function edgePose(v, act, step, now) {
                act.step = step; act.since = now;
                v.node.setAttribute('data-scene-step',step);
            }

            /** Use the same pointer-safe movement and distance clamping as other weather scenes. */
            function walkTo(v, x, y, speed) {
                var dx = x-v.x, dy = y-v.y;
                return Math.hypot(dx,dy) > 4 ? {dx:dx,dy:dy,speed:speed} : null;
            }

            /** A moving shadow stays attached to its bird; a fog reveal hands control back to normal fear. */
            function edgeMotion(v, act, now) {
                var move;
                if (act.kind === 'shadow-hunt') {
                    if (!act.step) {
                        var bird = act.stork;
                        move = walkTo(v,bird.x+bird.shadowOffset,bird.y+bird.height*0.46-v.height*0.34,155);
                        if (move) return move;
                        edgePose(v,act,'pounce',now);
                    } else if (act.step === 'pounce' && now-act.since > 400) edgePose(v,act,'look-down',now);
                    else if (act.step === 'look-down' && now-act.since > 550) edgePose(v,act,'look-up',now);
                    else if (act.step === 'look-up' && now-act.since > 650) endWeatherAct(v);
                } else if (act.kind === 'fog-search') return {};
                else if (act.kind === 'fog-vanish') {
                    if (now-act.born < 350) return {};
                    if (!act.step) {
                        move = walkTo(v,act.x,act.y,210);
                        if (move) return move;
                        edgePose(v,act,'peek',now);
                    } else if (now-act.since > 480) {
                        endWeatherAct(v);
                        act.wolf.fear = v;
                        recognizeGhost(act.wolf, visitors.filter(function (other) { return ghostKinds.indexOf(other.character) >= 0; }), now);
                    }
                } else if (act.kind === 'lost-shoe') return shoeMotion(v,act,now);
                else if (act.kind === 'silk-ride') return silkMotion(v,act,now);
                else if (act.kind === 'pollinate') return pollenMotion(v,act,now);
                else if (act.kind === 'ice-music') {
                    if (!act.step) {
                        move = walkTo(v,act.chimes.x,act.chimes.y+v.height*0.24,90);
                        if (move) return move;
                        tapIcicle(v,act,0,now);
                        if (!v.silent) act.cancelChime = playSound('ice-chime');
                    } else if (act.step === 'tap-short' && now-act.since >= 350) {
                        tapIcicle(v,act,1,now);
                    } else if (act.step === 'tap-long' && now-act.since >= 550) endWeatherAct(v);
                } else return null;
                return {};
            }

            /** Aim the little wand at each actual tip, even when the block or sprite is narrow. */
            function tapIcicle(v, act, index, now) {
                var tip = act.chimes.tips[index], dx = tip.x-v.x, dy = tip.y-(v.y+v.height*0.05);
                v.node.style.setProperty('--funny-wand-length',Math.hypot(dx,dy)+'px');
                v.node.style.setProperty('--funny-wand-angle',Math.atan2(dy,dx)+'rad');
                edgePose(v,act,index ? 'tap-long' : 'tap-short',now);
                act.chimes.tap(index);
            }

            /** Drop the shoe exactly where the foot touches water, step away, then retrieve it. */
            function shoeMotion(v, act, now) {
                var x = act.surface.x-v.width*0.17, y = act.surface.y-v.height*0.41;
                var move;
                if (!act.step) {
                    move = walkTo(v,x,y,85);
                    if (move) return move;
                    var shoe = document.createElement('div'); shoe.className = 'funny-interaction funny-lost-shoe';
                    shoe.style.left = act.surface.x+'px'; shoe.style.top = act.surface.y+'px';
                    act.prop = addMark(shoe,6000); act.prop.reserved = true;
                    act.aside = x + (x < window.innerWidth/2 ? 35 : -35);
                    edgePose(v,act,'sock-step',now);
                }
                if (marks.indexOf(act.prop) < 0) { endWeatherAct(v); return {}; }
                if (act.step === 'sock-step') {
                    move = walkTo(v,act.aside,y,65);
                    if (move) return move;
                    edgePose(v,act,'notice-shoe',now);
                } else if (act.step === 'notice-shoe' && now-act.since > 550) edgePose(v,act,'fetch-shoe',now);
                else if (act.step === 'fetch-shoe') {
                    move = walkTo(v,x,y,75);
                    if (move) return move;
                    interactionEffect('shoe-ripple',act.surface.x,act.surface.y,[act.surface],750);
                    endWeatherAct(v);
                }
                return {};
            }

            /** A spun thread belongs to the two visible edges at their original coordinates. */
            function webAnchorsStable(gap) {
                var anchors = [[gap.target,gap.targetRect]];
                if (gap.menu) {
                    if (area.left !== gap.x) return false;
                } else anchors.push([gap.source,gap.sourceRect]);
                return anchors.every(function (anchor) {
                    var r=anchor[0].getBoundingClientRect(), old=anchor[1];
                    return anchor[0].isConnected && Math.abs(r.left-old.left)+Math.abs(r.top-old.top)+Math.abs(r.width-old.width)+Math.abs(r.height-old.height)<4;
                });
            }

            /** Follow the thread between stable anchors. A gust winds the loose end back to the spider. */
            function silkMotion(v, act, now) {
                var gap = act.gap;
                if (!(now < act.checkAt)) {
                    act.checkAt = now+300;
                    if (!webAnchorsStable(gap) || wind.speed < 12) { endWeatherAct(v); return {}; }
                }
                var gust = wind.speed >= 32 || (gap.toX-gap.x)*wind.x+(gap.toY-gap.y)*wind.y < 0;
                var returning = act.step === 'reel' || act.step === 'grip';
                if (act.step === 'sail' && gust) { edgePose(v,act,'reel',now); returning = true; }
                var towards = act.step === 'sail' && !returning;
                var x = towards ? gap.toX : gap.x, y = towards ? gap.toY : gap.y;
                var move = walkTo(v,x-v.contact.x,y-v.contact.y,returning ? 115 : 88);
                if (!act.step && !move) {
                    var silk = document.createElement('div'); silk.className = 'funny-interaction funny-sailing-silk';
                    silk.style.left = gap.x+'px'; silk.style.top = gap.y+'px'; silk.style.transform = 'rotate('+gap.angle+'rad)';
                    act.prop = addMark(silk,5600); act.prop.reserved = true;
                    edgePose(v,act,gust ? 'reel' : 'sail',now);
                }
                if (act.prop) {
                    if (marks.indexOf(act.prop) < 0) { endWeatherAct(v); return {}; }
                    var length = Math.hypot(v.x+v.contact.x-gap.x,v.y+v.contact.y-gap.y);
                    if (act.step === 'reel') length = Math.max(length,35*(1-clamp((now-act.since)/400,0,1)));
                    act.prop.node.style.width = length+'px';
                    if (!move && (towards || act.step === 'reel' && now-act.since > 400)) edgePose(v,act,towards ? 'land' : 'grip',now);
                    if (act.step === 'land' || act.step === 'grip') {
                        if (now-act.since > 650) {
                            v.lastPerch = act.step === 'land' ? gap.source : gap.target;
                            v.perchAfter = now+1800; endWeatherAct(v);
                        }
                        return {};
                    }
                }
                return move || {};
            }

            /** Carry visible pollen from one real spring bloom to another, if a second comes within reach. */
            function pollenMotion(v, act, now) {
                var move;
                if (!act.step || act.step === 'deliver') {
                    if (marks.indexOf(act.mark) < 0 || act.mark.ending) { endWeatherAct(v); return {}; }
                    var bloom = act.mark.contact;
                    move = walkTo(v,bloom.x,bloom.y-v.height*0.25,95);
                    if (move) return move;
                    if (act.step === 'deliver') {
                        act.mark.pollinated = true; act.mark.node.setAttribute('data-pollinated','true');
                        edgePose(v,act,'flower-open',now);
                    } else {
                        act.first = act.mark; act.aside = v.x+(v.x < window.innerWidth/2 ? 55 : -55);
                        edgePose(v,act,'carry-pollen',now);
                    }
                } else if (act.step === 'carry-pollen') {
                    if (now-act.since > 450 && !(now < act.searchAt)) {
                        act.searchAt = now+350;
                        var next = nearbyBloom(v,act.first);
                        if (next) {
                            act.first.reserved = false; act.mark = next; next.reserved = true;
                            edgePose(v,act,'deliver',now); return {};
                        }
                    }
                    return walkTo(v,act.aside,act.first.contact.y-32,40) || {};
                } else if (now-act.since > 500) endWeatherAct(v);
                return {};
            }

            /** New encounters require existing deposits, drops or companions and borrow their deadlines. */
            function startCycleAct(v,now,sky) {
                if (now-v.born<2600 || !freeForWeather(v,now)) return false;
                var api=window.funnyWeather, kind=v.character;
                if (kind==='deer' && api && api.surfaceNear) {
                    var surface=api.surfaceNear(v.x,v.y+v.height/2,sky.temperature!==null && sky.temperature<0?'ice':'water',120);
                    if (!surface || !surface.valid() || segmentDistance(pointer.x,pointer.y,v.x,v.y,surface.x,surface.y-v.height/2)<140) return false;
                    beginWeatherAct(v,'drink',now,4800,{surface:surface,frozen:sky.temperature!==null && sky.temperature<0}); return true;
                }
                if ((kind==='cat' || kind==='blackcat') && sky.rain && api && api.dripNear) {
                    var drop=api.dripNear(v.x,v.y-v.height*0.1,85);
                    if (!drop || !drop.valid()) return false;
                    var point=drop.position();
                    if (segmentDistance(pointer.x,pointer.y,v.x,v.y,point.x,point.y)<140 || !drop.reserve()) return false;
                    beginWeatherAct(v,'drip-watch',now,2600,{drop:drop}); return true;
                }
                if (kind==='bat' && nightHunting()) {
                    var mosquito=visitors.filter(function (other) {
                        return other.character==='mosquito' && !other.weatherAct && !other.weatherDone && !other.pursuit && !other.fear && !other.reactionUntil &&
                            availableForEncounter(other,now) && sceneAvailable(other,now) && Math.hypot(other.x-v.x,other.y-v.y)<220 &&
                            segmentDistance(pointer.x,pointer.y,v.x,v.y,other.x,other.y)>140;
                    })[0];
                    if (!mosquito) return false;
                    takeOff(mosquito,now); mosquito.fleeUntil=0;
                    var group=[v,mosquito];
                    beginWeatherAct(v,'night-hunt',now,5500,{group:group,guest:mosquito});
                    beginWeatherAct(mosquito,'night-prey',now,5500,{group:group,leader:v}); return true;
                }
                if (kind==='elf') {
                    var hat=marks.filter(function (mark) { return mark.contact && mark.contact.kind==='snow-hat' && !mark.saved && !mark.reserved && !mark.ending && mark.expires-now>5500 &&
                        Math.hypot(mark.contact.x-v.x,mark.contact.y-v.y)<220 && segmentDistance(pointer.x,pointer.y,v.x,v.y,mark.contact.x,mark.contact.y)>140; })[0];
                    if (!hat) return false;
                    var edge=shadeSpot(v,'top');
                    if (!edge || api && api.surfaceNear && api.surfaceNear(edge.x,edge.y+v.height/2,'water',25)) return false;
                    hat.reserved=true; beginWeatherAct(v,'save-hat',now,5500,{mark:hat,surface:edge}); return true;
                }
                return false;
            }

            /** Strong gusts end feeding; a real edge offers one bounded rest on its downwind side. */
            function startWindRest(v,now) {
                if (!freeForWeather(v,now)) return false;
                var edge=shadeSpot(v,'wind');
                v.windRestAfter=now+1500;
                if (!edge) return false;
                beginWeatherAct(v,'wind-rest',now,8500,{surface:edge,wind:{x:wind.x,y:wind.y}}); return true;
            }

            /** A melting snowman drops one recoverable hat; cooling can return it without renewing the mark. */
            function updateSnowHat(v,now,sky) {
                if (v.character!=='snowman' || !freeForWeather(v,now) || v.weatherAct || !sceneAvailable(v,now)) return;
                if (!v.hatDropped && sky.warm && (v.shadeMelt>=0.03 || v.repairAmount!==undefined && v.repairAmount<0.7)) {
                    var node=document.createElement('div'); node.className='funny-snow-hat';
                    var hat=sprite('snowman-hat'); hat.setAttribute('viewBox','32 0 56 30'); hat.firstChild.setAttribute('width','120'); hat.firstChild.setAttribute('height','100'); node.appendChild(hat);
                    var x=v.x+24,y=v.y+v.height/2;
                    node.style.left=x+'px'; node.style.top=y+'px';
                    var mark=addMark(node,20000,{kind:'snow-hat',x:x,y:y}); mark.owner=v;
                    v.hatDropped=true; v.node.style.setProperty('--funny-snow-hat-opacity','0');
                }
                if (v.hatDropped && (!sky.warm || now<v.cooledUntil || v.repairAmount>=0.95)) {
                    var saved=marks.filter(function (mark) { return mark.owner===v && mark.saved && !mark.reserved && !mark.ending && mark.expires-now>2000 &&
                        Math.hypot(mark.contact.x-v.x,mark.contact.y-v.y)<180 && segmentDistance(pointer.x,pointer.y,v.x,v.y,mark.contact.x,mark.contact.y)>140; })[0];
                    if (saved) { saved.reserved=true; beginWeatherAct(v,'return-hat',now,4000,{mark:saved}); }
                }
            }

            /** All paths yield to shared danger, focus, pointer and lifetime checks. */
            function cycleMotion(v,act,now) {
                if (act.kind==='ice-wary') {
                    var x=act.surface.x,y=act.surface.y-v.height/2;
                    if (!act.cracked) {
                        if (Math.hypot(x-v.x,y-v.y)>45) return {dx:x-v.x,dy:y-v.y,speed:110};
                        if (!act.surface.crack('polarbear',act.turn)) { endWeatherAct(v); return {}; }
                        act.cracked=now; act.dx=v.x-x || -1; act.dy=v.y-y;
                        if (v.pursuit) { var prey=v.pursuit.other; prey.pursuit=null; prey.chaseAfter=now+4500; encounterState(prey,''); v.pursuit=null; }
                        v.chaseAfter=now+4500; encounterState(v,''); v.node.setAttribute('data-weather-act','ice-retreat');
                    }
                    if (now-act.cracked<1100) return {dx:act.dx,dy:act.dy,speed:100,cruise:true};
                    endWeatherAct(v); return {};
                }
                if (act.kind==='drink') {
                    var dx=act.surface.x-v.x,dy=act.surface.y-v.height/2-v.y;
                    if (!act.arrived && Math.hypot(dx,dy)>18) return {dx:dx,dy:dy,speed:65};
                    if (!act.arrived) { act.arrived=now; v.node.setAttribute('data-weather-act',act.frozen?'hoof-tap':'drinking'); }
                    if (!act.sipped && now-act.arrived>800) {
                        act.sipped=true;
                        if (!act.frozen && act.surface.drink) { act.collected=act.surface.drink(); }
                        if (act.frozen) v.node.setAttribute('data-weather-act','ice-refusal');
                    }
                    if (now-act.arrived>2000) endWeatherAct(v);
                    return {};
                }
                if (act.kind==='drip-watch') {
                    if (act.splashed) { v.node.style.setProperty('--funny-cat-blink',now-act.splashed<300?'0.12':'1'); if (now-act.splashed>900) { endWeatherAct(v); react(v,'lick',now); } return {}; }
                    var point=act.drop.position(), dx=point.x-v.x,dy=point.y-(v.y-v.height*0.1);
                    v.node.style.setProperty('--funny-drop-side',dx<0?'-1':'1');
                    if (Math.hypot(dx,dy)>32) return {dx:dx,dy:dy,speed:105};
                    if (!act.drop.catch()) { endWeatherAct(v); return {}; }
                    act.splashed=now; v.node.setAttribute('data-weather-act','nose-splash');
                    interactionEffect('shed-drops',v.x,v.y,[{x:v.x-12,y:v.y+10},{x:v.x+11,y:v.y+17}],850); return {};
                }
                if (act.kind==='night-hunt' || act.kind==='night-prey') {
                    var chasing=act.kind==='night-hunt', other=chasing?act.guest:act.leader;
                    var dx=(other.x-v.x)*(chasing?1:-1),dy=(other.y-v.y)*(chasing?1:-1),distance=Math.hypot(dx,dy);
                    if (chasing && distance<24) {
                        endWeatherAct(v); other.leaving=now; other.leaveDuration=450; other.node.classList.add('funny-caught-insect');
                        react(v,'gulp',now); if (!v.silent && !other.silent) playSound('munch'); return {};
                    }
                    if (!chasing) {
                        var length=distance || 1; dx/=length; dy/=length;
                        if (v.x<90 || v.x>window.innerWidth-90) dx+=(window.innerWidth/2-v.x)/200;
                        if (v.y<90 || v.y>window.innerHeight-90) dy+=(window.innerHeight/2-v.y)/200;
                        dy+=Math.sin((now-act.born)/230)*0.22;
                    }
                    return {dx:dx || 1,dy:dy,speed:chasing?195:140,cruise:!chasing};
                }
                if (act.kind==='wind-rest') {
                    if (now-act.born<700) { v.node.setAttribute('data-weather-act','headwind'); return {dx:-act.wind.x,dy:-act.wind.y,speed:12,cruise:true}; }
                    var dx=act.surface.x-v.x,dy=act.surface.y-v.y;
                    if (Math.hypot(dx,dy)>10) return {dx:dx,dy:dy,speed:90};
                    act.arrived=true; v.node.setAttribute('data-weather-act','insect-sheltered'); return {};
                }
                if (act.kind==='save-hat' || act.kind==='return-hat') {
                    var hat=act.mark,c=hat.contact, carrying=act.kind==='save-hat' && act.carried;
                    var x=carrying?act.surface.x:c.x,y=carrying?act.surface.y:c.y-v.height/2;
                    if (carrying) { c.x=v.x; c.y=v.y-v.height*0.1; hat.node.style.left=c.x+'px'; hat.node.style.top=c.y+'px'; }
                    if (Math.hypot(x-v.x,y-v.y)>16) return {dx:x-v.x,dy:y-v.y,speed:80};
                    if (act.kind==='return-hat') { removeMark(hat); endWeatherAct(v); return {}; }
                    if (!act.carried) { act.carried=true; hat.node.setAttribute('data-carried','true'); v.node.setAttribute('data-weather-act','carrying-hat'); return {}; }
                    c.x=x; c.y=y+v.height/2; hat.node.style.left=c.x+'px'; hat.node.style.top=c.y+'px'; hat.saved=true; hat.edge=act.surface;
                    hat.node.setAttribute('data-saved','true'); endWeatherAct(v); return {};
                }
                return null;
            }

            /** A leaf roof borrows real water and a resting leaf; other mice keep using the entrance. */
            function coverMouseHole(v, hole, now) {
                var act = v.weatherAct, api = window.funnyWeather;
                if (act && act.kind === 'rain-roof') {
                    var elapsed = now-act.born, p = Math.min(1,elapsed/1500);
                    act.boat.move(act.x+(hole.contact.x-act.x)*p,act.y+(hole.contact.y-24-act.y)*p);
                    v.node.setAttribute('data-weather-act','roof-pull');
                    if (p === 1) {
                        hole.cover = act.boat; act.boat = null; hole.node.setAttribute('data-rain-roof','true');
                        endWeatherAct(v); return false;
                    }
                    return true;
                }
                if (hole.roofTried || hole.cover || hole.roofer || v.weatherDone || !climate().rain || v.pursuit || v.fear ||
                    !availableForEncounter(v,now) || !sceneAvailable(v,now) || hole.expires-now < 3500 || !api || !api.surfaceNear || !api.leafNear) return false;
                var water = api.surfaceNear(hole.contact.x,hole.contact.y,'water',80), leaf = api.leafNear(hole.contact.x,hole.contact.y);
                if (!water || !leaf || !leaf.reserve || !leaf.valid() || !water.valid() ||
                    segmentDistance(pointer.x,pointer.y,leaf.x,leaf.y,hole.contact.x,hole.contact.y-24) < 130 || !leaf.reserve()) return false;
                hole.roofTried = true; hole.roofer = v;
                beginWeatherAct(v,'rain-roof',now,2000,{mark:hole,surface:water,boat:leaf,x:leaf.x,y:leaf.y});
                return true;
            }

            /** Short shelter scenes share reservations, existing actors and the page's cached weather. */
            function startShelterAct(v, now, sky) {
                if (now-v.born < 2600 || !freeForWeather(v,now)) return false;
                if (v.outfit === 'glasses' && !v.glassesWiped && v.glassesWet >= 0.65) {
                    beginWeatherAct(v,'wipe-glasses',now,2000); return true;
                }
                if (v.character === 'squirrel' && wind.speed >= 20) {
                    var x = v.x+wind.x*85, y = v.y+wind.y*40;
                    if (x < v.width || x > window.innerWidth-v.width || y < v.height || y > window.innerHeight-v.height ||
                        segmentDistance(pointer.x,pointer.y,v.x,v.y,x,y) < 140) return false;
                    beginWeatherAct(v,'balance',now,5600,{x:v.x,y:v.y,toX:x,toY:y,drop:Math.random()<0.4}); return true;
                }
                if (v.character === 'elf' && sky.rain) {
                    var imp = natureCompanions(v,['imp'],now,190,1)[0];
                    if (!imp || now < imp.dryUntil) return false;
                    var group = [v,imp];
                    beginWeatherAct(v,'towel',now,5500,{group:group,guest:imp});
                    beginWeatherAct(imp,'toweled',now,5500,{group:group,leader:v}); return true;
                }
                if ((v.character === 'chick' || v.character === 'polarbear') && sky.snow && wind.speed >= 24) {
                    var other = natureCompanions(v,[v.character === 'chick' ? 'polarbear' : 'chick'],now,230,1)[0];
                    if (!other) return false;
                    var bear = v.character === 'polarbear' ? v : other, chick = v.character === 'chick' ? v : other;
                    var target = leePoint(bear,chick);
                    if (!safeLee(chick,target)) return false;
                    var group = [bear,chick];
                    beginWeatherAct(bear,'windbreak',now,6500,{group:group,guest:chick});
                    beginWeatherAct(chick,'lee-chick',now,6500,{group:group,leader:bear}); return true;
                }
                return false;
            }

            /** The downwind point keeps enough room for both bodies in every wind direction. */
            function leePoint(bear, chick) {
                var gap = Math.max(bear.width+chick.width,bear.height+chick.height)*0.55;
                return {x:bear.x+wind.x*gap,y:bear.y+wind.y*gap,gap:gap};
            }

            /** Neither the shelter nor a detour may cover the pointer or cross a screen edge. */
            function safeLee(chick, point) {
                return point.x > chick.width && point.x < window.innerWidth-chick.width && point.y > chick.height && point.y < window.innerHeight-chick.height &&
                    segmentDistance(pointer.x,pointer.y,chick.x,chick.y,point.x,point.y) > 140;
            }

            /** Props and alternate sprites belong to the same visitor and disappear on interruption. */
            function shelterMotion(v, act, now) {
                var elapsed = now-act.born;
                if (act.kind === 'sun-bat') {
                    if (elapsed < 700) return {};
                    if (!act.changed) {
                        act.changed = true; v.cloak.remove(); v.cloak = null;
                        v.node.firstChild.firstChild.setAttribute('href',options.spriteUrl+'#bat'); v.node.setAttribute('data-weather-act','shade-flight');
                    }
                    var dx = act.surface.x-v.x, dy = act.surface.y-v.y;
                    if (!act.arrived && Math.hypot(dx,dy)>12) return {dx:dx,dy:dy,speed:150};
                    if (!act.arrived) {
                        act.arrived = now; v.node.firstChild.firstChild.setAttribute('href',options.spriteUrl+'#vampire');
                        v.node.setAttribute('data-weather-act','shade-rest'); v.sunShelter = act.surface;
                    }
                    if (!act.tested && now-act.arrived>420) {
                        act.tested=true;
                        var api=window.funnyWeather;
                        if (api && api.sunCovered && typeof api.sunCovered()==='boolean') {
                            var next=shadeSpot(v,null,act.surface.node);
                            if (next) {
                                act.target=next;act.motion=cloudCrossing;
                                act.until=act.turn.until=Math.min(v.born+v.lifetime-1600,now+7200);
                                act.valid=function () { return visibleForecast() && next.valid(); };
                                v.node.setAttribute('data-weather-act','cloud-crossing');
                            }
                        }
                    }
                    if (now-act.arrived > 1800) endWeatherAct(v);
                    return {};
                }
                if (act.kind === 'balance') {
                    var lean = Math.sin(elapsed/170)*(gentle?5:10)*(wind.x<0?-1:1);
                    v.node.style.setProperty('--funny-balance',lean+'deg'); v.node.style.setProperty('--funny-tail-turn',(-lean*2)+'deg');
                    if (!act.drop) { if (elapsed>2200) endWeatherAct(v); return {}; }
                    if (elapsed < 700) return {};
                    if (!act.prop) {
                        var node = document.createElement('div'); node.className = 'funny-acorn'; node.appendChild(sprite('acorn'));
                        act.prop = addMark(node,5000,{kind:'wind-acorn',x:act.x,y:act.y+v.height/2}); act.prop.reserved = true;
                        v.node.style.setProperty('--funny-carry-acorn','0');
                    }
                    if (marks.indexOf(act.prop)<0 || act.prop.ending) { endWeatherAct(v); return {}; }
                    var p = Math.min(1,(elapsed-700)/1200), x = act.x+(act.toX-act.x)*p, y = act.y+(act.toY-act.y)*p;
                    act.prop.node.style.left=x+'px'; act.prop.node.style.top=(y+v.height/2)+'px'; act.prop.node.style.transform='rotate('+(wind.x<0?-1:1)*p*300+'deg)';
                    act.prop.contact.x=x; act.prop.contact.y=y+v.height/2;
                    if (elapsed<1600) return {};
                    v.node.setAttribute('data-weather-act','acorn-retrieve');
                    if (p===1 && Math.hypot(x-v.x,y-v.y)<14) { endWeatherAct(v); return {}; }
                    return {dx:x-v.x,dy:y-v.y,speed:95};
                }
                if (act.kind === 'wipe-glasses') {
                    v.node.style.setProperty('--funny-lens-wet',String(Math.max(0,1-elapsed/1600)));
                    v.node.style.setProperty('--funny-glasses-wipe','1'); v.node.style.setProperty('--funny-wipe-x',(Math.sin(elapsed/150)*15)+'px'); return {};
                }
                if (act.kind === 'toweled' || act.kind === 'windbreak') return {};
                if (act.kind === 'towel') {
                    var imp = act.guest, side = v.x<imp.x?-1:1, dx = imp.x+side*(v.width+imp.width)*0.42-v.x, dy=imp.y-v.y;
                    if (!act.arrived && Math.hypot(dx,dy)>14) return {dx:dx,dy:dy,speed:85};
                    if (!act.arrived) { act.arrived=now; v.node.style.setProperty('--funny-towel-side',side<0?'78%':'-12%'); v.node.setAttribute('data-weather-act','towel-wipe'); imp.node.setAttribute('data-weather-act','towel-wriggle'); }
                    if (now-act.arrived>1900) {
                        imp.dryUntil=now+12000; imp.rainSplitAfter=Math.max(imp.rainSplitAfter,imp.dryUntil);
                        interactionEffect('shed-drops',imp.x,imp.y,[{x:imp.x-20,y:imp.y+25},{x:imp.x+20,y:imp.y+28}],900);
                        endWeatherAct(v);
                    }
                    return {};
                }
                if (act.kind === 'lee-chick') {
                    var bear=act.leader, target=leePoint(bear,v);
                    if (!safeLee(v,target)) { endWeatherAct(v); return {}; }
                    // A short arc also handles vertical gusts and an initially opposite-side chick.
                    if (segmentDistance(bear.x,bear.y,v.x,v.y,target.x,target.y)<target.gap*0.85) {
                        var angle=Math.atan2(v.y-bear.y,v.x-bear.x), to=Math.atan2(target.y-bear.y,target.x-bear.x);
                        var turn=Math.atan2(Math.sin(to-angle),Math.cos(to-angle)); angle+=clamp(turn,-0.45,0.45);
                        target={x:bear.x+Math.cos(angle)*target.gap,y:bear.y+Math.sin(angle)*target.gap};
                        if (!safeLee(v,target)) { endWeatherAct(v); return {}; }
                    }
                    v.node.setAttribute('data-weather-act','sheltered-chick');
                    return {dx:target.x-v.x,dy:target.y-v.y,speed:85};
                }
                return null;
            }

            /** Existing water marks and accumulated rain expose the same small, temporary contact area. */
            function wetSpot(v, now) {
                var mark = marks.filter(function (item) {
                    return item.contact && item.contact.kind === 'puddle' && !item.ending && !item.reserved && item.expires > now + 4500 &&
                        distanceToMark(item.contact, v.x, v.y + v.height / 2) < 130;
                })[0];
                if (mark) return {x:mark.contact.x,y:mark.contact.y,mark:mark,valid:function () { return marks.indexOf(mark) >= 0 && !mark.ending && mark.contact.kind === 'puddle'; }};
                return window.funnyWeather && window.funnyWeather.surfaceNear ? window.funnyWeather.surfaceNear(v.x, v.y + v.height / 2, 'water', 130) : null;
            }

            /** Small garden scenes require visible water, leaves or a nearby companion, never invented weather. */
            function startGardenAct(v, now, sky) {
                if (now - v.born < 2400) return false;
                var kind = v.character, api = window.funnyWeather, cat = kind === 'cat' || kind === 'blackcat';
                var perched = v.perch && v.perch.arrived && (kind === 'snail' || kind === 'vampire');
                if (!(freeForWeather(v,now) || perched && !v.pursuit && !v.fear && !v.pair && !v.reactionUntil)) return false;
                if (kind==='snail' && perched && sky.rain && visibleForecast() && api.dripNear && !(now<v.shellDropProbe)) {
                    v.shellDropProbe=now+180;
                    if (startShellDrop(v,now)) return true;
                }
                if (cat) {
                    var snail = visitors.filter(function (other) {
                        return other.character === 'snail' && !other.weatherDone && !other.weatherAct && !other.shellTried &&
                            availableForEncounter(other,now) && !other.pursuit && !other.reactionUntil && sceneAvailable(other,now) &&
                            Math.hypot(other.x-v.x,other.y-v.y) < 170 && segmentDistance(pointer.x,pointer.y,v.x,v.y,other.x,other.y) > 140;
                    })[0];
                    if (snail) {
                        takeOff(snail,now); snail.fleeUntil = 0; snail.perchAfter = now + 4000;
                        var pair = [v,snail];
                        beginWeatherAct(v,'snail-nudge',now,3400,{group:pair,guest:snail,side:v.x < snail.x ? -1 : 1});
                        beginWeatherAct(snail,'shell',now,3400,{group:pair,leader:v});
                        return true;
                    }
                }
                if (cat || kind === 'vampire' || kind === 'chick') {
                    var spot = wetSpot(v,now);
                    if (!spot || segmentDistance(pointer.x,pointer.y,v.x,v.y,spot.x,spot.y-v.height/2) < 140) return false;
                    if (cat) {
                        if (Math.hypot(spot.x-v.x,spot.y-v.y-v.height/2) > 18 || v.gardenChecked) return false;
                        v.gardenChecked = true;
                        if (Math.random() >= 0.5) return false;
                        var direction = v.x < pointer.x ? -1 : 1, toX = v.x + direction * 48;
                        if (toX < v.width || toX > window.innerWidth-v.width) return false;
                        v.wetPawsUntil = now + 6500;
                        beginWeatherAct(v,'wet-paws',now,4400,{x:v.x,y:v.y,toX:toX});
                    } else if (kind === 'vampire') {
                        if (sky.sun) return false;
                        if (v.perch) { takeOff(v,now); v.fleeUntil = 0; }
                        beginWeatherAct(v,'missing-reflection',now,5200,{surface:spot,mark:spot.mark});
                    } else {
                        if (!(spot.right-spot.left >= 100)) return false;
                        var stork = natureCompanions(v,['stork'],now,230,1)[0];
                        if (!stork) return false;
                        var toX = Math.abs(v.x-spot.left) < Math.abs(v.x-spot.right) ? spot.left-30 : spot.right+30;
                        var toY = spot.y-v.height/2;
                        if (toX < stork.width || toX > window.innerWidth-stork.width || toY < 100 ||
                            segmentDistance(pointer.x,pointer.y,stork.x,stork.y,v.x,v.y-45) < 140 ||
                            segmentDistance(pointer.x,pointer.y,v.x,v.y-45,toX,toY-45) < 140) return false;
                        var pair = [stork,v];
                        beginWeatherAct(stork,'ferry',now,6200,{group:pair,guest:v,surface:spot,toX:toX,toY:toY-45});
                        beginWeatherAct(v,'ferried',now,6200,{group:pair,leader:stork});
                    }
                    if (spot.mark && v.weatherAct.mark) spot.mark.reserved = true;
                    return true;
                }
                if (kind === 'squirrel' && api && api.leafNear) {
                    var leaf = api.leafNear(v.x,v.y+v.height/2);
                    if (!leaf || !leaf.reserve || !leaf.valid() || leaf.y < v.height || leaf.x < v.width || leaf.x > window.innerWidth-v.width ||
                        segmentDistance(pointer.x,pointer.y,v.x,v.y,leaf.x,leaf.y-v.height/2) < 140 || !leaf.reserve()) return false;
                    beginWeatherAct(v,'stash',now,4200,{boat:leaf,x:leaf.x,y:leaf.y-v.height/2});
                    return true;
                }
                if (kind === 'mouse') {
                    var acorn = marks.filter(function (mark) {
                        return mark.contact && mark.contact.kind === 'acorn' && !mark.reserved && !mark.ending && mark.expires-now > 4200 &&
                            Math.hypot(mark.contact.x-v.x,mark.contact.y-v.y-v.height/2) < 180 &&
                            segmentDistance(pointer.x,pointer.y,v.x,v.y,mark.contact.x,mark.contact.y-v.height/2) > 140;
                    })[0];
                    if (!acorn) return false;
                    var owner = acorn.owner;
                    chaseAcorn(v,owner && freeInWorkspace(owner,now) && Math.hypot(owner.x-v.x,owner.y-v.y)<240 ? owner : null,acorn,now,false);
                    return true;
                }
                return false;
            }

            /** Props, handoffs and pauses share the normal scene deadline and pointer-safe motion. */
            function gardenMotion(v, act, now) {
                if (act.kind === 'snail-nudge') {
                    var snail = act.guest, dx = snail.x+act.side*48-v.x, dy = snail.y-v.y;
                    if (!act.touched && Math.hypot(dx,dy) > 10) return {dx:dx,dy:dy,speed:65};
                    if (!act.touched) { act.touched = now; snail.node.setAttribute('data-shell','true'); v.node.setAttribute('data-weather-act','snail-paw'); }
                    if (now-act.touched >= 650) { var guest = act.guest; endWeatherAct(v); guest.shellTried = true; react(v,'jump',now); }
                    return {};
                }
                if (act.kind === 'shell') return {};
                if (act.kind === 'wet-paws') {
                    if (!act.arrived && Math.abs(act.toX-v.x) > 3) return {dx:act.toX-v.x,dy:act.y-v.y,speed:48};
                    if (!act.arrived) { act.arrived = now; v.node.setAttribute('data-weather-act','paw-shake');
                        interactionEffect('shed-drops',v.x,v.y,[{x:v.x-18,y:v.y+30},{x:v.x+18,y:v.y+25}],900); }
                    if (now-act.arrived >= 750) v.node.setAttribute('data-weather-act','paw-groom');
                    return {};
                }
                if (act.kind === 'missing-reflection') {
                    var dx = act.surface.x-v.x, dy = act.surface.y-v.height/2-v.y;
                    if (!act.arrived && Math.hypot(dx,dy) > 18) return {dx:dx,dy:dy,speed:65};
                    if (!act.arrived) { act.arrived = now; v.node.setAttribute('data-weather-act','mirror-check'); }
                    if (now-act.arrived > 2100) endWeatherAct(v);
                    return {};
                }
                if (act.kind === 'stash') {
                    if (!act.arrived && Math.hypot(act.x-v.x,act.y-v.y) > 12) return {dx:act.x-v.x,dy:act.y-v.y,speed:65};
                    if (!act.arrived) { act.arrived = now; v.node.setAttribute('data-weather-act','bury-acorn'); }
                    if (now-act.arrived >= 700) {
                        var node = document.createElement('div'); node.className = 'funny-acorn'; node.appendChild(sprite('acorn'));
                        node.style.left = act.x+'px'; node.style.top = (act.y+v.height/2)+'px';
                        var mark = addMark(node,10000,{kind:'acorn',x:act.x,y:act.y+v.height/2}); mark.owner = v;
                        mark.cover = act.boat; mark.cover.move(act.x,act.y+v.height/2-5); act.boat = null;
                        v.node.style.setProperty('--funny-carry-acorn','0'); endWeatherAct(v);
                    }
                    return {};
                }
                if (act.kind === 'acorn-run') {
                    if (!act.stolen) {
                        if (marks.indexOf(act.mark) < 0 || act.mark.ending) { endWeatherAct(v); return {}; }
                        if (Math.hypot(act.x-v.x,act.y-v.y) > 14) return {dx:act.x-v.x,dy:act.y-v.y,speed:90};
                        act.stolen = now; removeMark(act.mark); v.node.setAttribute('data-weather-act','stolen-acorn');
                        var prop = sprite('acorn'); prop.setAttribute('class','funny-held-acorn'); v.node.appendChild(prop); act.wings = prop;
                    }
                    var leader = act.group[1], dx = leader ? v.x-leader.x : v.x-pointer.x, dy = leader ? v.y-leader.y : v.y-pointer.y;
                    // Do not send mice through an edge; their ordinary hole logic resumes afterwards.
                    if (v.x < 65 || v.x > window.innerWidth-65) dx = window.innerWidth/2-v.x;
                    if (v.y < 65 || v.y > window.innerHeight-65) dy = window.innerHeight/2-v.y;
                    return {dx:dx || 1,dy:dy,speed:75,cruise:true};
                }
                if (act.kind === 'acorn-chase') {
                    var mouse = act.leader, theft = mouse.weatherAct;
                    if (theft && theft.race && !theft.stolen) {
                        var target = theft.mark.contact;
                        return walkTo(v,target.x+55,target.y-v.height/2,125) || {};
                    }
                    if (!theft || !theft.stolen || Math.hypot(mouse.x-v.x,mouse.y-v.y) < 65) return {};
                    return {dx:mouse.x-v.x,dy:mouse.y-v.y,speed:70};
                }
                if (act.kind === 'ferry') {
                    var chick = act.guest;
                    if (!act.boarded) {
                        var dx = chick.x-v.x, dy = chick.y-45-v.y;
                        if (Math.hypot(dx,dy) > 10) return {dx:dx,dy:dy,speed:100};
                        act.boarded = now; act.fromX = v.x; act.fromY = v.y; v.node.setAttribute('data-weather-act','flying-chick'); chick.node.setAttribute('data-weather-act','carried');
                    }
                    var p = Math.min(1,(now-act.boarded)/2300);
                    var x = act.fromX+(act.toX-act.fromX)*p, y = act.fromY+(act.toY-act.fromY)*p-Math.sin(p*Math.PI)*24;
                    if (segmentDistance(pointer.x,pointer.y,v.x,v.y,x,y) < 120 || segmentDistance(pointer.x,pointer.y,chick.x,chick.y,x,y+45) < 120) { endWeatherAct(v); return {}; }
                    v.x = x; v.y = y; chick.x = x; chick.y = y+45;
                    if (p === 1) { chick.perchAfter = v.perchAfter = now+1800; endWeatherAct(v); }
                    return {};
                }
                if (act.kind === 'ferried') return {};
                return null;
            }

            /** Reserve nearby free companions once; a shared deadline prevents chains of followers. */
            function natureCompanions(v, kinds, now, radius, count, allowHole) {
                return visitors.filter(function (other) {
                    return other !== v && kinds.indexOf(other.character) >= 0 && !other.weatherAct && !other.weatherDone && freeForWeather(other, now, allowHole) &&
                        sceneAvailable(other, now) && Math.hypot(other.x - v.x, other.y - v.y) < radius && segmentDistance(pointer.x, pointer.y, v.x, v.y, other.x, other.y) > 130;
                }).slice(0, count);
            }

            /** Small weather mishaps borrow existing companions and props without renewing their lifetimes. */
            function startWeatherTrick(v, now, sky) {
                var wolf = v.character === 'wolf' && sky.rain && v.rainExposure >= 5 && !v.lostPrey && !(now < v.chaseAfter);
                var bear = v.character === 'polarbear' && sky.snow && now - v.born >= 2500;
                var butterfly = v.character === 'butterfly' && sky.rain && v.rainExposure >= 3;
                var spider = v.character === 'spiders' && sky.rain && wind.speed < 24;
                var ghost = ghostKinds.indexOf(v.character) >= 0 && wind.speed >= 20 && now - v.born >= 5000;
                if (!(wolf || bear || butterfly || spider || ghost)) return false;
                // A penguin already standing on ice keeps its established slide-and-brake scene.
                if (bear && window.funnyWeather && window.funnyWeather.surfaceNear && visitors.some(function (other) {
                    return other.character === 'penguin' && !other.weatherDone && !other.leaving && Math.hypot(other.x-v.x,other.y-v.y) < 320 &&
                        window.funnyWeather.surfaceNear(other.x,other.y+other.height/2,'frost',45);
                })) return false;
                var chase = (wolf || bear) && v.pursuit && v.pursuit.chasing && (wolf ? ['cat','blackcat'] : ['penguin']).indexOf(v.pursuit.other.character) >= 0 &&
                    !v.fear && !v.reactionUntil && availableForEncounter(v.pursuit.other, now) && !v.pursuit.other.fear;
                var perched = (butterfly || spider) && v.perch && !v.fear && !v.pursuit && !v.pair && !v.reactionUntil;
                if (!(freeForWeather(v, now) || chase || perched)) return false;
                var guest, group;
                if (wolf || bear) {
                    guest = chase ? v.pursuit.other : natureCompanions(v, wolf ? ['cat','blackcat'] : ['penguin'], now, wolf ? 200 : 320, 1)[0];
                    if (chase && Math.hypot(guest.x - v.x, guest.y - v.y) > 200) return false;
                    if (chase) [v,guest].forEach(function (actor) { actor.pursuit = null; actor.chaseAfter = now + 4500; encounterState(actor, ''); });
                    group = guest ? [v,guest] : [v];
                    beginWeatherAct(v, wolf ? 'wet-shake' : 'sneeze', now, 2800, {group:group,guest:guest});
                    if (guest) {
                        var angle = Math.atan2(guest.y - v.y, guest.x - v.x);
                        beginWeatherAct(guest, wolf ? 'sprayed' : 'sneeze-slide', now, 2800, {group:group,leader:v,dx:Math.cos(angle),dy:Math.sin(angle)});
                    }
                } else if (butterfly) {
                    if (now < v.wingShelterAfter) return false;
                    v.wingShelterAfter = now + 750;
                    var edge = shadeSpot(v);
                    if (!edge) return false;
                    if (v.perch) { takeOff(v, now); v.fleeUntil = 0; }
                    v.perchAfter = now + 7000;
                    beginWeatherAct(v, 'dry-wings', now, 6200, {surface:edge});
                } else if (spider) {
                    var web = marks.filter(function (mark) {
                        return mark.owner === v && mark.woven && mark.dew && !mark.broken && !mark.reserved && !mark.ending &&
                            now - mark.born >= 1800 && mark.expires - now > 4200 && distanceToMark(mark.contact, v.x, v.y) < 180;
                    })[0];
                    if (!web) return false;
                    var x = (web.contact.x + web.contact.toX) / 2, y = (web.contact.y + web.contact.toY) / 2;
                    if (segmentDistance(pointer.x, pointer.y, v.x, v.y, x, y) < 130) return false;
                    guest = natureCompanions(v, ['elf','bunny','chick','ghost','casper'], now, 200, visitors.length).filter(function (actor) {
                        return actor.y > y + 15 && Math.hypot(actor.x-x, actor.y-y) < 160;
                    })[0];
                    if (v.perch) { takeOff(v, now); v.fleeUntil = 0; }
                    web.reserved = true; group = guest ? [v,guest] : [v];
                    beginWeatherAct(v, 'web-shake', now, 4200, {group:group,mark:web,x:x,y:y,guest:guest});
                    if (guest) beginWeatherAct(guest, 'drip-wait', now, 4200, {group:group,leader:v});
                } else if (ghost) {
                    v.node.style.setProperty('--funny-ghost-angle', Math.atan2(wind.y, wind.x) + 'rad');
                    beginWeatherAct(v, 'wind-ghost', now, 3400);
                }
                return true;
            }

            /** Gestures, droplets and short retreats run on the existing RAF and share the trace cap. */
            function weatherTrickMotion(v, act, now) {
                var elapsed = now - act.born;
                if (act.kind === 'wet-shake' || act.kind === 'sneeze') {
                    var sneeze = act.kind === 'sneeze', at = sneeze ? 1100 : 650;
                    if (sneeze && !act.flake) {
                        act.flake = true;
                        interactionEffect('nose-flake', v.x + v.width / 3, v.y - v.height * 0.06, [{x:v.x+v.width/3,y:v.y-v.height*0.06}], 1100);
                    }
                    if (!act.sprayed && elapsed >= at) {
                        act.sprayed = now; v.node.setAttribute('data-weather-act', sneeze ? 'sneezing' : 'shaking-wet');
                        var points = [], count = gentle ? 3 : 5;
                        for (var i = 0; i < count; i++) points.push({x:v.x + (i - 2) * 17,y:v.y + 20 + (i % 2) * 15});
                        if (act.guest) points[0] = {x:act.guest.x,y:act.guest.y - act.guest.height / 3};
                        interactionEffect(sneeze ? 'sneeze-flurry' : 'shed-drops', v.x, v.y, points, 1000);
                        if (sneeze && !v.silent) playSound('sneeze');
                    }
                    return {};
                }
                if (act.kind === 'sprayed' || act.kind === 'sneeze-slide') {
                    var source = act.leader.weatherAct;
                    if (!source || !source.sprayed) return {};
                    if (!act.reacted) { act.reacted = true; v.node.setAttribute('data-weather-act', act.kind === 'sprayed' ? 'wet-cat-jump' : 'sneeze-skid'); }
                    return now - source.sprayed < 550 ? {dx:act.dx,dy:act.dy,speed:act.kind === 'sprayed' ? 80 : 110,cruise:true} : {};
                }
                if (act.kind === 'dry-wings') {
                    var dx = act.surface.x - v.x, dy = act.surface.y - v.y;
                    if (!act.arrived) {
                        if (Math.hypot(dx,dy) > 12) return {dx:dx,dy:dy,speed:85};
                        act.arrived = now; v.node.setAttribute('data-weather-act','folded-wings');
                    }
                    if (!act.sprayed && now - act.arrived >= 800) {
                        act.sprayed = true;
                        interactionEffect('shed-drops', v.x, v.y, [{x:v.x-15,y:v.y+28},{x:v.x+16,y:v.y+24}], 900);
                    }
                    if (now - act.arrived >= 1900) {
                        if (!act.flying) { act.flying = true; v.node.setAttribute('data-weather-act','dry-flight'); }
                        return {dx:v.x-pointer.x,dy:v.y-pointer.y-30,speed:65,cruise:true};
                    }
                    return {};
                }
                if (act.kind === 'web-shake') {
                    if (!act.arrived) {
                        if (Math.hypot(act.x-v.x,act.y-v.y) > 20) return {dx:act.x-v.x,dy:act.y-v.y,speed:80};
                        act.arrived = now; act.mark.node.setAttribute('data-web-shake','true'); v.node.setAttribute('data-weather-act','tug-web');
                    }
                    if (!act.sprayed && now - act.arrived >= 700) {
                        act.sprayed = now;
                        var count = Math.floor(random(1,4)), points = [];
                        for (var i = 0; i < count; i++) {
                            points.push({x:act.guest ? act.guest.x + i * 6 : act.x + (i - 1) * 12,y:act.guest ? act.guest.y - act.guest.height / 3 : act.y + 65});
                            if (act.mark.dew.children[i]) { act.mark.dew.children[i].style.animation = 'none'; act.mark.dew.children[i].style.opacity = '0'; }
                        }
                        interactionEffect('shed-drops',act.x,act.y,points,1100);
                    }
                    return {};
                }
                if (act.kind === 'drip-wait') {
                    var source = act.leader.weatherAct;
                    if (!source || !source.sprayed) return {};
                    if (!act.reacted) { act.reacted = true; v.node.setAttribute('data-weather-act',v.outfit === 'umbrella' ? 'raise-umbrella' : 'drip-dodge'); }
                    return v.outfit !== 'umbrella' && now - source.sprayed < 400 ? {dx:v.x-source.x || 1,dy:0,speed:65,cruise:true} : {};
                }
                if (act.kind === 'wind-ghost') {
                    var strength = Math.sin(Math.min(1,elapsed/3400)*Math.PI) * clamp(wind.speed/35,0,1);
                    v.node.style.setProperty('--funny-ghost-stretch', String(1 + strength * 0.7));
                    v.node.style.setProperty('--funny-ghost-face-scale', String(1 / (1 + strength * 0.7)));
                    return {dx:wind.x,dy:wind.y,speed:18,cruise:true};
                }
                return null;
            }

            /** A lantern needs visible fog or a night sky, rather than an inactive forecast alone. */
            function lanternWeather() {
                var api = window.funnyWeather, hour = new Date().getHours();
                return api && api.visible && api.visible() && (weather.indexOf('fog') >= 0 || hour >= 18 || hour < 6);
            }

            /** Shade borrows a visible edge; scrolling, removal or a changed rectangle invalidates it. */
            function shadeSpot(v, side, previous) {
                var found = null, nearest = 180;
                Array.prototype.slice.call(content.querySelectorAll('button,[id^="blockPortal_"],.listTable'), 0, 180).forEach(function (block) {
                    if (block===previous || block.closest('.funny-eaten,.funny-controls,[aria-hidden="true"],details:not([open]),[hidden]')) return;
                    var r = block.getBoundingClientRect(), style = window.getComputedStyle(block);
                    if (r.width < v.width + 20 || r.height < 8 || r.top < 0 || r.bottom > window.innerHeight - (side === 'top' ? 0 : v.height) || r.left < 0 || r.right > window.innerWidth ||
                        style.visibility !== 'visible' || Number(style.opacity) === 0) return;
                    var x = clamp(v.x, r.left + v.width / 2, r.right - v.width / 2), y = r.bottom + v.height / 2 - 4;
                    if (side === 'top') y=r.top-v.height/2-5;
                    if (side === 'wind') {
                        if (Math.abs(wind.x)>=Math.abs(wind.y)) { x=wind.x>0?r.right+v.width/2+6:r.left-v.width/2-6; y=(r.top+r.bottom)/2; }
                        else y=wind.y>0?r.bottom+v.height/2+6:r.top-v.height/2-6;
                    }
                    if (y < minimumY(v.height, v.outfit) || outsideWorkspace(x, y, v.width/2)) return;
                    var marginY = side === 'top' ? v.height/2 : v.height;
                    if (side && (x<v.width || x>window.innerWidth-v.width || y<marginY || y>window.innerHeight-marginY)) return;
                    var distance = Math.hypot(x - v.x, y - v.y);
                    if ((previous && distance<55) || distance >= nearest || segmentDistance(pointer.x, pointer.y, v.x, v.y, x, y) < 140) return;
                    nearest = distance;
                    var checkAt = 0, valid = true;
                    found = {x:x,y:y,rect:r,node:block,valid:function () {
                        if (!block.isConnected || block.closest('details:not([open]),[hidden]')) return false;
                        if (performance.now() < checkAt) return valid;
                        checkAt = performance.now() + 500;
                        var rect = block.getBoundingClientRect(), current = window.getComputedStyle(block);
                        valid = current.visibility === 'visible' && Number(current.opacity) > 0 && rect.top === r.top && rect.bottom === r.bottom && rect.left === r.left && rect.right === r.right;
                        return valid;
                    }};
                });
                return found;
            }

            /** Six short encounters share the ordinary deadlines, scene turns and cached weather. */
            function startSeasonAct(v, now, sky) {
                var api = window.funnyWeather, kind = v.character, light = api && api.sky && api.sky();
                var wet = kind === 'bunny' || kind === 'chick', windy = (kind === 'witch' || kind === 'martenitsa') && wind.speed >= 18;
                var shade = kind === 'snowman' && sky.sun && sky.warm && light && light.kind === 'sun';
                var lantern = (kind === 'pumpkin' || kind === 'firefly') && lanternWeather();
                var snowy = (kind === 'sleigh' || kind === 'deer') && sky.snow && api && api.surfaceNear;
                var wading = wet && v.perch && v.perch.shelter && !v.perch.arrived && !v.pair && !v.leaf && !v.pursuit && !v.fear && !v.reactionUntil && availableForEncounter(v, now);
                if (!(wet || windy || shade || lantern || snowy) || !(freeForWeather(v, now) || wading)) return false;
                var spot = wet ? wetSpot(v, now) : null;
                if (wet && !spot) return false;
                var companion = lantern || snowy ? natureCompanions(v, [lantern ? (kind === 'pumpkin' ? 'firefly' : 'pumpkin') : (kind === 'sleigh' ? 'deer' : 'sleigh')], now, lantern ? 190 : 220, 1)[0] : null;
                if ((lantern || snowy) && !companion) return false;
                // Passing companions need only the arrival delay, not another wait after meeting.
                if (!v.seasonAfter) v.seasonAfter = companion ? v.born + 3000 : now + random(2000, 3400);
                if (now < v.seasonAfter) return false;
                v.seasonAfter = now + 500;
                if (wet) {
                    var side = v.x > spot.x ? -1 : 1, x = spot.x - side * 45, y = spot.y - v.height / 2;
                    var toX = spot.x + side * 55, detour = kind === 'chick' ? 34 : 45;
                    if (Math.min(x, toX) < v.width || Math.max(x, toX) > window.innerWidth - v.width || y < v.height + detour ||
                        segmentDistance(pointer.x, pointer.y, v.x, v.y, x, y) < 140 || segmentDistance(pointer.x, pointer.y, x, y - detour, toX, y) < 150) return false;
                    // A puddle may interrupt the approach to shelter, but never an animal already resting there.
                    if (wading) { takeOff(v, now); v.fleeUntil = 0; v.perchAfter = now + 6000; }
                    if (spot.mark) spot.mark.reserved = true;
                    beginWeatherAct(v, kind === 'bunny' ? 'puddle-hop' : 'puddle-around', now, 5200, {surface:spot,mark:spot.mark,x:x,y:y,toX:toX});
                } else if (windy) {
                    if (kind === 'martenitsa') beginWeatherAct(v, 'tassels', now, 4200);
                    else {
                        var direction = wind.x < 0 ? -1 : 1, toX = clamp(v.x + wind.x * 95, v.width, window.innerWidth - v.width);
                        var toY = clamp(v.y + wind.y * 55, v.height, window.innerHeight - v.height);
                        if (v.y + v.height + 25 > window.innerHeight || segmentDistance(pointer.x, pointer.y, v.x, v.y + 25, toX, toY) < 150) return false;
                        beginWeatherAct(v, 'broom', now, 4000, {x:v.x,y:v.y,toX:toX,toY:toY,dx:direction});
                    }
                } else if (shade) {
                    var edge = shadeSpot(v);
                    if (!edge) return false;
                    v.shadeMelt = v.shadeMelt || 0;
                    beginWeatherAct(v, 'shade', now, 5600, {surface:edge});
                } else if (lantern) {
                    var pumpkin = kind === 'pumpkin' ? v : companion, fly = kind === 'firefly' ? v : companion, group = [pumpkin, fly];
                    beginWeatherAct(pumpkin, 'lantern', now, 4300, {group:group,leader:fly});
                    beginWeatherAct(fly, 'lantern-fly', now, 4300, {group:group,leader:pumpkin,side:fly.x < pumpkin.x ? -1 : 1});
                } else if (snowy) {
                    var sleigh = kind === 'sleigh' ? v : companion, deer = kind === 'deer' ? v : companion;
                    var snow = api.surfaceNear(sleigh.x, sleigh.y + sleigh.height * 0.26, 'snow', 110);
                    if (!snow || snow.right - snow.left < 150) return false;
                    var direction = snow.x < pointer.x ? -1 : 1;
                    var toX = clamp(snow.x + direction * 65, snow.left + 35, snow.right - 35), y = snow.y - sleigh.height * 0.26;
                    if (Math.abs(toX - snow.x) < 40 || toX + direction * 85 < deer.width || toX + direction * 85 > window.innerWidth - deer.width ||
                        segmentDistance(pointer.x, pointer.y, sleigh.x, sleigh.y, toX, y) < 140 ||
                        segmentDistance(pointer.x, pointer.y, deer.x, deer.y, toX + direction * 85, snow.y - deer.height * 0.39) < 140) return false;
                    var group = [sleigh, deer];
                    beginWeatherAct(sleigh, 'stuck', now, 6200, {group:group,surface:snow,x:snow.x,y:y,toX:toX,dx:direction,helper:deer});
                    beginWeatherAct(deer, 'tow', now, 6200, {group:group,leader:sleigh,dx:direction});
                    deer.node.style.setProperty('--funny-tow-face', direction);
                } else return false;
                return true;
            }

            /** One shared frame advances each scene; temporary poses never transform application elements. */
            function seasonMotion(v, act, now) {
                if (act.kind === 'puddle-hop' || act.kind === 'puddle-around') {
                    if (!act.arrived) {
                        if (Math.hypot(act.x - v.x, act.y - v.y) > 12) return {dx:act.x-v.x,dy:act.y-v.y,speed:100};
                        act.arrived = now;
                    }
                    var hop = act.kind === 'puddle-hop', p = clamp((now - act.arrived - (hop ? 250 : 650)) / (hop ? 1000 : 2500), 0, 1);
                    v.node.setAttribute('data-weather-act', hop ? 'hopping' : 'going-around');
                    var x = act.x + (act.toX - act.x) * p, y = act.y - Math.sin(p * Math.PI) * (hop ? 45 : 34);
                    if (p === 1) {
                        if (hop) interactionEffect('pool-drops', v.x, act.surface.y, [{x:v.x-12,y:act.surface.y-14},{x:v.x+10,y:act.surface.y-19}], 850);
                        endWeatherAct(v);
                    }
                    return {dx:x-v.x,dy:y-v.y,speed:hop ? 200 : 100};
                }
                if (act.kind === 'broom') {
                    var p = clamp((now - act.born) / 3900, 0, 1), recover = clamp((p - 0.35) / 0.65, 0, 1);
                    v.node.style.setProperty('--funny-broom-turn', (Math.sin(p * Math.PI * 2) * act.dx * Math.min(20, wind.speed / 2)) + 'deg');
                    return {dx:act.x - wind.x * 14 * Math.sin(p * Math.PI) + (act.toX-act.x)*recover-v.x,dy:act.y + (act.toY-act.y)*recover + Math.sin(p*Math.PI)*22-v.y,speed:90};
                }
                if (act.kind === 'tassels') {
                    var p = clamp((now - act.born) / 4200, 0, 1), amount = Math.sin(p * Math.PI) * clamp(wind.speed / 35, 0, 1), side = wind.x < 0 ? -1 : 1;
                    v.node.style.setProperty('--funny-thread-stretch', (1 + amount * 0.22).toFixed(3));
                    v.node.style.setProperty('--funny-pizho-x', (-amount * 5 + side * amount * 3) + 'px');
                    v.node.style.setProperty('--funny-penda-x', (amount * 5 + side * amount * 3) + 'px');
                    v.node.style.setProperty('--funny-pizho-turn', (side * amount * 10 + Math.sin(p * 27) * amount * 7) + 'deg');
                    v.node.style.setProperty('--funny-penda-turn', (side * amount * 14 + Math.sin(p * 21 + 1) * amount * 8) + 'deg');
                    return {};
                }
                if (act.kind === 'shade') {
                    var dx = act.surface.x-v.x, dy = act.surface.y-v.y;
                    if (Math.hypot(dx,dy) < 12 && !act.arrived) { act.arrived = now; v.node.setAttribute('data-shade','true'); }
                    return {dx:dx,dy:dy,speed:65};
                }
                if (act.kind === 'lantern') {
                    var distance = Math.hypot(act.leader.x-v.x,act.leader.y-v.y), edge = Math.min(1,(now-act.born)/500,(act.until-now)/700);
                    var glow = clamp(1-distance/160,0,1)*edge*(0.65+Math.sin((now-act.born)/280)*0.25);
                    v.node.style.setProperty('--funny-lantern',glow.toFixed(3)); return {};
                }
                if (act.kind === 'lantern-fly') {
                    var p = (now-act.born)/4300;
                    return {dx:act.leader.x + act.side*(60+Math.sin(p*Math.PI)*10)-v.x,dy:act.leader.y-15+Math.sin(p*Math.PI*3)*12-v.y,speed:70};
                }
                if (act.kind === 'stuck') {
                    if (!act.arrived) {
                        if (Math.hypot(act.x-v.x,act.y-v.y) > 12) return {dx:act.x-v.x,dy:act.y-v.y,speed:85};
                        act.arrived = now;
                    }
                    var targetX = v.x + act.dx * 85, targetY = act.surface.y-act.helper.height*0.39;
                    if (!act.pulling && now-act.arrived >= 900 && Math.hypot(act.helper.x-targetX,act.helper.y-targetY) < 22) {
                        act.pulling = now; v.node.setAttribute('data-weather-act','unstuck');
                        interactionEffect('snow-shower',v.x,act.surface.y,[{x:v.x-20,y:act.surface.y-12},{x:v.x+8,y:act.surface.y-20},{x:v.x+25,y:act.surface.y-8}],1800);
                    }
                    if (act.pulling && (!act.lastPrint || Math.abs(v.x-act.lastPrint) >= 16)) {
                        act.lastPrint = v.x; if (act.surface.step) act.surface.step(v.x);
                        interactionEffect('deep-runner',v.x,act.surface.y,[{x:v.x,y:act.surface.y}],4000);
                    }
                    if (act.pulling && Math.abs(v.x-act.toX) < 5) { endWeatherAct(v); return {}; }
                    return {dx:act.pulling ? act.toX-v.x : 0,dy:act.y-v.y,speed:38};
                }
                if (act.kind === 'tow') {
                    var lead = act.leader, pull = lead.weatherAct;
                    if (!pull) return {};
                    return {dx:lead.x+act.dx*85-v.x,dy:pull.surface.y-v.height*0.39-v.y,speed:100};
                }
                return null;
            }

            /** New scenes reuse the visible weather, the actor's single scene allowance and shared prop cap. */
            function startNatureAct(v, now, sky) {
                var api = window.funnyWeather, light = api && api.sky ? api.sky() : null;
                var cat = v.character === 'cat' || v.character === 'blackcat';
                var howling = v.character === 'wolf' && light && light.kind === 'moon' && Math.abs(light.phase - 0.5) <= 0.04 &&
                    (new Date().getHours() >= 18 || new Date().getHours() < 6) && now - lastHowl >= 60000 && !v.sated;
                var eligible = cat || v.character === 'mouse' && sky.rain && api && api.leafNear && api.surfaceNear ||
                    v.character === 'firefly' && weather.indexOf('fog') >= 0 && api && api.visible && api.visible() || v.character === 'deer' && sky.snow && api && api.surfaceNear ||
                    v.character === 'stork' && sky.sun && sky.temperature >= 15 && light && light.kind === 'sun' || howling;
                var batChase = howling && v.pursuit && v.pursuit.other.character === 'bat' && !v.fear && !v.pair && !v.reactionUntil;
                var boarding = v.character === 'mouse' && v.perch && !v.pursuit && !v.fear && !v.pair && !v.holeTarget && !v.reactionUntil;
                if (!eligible || !(freeForWeather(v, now) || (batChase || boarding) && availableForEncounter(v, now))) return false;
                // Cats keep their old lottery until there is actual water to investigate.
                var spot = cat ? wetSpot(v, now) : null;
                if (cat && !spot) return false;
                if (!v.natureAfter) v.natureAfter = howling ? Math.max(now, v.born + 1800) : now + random(3200, 5500);
                if (now < v.natureAfter) return false;
                v.natureAfter = now + 500;
                if (cat) {
                    if (segmentDistance(pointer.x, pointer.y, v.x, v.y, spot.x, spot.y - v.height / 2) < 130) return false;
                    if (spot.mark) spot.mark.reserved = true;
                    beginWeatherAct(v, 'reflection', now, 5200, {surface:spot,mark:spot.mark});
                } else if (v.character === 'mouse') {
                    var leaf = api.leafNear(v.x, v.y + v.height / 2);
                    if (!leaf || !leaf.reserve || Math.hypot(leaf.x - v.x, leaf.y - v.y - v.height / 2) > 150) return false;
                    var water = api.surfaceNear(leaf.x, leaf.y + 13, 'water', 30);
                    if (!water || water.right - water.left < 80) return false;
                    var direction = wind.x < 0 ? -1 : 1;
                    var toX = clamp(water.x + direction * 90, water.left + 18, water.right - 18);
                    var fromX = clamp(water.x, water.left + 18, water.right - 18), y = water.y - v.height / 2;
                    if (Math.abs(toX - fromX) < 35 || segmentDistance(pointer.x, pointer.y, v.x, v.y, fromX, y) < 130 ||
                        segmentDistance(pointer.x, pointer.y, fromX, y, toX, y) < 130 || !leaf.reserve()) return false;
                    takeOff(v, now); v.fleeUntil = 0; v.perchAfter = now + 5300;
                    beginWeatherAct(v, 'boat', now, 4300, {surface:water,boat:leaf,x:fromX,y:y,toX:toX});
                    leaf.move(fromX, water.y);
                } else if (v.character === 'firefly') {
                    var followers = natureCompanions(v, ['bunny','chick','mouse'], now, 210, 2);
                    if (!followers.length) return false;
                    var angle = Math.atan2(v.y - pointer.y, v.x - pointer.x), group = [v].concat(followers);
                    group.forEach(function (actor, i) { beginWeatherAct(actor, i ? 'guided' : 'guide', now, 4200, {group:group,leader:v,slot:i,dx:Math.cos(angle),dy:Math.sin(angle)}); });
                } else if (v.character === 'stork') {
                    var to = clamp(v.x + (light.x < v.x ? -90 : 90), v.width, window.innerWidth - v.width);
                    if (v.y < v.height + 55 || segmentDistance(pointer.x, pointer.y, v.x, v.y - 45, to, v.y) < 140) return false;
                    var wings = sprite('accessory-stork-wings'); wings.setAttribute('class', 'funny-soaring-wings'); v.node.appendChild(wings);
                    beginWeatherAct(v, 'thermal', now, 3800, {x:v.x,y:v.y,toX:to,wings:wings});
                } else if (v.character === 'deer') {
                    var snow = api.surfaceNear(v.x, v.y + v.height / 2, 'snow', 130);
                    if (!snow || snow.right - snow.left < 100) return false;
                    var side = snow.right - snow.x > snow.x - snow.left ? 1 : -1;
                    var endX = clamp(snow.x + side * 110, snow.left + 15, snow.right - 15), endY = snow.y - v.height / 2;
                    if (Math.abs(endX - snow.x) < 55 || segmentDistance(pointer.x, pointer.y, v.x, v.y, snow.x, endY) < 130 ||
                        segmentDistance(pointer.x, pointer.y, snow.x, endY, endX, endY) < 130) return false;
                    var elves = natureCompanions(v, ['elf'], now, 210, 1), party = [v].concat(elves);
                    beginWeatherAct(v, 'plow', now, 5500, {group:party,surface:snow,x:snow.x,y:endY,toX:endX,dx:side});
                    elves.forEach(function (elf) { beginWeatherAct(elf, 'snow-follow', now, 5500, {group:party,leader:v,dx:side}); });
                } else if (howling) {
                    // The moon may briefly distract a wolf chasing a bat; all other hunts keep priority.
                    if (batChase) [v, v.pursuit.other].forEach(function (actor) { actor.pursuit = null; actor.chaseAfter = now + 3000; encounterState(actor, ''); });
                    var bats = natureCompanions(v, ['bat'], now, 240, gentle ? 1 : 3);
                    lastHowl = now; beginWeatherAct(v, 'howl', now, 1600);
                    v.node.style.setProperty('--funny-howl-turn', light.x < v.x ? '-10deg' : '10deg');
                    bats.forEach(function (bat) {
                        var angle = Math.atan2(bat.y - v.y, bat.x - v.x);
                        beginWeatherAct(bat, 'flutter', now, 1200, {dx:Math.cos(angle),dy:Math.sin(angle),turn:v.weatherAct.turn});
                    });
                    if (!v.silent) playSound('howl');
                } else return false;
                return true;
            }

            /** Short water and flight paths use the same collision, lifetime and pointer guards as other scenes. */
            function natureMotion(v, act, now, delta) {
                var edge = edgeMotion(v, act, now);
                if (edge) return edge;
                var cycle = cycleMotion(v,act,now);
                if (cycle) return cycle;
                var shelter = shelterMotion(v, act, now);
                if (shelter) return shelter;
                var garden = gardenMotion(v, act, now);
                if (garden) return garden;
                var trick = weatherTrickMotion(v, act, now);
                if (trick) return trick;
                var seasonal = seasonMotion(v, act, now);
                if (seasonal) return seasonal;
                if (act.kind === 'reflection') {
                    var dx = act.surface.x - v.x, dy = act.surface.y - v.height / 2 - v.y, distance = Math.hypot(dx, dy);
                    if (distance > 24 && !act.touched) return {dx:dx,dy:dy,speed:75};
                    if (!act.touched) {
                        act.touched = now;
                        var node = document.createElement('div'); node.className = 'funny-pool-reflection'; node.appendChild(sprite(v.character));
                        node.style.left = act.surface.x + 'px'; node.style.top = act.surface.y + 'px';
                        act.prop = addMark(node, Math.max(1, act.until - now), {kind:'reflection',x:act.surface.x,y:act.surface.y}); act.prop.reserved = true;
                        v.node.setAttribute('data-weather-act', 'reflection-look');
                    }
                    if (!act.paw && now - act.touched >= 550) {
                        act.paw = true; v.node.setAttribute('data-weather-act', 'reflection-paw');
                        v.node.style.setProperty('--paw-x', dx + 'px'); v.node.style.setProperty('--paw-y', (act.surface.y - v.y) + 'px');
                        interactionEffect('pool-ripple', act.surface.x, act.surface.y, [{x:act.surface.x,y:act.surface.y}], 1000);
                    }
                    if (now - act.touched >= 1250) {
                        interactionEffect('pool-drops', act.surface.x, act.surface.y, [{x:act.surface.x-12,y:act.surface.y-18},{x:act.surface.x+8,y:act.surface.y-25},{x:act.surface.x+18,y:act.surface.y-10}], 850);
                        endWeatherAct(v); react(v, 'jump', now);
                    }
                    return {};
                }
                if (act.kind === 'boat') {
                    if (act.grounded) return groundedBoat(v,act,now);
                    if (!act.boarded) {
                        var dx = act.x - v.x, dy = act.y - v.y;
                        if (Math.hypot(dx, dy) > 18) return {dx:dx,dy:dy,speed:110};
                        if (act.surface.floatLeaf) act.surface.floatLeaf();
                        act.boarded = now; v.node.setAttribute('data-weather-act', 'sailing');
                    }
                    var progress = Math.min(1, (now - act.boarded) / 2300);
                    var x = act.x + (act.toX - act.x) * progress;
                    v.x = x; v.y = act.y; act.boat.move(x, act.surface.y);
                    if (progress === 1) { v.perchAfter = now + 1000; endWeatherAct(v); }
                    return {};
                }
                if (act.kind === 'boat-watch') {
                    var boat = act.leader.weatherAct;
                    if (!boat || boat.kind !== 'boat') { endWeatherAct(v); return {}; }
                    v.node.style.setProperty('--funny-watch-turn', act.leader.x < v.x ? '-8deg' : '8deg'); return {};
                }
                if (act.kind === 'guide') return {dx:act.dx,dy:act.dy,speed:28,cruise:true};
                if (act.kind === 'guided') {
                    var spacing = 60 + (act.slot - 1) * 42;
                    return {dx:act.leader.x - act.dx * spacing - v.x,dy:act.leader.y - act.dy * spacing + 18 - v.y,speed:85};
                }
                if (act.kind === 'thermal') {
                    var p = clamp((now - act.born) / 3500, 0, 1), gust = clamp(wind.x * wind.speed / 4, -10, 10);
                    v.node.style.setProperty('--funny-glide-turn', (Math.cos(p * Math.PI) * 9 + gust * Math.sin(p * Math.PI)) + 'deg');
                    return {dx:act.x + (act.toX - act.x) * p + Math.sin(p * Math.PI) * gust - v.x,dy:act.y - Math.sin(p * Math.PI) * 45 - v.y,speed:105};
                }
                if (act.kind === 'plow') {
                    if (!act.walking && Math.hypot(act.x - v.x, act.y - v.y) < 16) { act.walking = true; v.node.setAttribute('data-weather-act', 'snow-path'); }
                    if (act.walking && (!act.lastPrint || Math.abs(v.x - act.lastPrint) >= 20)) {
                        act.lastPrint = v.x;
                        if (act.surface.step) act.surface.step(v.x);
                        interactionEffect('deep-hoof', v.x, act.surface.y, [{x:v.x,y:act.surface.y}], 4000);
                    }
                    if (act.walking && Math.abs(v.x - act.toX) < 5) { endWeatherAct(v); return {}; }
                    return {dx:(act.walking ? act.toX : act.x) - v.x,dy:act.y - v.y,speed:act.walking ? 42 : 80};
                }
                if (act.kind === 'snow-follow') {
                    var leader = act.leader, path = leader.weatherAct;
                    if (!path || !path.walking) return {};
                    return {dx:leader.x - act.dx * 65 - v.x,dy:leader.y + (leader.height - v.height) / 2 - v.y,speed:80};
                }
                if (act.kind === 'flutter') return {dx:act.dx,dy:act.dy,speed:145,cruise:true};
                if (act.kind === 'howl') return {};
                return null;
            }

            /** Scent belongs to the lost prey, not to the wolf or an unrelated visitor. */
            function scentNear(v, prey, previous, now, newest) {
                return marks.filter(function (mark) {
                    return mark.owner === prey && (!previous || mark.born > previous.born) && !mark.ending && mark.expires > now + 300 &&
                        distanceToMark(mark.contact, v.x, v.y + v.height / 2) < 240 && segmentDistance(pointer.x, pointer.y, v.x, v.y, mark.contact.x, mark.contact.y) > 120;
                }).sort(function (a, b) { return newest ? b.born-a.born : a.born-b.born; })[0];
            }

            /** All scene motion stays in the shared RAF; props never capture pointer or keyboard events. */
            function weatherMotion(v, now, delta) {
                var act = v.weatherAct;
                if (!act || /^(slide|brake)$/.test(act.kind) && v.pursuit) return false;
                var nature = act.motion ? act.motion(v,act,now) : natureMotion(v, act, now, delta);
                var dx = nature ? nature.dx || 0 : 0, dy = nature ? nature.dy || 0 : 0, speed = nature ? nature.speed || 0 : 0;
                if (act.kind === 'slide' || act.kind === 'scatter') { dx = act.dx; dy = act.dy; speed = act.kind === 'slide' ? 190 : 245; }
                if (act.kind === 'huddle') { dx = act.x + (act.slot - (act.group.length - 1) / 2) * 46 - v.x; dy = act.y + (act.slot % 2) * 7 - v.y; speed = 60; }
                if (act.kind === 'gather') {
                    dx = act.surface.x - v.x; dy = act.surface.y - v.height / 2 - v.y; speed = 70;
                    if (Math.hypot(dx, dy) < 22) {
                        if (!act.collected) {
                            if (!act.surface.collect()) { endWeatherAct(v); return false; }
                            act.collected = now; v.repairAmount = 0;
                            v.repairPatch = sprite('accessory-snow-patch'); v.repairPatch.setAttribute('class', 'funny-snow-patch'); v.node.appendChild(v.repairPatch);
                            v.node.setAttribute('data-weather-act', 'packing');
                        }
                        v.repairAmount = Math.min(1, (now - act.collected) / 1700);
                        if (v.repairAmount === 1) { v.node.setAttribute('data-snow-repaired', 'true'); endWeatherAct(v); }
                        return true;
                    }
                }
                if (act.kind === 'mend') {
                    var c = act.mark.contact;
                    dx = (c.x + c.toX) / 2 - v.x; dy = (c.y + c.toY) / 2 - v.y; speed = 75;
                    if (Math.hypot(dx, dy) < 26) {
                        if (!act.working) { act.working = now; act.mark.node.setAttribute('data-web-repair', 'mending'); }
                        v.node.setAttribute('data-weather-act', 'weaving');
                        if (now - act.working >= 1800) {
                            act.mark.repaired = true; act.mark.node.firstChild.firstChild.setAttribute('href', options.spriteUrl + '#spider-thread'); endWeatherAct(v);
                        }
                        return true;
                    }
                }
                if (act.kind === 'scent') {
                    if (marks.indexOf(act.mark) < 0 || act.mark.ending) {
                        var next = scentNear(v, act.prey, act.mark, now);
                        if (next) act.mark = next;
                        else {
                            if (!climate().rain) { endWeatherAct(v); return false; }
                            act.kind = 'sniff'; act.until = Math.min(act.until, now + 1400); v.node.setAttribute('data-weather-act', 'sniff'); return true;
                        }
                    }
                    dx = act.mark.contact.x - v.x; dy = act.mark.contact.y - v.height / 2 - v.y; speed = 85;
                    if (Math.hypot(dx, dy) < 18) { var nextTrack = scentNear(v, act.prey, act.mark, now); if (nextTrack) act.mark = nextTrack; else speed = 0; }
                }
                if (act.kind === 'hat') {
                    if (marks.indexOf(act.mark) < 0) { endWeatherAct(v); return false; }
                    var progress = Math.min(1, (now - act.born) / 1100), ease = 1 - Math.pow(1 - progress, 2);
                    var hx = act.fromX + (act.x - act.fromX) * ease, hy = act.fromY + (act.y - act.fromY) * ease - Math.sin(progress * Math.PI) * 25;
                    act.mark.node.style.left = hx + 'px'; act.mark.node.style.top = hy + 'px';
                    act.mark.node.style.transform = 'rotate(' + (wind.x < 0 ? -1 : 1) * progress * 300 + 'deg)';
                    dx = hx - v.x; dy = hy - v.y; speed = progress < 0.65 ? 0 : 110;
                    if (progress === 1 && Math.hypot(dx, dy) < 28) { v.node.style.setProperty('--funny-elf-hat-tilt', (wind.x < 0 ? -12 : 12) + 'deg'); endWeatherAct(v); return true; }
                }
                if (speed) {
                    var remaining = Math.hypot(dx, dy), direction = avoidKnownGhosts(v, dx, dy);
                    dx = direction.x; dy = direction.y;
                    var distance = Math.hypot(dx, dy) || 1, step = speed * delta;
                    if (!(nature && nature.cruise) && !/^(slide|scatter)$/.test(act.kind)) step = Math.min(step, remaining);
                    var x = v.x + dx / distance * step, y = v.y + dy / distance * step;
                    if (segmentDistance(pointer.x, pointer.y, v.x, v.y, x, y) < 120) { endWeatherAct(v); return false; }
                    v.x = x; v.y = y;
                }
                return true;
            }

            function removeBurst(effect) {
                window.clearTimeout(effect.timer);
                effect.node.remove();
                bursts.splice(bursts.indexOf(effect), 1);
            }

            /** Bounded catch particles, food crumbs and glass rings never block input. */
            function burst(v, kind) {
                if (bursts.length >= 12) removeBurst(bursts[0]);
                var crumbs = kind === 'crumb', knocking = kind === 'knock';
                var kinds = {ghost:'puff',ghostgirl:'puff',ghostplay:'puff',casper:'puff',zombie:'smoke',vampire:'smoke',bat:'smoke',pumpkin:'pumpkin',spiderweb:'web',spiders:'web',cat:'puff',blackcat:'smoke',witch:'star',muncher:'puff',wolf:'dust',imp:'star',martenitsa:'thread',butterfly:'petal',bunny:'puff',chick:'puff',stork:'feather',firefly:'glow',deer:'dust',elf:'confetti',snowmaiden:'star',present:'confetti'};
                kind = kind || kinds[v.character] || 'star';
                var node = document.createElement('div');
                node.className = crumbs ? 'funny-crumbs' : knocking ? 'funny-knock' : 'funny-burst funny-burst-' + kind;
                node.setAttribute('aria-hidden', 'true');
                node.style.left = (v.x + (knocking ? v.width * 0.35 : 0)) + 'px';
                node.style.top = (v.y + (crumbs ? v.height * 0.15 : knocking ? -v.height * 0.05 : 0)) + 'px';
                var count = knocking ? 2 : crumbs ? (gentle ? 2 : 4) : (gentle ? 4 : 7);
                for (var i = 0; i < count; i++) {
                    var particle = document.createElement('i'), angle = i * Math.PI * 2 / count;
                    particle.style.setProperty('--x', Math.cos(angle) * (crumbs ? 12 : 34) + 'px');
                    particle.style.setProperty('--y', (crumbs ? 12 + i * 3 : Math.sin(angle) * 28 - 8) + 'px');
                    node.appendChild(particle);
                }
                var lifetime = crumbs ? weatherTrace(node, 'crumbs', 2000) : knocking ? 1450 : 750;
                stage.appendChild(node);
                var effect = {node:node,kind:kind,x:v.x,y:v.y, timer:window.setTimeout(function () { removeBurst(effect); }, lifetime)};
                bursts.push(effect);
                if (crumbs) v.crumbTrail = {x:v.x,y:v.y,time:performance.now()};
            }

            /** At most one silent peek per page, replacing an automatic group near a visible block. */
            function showPeek() {
                if (!active()) return false;
                var minTop = Math.max(90, readSkyBottom(true) + 34);
                var pool = characters().filter(function (name) { return name !== 'fly' && name !== 'mosquito' && name !== 'present'; }), positions = [];
                if (!pool.length) return false;
                Array.prototype.forEach.call(content.querySelectorAll('[id^="blockPortal_"]'), function (block) {
                    var rect = block.getBoundingClientRect(), x = (rect.left + rect.right) / 2;
                    if (!outsideWorkspace(x, rect.top, 34) && rect.width > 80 && rect.height > 0 && rect.top >= minTop && rect.top < window.innerHeight - 40 && rect.left >= 0 && rect.right <= window.innerWidth && !block.closest('[aria-hidden="true"]') && Math.hypot(x - pointer.x, rect.top - pointer.y) > 180) positions.push({x:x,y:rect.top});
                });
                if (!positions.length) return false;
                var place = positions[Math.floor(Math.random() * positions.length)];
                var node = document.createElement('div');
                node.className = 'funny-peeker';
                node.setAttribute('aria-hidden', 'true');
                node.style.left = place.x - 34 + 'px';
                node.style.top = place.y - 34 + 'px';
                node.appendChild(sprite(pool[Math.floor(Math.random() * pool.length)]));
                stage.appendChild(node);
                peeker = {node:node,x:place.x,y:place.y - 18,timer:window.setTimeout(hidePeek, 5000)};
                if (window.funnyWeather) window.funnyWeather.trigger('peek');
                peeked = true;
                return true;
            }

            function removePeek() {
                if (!peeker) return;
                window.clearTimeout(peeker.timer);
                peeker.node.remove();
                peeker = null;
                remaining = nextDelay();
                schedule();
            }

            function hidePeek() {
                if (!peeker || peeker.hiding) return;
                peeker.hiding = true;
                window.clearTimeout(peeker.timer);
                peeker.node.classList.add('funny-peeker-hiding');
                peeker.timer = window.setTimeout(removePeek, 220);
            }

            /** Adds a visitor at the shared portal; every delayed launch retains that origin. */
            function show(reason, silent, character, origin) {
                if (!active() || visitors.length >= visitorLimit() || (character === 'imp' && impCount() >= IMP_LIMIT)) return false;
                if (character === 'present' && visitors.some(function (v) { return v.character === 'present'; })) return false;
                var insect = character === 'fly' || character === 'mosquito';
                var feeds = character === 'mosquito' || character === 'vampire';
                var visitsElements = insect || feeds || character === 'spiders' || character === 'mouse' || character === 'snail';
                var width = character === 'sleigh' ? 120 : character === 'muncher' ? 96 : character === 'polarbear' ? 100 : ['mouse','snail','robin','frog','hedgehog'].indexOf(character) >= 0 ? 58 : character === 'penguin' ? 64 : character === 'wolf' ? 86 : character === 'present' ? Math.min(200, Math.min(window.innerWidth, window.innerHeight) * 0.25) : character === 'imp' ? 64 : insect ? 58 : 76, height = width * 5 / 6;
                // A split copy jumps right beside its original, which is under the pointer that clicked it
                // Visitors from a present scatter from the lid, with a short delay between arrivals.
                var destination = reason === 'present' ? {x: random(width / 2 + 20, window.innerWidth - width / 2 - 20), y: random(height / 2 + 20, window.innerHeight - height / 2 - 20)} :
                    reason === 'copy' ? {x: clamp(origin.x + random(-1.2, 1.2) * width, width / 2 + 20, window.innerWidth - width / 2 - 20),
                    y: clamp(origin.y + random(-1.2, 1.2) * height, height / 2 + 20, window.innerHeight - height / 2 - 20)} : safePosition(width, height, reason === 'manual' ? null : origin);
                if (!destination) return false;
                if (area) destination.x = clamp(destination.x, area.left + width/2 + 8, area.right - width/2 - 8);
                var pond=character==='frog' ? frogPool() : null;
                if (character==='frog' && options.mode==='auto' && !pond) return false;
                if (timer) {
                    window.clearTimeout(timer);
                    timer = 0;
                }
                var node = document.createElement('div');
                node.className = 'funny-visitor funny-' + character;
                if (gentle) node.classList.add('funny-gentle');
                node.setAttribute('aria-hidden', 'true');
                node.style.width = width + 'px';
                node.style.height = height + 'px';
                node.appendChild(sprite(character));
                if (insect) {
                    var wings = sprite(character + '-wings'); wings.setAttribute('class', 'funny-insect-wings'); node.appendChild(wings);
                    if (character === 'fly') { var hands = sprite('fly-hands'); hands.setAttribute('class', 'funny-insect-hands'); node.appendChild(hands); }
                }
                var now = performance.now();
                var visitor = {
                    node: node, width: width, height: height, character: character,
                    x: origin.x, y: origin.y,
                    from: {x: origin.x, y: origin.y}, destination: destination,
                    launched: true, born: now, previous: now, leaving: 0,
                    lifetime: character === 'muncher' ? 77000 : character === 'mouse' ? 45000 : random(120000, 150000), fleeUntil: 0, silent: reason === 'notification', eaten: [], mealMarks: [], insect: insect, feeds: feeds, visitsElements: visitsElements,
                    contact: {x:character === 'mouse' ? width * 0.4 : character === 'mosquito' ? -width * 0.13 : 0,y:height * (character === 'mouse' ? 0.11 : character === 'vampire' ? -0.05 : 0.3)}
                };
                if (pond) {
                    visitor.x=pond.x;visitor.y=pond.y-height*.23;visitor.launched=false;
                    beginWeatherAct(visitor,'pond-hunt',now,8500,{surface:pond,valid:visibleForecast,motion:frogHunt});
                    edgePose(visitor,visitor.weatherAct,'pond-eyes',now);
                }
                if (reason === 'copy' || reason === 'present') visitor.silent = !!origin.silent;
                if (character === 'imp') {
                    visitor.deadline = origin.deadline || now + MAX_VISITOR_AGE;
                    visitor.rainSplitAfter = now + random(12000, 18000);
                    if (reason === 'copy' && origin.rain) node.setAttribute('data-rain-born', 'true');
                }
                if (character === 'hedgehog') node.setAttribute('data-leaf-coat','pile');
                if (character === 'present') {
                    var label=document.createElement('i');label.className='funny-present-tag';node.appendChild(label);
                    visitor.tag={node:label};
                    visitor.greeted = true;
                    var drift = random(0, Math.PI * 2);
                    visitor.wander = {x:Math.cos(drift),y:Math.sin(drift)};
                    var sparkles = document.createElement('div'); sparkles.className = 'funny-present-sparkles';
                    [[8,20],[86,30],[18,72],[78,78],[50,8],[48,55]].forEach(function (p, i) {
                        var star = document.createElement('i');
                        star.style.left = p[0] + '%'; star.style.top = p[1] + '%'; star.style.animationDelay = (i * 0.27) + 's';
                        sparkles.appendChild(star);
                    });
                    node.appendChild(sparkles);
                }
                if (character === 'spiders') {
                    // A vertical entry must not pass through the stationary pointer.
                    if (Math.abs(destination.x - pointer.x) < 110) destination.x = clamp(pointer.x + (pointer.x < window.innerWidth / 2 ? 130 : -130), width, window.innerWidth - width);
                    if (area) destination.x = clamp(destination.x, area.left + width/2, area.right - width/2);
                    visitor.x = destination.x; visitor.descending = true;
                    var line = document.createElement('div'); line.className = 'funny-spider-line'; line.setAttribute('aria-hidden', 'true');
                    [25, 60, 96].forEach(function (x) { var strand = document.createElement('i'); strand.style.left = x / 120 * 100 + '%'; line.appendChild(strand); });
                    stage.appendChild(line); visitor.thread = line; node.setAttribute('data-descending', 'true');
                }
                if (scene) scene.reveal();
                if (area && character === 'wolf') scene.wolf(true);
                visitors.push(visitor);
                weather = window.funnyWeather ? window.funnyWeather.current() : '';
                dress(visitor);
                var top = minimumY(height, visitor.outfit);
                if (skyBottom) {
                    visitor.from.y = Math.max(visitor.from.y, top);
                    destination.y = Math.max(destination.y, top);
                }
                if (visitor.descending) visitor.y = visitor.from.y = skyBottom ? top : -height / 2;
                positionVisitor(visitor, now);
                stage.appendChild(node);
                // Notifications already have their own sound.
                if (reason !== 'notification' && !silent && character!=='hedgehog') playSound(character);
                if (!frame) frame = window.requestAnimationFrame(animate);
                return true;
            }

            function animate(now) {
                frame = 0;
                if (!active()) { syncActivity(); return; }
                if (scene) scene.sample(now);
                if (coarsePointer.matches && now - lastFrame < 32) {
                    frame = window.requestAnimationFrame(animate);
                    return;
                }
                lastFrame = now;
                skyBottom = readSkyBottom(false);
                if (now - weatherAt >= 1000) {
                    weatherAt = now;
                    weather = window.funnyWeather ? window.funnyWeather.current() : '';
                    wind = window.funnyWeather ? window.funnyWeather.wind() : {x:0,y:0,speed:0};
                    visitors.forEach(dress);
                    decorateMarks(now);
                }
                animatePointerHeat(now);
                updateHuddles(now);
                updatePursuits(now);
                visitors.slice().forEach(function (v) { animateVisitor(v, now); });
                repelVisitors();
                greetVisitors(now);
                visitors.forEach(function (v) { positionVisitor(v, now); });
                if ((visitors.length || pointerHeat) && !frame) frame = window.requestAnimationFrame(animate);
            }

            /** Keeps free visitors apart; launched ones must first clear their shared portal. */
            function repelVisitors() {
                var free = visitors.filter(function (v) { return !v.launched && !v.descending && !v.leaving; });
                for (var pass = 0; pass < 3; pass++) {
                    for (var i = 0; i < free.length; i++) {
                        for (var j = i + 1; j < free.length; j++) {
                            var a = free[i], b = free[j];
                            var pondA=a.weatherAct && a.weatherAct.kind==='pond-hunt', pondB=b.weatherAct && b.weatherAct.kind==='pond-hunt';
                            // The stork flies above the water; its shadow can cross without pushing the frog out of the pond.
                            if ((pondA && b.character==='stork' && !b.perch) || (pondB && a.character==='stork' && !a.perch)) continue;
                            // An active meal pair may overlap; other visitors normally keep their distance.
                            if (a.weatherAct && a.weatherAct.group && b.weatherAct && a.weatherAct.group===b.weatherAct.group && /^(runner-ride|loose-parcel|antler-perch|scarf-gust)$/.test(a.weatherAct.kind)) continue;
                            if ((a.tag && a.tag.owner===b) || (b.tag && b.tag.owner===a)) continue;
                            if ((a.weatherAct && a.weatherAct.stork === b) || (b.weatherAct && b.weatherAct.stork === a)) continue;
                            if (a.pursuit && a.pursuit.hunt && a.pursuit.other === b) continue;
                            // The shared doorway is narrow; allow mice to cross only while entering it.
                            if (a.holeTarget && a.holeTarget === b.holeTarget &&
                                Math.hypot(a.x - a.holeTarget.contact.x, a.y - a.holeTarget.contact.y) < 75 &&
                                Math.hypot(b.x - b.holeTarget.contact.x, b.y - b.holeTarget.contact.y) < 75) continue;
                            var dx = b.x - a.x, dy = b.y - a.y, distance = Math.hypot(dx, dy);
                            var spacing = (a.width + b.width) / 2 + 8;
                            if (a.weatherAct && a.weatherAct.group && b.weatherAct && a.weatherAct.group === b.weatherAct.group) {
                                if (/^(hang-tassels|carrot-nudge|ear-spark|nose-fly|web-signal)$/.test(a.weatherAct.kind)) continue;
                                if (a.weatherAct.kind === 'fog-search' || a.weatherAct.kind === 'fog-vanish') continue;
                                if (/^(ferry|ferried)$/.test(a.weatherAct.kind) && (a.weatherAct.boarded || b.weatherAct.boarded)) continue;
                                spacing = /^(night-hunt|night-prey)$/.test(a.weatherAct.kind) ? 20 : 44;
                            }
                            if (a.pair && a.pair === b.pair && a.pair.kind === 'share') spacing *= 0.65;
                            if (distance >= spacing) continue;
                            var nx = distance ? dx / distance : Math.cos(i + j);
                            var ny = distance ? dy / distance : Math.sin(i + j);
                            var push = (spacing - distance) / 2;
                            var fixedA=pondA || (a.perch && a.perch.arrived), fixedB=pondB || (b.perch && b.perch.arrived);
                            if (!fixedA) { a.x-=nx*push*(fixedB?2:1); a.y-=ny*push*(fixedB?2:1); }
                            if (!fixedB) { b.x+=nx*push*(fixedA?2:1); b.y+=ny*push*(fixedA?2:1); }
                        }
                    }
                }
            }

            /** Borrow neither an actor already eating nor one taking its turn in a nearby scene. */
            function freeInWorkspace(v, now) {
                return !v.weatherAct && !v.eating && !v.munchTarget && freeForWeather(v, now) && sceneAvailable(v, now);
            }

            /** Pick a lane once, preferring a free visitor with a specific snow reaction. */
            window.funnyEffects.snowTarget = function (now) {
                if (!area || !active()) return;
                var free = visitors.filter(function (v) { return freeInWorkspace(v, now); });
                var target = free.find(function (v) { return /^(snowman|penguin|cat|blackcat)$/.test(v.character); }) || free[0];
                return target && target.x;
            };

            /** A falling piece only affects the first actor actually crossing its path. */
            window.funnyEffects.landSnow = function (x, from, to, now) {
                if (!area || !active()) return false;
                return visitors.some(function (v) {
                    if (Math.abs(v.x - x) > v.width / 2 + 19 || v.y < from || v.y - v.height / 2 > to + 12 || !freeInWorkspace(v, now)) return false;
                    if (v.character === 'snowman') {
                        v.node.setAttribute('data-snow-grown', 'true');
                        if (v.repairPatch) v.repairAmount = 1;
                        react(v, 'grow', now);
                    } else if (v.character === 'cat' || v.character === 'blackcat') {
                        v.snowAmount = 0;
                        react(v, 'shake', now);
                    } else {
                        var side = v.x < x ? -1 : 1;
                        if (v.x < area.left + 130 || v.x > area.right - 130) side = v.x < area.left + 130 ? 1 : -1;
                        var slide = v.character === 'penguin';
                        beginWeatherAct(v, slide ? 'slide' : 'scatter', now, slide ? 750 : 380, {dx:side,dy:.12});
                    }
                    if (!v.weatherAct) reserveScene([v], now, 1000);
                    burst({x:x,y:v.y-v.height/2}, 'snow');
                    return true;
                });
            };

            /** Check a visible selected tab once per attempt. Never style or move the real link. */
            function visitTab(v, now) {
                var selector = '.tab-control > .tab-row .tab.selected';
                var tab = content.querySelector(selector);
                if (!tab) return;
                var r = tab.getBoundingClientRect(), style = window.getComputedStyle(tab);
                if (r.width < 58 || r.left < area.left || r.right > area.right || r.bottom < skyBottom ||
                    r.bottom > window.innerHeight - 100 || !r.height || style.visibility !== 'visible') return;
                var left = r.left + 20, right = r.right - 20, x = v.x < (left + right) / 2 ? left : right;
                var y = r.bottom + v.height / 2 + 5;
                if (Math.hypot(x-v.x, y-v.y) > 400 || segmentDistance(pointer.x, pointer.y, v.x, v.y, x, y) < 140) return;
                var paint = v.character === 'imp' && Math.random() < .65;
                var elf = paint && visitors.find(function (p) {
                    return p.character === 'elf' && freeInWorkspace(p, now) && Math.hypot(p.x-x,p.y-y) < 320 &&
                        segmentDistance(pointer.x,pointer.y,p.x,p.y,x,y) > 140;
                });
                var checkAt = now + 300;
                var props = {x:x,y:y,far:x === left ? right : left, motion:tabMotion,
                    valid:function () {
                        if (!tab.isConnected || r.bottom < skyBottom) return false;
                        var time = performance.now();
                        if (time < checkAt) return true;
                        checkAt = time + 300;
                        var rect = tab.getBoundingClientRect();
                        return tab === content.querySelector(selector) &&
                            Math.abs(rect.left-r.left) + Math.abs(rect.right-r.right) + Math.abs(rect.bottom-r.bottom) < 3;
                    }};
                if (paint) props.color = style.getPropertyValue('--ui-accent-strong').trim() || style.color;
                v.tabVisited = true;
                if (elf) startForecastPair(v, elf, 'tab-paint', now, 8300, props);
                else beginWeatherAct(v, paint ? 'tab-paint' : 'tab-hide', now, 6200, props);
            }

            /** The same accent travels from the underline to the gremlin and back with its pursuer. */
            function tabMotion(v, act, now) {
                var leader = act.leader || v, trip = leader.weatherAct;
                if (!trip) return;
                if (act.leader) {
                    if (!act.step && trip.step !== 'paint-run') return;
                    if (!act.step && now-trip.since > 930 && Math.hypot(v.x-leader.x, v.y-leader.y) < 53) {
                        edgePose(v, act, 'paint-return', now);
                        edgePose(leader, trip, 'paint-lost', now);
                        v.node.style.setProperty('--tab-paint', trip.color);
                    }
                    if (!act.step) return now-trip.since > 440 ? walkTo(v, leader.x, leader.y, 215) : null;
                }
                if (!act.step || act.step === 'paint-return') {
                    var move = walkTo(v, trip.x, trip.y, 172);
                    if (move) return move;
                    if (act.step) {
                        trip.prop.node.classList.add('funny-paint-restored');
                        edgePose(v, act, 'restored', now);
                        return;
                    }
                    if (!act.color) { edgePose(v, act, 'tab-peek', now); return; }
                    var dab = document.createElement('i');
                    dab.className = 'funny-tab-dab';
                    dab.style.left = act.x + 'px'; dab.style.top = (act.y - v.height / 2 - 7) + 'px';
                    dab.style.setProperty('--tab-paint', act.color);
                    act.prop = addMark(dab, 6000); act.prop.reserved = true;
                    v.node.style.setProperty('--tab-paint', act.color);
                    edgePose(v, act, 'paint-run', now);
                }
                if (act.step === 'tab-peek') {
                    if (now - act.since < 400) return;
                    var across = walkTo(v, act.far, act.y, 100);
                    if (across) return across;
                    edgePose(v, act, 'emerge', now);
                }
                if (act.step === 'paint-run' || act.step === 'paint-lost') {
                    if (act.step === 'paint-run' && now >= (act.dropAfter || 0) && now-act.since < 1800) {
                        var dot = document.createElement('i');
                        dot.className = 'funny-paint-drop'; dot.style.backgroundColor = act.color;
                        dot.style.left = v.x + 'px'; dot.style.top = v.y + 'px';
                        addMark(dot, 2600);
                        act.dropAfter = now + 295;
                    }
                    return walkTo(v, clamp(act.far + (act.far > act.x ? 105 : -105), area.left+40, area.right-40), act.y + 174, 123);
                }
                if (now - act.since > 500) endWeatherAct(v);
            }

            /** A menu entrance uses the normal shared mouse route and remains just inside the clip. */
            function digAtMenu(v, act, now) {
                var move = walkTo(v, area.left + v.width/2 + 3, act.y, 138);
                if (move) return move;
                if (!act.step) edgePose(v, act, 'menu-gnaw', now);
                if (now - act.since < 1150) return;
                endWeatherAct(v);
                openMouseHole(v, now, true);
            }

            /** Limit layout reads to visible v2 anchors, outside the user's current pointer path. */
            function workspacePoints(root, selector, numbers, corner) {
                var nodes = root.querySelectorAll(selector), points = [];
                for (var i = 0; i < Math.min(nodes.length, 48); i++) {
                    var node = nodes[i];
                    if (numbers && !/^\d+$/.test(node.textContent.trim())) continue;
                    var r = node.getBoundingClientRect();
                    if (r.width < 5 || r.height < 5 || r.bottom <= 0 || r.top >= window.innerHeight ||
                        r.right < 0 || r.left > window.innerWidth) continue;
                    var x = corner?r.right-16:(r.left+r.right)/2, y = corner?r.top+17:(r.top+r.bottom)/2;
                    if (root === content && (outsideWorkspace(x,y,0) || y < skyBottom)) continue;
                    // The full-cell sort link can be the hit target above its arrow.
                    var hit = selector==='th .sortBtn' ? node.closest('a') || node : node;
                    if (document.elementFromPoint && !hit.contains(document.elementFromPoint(x,y))) continue;
                    if (window.getComputedStyle(node).visibility !== 'visible') continue;
                    points.push({node:node,rect:r,x:x,y:y});
                }
                return points;
            }

            /** Cancel a borrowed prop when AJAX replaces or moves its anchor. */
            function anchored(points, needsWeather) {
                var next = 0;
                return function () {
                    if (needsWeather && !visibleForecast()) return false;
                    var now = performance.now();
                    if (now < next) return true;
                    next = now + 300;
                    return points.every(function (point) {
                        if (!point.node.isConnected) return false;
                        var r = point.node.getBoundingClientRect(), old = point.rect;
                        return Math.abs(r.left-old.left)+Math.abs(r.top-old.top)+Math.abs(r.width-old.width)+Math.abs(r.height-old.height) < 4;
                    });
                };
            }

            /** A decorative copy may cross the stage edge, never the real toolbar controls. */
            function workspaceProp(name, x, y, duration, chrome) {
                var node = document.createElement('span');
                node.className = 'funny-prop funny-' + name;
                node.style.left = x+'px'; node.style.top = y+'px';
                return addMark(node, duration, null, chrome ? document.body : stage);
            }

            /** Only the magnified face is redrawn. The visitor's position and hit box stay unchanged. */
            function lookThroughLens(v, act, now) {
                var face = faceAnchors[v.character], fly = v.character === 'fly';
                var glass = document.createElement('span'), image = sprite(v.character);
                glass.className = 'funny-lens';
                image.firstChild.setAttribute('width','120'); image.firstChild.setAttribute('height','100');
                image.setAttribute('viewBox', fly ? '34 11 52 52' : [face[0]-19,face[1]-19,38,38].join(' '));
                glass.appendChild(image); v.node.appendChild(glass); act.wings = glass;
                if (!fly) return;
                var cat = visitors.find(function (p) {
                    return (p.character === 'cat' || p.character === 'blackcat') && freeForWeather(p,now) && !p.weatherAct &&
                        Math.hypot(p.x-v.x,p.y-v.y) < 250;
                });
                if (cat) {
                    react(cat,'startled',now);
                    cat.chaseAfter = now+1800;
                    cat.warning = {x:v.x,y:v.y,until:now+460};
                }
            }

            /** One existing actor approaches the control, poses and leaves the control untouched. */
            function besideControl(v, act, now) {
                if (!act.step) {
                    var move = walkTo(v,act.x,act.y,164);
                    if (move) return move;
                    edgePose(v,act,act.kind,now);
                    if (act.kind === 'lens') lookThroughLens(v,act,now);
                    if (act.kind === 'avatar-peek') {
                        act.prop = workspaceProp('avatar-eyes',act.point.x,act.point.rect.bottom,1900,true);
                        act.prop.reserved = true;
                    }
                    if (act.kind === 'menu-stash') {
                        var nut = workspaceProp('acorn',act.point.x,act.point.y,11000,true);
                        nut.node.appendChild(sprite('acorn')); nut.node.classList.add('funny-stashed');
                        nut.node.style.setProperty('--nut-trip',v.x-act.point.x+'px');
                        nut.owner = v; nut.stash = act.point; nut.reserved = true;
                        v.node.style.setProperty('--funny-carry-acorn','0');
                    }
                }
                if (now-act.since > (act.kind === 'menu-stash' ? 650 : 1550)) endWeatherAct(v);
            }

            /** A collapsing menu dislodges a real stash. The ordinary mouse theft resumes on landing. */
            function spillAcorn(nut, now) {
                var x = clamp(nut.stash.x+80,area.left+50,area.right-50), y = Math.min(window.innerHeight-30,nut.stash.y+100);
                if (Math.hypot(pointer.x-x,pointer.y-y) < 140) return;
                var drop = addMark(nut.node,8000,{kind:'acorn',x:x,y:y});
                drop.node.classList.remove('funny-stashed');
                drop.node.style.left = x+'px'; drop.node.style.top = y+'px';
                drop.owner = nut.owner;
                if (drop.node.animate) drop.node.animate([{translate:(nut.stash.x-x)+'px '+(nut.stash.y-y)+'px'},{translate:'0px 0px'}],{duration:480,easing:'ease-in'});
                var mouse = visitors.find(function (v) {
                    return v.character === 'mouse' && freeForWeather(v,now) && !v.weatherAct &&
                        Math.hypot(v.x-x,v.y-y) < 330 && segmentDistance(pointer.x,pointer.y,v.x,v.y,x,y)>135;
                });
                var owner = nut.owner;
                if (!owner || !freeForWeather(owner,now) || owner.weatherAct || Math.hypot(owner.x-x,owner.y-y)>375) owner = null;
                if (mouse) chaseAcorn(mouse,owner,drop,now,true);
                else if (owner) beginWeatherAct(owner,'retrieve-nut',now,3600,{mark:drop,motion:retrieveNut});
            }

            /** Both garden stashes and menu stashes use the same theft and escape behaviour. */
            function chaseAcorn(mouse,owner,nut,now,race) {
                var group = owner ? [mouse,owner] : [mouse];
                nut.reserved = true;
                beginWeatherAct(mouse,'acorn-run',now,4800,{group:group,mark:nut,x:nut.contact.x,y:nut.contact.y-mouse.height/2,race:race});
                if (owner) beginWeatherAct(owner,'acorn-chase',now,4800,{group:group,leader:mouse});
            }

            /** The squirrel runs to the same landing point as the mouse until one gets the nut. */
            function retrieveNut(v,act,now) {
                var nut = act.mark;
                if (marks.indexOf(nut)<0) { endWeatherAct(v); return; }
                var move = walkTo(v,nut.contact.x,nut.contact.y-v.height/2,125);
                if (move || now-act.born < 500) return move;
                removeMark(nut);
                v.node.style.removeProperty('--funny-carry-acorn');
                endWeatherAct(v);
            }

            /** The elf and firefly can follow a borrowed star, without adding any new actors. */
            function borrowStar(v,point,x,y,now) {
                var group = [v], star = {owner:v}, valid = anchored([point]);
                ['elf','firefly'].forEach(function (kind) {
                    var friend = visitors.find(function (p) {
                        return p.character === kind && freeInWorkspace(p,now) && Math.hypot(p.x-x,p.y-y)<380 &&
                            segmentDistance(pointer.x,pointer.y,p.x,p.y,x,y)>135;
                    });
                    if (friend) group.push(friend);
                });
                group.forEach(function (p) {
                    beginWeatherAct(p,'bookmark-star',now,6700,{group:group,star:star,point:point,x:x,y:Math.max(y,minimumY(p.height,p.outfit)),workspace:true,valid:valid,motion:carryStar});
                });
            }

            /** The star changes hands only on contact. An unclaimed star breaks into sparks. */
            function carryStar(v,act,now) {
                var star = act.star, imp = star.owner;
                if (!star.held) {
                    if (v !== imp) return;
                    var move = walkTo(v,act.x,act.y,176);
                    if (move) return move;
                    act.prop = workspaceProp('borrowed-star',act.point.x,act.point.y,6200,true);
                    act.prop.reserved = true;
                    star.mark = act.prop; star.held = imp; star.start = now;
                    edgePose(v,act,'star-thief',now);
                }
                var age = now-star.start;
                if (v === imp) {
                    if (star.held === imp && age > 2500) {
                        burst(v,'star'); endWeatherAct(v); return;
                    }
                    return walkTo(v,clamp(act.x-245,area.left+42,area.right-42),act.y+140,118);
                }
                if (v.character === 'firefly') return walkTo(v,star.held.x-65,star.held.y+42,168);
                if (star.held === imp) {
                    if (age < 480) return;
                    if (Math.hypot(v.x-imp.x,v.y-imp.y)>52) return walkTo(v,imp.x,imp.y,214);
                    star.held = v;
                    edgePose(v,act,'return-star',now);
                }
                var back = walkTo(v,act.x,act.y,196);
                if (back) return back;
                star.mark.node.classList.add('funny-star-home');
                if (!star.home) star.home = now;
                if (now-star.home>380) endWeatherAct(v);
            }

            /** Move the one decorative star after all three actors have taken their steps. */
            function positionStar(act,now) {
                var star = act.star;
                if (!star.held) return;
                var p = star.held, home = star.home, t = clamp((now-(home || star.start))/320,0,1);
                var mix = home ? t : 1-t;
                star.mark.node.style.left = (p.x+14)*(1-mix)+act.point.x*mix+'px';
                star.mark.node.style.top = (p.y+4)*(1-mix)+act.point.y*mix+'px';
            }

            /** Page numbers form a short horizontal path. Avoid wrapping and crossing the pointer. */
            function pageRoute(v,now) {
                var slide = v.character === 'penguin', sky = climate();
                if (slide && !(sky.snow && visibleForecast())) return false;
                var numbers = workspacePoints(content,'.pages a',true);
                var first = numbers.find(function (p) {
                    return p.rect.top-v.height/2 > minimumY(v.height,v.outfit)+24 && Math.hypot(p.x-v.x,p.y-v.y)<295;
                });
                if (!first) return false;
                var row = numbers.filter(function (p) {
                    return Math.abs(p.y-first.y)<4 && p.node.closest('.pages')===first.node.closest('.pages') &&
                        !outsideWorkspace(p.x,p.y,v.width/2);
                }).slice(0,6);
                if (row.length<2) return false;
                if (v.x > (row[0].x+row[row.length-1].x)/2) row.reverse();
                var y = first.rect.top-v.height/2;
                if (segmentDistance(pointer.x,pointer.y,v.x,v.y,row[0].x,y)<135 ||
                    segmentDistance(pointer.x,pointer.y,row[0].x,y,row[row.length-1].x,y)<145) return false;
                if (v.weatherAct) endWeatherAct(v);
                beginWeatherAct(v,slide?'page-slide':'page-hop',now,6300,{points:row,index:0,y:y,workspace:true,valid:anchored(row,slide),motion:crossPages});
                return true;
            }

            /** Hop from centre to centre, leaving shallow rings above wet numbers. */
            function crossPages(v,act,now) {
                var point = act.points[act.index], slide = act.kind === 'page-slide';
                if (!point) { endWeatherAct(v); return; }
                if (act.index && !slide) {
                    var t = clamp((now-act.since)/460,0,1), last = act.points[act.index-1];
                    var jump = walkTo(v,last.x+(point.x-last.x)*t,act.y-22*Math.sin(t*Math.PI),205);
                    if (jump || t<1) return jump;
                } else {
                    var move = walkTo(v,point.x,act.y,slide?145:162);
                    if (move) return move;
                }
                if (!act.index) edgePose(v,act,slide?'glide-pages':'hop-pages',now);
                if (visibleForecast() && (slide || climate().rain)) workspaceProp(slide?'page-frost':'page-ring',point.x,point.rect.top,1450);
                act.since = now;
                act.index++;
            }

            /** Borrow a real row only for as long as a sub-zero forecast is visible. */
            function skateRow(v,now) {
                var temp = climate().temperature;
                if (!visibleForecast() || temp === null || temp >= 0) return false;
                var row = workspacePoints(content,'table.listTable tbody > tr').find(function (p) {
                    return p.rect.width>185 && p.rect.height>=15 && Math.abs(p.y-v.y)<145 &&
                        p.rect.top-v.height/2>minimumY(v.height,v.outfit)+12;
                });
                if (!row) return false;
                var left = Math.max(row.rect.left,area.left)+v.width/2, right = Math.min(row.rect.right,area.right)-v.width/2;
                if (right-left<105) return false;
                var sign = v.x < (left+right)/2 ? 1 : -1;
                var x = clamp(v.x, left, right), y = row.rect.top-v.height/2+5;
                var to = clamp(x+sign*300,left,right);
                if (segmentDistance(pointer.x,pointer.y,x,y,to,y)<150 || Math.abs(to-x)<95) return false;
                var ice = workspaceProp('row-ice',Math.min(x,to)-23,row.rect.top,5700);
                ice.node.style.width = Math.abs(to-x)+46+'px';
                ice.node.style.height = Math.min(row.rect.height,24)+'px';
                ice.node.setAttribute('data-track',v.character);
                if (sign<0) ice.node.style.scale = '-1 1';
                ice.reserved = true;
                beginWeatherAct(v,'row-ice',now,5400,{x:x,y:y,to:to,prop:ice,workspace:true,valid:anchored([row],true),motion:skate});
                return true;
            }

            /** Tracks follow actual progress. The wolf stumbles once, while the bear walks steadily. */
            function skate(v,act,now) {
                if (!act.step) {
                    var approach = walkTo(v,act.x,act.y,171);
                    if (approach || now-act.born<460) return approach;
                    edgePose(v,act,'ice-'+v.character,now);
                }
                var progress = clamp((v.x-act.x)/(act.to-act.x),0,1);
                act.prop.node.style.setProperty('--track',Math.round(progress*100)+'%');
                if (v.character==='wolf' && progress>.33 && !act.slip) {
                    act.slip = now;
                    edgePose(v,act,'lose-footing',now);
                }
                if (act.slip && now-act.slip<790) return;
                var move = walkTo(v,act.to,act.y,v.character==='penguin'?198:v.character==='wolf'?144:100);
                if (move) return move;
                if (!act.done) act.done = now;
                if (now-act.done>400) endWeatherAct(v);
            }

            /** A partner may join a nearby scene only once and only when already free. */
            function playmate(v, kinds, now, x, y) {
                return visitors.find(function (p) {
                    return p !== v && kinds.indexOf(p.character) >= 0 && !p.landmarkDone && !p.lightUntil &&
                        Math.hypot(p.x-x,p.y-y) < 340 && freeInWorkspace(p,now);
                });
            }

            /** Validate the whole approach before reserving any visitor, including the shared quiet interval. */
            function playAt(kind, now, roles, plan, motion) {
                var group = roles.map(function (role) { return role.actor; });
                if (roles.some(function (role) {
                    var p = role.actor;
                    return outsideWorkspace(role.x,role.y,p.width/2) || role.y < minimumY(p.height,p.outfit) ||
                        role.y > window.innerHeight-p.height/2 || segmentDistance(pointer.x,pointer.y,p.x,p.y,role.x,role.y)<135;
                })) return false;
                plan.waiting = roles.length;
                plan.motion = motion;
                roles.forEach(function (role) {
                    role.actor.landmarkDone = true;
                    beginWeatherAct(role.actor,kind,now,7400,{workspace:true,group:group,plan:plan,goal:role,
                        valid:plan.valid,motion:meetAt});
                });
                return true;
            }

            /** Keep one shared prop ahead of disposable tracks in the existing mark limit. */
            function playProp(act,name,x,y,lifetime,chrome) {
                act.prop = act.plan.prop = workspaceProp(name,x,y,lifetime,chrome);
                act.prop.reserved = true;
            }

            /** Start together after the last participant reaches its mark. Any interruption releases the group. */
            function meetAt(v,act,now) {
                var plan = act.plan;
                if (!act.ready) {
                    var move = walkTo(v,act.goal.x,act.goal.y,165);
                    if (move) return move;
                    act.ready = true;
                    if (!--plan.waiting) plan.start = now;
                }
                if (!plan.start) return;
                if (plan.prop && marks.indexOf(plan.prop)<0) { endWeatherAct(v); return; }
                return plan.motion(v,act,now,plan,now-plan.start);
            }

            /** The real sort image describes the current order. Its link describes the NEXT order. */
            function followSort(v,now) {
                var arrows = workspacePoints(content,'th .sortBtn');
                for (var i=0; i<arrows.length; i++) {
                    var point = arrows[i], src = point.node.getAttribute('src') || '';
                    var order = /icon_sort_(up|down)(?:_\d+)?\.gif(?:[?#]|$)/.exec(src);
                    if (!order || Math.hypot(v.x-point.x,v.y-point.y)>225) continue;
                    var sign = order[1] === 'up' ? -1 : 1;
                    var other = playmate(v,v.character==='imp'?['elf','zombie','bunny','chick','snowman','deer','pumpkin']:['imp'],now,point.x,point.y);
                    var top = Math.max(point.rect.bottom+42,minimumY(80,'umbrella'));
                    var bottom = Math.min(window.innerHeight-46,top+174);
                    if (bottom-top<120 || segmentDistance(pointer.x,pointer.y,point.x,top,point.x,bottom)<150) continue;
                    var first = other && v.character==='imp' ? other : v;
                    var roles = [{actor:first,x:point.x,y:sign>0?top:bottom}];
                    if (other) roles.push({actor:first===v?other:v,x:point.x,y:sign>0?bottom:top});
                    if (playAt('follow-sort',now,roles,{valid:anchored([point]),length:bottom-top,sign:sign},marchColumn)) return true;
                }
                return false;
            }

            /** A contrary gremlin stops at shoulder distance, then both bounce apart. */
            function marchColumn(v,act,now,plan,age) {
                var pair = act.group.length===2, sign = act.group[0]===v?plan.sign:-plan.sign;
                if (!act.step) edgePose(v,act,sign>0?'march-down':'march-up',now);
                var run = pair ? (plan.length-51)/2 : plan.length;
                var travel = Math.min(age*.11,run);
                if (travel===run && pair) {
                    if (act.step!=='bumped') edgePose(v,act,'bumped',now);
                    travel -= Math.min(34,(now-act.since)*.14);
                }
                if (age>run/.11+720) { endWeatherAct(v); return; }
                return walkTo(v,act.goal.x,act.goal.y+sign*travel,182);
            }

            /** Only aligned tool buttons from the same table can serve as elevator stops. */
            function spiderLift(v,now) {
                var rider = playmate(v,['chick','mouse'],now,v.x,v.y);
                if (!rider) return false;
                var stops = workspacePoints(content,'td.rowtools-column .toolbar-btn');
                for (var i=0; i<stops.length; i++) {
                    var top = stops[i];
                    if (Math.hypot(top.x-v.x,top.y-v.y)>230) continue;
                    var column = stops.slice(i,i+4).filter(function (p) {
                        return Math.abs(p.x-top.x)<6 && p.node.closest('table')===top.node.closest('table');
                    });
                    var bottom = column[column.length-1];
                    if (column.length<3 || bottom.y-top.y<56 || bottom.y-top.y>191 ||
                        segmentDistance(pointer.x,pointer.y,top.x,top.y-56,bottom.x,bottom.y)<145) continue;
                    var roles = [{actor:v,x:top.x,y:top.y-55},{actor:rider,x:top.x,y:bottom.y}];
                    if (playAt('silk-lift',now,roles,{valid:anchored(column),top:top.y,fall:Math.random()<.22},rideSilk)) return true;
                }
                return false;
            }

            /** The load stays attached to the moving end of the silk until a possible snap. */
            function rideSilk(v,act,now,plan,age) {
                if (v===act.group[0]) {
                    if (!act.step) {
                        edgePose(v,act,'hauling',now);
                        playProp(act,'lift-line',v.x,v.y+10,4000);
                    }
                    act.prop.node.style.height = Math.max(0,act.group[1].y-v.y-23)+'px';
                    if (plan.fall && age>1330 && !plan.snapped) {
                        plan.snapped = true;
                        act.prop.node.classList.add('funny-snapped');
                    }
                    if (age>2550) endWeatherAct(v);
                    return;
                }
                if (!act.step) edgePose(v,act,'on-silk',now);
                var t = clamp(age/1700,0,1), rise = (act.goal.y-plan.top)*t;
                if (plan.fall && age>1330) {
                    if (act.step!=='tumble') edgePose(v,act,'tumble',now);
                    rise *= 1-Math.pow(clamp((age-1330)/620,0,1),2);
                }
                return walkTo(v,act.goal.x,act.goal.y-rise,plan.fall?440:170);
            }

            /** Span the inner corners of two neighbouring portal headings, never two rows of the same card. */
            function spinBridge(v,now) {
                var cards = workspacePoints(content,'.portal > .legend').sort(function (a,b) { return a.x-b.x; });
                for (var i=0; i<cards.length; i++) {
                    var a = cards[i], b = cards.slice(i+1).find(function (p) {
                        return Math.abs(p.rect.top-a.rect.top)<15 && p.rect.left>=a.rect.right-2;
                    });
                    if (!b || b.rect.left-a.rect.right>170 || Math.min(a.rect.width,b.rect.width)<100) continue;
                    var left = a.rect.right-49, right = b.rect.left+49, y = a.rect.top;
                    if (Math.hypot(v.x-(left+right)/2,v.y-y)>260 || segmentDistance(pointer.x,pointer.y,left,y,right,y)<155) continue;
                    var squirrel = playmate(v,['squirrel'],now,left,y);
                    var roles = [{actor:v,x:left,y:y-14}];
                    if (squirrel) roles.push({actor:squirrel,x:left-51,y:y-squirrel.height*.4});
                    if (playAt('silk-bridge',now,roles,{valid:anchored([a,b]),x:left,y:y,width:right-left,dy:b.rect.top-y},crossSilk)) return true;
                }
                return false;
            }

            /** The line and the squirrel use the same parabola, including gusts and accumulated snow. */
            function crossSilk(v,act,now,plan,age) {
                var outside = visibleForecast(), snow = outside && climate().snow;
                var gust = outside ? Math.sin(age/320)*clamp(wind.x*wind.speed*.19,-7,7) : 0;
                var sag = 7+gust+(snow?Math.min(age/220,16):0);
                var spun = clamp(age/(plan.width*5),0,1), span = plan.width*spun;
                if (v===act.group[0]) {
                    if (!act.step) {
                        edgePose(v,act,'weave-bridge',now);
                        playProp(act,'bridge',plan.x,plan.y,5800);
                        var svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
                        plan.path = document.createElementNS('http://www.w3.org/2000/svg','path');
                        svg.appendChild(plan.path); act.prop.node.appendChild(svg);
                    }
                    plan.path.setAttribute('d','M0 0 Q'+span/2+' '+(2*sag+plan.dy/2)*spun+' '+span+' '+plan.dy*spun);
                    plan.path.setAttribute('class',snow?'snowy':'');
                    if (age>plan.width*5+(act.group.length>1?3240:1450)) { endWeatherAct(v); return; }
                    return walkTo(v,plan.x+span,plan.y+plan.dy*spun-14+(spun===1?61:0),226);
                }
                if (spun<1) return;
                if (!act.step) edgePose(v,act,'tightrope',now);
                var t = clamp((now-act.since-350)/2250,0,1);
                v.node.style.setProperty('--funny-tail-turn',(-gust*3+12*Math.sin(age/175))+'deg');
                return walkTo(v,plan.x+t*plan.width,plan.y+t*plan.dy+4*sag*t*(1-t)-v.height*.42,175);
            }

            /** A nearby firefly projects a mouse onto the sidebar. The real navigation stays untouched. */
            function shadowPlay(v,now) {
                if (!area.dark || area.left<128 || v.x>area.left+360) return false;
                var x = area.left+63, y = clamp(v.y,minimumY(100)+44,window.innerHeight-110);
                var mouse = playmate(v,['mouse'],now,x,y);
                if (!mouse) return false;
                var cat = playmate(v,['cat','blackcat'],now,x,y);
                var roles = [{actor:v,x:x+105,y:y},{actor:mouse,x:x,y:y}];
                if (cat) roles.push({actor:cat,x:x+39,y:y+87});
                return playAt('shadow-play',now,roles,{x:x,y:y,valid:function () { return area.dark && area.left>=128; }},castMouse);
            }

            /** The silhouette shrinks as the light flies away, revealing the real mouse. */
            function castMouse(v,act,now,plan,age) {
                if (v===act.group[0]) {
                    if (!act.step) {
                        edgePose(v,act,'project',now);
                        playProp(act,'giant-mouse',area.left/2,plan.y,3500,true);
                        act.prop.node.style.width = Math.min(196,area.left-12)+'px';
                        act.prop.node.appendChild(sprite('mouse'));
                    }
                    if (age>2880) { endWeatherAct(v); return; }
                    if (age>1610) return walkTo(v,plan.x+190,plan.y-72,147);
                } else if (v===act.group[2]) {
                    if (age>580 && !act.step) edgePose(v,act,'shadow-fright',now);
                    if (age>580 && age<1640) return walkTo(v,plan.x+154,plan.y+86,182);
                    if (age>2160 && act.step!=='relief') edgePose(v,act,'relief',now);
                }
            }

            /** A star leaves only a visible, closed Aida button. No panel or conversation is opened. */
            function aidaSpark(v,now) {
                var icon = workspacePoints(document,'a.v2-aida-toggle')[0];
                if (!icon) return false;
                var x = icon.rect.left+Math.min(20,icon.rect.width/2);
                var y = minimumY(v.height,v.outfit)+35;
                if (Math.hypot(x-v.x,y-v.y)>238 || y-icon.y>218 || Math.hypot(pointer.x-x,pointer.y-icon.y)<135) return false;
                return playAt('aida-spark',now,[{actor:v,x:clamp(v.x,area.left+50,area.right-50),y:Math.max(v.y,y)}],
                    {x:x,y:icon.y,valid:anchored([icon])},touchSpark);
            }

            /** One travelling glint, followed by a short species-specific reaction on contact. */
            function touchSpark(v,act,now,plan,age) {
                var light = v.character==='firefly';
                if (!act.prop) {
                    playProp(act,'aida-glint',plan.x,plan.y,3600,true);
                    plan.to = light ? clamp(v.x+(v.x<plan.x?65:-65),area.left+42,area.right-42) : v.x;
                }
                var t = clamp(age/1180,0,1);
                var x = plan.x+(plan.to-plan.x)*t+20*Math.sin(t*Math.PI*2);
                var y = plan.y+(act.goal.y-plan.y)*t;
                act.prop.node.style.left = x+'px'; act.prop.node.style.top = y+'px';
                if (light && age>380 && !act.step) {
                    var chase = walkTo(v,x,Math.max(minimumY(v.height,v.outfit),y),172);
                    if (chase) return chase;
                }
                if (t===1 && !act.step) {
                    edgePose(v,act,light?'spark-bright':v.character==='imp'?'spark-hair':v.character==='snowman'?'spark-thaw':'spark-fade',now);
                    act.prop.node.classList.add('funny-glint-out');
                    if (v.character==='snowman') workspaceProp('melt-pool',v.x,v.y+v.height*.42,1750);
                }
                if (act.step && now-act.since>1550) endWeatherAct(v);
            }

            /** A robin can use the blank space below the empty bookmarks hint, never a saved link. */
            function buildNest(v,now) {
                if (area.aida || area.right>=window.innerWidth-100 || v.x<area.right-290) return false;
                var hint = workspacePoints(document,'.v2-panel-open .v2-bookmark-panel .v2-bookmarks-empty')[0];
                if (!hint || hint.rect.left<area.right-3 || hint.rect.bottom>window.innerHeight-85) return false;
                var x = area.right-47, y = Math.max(minimumY(v.height,v.outfit)+16,hint.rect.bottom+27);
                if (Math.hypot(v.x-x,v.y-y)>290 || Math.hypot(pointer.x-x,pointer.y-y)<155) return false;
                var roles = [{actor:v,x:x,y:y}], friend = playmate(v,['imp','squirrel'],now,x,y);
                if (friend) roles.push({actor:friend,x:x-81,y:y+73});
                return playAt('nest',now,roles,{x:x,y:y,valid:anchored([hint])},weaveNest);
            }

            /** Each trip adds a twig. A guest may leave an acorn or make off with the last twig. */
            function weaveNest(v,act,now,plan,age) {
                if (v===act.group[0]) {
                    if (!act.step) {
                        edgePose(v,act,'nest-builder',now);
                        playProp(act,'nest',area.right+6,plan.y+12,5700,true);
                        plan.twigs = 0;
                    }
                    if (age>4900) { endWeatherAct(v); return; }
                    if (age<3150) {
                        var trip = Math.abs(Math.sin(age*Math.PI/1050));
                        if (age>plan.twigs*1050+825 && plan.twigs<3) {
                            plan.twigs++;
                            act.prop.node.appendChild(document.createElement('i'));
                        }
                        return walkTo(v,plan.x-56*trip,plan.y+33*trip,218);
                    }
                    return walkTo(v,plan.x-116,plan.y,165);
                }
                if (age<3150 || !plan.prop) return;
                if (!act.step) {
                    var move = walkTo(v,plan.x,plan.y+18,172);
                    if (move) return move;
                    if (v.character==='squirrel') {
                        edgePose(v,act,'nest-acorn',now);
                        plan.prop.node.appendChild(sprite('acorn'));
                    } else {
                        edgePose(v,act,'nest-thief',now);
                        act.wings = plan.prop.node.children[2];
                        if (act.wings) { act.wings.className = 'funny-stolen-twig'; v.node.appendChild(act.wings); }
                    }
                }
                return walkTo(v,plan.x-139,plan.y+89,163);
            }

            /** Pick a real upper corner with space for a fold, clear of the active pointer. */
            function curlCorner(v,now) {
                var cards = workspacePoints(content,'.portal > .legend, .singleView, .document',false,true);
                for (var i=0; i<cards.length; i++) {
                    var card = cards[i], x = card.rect.right-16, y = card.rect.top+17;
                    if (card.rect.width<158 || card.rect.height<27 || Math.hypot(v.x-x,v.y-y)>210 ||
                        Math.hypot(pointer.x-x,pointer.y-y)<154) continue;
                    var roles = [{actor:v,x:x-34,y:y+11}];
                    var ghost = playmate(v,ghostKinds,now,x,y), cat = playmate(v,['cat','blackcat'],now,x,y);
                    if (ghost) roles.push({actor:ghost,x:x-112,y:y-29});
                    if (cat) roles.push({actor:cat,x:x-138,y:y+68});
                    if (playAt('paper-corner',now,roles,{x:x,y:y,valid:anchored([card])},foldPaper)) return true;
                }
                return false;
            }

            /** The fold is a painted overlay. A paw flattens it sooner than it settles on its own. */
            function foldPaper(v,act,now,plan,age) {
                if (v.character==='mouse') {
                    if (!act.step) {
                        edgePose(v,act,'chew-paper',now);
                        playProp(act,'paper-fold',plan.x+16,plan.y-17,5200);
                    }
                    if (age>3220 && !plan.flat) plan.flat = now;
                    if (plan.flat) {
                        if (act.step!=='fold-flat') {
                            edgePose(v,act,'fold-flat',now);
                            act.prop.node.classList.add('funny-flatten');
                        }
                        if (now-plan.flat>760) { endWeatherAct(v); return; }
                    }
                    if (age>1050) return walkTo(v,plan.x-140,plan.y+8,177);
                } else if (ghostKinds.indexOf(v.character)>=0) {
                    if (age<1190) return;
                    if (!act.step) edgePose(v,act,'paper-peek',now);
                    return walkTo(v,plan.x-(plan.flat?103:33),plan.y-25,168);
                } else if (age>1920 && !plan.flat) {
                    var move = walkTo(v,plan.x-41,plan.y+25,195);
                    if (move) return move;
                    edgePose(v,act,'paper-paw',now);
                    plan.flat = now;
                }
            }

            /** A frog seeks a real running gutter. Cats detour around its landing point. */
            function visitGutter(v,now) {
                var api = window.funnyWeather;
                if (!visibleForecast() || !api.gutterNear) return false;
                var stream = api.gutterNear(v.x,v.y,235);
                if (!stream || stream.y-v.height*.4<minimumY(v.height,v.outfit)) return false;
                var frog = v.character==='frog', side = v.x<stream.x?-1:1;
                var x = stream.x+(frog?0:85*side), y = stream.y-v.height*.4;
                if (outsideWorkspace(x,y,v.width/2) || y+v.height/2>window.innerHeight ||
                    segmentDistance(pointer.x,pointer.y,v.x,v.y,x,y)<143) return false;
                if (v.weatherAct) endWeatherAct(v);
                beginWeatherAct(v,'portal-gutter',now,4100,{workspace:true,x:x,y:y,side:side,valid:stream.valid,motion:dodgeGutter});
                return true;
            }

            /** Only the frog splashes. A cat passes below the spray and stays inside the workspace. */
            function dodgeGutter(v,act,now) {
                var frog = v.character==='frog';
                if (!act.step) {
                    var move = walkTo(v,act.x,act.y,182);
                    if (move) return move;
                    edgePose(v,act,frog?'shower':'skip-water',now);
                    if (frog) workspaceProp('page-ring',act.x,act.y+v.height*.4,1400);
                }
                var age = now-act.since;
                if (age>1650) { endWeatherAct(v); return; }
                if (!frog) {
                    var t = clamp(age/1600,0,1);
                    var x = act.x-act.side*170*t;
                    var y = act.y+92*Math.sin(t*Math.PI);
                    if (!outsideWorkspace(x,y,v.width/2) && y<window.innerHeight-v.height/2) return walkTo(v,x,y,216);
                }
            }

            /** Special scenes use the same staggered probe and one-visit limit as other landmarks. */
            function playInWorkspace(v,now) {
                var kind = v.character;
                if (kind==='spiders') return spiderLift(v,now) || spinBridge(v,now);
                if (kind==='robin') return buildNest(v,now);
                if (kind==='mouse' && curlCorner(v,now)) return true;
                if (kind==='firefly' && shadowPlay(v,now)) return true;
                if ((kind==='cat' || kind==='blackcat' || kind==='frog') && visitGutter(v,now)) return true;
                if ((kind==='imp' || kind==='firefly' || kind==='snowman' || ghostKinds.indexOf(kind)>=0) &&
                    v.y<area.top+370 && aidaSpark(v,now)) return true;
                return /^(imp|elf|chick|zombie|bunny|snowman|deer|pumpkin)$/.test(kind) && followSort(v,now);
            }

            /** Pick a nearby landmark by geometry, never by opening a menu or reading the user's data. */
            function visitLandmark(v,now) {
                var kind = v.character, ghost = ghostKinds.indexOf(kind)>=0;
                if (kind === 'frog' || kind === 'penguin' || kind === 'wolf' || kind === 'polarbear') {
                    if ((kind === 'frog' || kind === 'penguin') && pageRoute(v,now)) return true;
                    return kind !== 'frog' && skateRow(v,now);
                }
                var best, nearest = 275;
                function consider(name,root,selector) {
                    workspacePoints(root,selector).forEach(function (point) {
                        var x = clamp(point.x,area.left+v.width/2+6,area.right-v.width/2-6);
                        var y = Math.max(minimumY(v.height,v.outfit),point.y);
                        // The magnifier and its rim extend above the sprite.
                        if (name === 'lens') y = Math.max(y,skyBottom+v.height+10);
                        var distance = Math.hypot(x-v.x,y-v.y);
                        if (distance>=nearest || y>window.innerHeight-v.height/2 || Math.abs(y-point.y)>170 ||
                            segmentDistance(pointer.x,pointer.y,v.x,v.y,x,y)<140 || Math.hypot(pointer.x-point.x,pointer.y-point.y)<110) return;
                        best = {kind:name,point:point,x:x,y:y,workspace:true,valid:anchored([point]),motion:besideControl};
                        nearest = distance;
                    });
                }
                if (ghost || kind === 'imp') consider('pull-arrows',content,'button.v2-cell-more');
                if (ghost && v.y < area.top+330) consider('avatar-peek',document,'.v2-user > .v2-dropdown-toggle');
                if (kind === 'imp') consider('bookmark-star',document,'.v2-panel-toggle[aria-controls="v2-bookmark-panel"], .addBookmarkLink img');
                if (kind === 'squirrel' && area.left && v.x < area.left+235 && !marks.some(function (m) { return m.stash; })) {
                    consider('menu-stash',document,'.v2-nav li > div > .arrow');
                }
                if ((ghost || /^(cat|blackcat|imp|mouse|fly)$/.test(kind)) && v.y < area.top+325) consider('lens',document,'.v2-search-icon');
                if (!best) return false;
                if (best.kind === 'bookmark-star') borrowStar(v,best.point,best.x,best.y,now);
                else beginWeatherAct(v,best.kind,now,4200,best);
                return true;
            }

            /** Only free actors borrow the workspace. Try again slowly as their surroundings change. */
            function workspaceAct(v, now) {
                if (v.weatherAct || v.lightUntil || now < (v.workspaceAfter || v.born + 1450)) return;
                v.workspaceAfter = now + 740;
                if (!freeInWorkspace(v, now)) return;
                if (!v.landmarkDone && now >= (v.landmarkAfter || 0) && (ghostKinds.indexOf(v.character)>=0 ||
                    /^(cat|blackcat|imp|mouse|fly|squirrel|frog|penguin|wolf|polarbear|spiders|robin|firefly|snowman|elf|chick|zombie|bunny|deer|pumpkin)$/.test(v.character))) {
                    v.landmarkAfter = now + 4200;
                    if (playInWorkspace(v,now) || visitLandmark(v,now)) { v.landmarkDone = true; return; }
                }
                if (!/^(cat|blackcat|imp|mouse|vampire)$/.test(v.character)) return;
                if (v.character === 'vampire') {
                    if (!document.documentElement.classList.contains('v2-dark')) return;
                    var light = visitors.find(function (p) { return p.character === 'firefly' && !p.leaving && !p.launched && Math.hypot(p.x-v.x,p.y-v.y) < 148; });
                    if (light) beginWeatherAct(v, 'scatter', now, 550, {dx:v.x-light.x,dy:v.y-light.y});
                    return;
                }
                if (area.left && v.x < area.left + 255 && v.character !== 'imp') {
                    var stash = v.character === 'mouse' && marks.find(function (m) {
                        return m.stash && !m.sniffed && Math.abs(m.stash.y-v.y)<170 && m.expires-now>1600;
                    });
                    if (stash) {
                        stash.sniffed = true;
                        beginWeatherAct(v,'sniff-nut',now,3000,{workspace:true,
                            valid:function () { return marks.indexOf(stash)>=0; },
                            motion:function (mouse,act,time) {
                                var move = walkTo(mouse,area.left+mouse.width/2+4,stash.stash.y+15,134);
                                if (!move && !act.step) edgePose(mouse,act,'menu-gnaw',time);
                                return move;
                            }
                        });
                        return;
                    }
                    var door = marks.find(function (m) { return m.contact && m.contact.kind === 'hole'; });
                    if (v.character === 'mouse') {
                        if (!door && now-v.born > 6200 && now-v.born < v.lifetime-6000 &&
                            segmentDistance(pointer.x,pointer.y,v.x,v.y,area.left,v.y) > 135 &&
                            !visitors.some(function (p) { return p.weatherAct && p.weatherAct.kind === 'menu-dig'; })) {
                            beginWeatherAct(v, 'menu-dig', now, 3800, {y:v.y, motion:digAtMenu});
                            return;
                        }
                    } else if (door && door.menuHole && !door.guarded && door.expires-now > 2300) {
                        door.guarded = true;
                        beginWeatherAct(v, 'guard', now, Math.min(4200,door.expires-now), {
                            valid:function () { return marks.indexOf(door) >= 0; },
                            motion:function (cat,act,time) {
                                var move = walkTo(cat, door.contact.x + 57, door.contact.y, 155);
                                if (!move) {
                                    cat.node.style.setProperty('--funny-tail-turn', (Math.sin((time-act.born)/140)*14) + 'deg');
                                    if (!act.step) edgePose(cat,act,'tail-watch',time);
                                }
                                return move;
                            }
                        });
                        return;
                    }
                }
                if (!v.tabVisited && v.y < area.top + 415 && now >= (v.tabAfter || 0)) {
                    v.tabAfter = now + 8500;
                    visitTab(v, now);
                }
            }

            /** Let a free visitor explore one panel edge without summoning another group. */
            function peekAtPanel(v, now, right) {
                if (!freeInWorkspace(v, now)) return false;
                var edge = right ? area.right : area.left;
                if (Math.abs(v.x - edge) > 250 || segmentDistance(pointer.x, pointer.y, v.x, v.y, edge, v.y) < 110) return false;
                var ghost = ghostKinds.indexOf(v.character) >= 0;
                v.atPanel = {start:now, from:v.x, to:edge + (right ? 1 : -1) * v.width * (ghost ? .58 : .08)};
                v.node.setAttribute('data-panel', ghost ? 'pass' : right ? 'aida' : 'cat');
                v.panelTried = true;
                reserveScene([v], now, 2300);
                return true;
            }

            /** The stage clips the hidden part of the sprite. Its visible part stays catchable. */
            function panelMotion(v, now) {
                var peek = v.atPanel, t = (now - peek.start) / 2300;
                if (t >= 1 || now < v.fleeUntil || v.leaving || v.fear || v.pursuit || v.heatFlee) {
                    v.atPanel = null;
                    v.node.setAttribute('data-panel', '');
                    return false;
                }
                var progress = Math.min(1, Math.min(t, 1-t) * 2.8);
                v.x = peek.from + (peek.to - peek.from) * (1-Math.cos(progress * Math.PI)) / 2;
                return true;
            }

            /** Release only the temporary cloak, not a vampire's daylight disguise. */
            function clearLight(v) {
                v.lightUntil = 0;
                v.node.setAttribute('data-light','');
                if (v.lightCloak) { v.lightCloak.remove(); v.lightCloak = null; }
            }

            /** Only the existing cast reacts. No new arrivals, score changes or extended lifetimes. */
            function changeLight(dark, now) {
                visitors.forEach(function (v) {
                    if (v.leaving || v.exiting || v.launched || v.heatFlee || v.pursuit || v.fear) return;
                    if (v.lightUntil) clearLight(v);
                    var kind = v.character, pose = '';
                    if (kind === 'cat' || kind === 'blackcat') pose = 'squint';
                    else if (dark && kind === 'bat') pose = 'wake';
                    else if (dark && kind === 'firefly') pose = 'shine';
                    else if (!dark && ghostKinds.indexOf(kind) >= 0) pose = 'pale';
                    else if (!dark && kind === 'vampire' && !v.cloak) {
                        pose = 'cover';
                        v.lightCloak = sprite('vampire-cloak');
                        v.lightCloak.setAttribute('class','funny-vampire-cloak');
                        v.node.appendChild(v.lightCloak);
                    }
                    if (!pose) return;
                    v.lightUntil = now + 1450;
                    v.node.setAttribute('data-light', pose);
                });
            }

            /** A menu switch may be interrupted by typing, blur, a different menu or a long wait. */
            function menuLight(event) {
                var saved = themePause, now = performance.now();
                themePause = null;
                if (event && event.themeMenu && focused && document.hasFocus() && document.visibilityState === 'visible') {
                    themePause = {dark:area.dark, until:now+10000, cast:visitors.filter(function (v) {
                        return (/^(cat|blackcat|bat|firefly|vampire)$/.test(v.character) || ghostKinds.indexOf(v.character) >= 0) &&
                            !v.launched && !v.leaving && !v.exiting && !v.sunHide && !v.heatFlee && !v.pursuit && !v.fear && !v.atPanel;
                    })};
                } else if (saved && event && event.type === 'focusout' && active() && saved.dark !== area.dark && now < saved.until) {
                    saved.cast.forEach(function (v) {
                        if (now-v.born >= v.lifetime || Math.hypot(v.x-pointer.x,v.y-pointer.y) < 120) return;
                        // A vampire may be heading to a cell that moved while the menu was open.
                        takeOff(v,now);
                        v.previous = now;
                        visitors.push(v);
                        stage.appendChild(v.node);
                    });
                    changeLight(area.dark, now);
                    if (visitors.length && !frame) frame = window.requestAnimationFrame(animate);
                }
            }

            /** Use the panel's actual edge, including the overlay layout on small windows. */
            function moveWorkspace(next, previous) {
                area = next;
                if (next.dark !== previous.dark) {
                    if (active()) changeLight(next.dark, performance.now());
                    if (next.left === previous.left && next.right === previous.right && next.top === previous.top && next.aida === previous.aida) return;
                }
                if (next.aida !== previous.aida) curiousAboutPanel = next.aida;
                if (!active() || (!visitors.length && !marks.length)) return;
                var now = performance.now();
                var gust = window.funnyWeather && window.funnyWeather.wind();
                var direction = Math.sign(next.left - previous.left || next.right - previous.right);
                var nut = previous.left > next.left && marks.find(function (mark) { return mark.stash; });
                var strands = marks.filter(function (m) { return previous.left > next.left && m.contact && m.contact.menu && !m.ending; });
                // Old contact points no longer align with the page after the columns move.
                marks.slice().forEach(removeMark);
                strands.forEach(function (m) {
                    m.node.style.left = next.left + 'px';
                    m.node.style.width = (m.contact.toX-next.left) + 'px';
                    m.node.style.transform = 'rotate(' + Math.atan2(m.contact.toY-m.contact.y,m.contact.toX-next.left) + 'rad)';
                    m.node.classList.add('funny-web-snap');
                    addMark(m.node, 900);
                    var spider = m.owner;
                    if (spider.weatherAct && spider.weatherAct.mark === m) endWeatherAct(spider);
                    if (availableForEncounter(spider, now) && !spider.pursuit && !spider.weatherAct) react(spider,'swing',now);
                });
                retreatMunchers();
                visitors.forEach(function (v) {
                    if (v.leaving || v.exiting) return;
                    if (v.atPanel) {
                        v.x = v.atPanel.from; v.atPanel = null;
                        v.node.setAttribute('data-panel', '');
                    }
                    if (v.weatherAct && (v.weatherAct.workspace || /^(menu-dig|guard|tab-hide|tab-paint|retrieve-nut)$/.test(v.weatherAct.kind))) endWeatherAct(v);
                    if (direction && gust && gust.speed >= 20 && !v.weatherAct && !v.eating && !v.munchTarget && freeForWeather(v, now)) {
                        if (v.outfit === 'umbrella' || v.outfit === 'scarf') v.weatherReacted = true;
                        if (v.outfit === 'umbrella' && v.accessory) flipUmbrella(v, now, direction);
                        else if (v.outfit === 'scarf') react(v, 'flutter', now);
                        if (v.width <= 65) {
                            var pushed = clamp(v.x + direction * (gentle ? 17 : 38), next.left+v.width/2+12, next.right-v.width/2-12);
                            if (segmentDistance(pointer.x,pointer.y,v.x,v.y,pushed,v.y) > 120) {
                                if (v.node.animate) v.node.animate([{translate:(v.x-pushed)+'px 0'},{translate:'0px 0'}], {duration:420,easing:'ease-out'});
                                v.x = pushed;
                            }
                        }
                    } else if (!nut && previous.left > next.left && v.x < previous.left + 130 && !v.weatherAct && freeForWeather(v, now)) react(v, 'jump', now);
                    var x = clamp(v.x, next.left + v.width/2 + 12, next.right - v.width/2 - 12);
                    if (v.perch) takeOff(v, now);
                    if (x !== v.x) {
                        if (v.launched) v.from.x = x;
                        if (v.node.animate) v.node.animate([{translate:(v.x-x)+'px 0'},{translate:'0px 0'}], {duration:380,easing:'ease-out'});
                        v.x = x; v.trail = null;
                    }
                    v.destination.x = clamp(v.destination.x, next.left + v.width/2, next.right - v.width/2);
                });
                if (nut) spillAcorn(nut,now);
            }

            function positionVisitor(v, now) {
                if (area && !v.atPanel && !v.exiting && !v.leaving && !v.launched) {
                    v.x = clamp(v.x, area.left + v.width/2, area.right - v.width/2);
                }
                // Even repulsion and pursuit cannot send a mouse through the viewport edge.
                if (v.character === 'mouse' && !v.launched && !v.leaving) {
                    v.x = clamp(v.x, v.width / 2 + 8, window.innerWidth - v.width / 2 - 8);
                    v.y = clamp(v.y, v.height / 2 + 8, window.innerHeight - v.height / 2 - 8);
                }
                if (skyBottom) v.y = Math.max(v.y, minimumY(v.height, v.outfit));
                var bob = v.leaving || v.descending || (v.perch && v.perch.arrived) ? 0 : Math.sin((now - v.born) / (v.fed ? 650 : 380)) * 3;
                var peeking = v.weatherAct && v.weatherAct.step === 'tab-peek';
                if (peeking) bob = v.weatherAct.y - v.y - 5;
                v.node.style.transform = 'translate(' + (v.x - v.width / 2) + 'px,' + (v.y - v.height / 2 + bob) + 'px)';
                if (v.weatherAct && v.weatherAct.step === 'avatar-peek') return;
                if (v.weatherAct && v.weatherAct.star && v.weatherAct.star.owner === v) positionStar(v.weatherAct,now);
                if (v.thread) {
                    v.thread.style.left = (v.x - v.width / 2) + 'px'; v.thread.style.width = v.width + 'px';
                    var anchor = area ? area.top : skyBottom;
                    v.thread.style.top = anchor + 'px';
                    v.thread.style.height = Math.max(0, v.y - v.height / 2 - anchor) + 'px';
                }
                var kind = trailKinds[v.character], winter = v.character === 'sleigh' || v.character === 'deer';
                if (v.character === 'snowman') {
                    var forecast = options.forecast || {};
                    var cooled = now < v.cooledUntil;
                    if (forecast.expires > Date.now() && typeof forecast.temperature === 'number' && forecast.temperature > 0 && !cooled) kind = 'water';
                    if (v.cooled !== cooled) { v.cooled = cooled; v.node.setAttribute('data-cooled', cooled ? 'true' : ''); }
                    if (v.thawing !== kind) { v.thawing = kind; v.node.setAttribute('data-thawing', kind === 'water' ? 'true' : ''); }
                    // Even a dripping snowman sheds snow that gradually turns into water.
                    kind = 'snow';
                }
                if (v.character === 'snail' && !(v.perch && v.perch.arrived)) kind = '';
                if ((v.character === 'cat' || v.character === 'blackcat') && now < v.wetPawsUntil) kind = 'wet-paws';
                var footY = v.y + v.height * (v.character === 'sleigh' ? 0.26 : v.character === 'deer' ? 0.39 : v.character === 'snail' ? 0.3 : 0.5) + bob;
                var escaping = v.exiting || now < v.fleeUntil || now - v.born >= v.lifetime || !!v.pursuit || !!v.fear || !!v.holeTarget;
                var trailDelay = (kind ? (kind === 'feather' ? 1200 : 500) * (gentle ? 1.8 : 1) : 350) * (escaping ? 2.2 : 1) / (scene ? scene.quality() : 1);
                if (v.trail && !v.atPanel && !peeking && !(v.weatherAct && (/^(hidden-tracks|snow-tunnel)$/.test(v.weatherAct.kind) || (v.character==='mouse' && v.weatherAct.kind==='runner-ride'))) && !v.launched && !v.descending && !v.leaving && now - v.trail.time >= trailDelay && Math.hypot(v.x - v.trail.x, footY - v.trail.y) >= (kind ? 14 : 8)) {
                    if (kind) characterTrail(v, footY, kind, escaping);
                    if (!winter && window.funnyWeather) window.funnyWeather.trace(v.trail.x, v.trail.y, v.x, footY);
                    v.trail = null;
                }
                if (!v.trail || v.launched || v.descending || v.atPanel) v.trail = {x:v.x,y:footY,time:now};
                if (v.character === 'muncher' && v.eaten.length && !v.launched && !v.leaving && v.crumbTrail &&
                    now - v.crumbTrail.time >= (gentle ? 500 : 300) && Math.hypot(v.x - v.crumbTrail.x, v.y - v.crumbTrail.y) >= 16) burst(v, 'crumb');
            }

            /** Small themed traces follow movement without weather; feeding and eating retain their contact marks. */
            function characterTrail(v, footY, kind, escaping) {
                var from = v.trail, dx = v.x - from.x, dy = footY - from.y, distance = Math.hypot(dx, dy);
                // Fast exits leave spaced short marks, not a continuous line or a rejected long segment.
                if (escaping && distance > 24) { from = {x:v.x - dx / distance * 24,y:footY - dy / distance * 24}; distance = 24; }
                if (distance > 80 || from.x < 16 || from.y < 16 || from.x > window.innerWidth - 16 || from.y > window.innerHeight - 16) return;
                var node = document.createElement('div');
                node.className = 'funny-character-trail funny-' + v.character + '-track funny-trail-' + kind;
                node.style.left = from.x + 'px'; node.style.top = from.y + 'px';
                node.style.transform = 'rotate(' + Math.atan2(dy, dx) + 'rad)';
                node.style.setProperty('--funny-track-opacity', gentle ? '0.4' : '0.7');
                if (kind === 'runners' || kind === 'thread' || kind === 'slime') node.style.width = distance + 'px';
                addMark(node, 12000, {kind:kind === 'water' ? 'puddle' : kind,x:from.x,y:from.y,toX:v.x,toY:footY}).owner = v;
            }

            /** Encounters never override escape, departure or the pointer's personal space. */
            function availableForEncounter(v, now, clearance) {
                return visitors.indexOf(v) >= 0 && v.character !== 'present' && !v.heatFlee && !v.atPanel && !v.launched && !v.descending && !v.leaving && !v.exiting && now >= v.fleeUntil &&
                    now - v.born < v.lifetime - 2000 && Math.hypot(v.x - pointer.x, v.y - pointer.y) > (clearance === undefined ? 120 : clearance);
            }

            /** Give the cat one chance to join a local play before the ordinary chase takes the pair. */
            function playBeforeChase(cat,prey,now) {
                if (!area || (cat.character!=='cat' && cat.character!=='blackcat') ||
                    (prey.character!=='mouse' && prey.character!=='firefly') ||
                    cat.landmarkDone || prey.landmarkDone || cat.lightUntil || prey.lightUntil ||
                    !freeInWorkspace(cat,now) || !freeInWorkspace(prey,now)) return false;
                var light = prey.character==='firefly' ? prey : area.dark && playmate(prey,['firefly'],now,prey.x,prey.y);
                if (light && shadowPlay(light,now)) return true;
                return prey.character==='mouse' && curlCorner(prey,now);
            }

            /** Only nearby compatible pairs chase; each actor has one partner and a rest afterwards. */
            function updatePursuits(now) {
                updateGhostFear(now);
                visitors.forEach(function (v) {
                    if (!v.pursuit || (now < v.pursuit.until && !v.fear && !v.pursuit.other.fear && availableForEncounter(v, now) && availableForEncounter(v.pursuit.other, now))) return;
                    var other = v.pursuit.other, rest = v.pursuit.hunt ? 300 : 9000;
                    var wolf = v.character === 'wolf' ? v : other.character === 'wolf' ? other : null;
                    if (wolf && !wolf.fear && !wolf.sated) wolf.lostPrey = wolf === v ? other : v;
                    [v, other].forEach(function (actor) {
                        if (actor.pursuit.chasing && now-actor.pursuit.started>=600 && availableForEncounter(actor,now) &&
                            (!actor.pursuit.hunt || (actor===wolf && pantOnFrost(actor,now)))) react(actor,'tired',now);
                        actor.pursuit = null; actor.chaseAfter = now + rest; encounterState(actor, '');
                    });
                });
                // Wolves hunt free visitors, but remember ghosts after the first close encounter.
                visitors.forEach(function (wolf) {
                    if (wolf.character !== 'wolf' || wolf.sated || wolf.fear || wolf.pursuit || now < wolf.chaseAfter || wolf.reactionUntil || (wolf.weatherAct && /^(howl|wet-shake|wind-scent)$/.test(wolf.weatherAct.kind)) || !availableForEncounter(wolf, now)) return;
                    var prey = null, nearest = Infinity;
                    visitors.forEach(function (v) {
                        var distance = Math.hypot(wolf.x - v.x, wolf.y - v.y);
                        if ((v.weatherAct && /^(snow-tunnel|avatar-peek)$/.test(v.weatherAct.kind)) || v === wolf || v.character === 'wolf' || v.character === 'polarbear' || v.character === 'penguin' || v.character === 'hedgehog' || v.fear || (wolf.knowsGhosts && ghostKinds.indexOf(v.character) >= 0) || v.pursuit || !availableForEncounter(v, now) || distance >= nearest) return;
                        prey = v; nearest = distance;
                    });
                    if (!prey) return;
                    takeOff(prey, now); prey.fleeUntil = 0;
                    interruptTrick(prey);
                    endWeatherAct(wolf);
                    wolf.pursuit = {other:prey,started:now,until:now + 12000,chasing:true,hunt:true}; prey.pursuit = {other:wolf,started:now,until:now + 12000,chasing:false,hunt:true};
                    encounterState(wolf, 'chasing'); encounterState(prey, 'evading');
                });
                visitors.forEach(function (hunter) {
                    var choices = pursuitPartners[hunter.character];
                    if (!choices || hunter.pursuit || now < hunter.chaseAfter || hunter.reactionUntil || hunter.pair || !availableForEncounter(hunter, now)) return;
                    if (hunter.weatherAct && (hunter.weatherAct.plan || /^(boat-watch|sneeze|windbreak|nose-fly|snow-pounce|lost-tracks|bookmark-star|lens)$/.test(hunter.weatherAct.kind))) return;
                    if ((hunter.character === 'cat' || hunter.character === 'blackcat') && !hunter.weatherAct && !hunter.weatherDone) {
                        var passenger = visitors.filter(function (v) { return v.weatherAct && v.weatherAct.kind === 'boat' && v.weatherAct.boarded && Math.hypot(v.x - hunter.x, v.y - hunter.y) < 240; })[0];
                        if (passenger) { beginWeatherAct(hunter, 'boat-watch', now, Math.min(3000, passenger.weatherAct.until - now), {leader:passenger,turn:passenger.weatherAct.turn}); return; }
                    }
                    var prey = visitors.filter(function (v) {
                        return !(v.weatherAct && (v.weatherAct.plan || /^(hidden-tracks|snow-tunnel|bookmark-star|lens)$/.test(v.weatherAct.kind) || (v.weatherAct.kind === 'boat' && v.weatherAct.boarded))) &&
                            (choices.indexOf(v.character) >= 0 || (v.character === 'firefly' && area && document.documentElement.classList.contains('v2-dark') &&
                                (hunter.character === 'cat' || hunter.character === 'blackcat'))) && !v.pair && !v.pursuit && !(now < v.chaseAfter) && availableForEncounter(v, now) &&
                            Math.hypot(hunter.x - v.x, hunter.y - v.y) < 240 && segmentDistance(pointer.x, pointer.y, hunter.x, hunter.y, v.x, v.y) > 100;
                    })[0];
                    if (!prey || playBeforeChase(hunter,prey,now)) return;
                    if (prey.character === 'fly' && (hunter.character === 'cat' || hunter.character === 'blackcat') &&
                        !hunter.weatherDone && !prey.weatherDone && !hunter.weatherAct && !prey.weatherAct &&
                        climate().sun && wind.speed < 15 && sceneAvailable(hunter,now) && sceneAvailable(prey,now) &&
                        freeForWeather(hunter,now) && freeForWeather(prey,now) && Math.random() < 0.45) {
                        startForecastPair(hunter,prey,'nose-fly',now,5200,{motion:noseFly,valid:function () { return climate().sun; }});
                        return;
                    }
                    [hunter, prey].forEach(function (actor) { takeOff(actor, now); actor.fleeUntil = 0; actor.perchAfter = now + 4000; });
                    var mouseHunt = prey.character === 'mouse';
                    hunter.pursuit = {other:prey,started:now,until:now + (mouseHunt ? 6000 : 2400),chasing:true,hunt:mouseHunt,mouseHunt:mouseHunt};
                    prey.pursuit = {other:hunter,started:now,until:hunter.pursuit.until,chasing:false,hunt:mouseHunt,mouseHunt:mouseHunt};
                    encounterState(hunter, 'chasing'); encounterState(prey, 'evading');
                });
                visitors.forEach(function (v) { if (v.fear) encounterState(v, v.character === 'wolf' && now >= v.frightUntil ? 'retreating' : 'afraid'); });
                visitors.forEach(function (v) {
                    if (v.dodge && now >= v.dodge.until) {
                        var hunter = v.pursuit && v.pursuit.other;
                        v.dodge = null; v.node.setAttribute('data-dodge', '');
                        if (hunter && v.pursuit.hunt && availableForEncounter(v, now)) warnNeighbor(v, hunter, now);
                    }
                    if (!v.pursuit || !v.pursuit.hunt || v.pursuit.chasing || v.dodgeChecked || !availableForEncounter(v, now) ||
                        ['bunny','chick','cat','blackcat'].indexOf(v.character) < 0) return;
                    var other = v.pursuit.other, distance = Math.hypot(v.x - other.x, v.y - other.y);
                    if (distance > 100) return;
                    v.dodgeChecked = true;
                    if (Math.random() < 0.55) dodgeHunter(v, other, now);
                });
            }

            /** One lateral escape per visitor; choose a clear route before committing to the trick. */
            function dodgeHunter(v, hunter, now) {
                var angle = Math.atan2(v.y - hunter.y, v.x - hunter.x), side = Math.random() < 0.5 ? -1 : 1;
                for (var i = 0; i < 2; i++, side = -side) {
                    var turn = angle + side * 1.1, dx = Math.cos(turn), dy = Math.sin(turn);
                    var x = v.x + dx * 190, y = v.y + dy * 190;
                    if (x < v.width || y < v.height || x > window.innerWidth - v.width || y > window.innerHeight - v.height ||
                        segmentDistance(pointer.x, pointer.y, v.x, v.y, x, y) < 120) continue;
                    v.dodge = {x:dx,y:dy,until:now + 650};
                    v.node.setAttribute('data-dodge', v.character === 'bunny' ? 'hop' : v.character === 'chick' ? 'slip' : 'turn');
                    return;
                }
            }

            /** An escape warns just one nearby friend once, without starting a chain of alarms. */
            function warnNeighbor(v, hunter, now) {
                var friend = null, nearest = 240;
                visitors.forEach(function (other) {
                    if (other === v || other === hunter || other.warned || other.pursuit || other.fear || other.character === 'wolf' ||
                        ghostKinds.indexOf(other.character) >= 0 || !availableForEncounter(other, now)) return;
                    var distance = Math.hypot(v.x - other.x, v.y - other.y);
                    if (distance < nearest) { friend = other; nearest = distance; }
                });
                if (!friend) return;
                friend.warned = true; friend.warning = {x:hunter.x,y:hunter.y,until:now + 1400};
                takeOff(friend, now); friend.fleeUntil = 0; interruptTrick(friend);
                react(friend, 'warning', now); friend.reactionUntil = now + 1400;
            }

            /** A wider release radius keeps predators away from ghosts without jitter at the boundary. */
            function updateGhostFear(now) {
                var ghosts = visitors.filter(function (v) { return ghostKinds.indexOf(v.character) >= 0 && !v.launched && !v.leaving && !v.exiting; });
                var radius = Math.min(220, Math.min(window.innerWidth, window.innerHeight) * 0.35);
                visitors.forEach(function (v) {
                    if (v.character !== 'wolf' && v.character !== 'muncher') return;
                    if (v.weatherAct && v.weatherAct.kind === 'fog-search') return;
                    var previous = v.fear, threat = null, unaware = v.character === 'wolf' && !v.knowsGhosts;
                    if (v.character === 'wolf' && v.knowsGhosts) {
                        if (v.retreat && availableForEncounter(v, now) && now < v.retreat.until && Math.hypot(v.x - v.retreat.x, v.y - v.retreat.y) > 12) return;
                        v.retreat = null; v.fear = null;
                        if (previous) encounterState(v, '');
                        return;
                    }
                    var nearest = unaware ? (v.width + 76) / 2 + 45 : radius * (previous ? 1.3 : 1);
                    if (availableForEncounter(v, now)) ghosts.forEach(function (ghost) {
                        var distance = Math.hypot(v.x - ghost.x, v.y - ghost.y);
                        if (ghost.weatherAct && ghost.weatherAct.kind === 'fog-vanish') return;
                        if (unaware && ghost.weatherAct && ghost.weatherAct.step === 'avatar-peek') distance *= .52;
                        if (distance < nearest) { threat = ghost; nearest = distance; }
                    });
                    if (unaware && v.pursuit && ghostKinds.indexOf(v.pursuit.other.character) >= 0 &&
                        Math.hypot(v.x-v.pursuit.other.x,v.y-v.pursuit.other.y) < (v.width+76)/2+90 && fogTrick(v,v.pursuit.other,now)) return;
                    v.fear = threat;
                    if (threat && !previous) interruptTrick(v);
                    if (threat && unaware) {
                        recognizeGhost(v, ghosts, now);
                    }
                    if (!threat && previous) encounterState(v, '');
                });
            }

            /** A wolf recognizes the whole group after its first scare, including a fog reveal. */
            function recognizeGhost(v, ghosts, now) {
                v.knowsGhosts = true; v.frightUntil = now + 900; v.retreat = ghostRetreat(v, ghosts, now);
                if (!v.silent) playSound('startle');
            }

            /** Pick one distant escape point for the whole group, without crossing the pointer. */
            function ghostRetreat(v, ghosts, now) {
                var radius = Math.min(400, Math.min(window.innerWidth, window.innerHeight) * 0.55), best = null, score = -Infinity;
                for (var i = 0; i < 16; i++) {
                    var angle = i * Math.PI / 8;
                    var x = clamp(v.x + Math.cos(angle) * radius, v.width / 2 + 25, window.innerWidth - v.width / 2 - 25);
                    var y = clamp(v.y + Math.sin(angle) * radius, v.height / 2 + 25, window.innerHeight - v.height / 2 - 25);
                    if (segmentDistance(pointer.x, pointer.y, v.x, v.y, x, y) < 100) continue;
                    var gap = ghosts.reduce(function (min, ghost) { return Math.min(min, Math.hypot(x - ghost.x, y - ghost.y)); }, Infinity);
                    if (gap > score) { score = gap; best = {x:x,y:y,until:now + 4000}; }
                }
                return best;
            }

            /** Once warned, the wolf quietly skirts ghosts instead of starting another panic. */
            function avoidKnownGhosts(v, dx, dy) {
                if (v.character !== 'wolf' || !v.knowsGhosts || v.retreat) return {x:dx,y:dy};
                var radius = Math.min(170, Math.min(window.innerWidth, window.innerHeight) * 0.3), nearest = radius + 80, obstacle = null;
                visitors.forEach(function (ghost) {
                    var gap = Math.hypot(v.x - ghost.x, v.y - ghost.y);
                    if (ghostKinds.indexOf(ghost.character) >= 0 && !ghost.launched && !ghost.leaving && !ghost.exiting && gap < nearest) { nearest = gap; obstacle = ghost; }
                });
                var length = Math.hypot(dx, dy) || 1;
                if (!obstacle || segmentDistance(obstacle.x, obstacle.y, v.x, v.y, v.x + dx / length * 100, v.y + dy / length * 100) >= radius) {
                    v.avoidGhost = null; return {x:dx,y:dy};
                }
                var ax = (v.x - obstacle.x) / (nearest || 1), ay = (v.y - obstacle.y) / (nearest || 1);
                if (v.avoidGhost !== obstacle) { v.avoidGhost = obstacle; v.avoidSide = -ay * dx + ax * dy < 0 ? -1 : 1; }
                var outward = clamp((radius + 40 - nearest) / 80, 0.25, 2);
                return {x:ax * outward - ay * v.avoidSide, y:ay * outward + ax * v.avoidSide};
            }

            /** Danger interrupts a trick or meal, while old bite marks keep their normal restoration. */
            function interruptTrick(v) {
                endWeatherAct(v);
                endPair(v);
                releaseSeeds(v); v.reaction = ''; v.reactionUntil = 0; v.propDirection = null;
                v.node.setAttribute('data-reaction', '');
                if (v.character === 'muncher') { v.munchTarget = null; v.eating = 0; v.node.setAttribute('data-munching', ''); }
            }

            /** A visible bite and a short rest keep meals distinct; they never change the score. */
            function devour(wolf, prey, now) {
                wolf.pantAfterMeal = now-wolf.pursuit.started>=600 && climate().temperature<0;
                wolf.pursuit = prey.pursuit = null; wolf.chaseAfter = now + 1800; encounterState(wolf, '');
                wolf.meals = (wolf.meals || 0) + 1;
                if (!wolf.mealLimit) wolf.mealLimit = Math.random() < 0.5 ? 2 : 3;
                wolf.sated = wolf.meals >= wolf.mealLimit;
                wolf.ateBird = wolf.ateBird || prey.character === 'chick' || prey.character === 'stork';
                wolf.node.style.setProperty('--funny-wolf-belly', 1 + wolf.meals * 0.12);
                wolf.node.setAttribute('data-meals', wolf.meals);
                wolf.node.setAttribute('data-sated', wolf.sated ? 'true' : '');
                react(wolf, 'gulp', now);
                prey.swallowed = true; prey.leaveDuration = 1200;
                prey.remainsX = wolf.x; prey.remainsY = wolf.y + wolf.height * 0.15;
                prey.node.style.setProperty('--funny-swallow-x', prey.remainsX - prey.x + 'px');
                prey.node.style.setProperty('--funny-swallow-y', prey.remainsY - prey.y + 'px');
                prey.node.setAttribute('data-swallowed', 'true');
                prey.leaving = now; prey.node.classList.add('funny-leaving');
                if (!wolf.silent) playSound('munch');
            }

            /** Finish the bite, lick, hiccup once and leave; danger can interrupt every pose. */
            function satisfiedWolf(v, now) {
                if (!v.sated || v.leaving || v.exiting || v.fear || v.pursuit || now < v.fleeUntil || v.reactionUntil) return;
                if (!v.licked) { v.licked = true; react(v, 'lick', now); return; }
                if (!v.hiccupped) {
                    v.hiccupped = true; react(v, 'hiccup', now);
                    interactionEffect(v.ateBird ? 'hiccup-feather' : 'hiccup-crumb', v.x, v.y,
                        [{x:v.x + 20,y:v.y - 10}], 2000);
                    if (!v.silent) playSound('hiccup');
                    return;
                }
                v.exiting = true; v.node.setAttribute('data-satisfied-exit', 'true');
            }

            /** Small themed scraps share the ordinary trace cap and disappear with page activity. */
            function leaveMealRemains(v) {
                var materials = {elf:['cloth','#478a58'],snowmaiden:['cloth','#70abd8'],vampire:['cloth','#77374d'],witch:['cloth','#775a98'],
                    wolf:['cloth','#bd4547'],zombie:['cloth','#77855f'],sleigh:['cloth','#bb4549'],martenitsa:['thread','#d64753'],
                    chick:['feather','#f5cf65'],stork:['feather','#e1e8ed'],cat:['fur','#cd955a'],blackcat:['fur','#4c465d'],
                    bunny:['fur','#dbc4a9'],deer:['fur','#a88365'],bat:['fur','#79708c'],snowman:['snow','#e8f4ff'],
                    pumpkin:['seed','#de8c36'],butterfly:['petal','#bb8acd'],firefly:['glow','#d9dc6a'],
                    fly:['wing','#8e9a9d'],mosquito:['wing','#9d8c80'],spiders:['thread','#a5b7c4'],spiderweb:['thread','#a5b7c4']};
                var material = materials[v.character] || ['crumb','#9aac74'];
                var blood = ['elf','vampire','witch','wolf','chick','stork','cat','blackcat','bunny','deer','bat'].indexOf(v.character) >= 0;
                var node = document.createElement('div'); node.className = 'funny-meal-remains';
                node.style.left = v.remainsX + 'px'; node.style.top = v.remainsY + 'px';
                var count = gentle ? 3 : 4 + Math.floor(Math.random() * 3);
                for (var i = 0; i < count; i++) {
                    var kind = blood && i === count - 1 ? 'blood' : v.character === 'snowman' && i === 0 ? 'cloth' : material[0];
                    var piece = document.createElement('i'); piece.className = 'funny-remain-' + kind;
                    piece.style.backgroundColor = kind === 'blood' ? '#ac5560' : v.character === 'snowman' && i === 0 ? '#659abd' : material[1];
                    piece.style.setProperty('--x', random(-28, 28) + 'px'); piece.style.setProperty('--y', random(8, 32) + 'px');
                    piece.style.setProperty('--turn', random(-150, 150) + 'deg'); node.appendChild(piece);
                    weatherTrace(piece, kind, 12000);
                    if ((kind === 'cloth' || kind === 'feather') && wind.speed > 0) {
                        var drift = Math.min(120, wind.speed * 3) * random(0.6, 1) * (gentle ? 0.5 : 1);
                        piece.style.setProperty('--drift-x', wind.x * drift + 'px');
                        piece.style.setProperty('--drift-y', wind.y * drift + 'px');
                    }
                }
                addMark(node, 12000, {kind:'meal-remains',x:v.remainsX,y:v.remainsY});
            }

            /** Contact geometry is captured when a trace is made; no layout reads are needed per frame. */
            function distanceToMark(contact, x, y) {
                return segmentDistance(x, y, contact.x, contact.y, contact.toX === undefined ? contact.x : contact.toX, contact.toY === undefined ? contact.y : contact.toY);
            }

            function encounterState(v, kind) {
                if (v.encounter === kind) return;
                v.encounter = kind; v.node.setAttribute('data-encounter', kind);
            }

            /** A web's nearest strand supplies the same avoidance direction during flight and escape. */
            function nearbyWeb(v) {
                if (v.character !== 'fly') return null;
                var web = marks.filter(function (mark) { return mark.contact && mark.contact.kind === 'web' && !mark.ending && distanceToMark(mark.contact, v.x, v.y) < 85; })[0];
                if (!web) return null;
                var c = web.contact, wx = c.toX - c.x, wy = c.toY - c.y, length = wx * wx + wy * wy;
                var t = length ? clamp(((v.x - c.x) * wx + (v.y - c.y) * wy) / length, 0, 1) : 0;
                var dx = v.x - c.x - t * wx, dy = v.y - c.y - t * wy;
                if (Math.hypot(dx, dy) < 1) { dx = -wy || 1; dy = wx; }
                var distance = Math.hypot(dx, dy);
                return {x:dx / distance,y:dy / distance};
            }

            /** The short diversion yields to the pointer and the normal off-screen departure. */
            function encounterMotion(v, now, delta) {
                if (weatherMotion(v, now, delta)) return true;
                var dx = 0, dy = 0, speed = 0;
                if (v.propDirection && v.reactionUntil) { dx = v.propDirection.x; dy = v.propDirection.y; speed = v.character === 'elf' ? 38 : 55; }
                if (v.reaction === 'forage' && v.peckTarget) {
                    dx = v.peckTarget.contact.x - v.x; dy = v.peckTarget.contact.y - v.y - v.height / 2; speed = 55;
                    if (Math.hypot(dx, dy) < 30) { v.reactionUntil = now; return true; }
                }
                if (v.pair && pairMotion(v, now, delta)) return true;
                if (v.leaf && leafMotion(v, now, delta)) return true;
                if (v.pursuit) {
                    var other = v.pursuit.other, chasing = v.pursuit.chasing, hunt = !!v.pursuit.hunt;
                    dx = (other.x - v.x) * (chasing ? 1 : -1); dy = (other.y - v.y) * (chasing ? 1 : -1);
                    speed = v.pursuit.mouseHunt ? (chasing ? 190 : 165) : hunt ? (chasing ? 280 * (1 - (v.meals || 0) * 0.07) : 120) : v.character === 'polarbear' ? 150 : v.character === 'penguin' ? 245 : (chasing ? 165 : 210);
                    if (v.weatherAct && v.weatherAct.kind === 'slide') speed *= 1.35;
                    if (v.weatherAct && v.weatherAct.kind === 'brake') speed *= 0.25;
                    if (hunt && !chasing) {
                        // Near an edge the prey turns along it; heading for the centre led it into the pointer's range
                        var away = Math.hypot(dx, dy) || 1, margin = 140;
                        dx /= away; dy /= away;
                        dx += Math.max(0, margin - v.x) / margin * 1.5 - Math.max(0, v.x - window.innerWidth + margin) / margin * 1.5;
                        dy += Math.max(0, margin - v.y) / margin * 1.5 - Math.max(0, v.y - window.innerHeight + margin) / margin * 1.5;
                    }
                    var contact = hunt ? Math.min(v.width, other.width) * 0.28 : (v.width + other.width) / 2 + 20;
                    if (!chasing && v.dodge) { dx = v.dodge.x; dy = v.dodge.y; speed = 290; }
                    if (chasing && Math.hypot(other.x - v.x, other.y - v.y) < contact) {
                        if (v.pursuit.mouseHunt) eatMouse(v, other, now);
                        else if (hunt) devour(v, other, now);
                        return true;
                    }
                }
                if (!v.pursuit && v.warning && now < v.warning.until) { dx = v.x - v.warning.x; dy = v.y - v.warning.y; speed = 125; }
                if (v.fear) { dx = v.x - v.fear.x; dy = v.y - v.fear.y; speed = 170; }
                if (v.retreat) { dx = v.retreat.x - v.x; dy = v.retreat.y - v.y; }
                if (v.character === 'fly') {
                    var web = nearbyWeb(v);
                    if (web) {
                        dx = web.x; dy = web.y;
                        takeOff(v, now); v.fleeUntil = 0; v.perchAfter = now + 1800; speed = 110;
                        v.flight = {x:v.x + dx * 140,y:v.y + dy * 140,until:now + 1800};
                        encounterState(v, 'avoiding-web');
                    } else if (!v.pursuit) encounterState(v, '');
                }
                if (!speed) return false;
                var direction = avoidKnownGhosts(v, dx, dy); dx = direction.x; dy = direction.y;
                var distance = Math.hypot(dx, dy) || 1, step = speed * delta;
                var x = v.x + dx / distance * step, y = v.y + dy / distance * step;
                if (segmentDistance(pointer.x, pointer.y, v.x, v.y, x, y) > (v.reaction === 'forage' ? 65 : 100)) { v.x = x; v.y = y; }
                return true;
            }

            /** Props react only once per encounter; tiny marks remain click-through decorations. */
            function encounterProps(v, now) {
                if (v.fear) return;
                if (v.launched || v.leaving || v.exiting || now - v.born >= v.lifetime || Math.hypot(v.x - pointer.x, v.y - pointer.y) < 65) return;
                if (now >= v.fleeUntil && v.character === 'elf' && !v.giftChecked && now - v.born >= 6000) {
                    v.giftChecked = true;
                    if (Math.random() < 0.6) {
                        var gift = document.createElement('div'); gift.className = 'funny-gift';
                        var x = v.x, y = v.y + v.height / 2;
                        gift.style.left = x + 'px'; gift.style.top = y + 'px';
                        addMark(gift, 16000, {kind:'gift',x:x,y:y,silent:v.silent});
                    }
                }
                if (v.weatherAct || v.reactionUntil || v.pair || v.leaf || now < v.propAfter || v.pursuit) return;
                if (friendlyInteraction(v, now)) return;
                var cat = v.character === 'cat' || v.character === 'blackcat';
                if (!cat && v.character !== 'elf') return;
                var kind = cat ? 'puddle' : 'runners';
                var mark = marks.filter(function (item) { return item.contact && item.contact.kind === kind && distanceToMark(item.contact, v.x, v.y + v.height / 2) < (cat ? 60 : 70); })[0];
                if (!mark) return;
                var dx = mark.contact.x - v.x, dy = mark.contact.y - v.y - v.height / 2, distance = Math.hypot(dx, dy) || 1;
                v.propDirection = {x:dx / distance,y:dy / distance};
                react(v, cat ? 'jump' : 'slip', now); v.propAfter = now + 6000;
            }

            /** Small decorative exchanges reuse the trace cap, expiry timers and inactive-page cleanup. */
            function interactionEffect(kind, x, y, points, lifetime) {
                var node = document.createElement('div'); node.className = 'funny-interaction funny-' + kind;
                node.style.left = x + 'px'; node.style.top = y + 'px';
                points.slice(0, gentle ? 3 : 6).forEach(function (point, i) {
                    var particle = document.createElement('i');
                    particle.style.setProperty('--x', (point.x - x) + 'px'); particle.style.setProperty('--y', (point.y - y) + 'px');
                    particle.style.setProperty('--scatter', (i % 2 ? -1 : 1) * (12 + i * 3) + 'px');
                    node.appendChild(particle);
                });
                return addMark(node, lifetime, {kind:kind,x:x,y:y});
            }

            /** Only actual meal remnants and our loose dust are eligible for the witch's broom. */
            function nearbyDebris(v,range,foodOnly) {
                var x = v.x - v.width * 0.38, y = v.y + v.height * 0.32, debris = [];
                marks.forEach(function (mark) {
                    if (!foodOnly && mark.contact && mark.contact.kind === 'dust' && !mark.ending) debris.push({x:mark.contact.x,y:mark.contact.y,clear:function () { removeMark(mark); }});
                });
                bursts.forEach(function (effect) {
                    if (effect.kind === 'crumb') debris.push({food:true,node:effect.node,x:effect.x,y:effect.y,clear:function () { removeBurst(effect); }});
                });
                function biteCrumbs(node) {
                    if (!node.getAttribute('data-swept')) debris.push({food:true,node:node,x:parseFloat(node.style.left),y:parseFloat(node.style.top),clear:function () { node.setAttribute('data-swept','true'); }});
                }
                visitors.forEach(function (actor) { actor.mealMarks.forEach(biteCrumbs); });
                restorations.forEach(function (effect) { if (effect.remove) biteCrumbs(effect.node); });
                return debris.filter(function (item) { return Math.hypot(item.x-x,item.y-y)<range; });
            }

            /** Touch only the crumbs within broom reach, leaving the original tooth marks in place. */
            function sweepDebris(v,now,foodOnly) {
                var x=v.x-v.width*.38, y=v.y+v.height*.32, debris=nearbyDebris(v,85,foodOnly).slice(0,gentle?2:3);
                if (!debris.length) return false;
                var points = [];
                debris.forEach(function (item) { item.clear(); points.push({x:item.x,y:item.y}, {x:item.x + 7,y:item.y + 4}); });
                var pile = interactionEffect('swept-pile', x, y, points, 2800);
                if (wind.speed >= 8 && debris.some(function (item) { return item.food; })) {
                    // Broom bristles point left. A gust from that side brings the crumbs back to the boots.
                    var back = wind.x > 0.35, reach = Math.min(105,wind.speed*4);
                    v.node.setAttribute('data-sweep-wind',back ? 'back' : 'away');
                    pile.node.setAttribute('data-sweep-wind',back ? 'back' : 'away');
                    pile.node.style.setProperty('--sweep-x',(back ? v.x-x : wind.x*reach)+'px');
                    pile.node.style.setProperty('--sweep-y',(back ? v.y+v.height*.40-y : wind.y*reach-8)+'px');
                }
                react(v,'sweep',now);
                if (pile.node.getAttribute('data-sweep-wind')==='back') v.reactionUntil=now+2400;
                return true;
            }

            /** Each visitor gets at most one nearby trick; input, pursuits and departure keep priority. */
            function friendlyInteraction(v, now) {
                if (v.trickDone || now < v.trickAfter || now - v.born < 3000 || !availableForEncounter(v, now, 65) || !sceneAvailable(v, now)) return false;
                v.trickAfter = now + 500;
                if (!v.trickChecked) { v.trickChecked = true; if (recentTricks.indexOf(v.character) >= 0 && Math.random() < 0.7) v.trickDone = true; }
                if (v.trickDone) return false;
                if (startPairOrLeaf(v, now)) { rememberTrick(v); return true; }
                var cat = v.character === 'cat' || v.character === 'blackcat', kind = cat ? 'gift' : 'seeds';
                if (v.character === 'witch') {
                    if (!sweepDebris(v,now,false)) return false;
                } else if (cat || v.character === 'chick') {
                    var mark = marks.filter(function (item) {
                        return item.contact && item.contact.kind === kind && !item.ending && !item.nudged && !item.reserved &&
                            (cat || item.expires - now > 3000) &&
                            distanceToMark(item.contact, v.x, v.y + v.height / 2) < (cat ? 95 : 145) &&
                            (cat || !visitors.some(function (other) { return other !== v && Math.hypot(other.x - item.contact.x, other.y - item.contact.y + v.height / 2) < 75; }));
                    })[0];
                    if (!mark) return false;
                    var dx = mark.contact.x - v.x, dy = mark.contact.y - v.y - v.height * (cat ? 0.15 : 0.5), distance = Math.hypot(dx, dy) || 1;
                    if (cat) {
                        mark.nudged = true; mark.node.setAttribute('data-nudged', 'true');
                        v.node.style.setProperty('--paw-x', dx / distance * 20 + 'px');
                        v.node.style.setProperty('--paw-y', (v.height * 0.15 + dy / distance * 20) + 'px');
                        v.node.style.setProperty('--paw-length', Math.max(8, distance - 20) + 'px');
                        v.node.style.setProperty('--paw-angle', Math.atan2(dy, dx) + 'rad');
                        react(v, 'paw', now);
                    } else {
                        if (distance < 40) peckSeeds(v, mark, now);
                        else {
                            v.peckTarget = mark; mark.reserved = true; mark.node.setAttribute('data-forage', 'true');
                            react(v, 'forage', now); v.reactionUntil = now + 2800;
                        }
                    }
                } else if (v.character === 'snowmaiden' && climate().warm) {
                    var snowman = visitors.filter(function (other) {
                        return other.character === 'snowman' && other.thawing === 'water' && !(now < other.cooledUntil) &&
                            !other.reactionUntil && !other.weatherAct && sceneAvailable(other, now) && availableForEncounter(other, now, 65) && Math.hypot(other.x - v.x, other.y - v.y) < 180;
                    })[0];
                    if (!snowman) return false;
                    var points = [];
                    for (var i = 0; i < (gentle ? 3 : 5); i++) points.push({x:snowman.x + (i - 2) * 7,y:snowman.y + (i % 2 ? -12 : 8)});
                    interactionEffect('cooling-flakes', v.x, v.y, points, 1200);
                    snowman.cooledUntil = now + 8000; snowman.greeted = true;
                    snowman.node.style.setProperty('--greet-angle', snowman.x < v.x ? '12deg' : '-12deg');
                    v.node.style.setProperty('--greet-angle', snowman.x < v.x ? '-12deg' : '12deg');
                    react(snowman, 'thanks', now); react(v, 'cool', now);
                } else return false;
                rememberTrick(v);
                reserveScene([v], now, Math.max(1500, (v.reactionUntil || now) - now));
                return true;
            }

            /** Consume a reachable seed mark without extending its original deadline. */
            function peckSeeds(v, mark, now) {
                mark.ending = true; mark.node.setAttribute('data-pecked', 'true');
                window.clearTimeout(mark.timer);
                mark.timer = window.setTimeout(function () { removeMark(mark); }, Math.min(1300, Math.max(0, mark.expires - now)));
                react(v, 'peck', now);
            }

            /** Release the short reservation on arrival, interruption or removal; never prolong the seeds. */
            function releaseSeeds(v) {
                if (v.peckTarget) { v.peckTarget.reserved = false; v.peckTarget.node.setAttribute('data-forage', ''); }
                v.peckTarget = null;
            }

            /** Segment crossings also catch fast sweeps through a thin web. */
            function crossesWeb(c, x, y, fromX, fromY) {
                var ax = x - fromX, ay = y - fromY, bx = c.toX - c.x, by = c.toY - c.y;
                var cross = ax * by - ay * bx;
                if (cross) {
                    var t = ((c.x - fromX) * by - (c.y - fromY) * bx) / cross;
                    var u = ((c.x - fromX) * ay - (c.y - fromY) * ax) / cross;
                    if (t >= 0 && t <= 1 && u >= 0 && u <= 1) return true;
                }
                return distanceToMark(c, x, y) < 28 || segmentDistance(c.x, c.y, fromX, fromY, x, y) < 12 || segmentDistance(c.toX, c.toY, fromX, fromY, x, y) < 12;
            }

            /** Passive pointer/touch handling opens gifts or unravels webs without consuming page input. */
            function touchMarks(x, y, fromX, fromY) {
                if (!active()) return false;
                var opened = false;
                marks.slice().forEach(function (mark) {
                    var c = mark.contact;
                    if (!c || mark.ending) return;
                    if (c.kind === 'gift' && Math.hypot(x - c.x, y - c.y) < 22) {
                        mark.ending = true; opened = true; mark.node.classList.add('funny-gift-open');
                        burst({x:c.x,y:c.y}, 'confetti'); if (!c.silent) playSound('elf');
                    } else if (c.kind === 'web') {
                        if (crossesWeb(c, x, y, fromX, fromY)) { mark.ending = true; mark.node.setAttribute('data-web', 'unravel'); }
                        else mark.node.setAttribute('data-web', distanceToMark(c, x, y) < 70 ? 'tremble' : '');
                    }
                    if (mark.ending) {
                        window.clearTimeout(mark.timer);
                        mark.timer = window.setTimeout(function () { removeMark(mark); }, 800);
                    }
                });
                return opened;
            }

            /** One short gesture shares the existing animation loop and cannot extend a visitor's life. */
            function react(v, kind, now) {
                v.reaction = kind;
                v.reactionUntil = now + (kind === 'tired' ? 3000 : kind === 'umbrella' ? 1600 : kind === 'gulp' ? 1500 : kind === 'paw' ? 550 : /^(sweep|peck)$/.test(kind) ? 1300 : kind === 'knock' ? 1200 : 900);
                v.node.setAttribute('data-reaction', kind);
            }

            /** One silent pose per visible lightning; pursuit, feeding and pointer escape retain priority. */
            window.funnyEffects.lightning = function () {
                if (!active()) return;
                var now = performance.now();
                visitors.forEach(function (v) {
                    if (v.pursuit || v.fear || v.perch || v.reactionUntil || v.eating || !availableForEncounter(v, now)) return;
                    if (v.character === 'imp' && visibleForecast() && !v.weatherDone && freeForWeather(v,now) && sceneAvailable(v,now)) {
                        if (!v.staticUntil) { v.staticUntil = now+4200; v.node.setAttribute('data-static','true'); }
                    } else if (!v.weatherAct) react(v, Math.random() < 0.5 ? 'startled' : 'duck', now);
                });
            };

            /** Nearby visitors greet once each, while keeping their separation and escape priority. */
            function greetVisitors(now) {
                var free = visitors.filter(function (v) {
                    return !v.weatherAct && !v.pair && !v.leaf && !v.fear && !v.insect && !v.launched && !v.leaving && !v.exiting && !v.perch && !v.greeted && !v.reactionUntil &&
                        now >= v.fleeUntil && now - v.born < v.lifetime - 1000 && Math.hypot(v.x - pointer.x, v.y - pointer.y) > 120;
                });
                for (var i = 0; i < free.length; i++) {
                    for (var j = i + 1; j < free.length; j++) {
                        var a = free[i], b = free[j];
                        if (a.greeted || b.greeted || Math.hypot(a.x - b.x, a.y - b.y) > (a.width + b.width) / 2 + 45) continue;
                        a.greeted = b.greeted = true;
                        a.node.style.setProperty('--greet-angle', a.x < b.x ? '12deg' : '-12deg');
                        b.node.style.setProperty('--greet-angle', a.x < b.x ? '-12deg' : '12deg');
                        react(a, 'hello', now); react(b, 'hello', now);
                    }
                }
            }

            /** Visitors rest on elements or briefly shelter below them without changing page content. */
            function findPerch(v) {
                if (v.insect && wind.speed>=24) return;
                var onElement = v.visitsElements;
                var shelter = ['cat','blackcat','bunny','chick'].indexOf(v.character) >= 0 && climate().rain;
                if (v.perch || v.fed || performance.now() < v.perchAfter || (!onElement && (v.perchTried || (!shelter && ['butterfly', 'stork'].indexOf(v.character) < 0)))) return;
                v.perchTried = true;
                v.perchAfter = performance.now() + 2500;
                var best = null, nearest = onElement ? 320 : 230;
                var selector = onElement ? 'button,input:not([type="hidden"]),select,textarea,a,span,label,h1,h2,h3,p,td,th,[id^="blockPortal_"]' : shelter ? 'button,[id^="blockPortal_"],.listTable' : '[id^="blockPortal_"]';
                Array.prototype.slice.call(content.querySelectorAll(selector), 0, 180).forEach(function (block) {
                    if ((onElement || shelter) && (block === v.lastPerch || block.closest('.funny-eaten,.funny-stats,.funny-controls,[aria-hidden="true"]') ||
                        block.closest('details:not([open]),[hidden]') ||
                        (document.activeElement && block.contains(document.activeElement)))) return;
                    var r = block.getBoundingClientRect();
                    if (r.height < (onElement ? 10 : 1) || r.width < (onElement ? 24 : v.width + 30) || r.top < v.height + 30 || r.top >= window.innerHeight - 30 ||
                        r.left < 0 || r.right > window.innerWidth || block.closest('[aria-hidden="true"]')) return;
                    var style = window.getComputedStyle(block);
                    if (style.visibility === 'hidden' || style.visibility === 'collapse' || Number(style.opacity) === 0) return;
                    var x = onElement ? (v.character === 'mouse' ? random(r.left + 12, r.right - 12) : clamp(v.x, r.left + 12, r.right - 12)) - v.contact.x : clamp(v.x, r.left + v.width / 2 + 8, r.right - v.width / 2 - 8);
                    var y = onElement ? r.top + (v.character === 'snail' ? 0 : Math.min(r.height / 2, 18)) - v.contact.y : r.top - v.height / 2 + 5;
                    if (shelter) {
                        y = r.bottom + v.height / 2 - 5;
                        if (y + v.height / 2 > window.innerHeight - 20 || segmentDistance(pointer.x, pointer.y, v.x, v.y, x, y) < 130) return;
                    }
                    if (y < minimumY(v.height, v.outfit) || outsideWorkspace(x, y, v.width/2)) return;
                    var distance = Math.hypot(x - v.x, y - v.y);
                    if (distance >= nearest || Math.hypot(x - pointer.x, y - pointer.y) < 150 || visitors.some(function (other) {
                        return other !== v && other.perch && Math.hypot(x - other.perch.x, y - other.perch.y) < v.width + 12;
                    })) return;
                    if (onElement && segmentDistance(pointer.x, pointer.y, v.x, v.y, x, y) < 85) return;
                    nearest = distance; best = {block:block,x:x,y:y,top:r.top,left:r.left,right:r.right,width:r.width,height:r.height,checkAt:0,arrived:false,shelter:shelter};
                });
                v.perch = best;
            }

            /** Scrolling, refreshed blocks, a nearby pointer or a touch release a resting visitor. */
            function takeOff(v, now) {
                if (!v.perch) return;
                v.lastPerch = v.perch.block;
                v.perch = null;
                v.node.setAttribute('data-perched', '');
                v.node.setAttribute('data-shelter', '');
                if (v.visitsElements) {
                    v.node.setAttribute('data-insect', '');
                    v.perchAfter = now + random(1800, 3000);
                    v.flight = null;
                }
                v.fleeUntil = now + 1000;
            }

            /** Landing follows the block until it moves, the pointer approaches or the short rest ends. */
            function visitPerch(v, now, delta) {
                var p = v.perch;
                if (!p) return false;
                if (now >= p.checkAt) {
                    var r = p.block.getBoundingClientRect(); p.checkAt = now + 500;
                    if (!p.block.isConnected || !r.width || Math.abs(r.top - p.top) > 2 || Math.abs(r.left - p.left) > 2 ||
                        Math.abs(r.width - p.width) > 2 || Math.abs(r.height - p.height) > 2) { takeOff(v, now); return false; }
                }
                if (now < v.fleeUntil || now - v.born >= v.lifetime || (p.shelter && !climate().rain) || Math.hypot(v.x - pointer.x, v.y - pointer.y) < 130 || (p.arrived && now >= p.until)) {
                    takeOff(v, now); return false;
                }
                if (v.visitsElements && p.arrived) { restOnElement(v, now, delta); return true; }
                var dx = p.x - v.x, dy = p.y - v.y, distance = Math.hypot(dx, dy), step = (v.character === 'snail' ? 35 : v.fed ? 55 : 90) * delta;
                if (distance <= Math.max(1, step)) {
                    v.x = p.x; v.y = p.y;
                    if (!p.arrived) {
                        p.arrived = now; p.until = now + (v.character === 'snail' ? 8500 : p.shelter ? 4000 : v.visitsElements ? 3600 : 2200); p.direction = Math.random() < 0.5 ? -1 : 1;
                        p.startBlood = v.blood || 0;
                        p.surfaceBlood = p.startBlood;
                        v.node.setAttribute('data-perched', 'true');
                        if (p.shelter) v.node.setAttribute('data-shelter', 'true');
                        if (v.visitsElements) v.node.setAttribute('data-insect', v.feeds ? 'feeding' : v.character === 'spiders' ? 'weaving' : v.character === 'mouse' ? 'gnawing' : 'rubbing');
                    }
                } else { v.x += dx / distance * step; v.y += dy / distance * step; }
                return true;
            }

            function removeMark(mark) {
                if (mark.contact && mark.contact.kind==='snow-hat' && mark.owner) mark.owner.node.style.removeProperty('--funny-snow-hat-opacity');
                if (mark.cover) { mark.cover.release(); mark.cover = null; }
                window.clearTimeout(mark.timer); mark.node.remove();
                marks.splice(marks.indexOf(mark), 1);
            }

            /** All trails, puddles, bites and webs share one cap and the same inactive-page cleanup. */
            function addMark(node, lifetime, contact, parent) {
                // Keep interactive props longer than expendable footprints, within the same total cap.
                var limit = clamp(Math.floor(window.innerWidth * window.innerHeight / 33000 * (scene ? scene.quality() : 1)), 6, gentle ? 12 : 24);
                if (marks.length >= limit) removeMark(marks.filter(function (mark) {
                    return !mark.reserved && (!mark.contact || ['web', 'gift', 'hole', 'puddle', 'swept-pile', 'cooling-flakes', 'meal-remains', 'snow-hat', 'snow-groove', 'gift-ribbon'].indexOf(mark.contact.kind) < 0);
                })[0] || marks[0]);
                node.setAttribute('aria-hidden', 'true');
                (parent || stage).appendChild(node);
                lifetime = weatherTrace(node, contact && contact.kind, lifetime);
                var mark = {node:node,contact:contact,born:performance.now(),expires:performance.now() + lifetime,timer:0};
                var thaws = contact && contact.kind === 'snow' && climate().warm;
                mark.timer = window.setTimeout(function () { if (thaws) meltMark(mark); else removeMark(mark); }, thaws ? Math.min(4000, lifetime) : lifetime);
                marks.push(mark);
                return mark;
            }

            /** Reuse the mark's timer so snow keeps melting after the last actor has left, without a RAF loop. */
            function meltMark(mark) {
                if (!active() || performance.now() >= mark.expires) { removeMark(mark); return; }
                mark.contact.kind = 'puddle';
                mark.node.classList.remove('funny-trail-snow'); mark.node.classList.add('funny-trail-water');
                mark.node.setAttribute('data-weathering', '');
                var remaining = weatherTrace(mark.node, 'puddle', mark.expires - performance.now());
                mark.expires = performance.now() + remaining;
                mark.timer = window.setTimeout(function () { removeMark(mark); }, remaining);
            }

            /** Restore only our classes and variables, leaving live application styles and content intact. */
            function clearSurface(effect) {
                window.clearTimeout(effect.timer);
                ['funny-drained', 'funny-soiled', 'funny-surface-restoring'].forEach(function (name) { effect.el.classList.remove(name); });
                effect.saved.forEach(function (property) {
                    if (property.value) effect.el.style.setProperty(property.name, property.value, property.priority);
                    else effect.el.style.removeProperty(property.name);
                });
                surfaceEffects.splice(surfaceEffects.indexOf(effect), 1);
            }

            /** Bound the affected surfaces and cumulative strength; recover gently eight seconds after contact. */
            function affectSurface(el, kind, amount) {
                var effect = surfaceEffects.filter(function (item) { return item.el === el; })[0];
                if (!effect) {
                    if (surfaceEffects.length >= (gentle ? 8 : 16)) clearSurface(surfaceEffects[0]);
                    effect = {el:el, drain:0, soil:0, opacity:Number(window.getComputedStyle(el).opacity), saved:[]};
                    ['--funny-drained-opacity', '--funny-soil'].forEach(function (name) {
                        effect.saved.push({name:name,value:el.style.getPropertyValue(name),priority:el.style.getPropertyPriority(name)});
                    });
                    surfaceEffects.push(effect);
                }
                window.clearTimeout(effect.timer);
                el.classList.remove('funny-surface-restoring');
                if (kind === 'drain') {
                    if (!effect.drain) el.classList.add('funny-drained');
                    effect.drain = Math.min(1, effect.drain + amount);
                    el.style.setProperty('--funny-drained-opacity', String(effect.opacity * (1 - effect.drain * (gentle ? 0.2 : 0.4))));
                } else {
                    if (!effect.soil) el.classList.add('funny-soiled');
                    effect.soil = Math.min(1, effect.soil + amount);
                    el.style.setProperty('--funny-soil', String(effect.soil * (gentle ? 0.1 : 0.2)));
                }
                effect.timer = window.setTimeout(function () {
                    el.classList.add('funny-surface-restoring');
                    el.style.setProperty('--funny-drained-opacity', String(effect.opacity));
                    el.style.setProperty('--funny-soil', '0');
                    effect.drain = effect.soil = 0;
                    effect.timer = window.setTimeout(function () { clearSurface(effect); }, 1500);
                }, 8000);
            }

            /** One short web spans the gap between separate visible elements, never a whole container. */
            function webGap(source, downwind) {
                var a = source.getBoundingClientRect(), best = null, nearest = 180;
                Array.prototype.slice.call(content.querySelectorAll('button,input:not([type="hidden"]),a,span,label,h1,h2,h3,p,td,th,[id^="blockPortal_"]'), 0, 180).forEach(function (el) {
                    if (el === source || el.contains(source) || source.contains(el) || el.closest('.funny-stats,[aria-hidden="true"]') || el.closest('details:not([open]),[hidden]')) return;
                    var b = el.getBoundingClientRect(), style = window.getComputedStyle(el);
                    if (b.width < 10 || b.height < 10 || b.top < 0 || b.left < 0 || b.right > window.innerWidth || b.bottom > window.innerHeight ||
                        style.visibility === 'hidden' || style.visibility === 'collapse' || Number(style.opacity) === 0) return;
                    var x = clamp((b.left + b.right) / 2, a.left + 2, a.right - 2), y = clamp((b.top + b.bottom) / 2, a.top + 2, a.bottom - 2);
                    var toX = clamp((a.left + a.right) / 2, b.left + 2, b.right - 2), toY = clamp((a.top + a.bottom) / 2, b.top + 2, b.bottom - 2);
                    var distance = Math.hypot(toX - x, toY - y);
                    if (distance < 16 || distance >= nearest) return;
                    if (downwind && ((toX-x)*wind.x + (toY-y)*wind.y < distance*0.55 ||
                        segmentDistance(pointer.x,pointer.y,x,y,toX,toY) < 140)) return;
                    nearest = distance; best = {kind:'web',x:x,y:y,toX:toX,toY:toY,angle:Math.atan2(toY - y, toX - x),
                        source:source,target:el,sourceRect:a,targetRect:b};
                });
                return best;
            }

            /** Weaving and sailing use the same visible edges and maximum thread length. */
            function weaveWeb(v) {
                var best, rect = area && v.perch.block.getBoundingClientRect();
                var menu = area && area.left > 0 && rect.left - area.left >= 14 && rect.left - area.left <= 190 &&
                    segmentDistance(pointer.x, pointer.y, area.left, v.y-24, rect.left, v.y) > 125;
                if (menu) {
                    var toY = clamp(v.y + v.contact.y, rect.top, rect.bottom), y = Math.max(skyBottom, toY - 24);
                    best = {kind:'web',menu:true,target:v.perch.block,targetRect:rect,x:area.left,y:y,toX:rect.left,toY:toY,angle:Math.atan2(toY-y,rect.left-area.left)};
                } else best = webGap(v.perch.block, false);
                if (!best) return;
                var node = document.createElement('div'); node.className = 'funny-insect-mark funny-spider-thread';
                node.style.left = best.x + 'px'; node.style.top = best.y + 'px'; node.style.width = Math.hypot(best.toX-best.x,best.toY-best.y) + 'px';
                node.style.transform = 'rotate(' + best.angle + 'rad)';
                var web = sprite('spider-thread'); web.setAttribute('viewBox', '0 0 120 32'); web.setAttribute('preserveAspectRatio', 'none'); node.appendChild(web);
                var mark = addMark(node, 16000, best); mark.owner = v; mark.woven = true;
                if (menu) node.classList.add('funny-menu-web');
            }

            /** Small temporary marks stay at the actual foot/proboscis contact and never intercept input. */
            function markInsect(v, kind) {
                var node = document.createElement('div');
                node.className = 'funny-insect-mark funny-insect-' + kind;
                if (v.character === 'vampire') node.classList.add('funny-vampire-bite');
                node.style.left = (v.x + v.contact.x) + 'px';
                node.style.top = (v.y + v.contact.y) + 'px';
                addMark(node, 12000);
            }

            /** Feeding drains the element; a walking fly leaves both footmarks and a little grime. */
            function restOnElement(v, now, delta) {
                var p = v.perch, elapsed = now - p.arrived;
                if (v.character === 'mouse') { gnaw(v, now, elapsed); return; }
                if (v.character === 'snail') {
                    v.x = clamp(v.x + p.direction * 11 * delta, p.left + 12, p.right - 12);
                    if (v.x <= p.left + 12 || v.x >= p.right - 12) p.direction *= -1;
                    return;
                }
                if (v.character === 'spiders') {
                    if (!v.webTried && elapsed >= 500) { v.webTried = true; weaveWeb(v); }
                    return;
                }
                if (v.feeds) {
                    // Preserve partial feeding when chased away; the eventual splat uses this amount.
                    v.blood = Math.min(1, p.startBlood + Math.max(0, elapsed - 300) / 1500);
                    if (v.blood > p.surfaceBlood && (!p.surfaceAt || now >= p.surfaceAt)) {
                        affectSurface(p.block, 'drain', v.blood - p.surfaceBlood);
                        p.surfaceBlood = v.blood; p.surfaceAt = now + 120;
                    }
                    if (!p.bit && elapsed >= 300) { p.bit = true; markInsect(v, 'bite'); }
                    if (!v.fed && v.blood >= 1) {
                        v.fed = true; v.node.setAttribute('data-fed', 'true');
                    }
                    return;
                }
                if (elapsed < 800) return;
                if (!p.walking) { p.walking = true; v.node.setAttribute('data-insect', 'walking'); }
                var left = p.left + 10, right = p.right - 10;
                v.x = clamp(v.x + p.direction * 15 * delta, left, right);
                if (v.x <= left || v.x >= right) p.direction *= -1;
                if (!p.footprint || Math.abs(v.x - p.footprint) >= (gentle ? 12 : 8)) {
                    markInsect(v, 'tracks'); affectSurface(p.block, 'soil', 0.15); p.footprint = v.x;
                }
            }

            /** Short wandering flights keep clear of the stationary pointer; a fed mosquito flies more heavily. */
            function flyInsect(v, now, delta) {
                if (!v.flight || now >= v.flight.until) {
                    var margin = v.width, x = clamp(v.x + random(-140, 140), margin, window.innerWidth - margin);
                    var y = clamp(v.y + random(-100, 100), Math.max(margin, minimumY(v.height, v.outfit)), window.innerHeight - margin);
                    if (segmentDistance(pointer.x, pointer.y, v.x, v.y, x, y) < 85) { x = v.x; y = v.y; }
                    v.flight = {x:x,y:y,until:now + random(1200, 2300)};
                }
                var dx = v.flight.x - v.x, dy = v.flight.y - v.y, distance = Math.hypot(dx, dy);
                if (distance < 2) return;
                var speed=v.fed ? 42 : v.character === 'fly' ? 85 : 65;
                if (wind.speed>=24) speed*=clamp(1+Math.min(0,(dx*wind.x+dy*wind.y)/distance)*wind.speed/50,0.25,1);
                var step = Math.min(distance, speed * delta);
                var sway = Math.sin((now - v.born) / 220) * step * 0.35;
                v.x += (dx * step - dy * sway) / distance;
                v.y += (dy * step + dx * sway) / distance;
            }

            /** The thread belongs to the visitor and cannot survive a catch, scroll or inactive page. */
            function releaseThread(v) {
                if (!v.thread) return;
                v.thread.remove(); v.thread = null; v.descending = false; v.launched = false;
                v.node.setAttribute('data-descending', '');
            }

            /** Pull up the cloak before escaping; night, cloud and unknown forecasts keep normal feeding. */
            function hideFromSun(v, now) {
                if (v.character !== 'vampire' || v.leaving || v.exiting) return false;
                if (v.weatherAct && v.weatherAct.kind === 'sun-bat') return false;
                if (v.sunShelter && climate().sun && v.sunShelter.valid() && Math.hypot(v.x-v.sunShelter.x,v.y-v.sunShelter.y) < 24) return false;
                if (!v.sunHide && now - v.born >= 1600 && climate().sun) {
                    var chased = now < v.fleeUntil; takeOff(v, now); if (!chased) v.fleeUntil = 0;
                    v.sunHide = now; v.reactionUntil = 0; v.node.setAttribute('data-reaction', '');
                    var cloak = sprite('vampire-cloak'); cloak.setAttribute('class', 'funny-vampire-cloak'); v.node.appendChild(cloak); v.cloak = cloak;
                    if (!v.sunFlightTried && freeForWeather(v,now) && sceneAvailable(v,now)) {
                        v.sunFlightTried = true; var edge = shadeSpot(v);
                        if (edge) beginWeatherAct(v,'sun-bat',now,6200,{surface:edge});
                    }
                    v.node.setAttribute('data-sun-hiding', 'true'); dress(v);
                }
                if (!v.sunHide || v.weatherAct && v.weatherAct.kind === 'sun-bat') return false;
                if (now - v.sunHide < 700 && now >= v.fleeUntil) return true;
                // A pointer chase still takes priority over posing with the cloak.
                if (now - v.sunHide >= 700) v.exiting = true;
                return false;
            }

            /** Approaches slowly and flees quickly; the monster has an 80-second limit and ordinary visitors have three minutes. */
            function animateVisitor(v, now) {
                if (v.lightUntil && (now >= v.lightUntil || v.leaving || v.exiting || v.sunHide)) clearLight(v);
                if (v.pair && !pairActive(v.pair, now)) endPair(v);
                if (v.leaf && (!availableForEncounter(v, now) || v.pursuit || v.fear)) { v.leaf = null; v.node.setAttribute('data-leaf-play', ''); }
                var elapsed = now - v.born;
                var delta = Math.min(0.05, (now - v.previous) / 1000);
                v.previous = now;
                if (/^(tired|paw|forage|peck|sweep|cool|thanks|startled|duck|umbrella|snowshake)$/.test(v.reaction) && !availableForEncounter(v, now, v.reaction === 'tired' ? 120 : 65)) v.reactionUntil = now;
                if (/^(umbrella|snowshake)$/.test(v.reaction) && (v.pursuit || v.fear || v.eating || v.munchTarget)) v.reactionUntil = now;
                if (v.reaction === 'umbrella' && (v.outfit !== 'umbrella' || wind.speed < 20)) v.reactionUntil = now;
                if (v.peckTarget && (marks.indexOf(v.peckTarget) < 0 || v.peckTarget.ending)) v.reactionUntil = now;
                if (v.reactionUntil && now >= v.reactionUntil) {
                    if (v.reaction === 'sweep') v.node.setAttribute('data-sweep-wind','');
                    var finishedMeal = v.reaction === 'gulp' && v.pantAfterMeal;
                    var startled = v.reaction === 'paw' && availableForEncounter(v, now, 65);
                    var seed = v.peckTarget;
                    var peck = v.reaction === 'forage' && availableForEncounter(v, now, 65) && marks.indexOf(seed) >= 0 && !seed.ending && distanceToMark(seed.contact, v.x, v.y + v.height / 2) < 40;
                    releaseSeeds(v);
                    v.reaction = ''; v.reactionUntil = 0; v.propDirection = null; v.node.setAttribute('data-reaction', '');
                    if (finishedMeal && !v.fear && !v.pursuit && availableForEncounter(v,now) && pantOnFrost(v,now)) react(v,'tired',now);
                    if (startled) react(v, 'jump', now);
                    if (peck) peckSeeds(v, seed, now);
                }
                satisfiedWolf(v, now);
                if ((v.deadline && now >= v.deadline) || elapsed >= (v.character === 'muncher' ? 80000 : MAX_VISITOR_AGE) || (v.leaving && now - v.leaving >= (v.leaveDuration || v.splatDuration || 250))) {
                    if (v.swallowed && !v.remainsCancelled) leaveMealRemains(v);
                    removeVisitor(v, !v.leaving || v.holeEscaped || v.pondEscaped); return;
                }
                // Aida may take focus immediately. Wait for a free visitor in the next active scene.
                if (curiousAboutPanel && !v.atPanel && v.character !== 'mouse' && v.x > area.right - 250 &&
                    peekAtPanel(v, now, true)) curiousAboutPanel = false;
                if (area && area.left > 0 && !v.panelTried && !v.atPanel && elapsed > 3500 && v.x < area.left + 165 &&
                    (v.character === 'cat' || v.character === 'blackcat' || ghostKinds.indexOf(v.character) >= 0)) peekAtPanel(v, now, false);
                if (v.atPanel && panelMotion(v, now)) return;
                if (v.insect && wind.speed>=24 && v.perch && !v.pursuit) takeOff(v,now);
                weatherScenes(v, now, delta);
                if (area && !v.leaving && !v.exiting) workspaceAct(v, now);
                if (v.insect && !v.weatherAct && wind.speed>=24 && now>=(v.windRestAfter || 0) && sceneAvailable(v,now)) startWindRest(v,now);
                weatherProps(v, now, delta);
                if (v.character === 'snail' && !v.launched && !v.leaving && !v.exiting && !v.heatFlee) {
                    var near = Math.hypot(v.x-pointer.x,v.y-pointer.y);
                    if (!v.shellTried && near >= 30 && near < 130) {
                        v.shellTried = true; v.shellUntil = now + 1800; endWeatherAct(v); v.node.setAttribute('data-shell','true');
                    }
                    if (now < v.shellUntil && near >= 30 && elapsed < v.lifetime) return;
                    if (v.shellUntil) { v.shellUntil = 0; v.node.setAttribute('data-shell',''); }
                }
                skyProps(v, now);
                if (v.descending && !v.leaving) {
                    if (now < v.fleeUntil || elapsed >= 1800) releaseThread(v);
                    else {
                        var descent = 1 - Math.pow(1 - elapsed / 1800, 2);
                        v.y = v.from.y + (v.destination.y - v.from.y) * descent;
                        v.launched = elapsed < 650;
                        return;
                    }
                }
                if (v.character === 'mouse' && !(v.weatherAct && (v.weatherAct.kind==='runner-ride' || v.weatherAct.grounded)) && !v.launched && !v.leaving && !v.exiting && mouseExit(v, now, delta)) return;
                if (v.character === 'muncher' && !(v.weatherAct && v.weatherAct.kind === 'ice-bite') && !v.fear && !v.pursuit && !v.launched && !v.leaving && !v.exiting && elapsed < v.lifetime && munch(v, now, delta)) return;
                if (v.collarCopy && elapsed>2100) {v.collarCopy=false;v.node.setAttribute('data-collar-copy','');}
                if (v.launched) {
                    var progress = Math.min(1, elapsed / (v.collarCopy ? 1050 : 650)), ease = 1 - Math.pow(1 - progress, 3);
                    v.x = v.from.x + (v.destination.x - v.from.x) * ease;
                    v.y = v.from.y + (v.destination.y - v.from.y) * ease;
                    if (progress === 1) { v.launched = false; v.node.setAttribute('data-rain-born', ''); }
                } else if (v.character === 'present' && !v.leaving) {
                    drawPresent(v, elapsed, delta);
                } else if (!v.leaving) {
                    // A wet gremlin splits slowly; a new copy waits a full interval and cannot renew the family.
                    if (v.character === 'imp' && now >= v.rainSplitAfter && !(v.weatherAct && v.weatherAct.kind==='collar-drop')) {
                        v.rainSplitAfter = now + random(12000, 18000);
                        if (climate().rain && !v.weatherAct && !(now < v.dryUntil) && !v.pursuit && !v.reactionUntil && availableForEncounter(v, now)) multiplyImp(v, now, true);
                    }
                    var dx = v.x - pointer.x, dy = v.y - pointer.y, distance = Math.hypot(dx, dy);
                    if (v.character==='hedgehog' && leafCoat(v,now)) return;
                    if (hideFromSun(v, now)) return;
                    encounterProps(v, now);
                    var divert = availableForEncounter(v, now, v.reaction === 'forage' ? 65 : 120) && encounterMotion(v, now, delta);
                    if (!divert && !v.exiting && elapsed > 900 && elapsed < v.lifetime - (v.visitsElements ? 4000 : 2000) && now >= v.fleeUntil && !v.reactionUntil) findPerch(v);
                    if (!divert && visitPerch(v, now, delta)) return;
                    // Each visitor gets one chance; the page allows at most one knock per minute.
                    if (!v.knockChecked && elapsed >= 4000) {
                        v.knockChecked = true;
                        if (['ghost','ghostgirl','ghostplay','casper','zombie','elf','snowmaiden','vampire','witch'].indexOf(v.character) !== -1 &&
                            elapsed < v.lifetime - 1000 && !v.fear && !v.weatherAct && !v.exiting && now >= v.fleeUntil && distance > 120 && !v.reactionUntil &&
                            now - lastKnock >= 60000 && Math.random() < 0.18) {
                            lastKnock = now;
                            react(v, 'knock', now);
                            burst(v, 'knock');
                            if (!v.silent) playSound('knock');
                        }
                    }
                    if (!v.weatherReacted && elapsed > 2200 && elapsed < v.lifetime - 1000 && !v.fear && !v.weatherAct && !v.exiting && now >= v.fleeUntil && distance > 120 && !v.reactionUntil) {
                        var reaction = v.outfit === 'scarf' ? 'shiver' : v.outfit === 'umbrella' ? 'shake' : v.outfit === 'glasses' ? 'adjust' : '';
                        if (reaction) { v.weatherReacted = true; react(v, reaction, now); }
                    }
                    if (distance < 30 && v.character !== 'imp') catchVisitor(v);
                    else if (v.exiting || elapsed >= v.lifetime || now < v.fleeUntil) {
                        var speed = v.exiting || elapsed >= v.lifetime ? (elapsed > v.lifetime + 15000 ? 900 : elapsed > v.lifetime + 7000 ? 480 : 240) : (v.character === 'zombie' ? 105 : v.character === 'muncher' || v.character === 'wolf' ? 170 : 145);
                        if (v.sated && v.exiting && elapsed < v.lifetime + 7000 && now >= v.fleeUntil) speed = 85;
                        var awayX = distance ? dx / distance : 1, awayY = distance ? dy / distance : 0, web = nearbyWeb(v);
                        if (web) {
                            // The outward component always wins, so avoiding a web cannot turn into the pointer.
                            if (awayX * web.x + awayY * web.y < 0.25) {
                                var side = awayX * -web.y + awayY * web.x < 0 ? -1 : 1;
                                awayX = awayX * 0.35 + web.x * 0.3 - web.y * side;
                                awayY = awayY * 0.35 + web.y * 0.3 + web.x * side;
                            } else { awayX += web.x * 0.8; awayY += web.y * 0.8; }
                            var awayLength = Math.hypot(awayX, awayY); awayX /= awayLength; awayY /= awayLength;
                            encounterState(v, 'avoiding-web');
                        }
                        if (skyBottom && awayY < 0 && v.y <= minimumY(v.height, v.outfit) + 16) {
                            awayX = Math.sign(awayX) || (v.x < window.innerWidth / 2 ? -1 : 1);
                            awayY = 0;
                        }
                        v.x += awayX * speed * delta;
                        v.y += awayY * speed * delta;
                    } else if (!divert && v.insect && !v.wander && distance > 130) flyInsect(v, now, delta);
                    else if (!divert && !v.reactionUntil) {
                        idleMotion(v, now, delta, dx, dy, distance);
                    }
                    if (!v.exiting && !v.leaving && elapsed < v.lifetime && now >= v.fleeUntil && !(v.weatherAct && v.weatherAct.motion)) {
                        v.x += wind.x * wind.speed * 0.18 * delta;
                        v.y += wind.y * wind.speed * 0.18 * delta;
                    }
                    var left = area ? area.left : 0, right = area ? area.right : window.innerWidth;
                    if (v.character !== 'mouse' && (v.x < left + v.width / 2 || v.x > right - v.width / 2 || v.y < v.height / 2 || v.y > window.innerHeight - v.height / 2)) v.exiting = true;
                    if (v.character !== 'mouse' && (v.x < left - v.width / 2 || v.x > right + v.width / 2 || v.y < -v.height / 2 || v.y > window.innerHeight + v.height / 2)) {
                        removeVisitor(v, true);
                        return;
                    }
                }
            }

            /** The present only creeps across the page and fades out at the end, without fleeing or encounters. */
            function drawPresent(v, elapsed, delta) {
                if (elapsed >= v.lifetime) {
                    v.leaving = performance.now(); v.leaveDuration = 600;
                    v.node.classList.add('funny-present-fading');
                    return;
                }
                var marginX = v.width / 2 + 20, marginY = v.height / 2 + 20;
                if (v.x < (area ? area.left : 0) + marginX) v.wander.x = Math.abs(v.wander.x);
                if (v.x > (area ? area.right : window.innerWidth) - marginX) v.wander.x = -Math.abs(v.wander.x);
                if (v.y < Math.max(marginY, minimumY(v.height) + 20)) v.wander.y = Math.abs(v.wander.y);
                if (v.y > window.innerHeight - marginY) v.wander.y = -Math.abs(v.wander.y);
                v.x += v.wander.x * 6 * delta; v.y += v.wander.y * 6 * delta;
                giftTag(v,performance.now());
            }

            /** Curious visitors turn away after seeing the pointer; cats circle it and reach with a paw. */
            function idleMotion(v, now, delta, dx, dy, distance) {
                var cat = v.character === 'cat' || v.character === 'blackcat', speed = v.character === 'wolf' ? 70 : 22;
                var top = minimumY(v.height, v.outfit);
                if (skyBottom && pointer.y < top) {
                    dy = Math.max(1, v.y - top);
                    distance = Math.hypot(dx, dy);
                }
                if (!cat && !v.wander && distance <= 145) {
                    var angle = Math.atan2(dy, dx) + random(-1.1, 1.1);
                    v.wander = {x:Math.cos(angle),y:Math.sin(angle)}; v.node.setAttribute('data-curious', 'wander');
                }
                if (v.wander) {
                    var marginX = v.width / 2 + 35, marginY = v.height / 2 + 35;
                    if (v.x < (area ? area.left : 0) + marginX) v.wander.x = Math.abs(v.wander.x);
                    if (v.x > (area ? area.right : window.innerWidth) - marginX) v.wander.x = -Math.abs(v.wander.x);
                    if (v.y < Math.max(marginY, top + 20)) v.wander.y = Math.abs(v.wander.y);
                    if (v.y > window.innerHeight - marginY) v.wander.y = -Math.abs(v.wander.y);
                    if (distance < 140 && dx * v.wander.x + dy * v.wander.y < 0) {
                        v.wander.x = dx / distance; v.wander.y = dy / distance;
                    }
                }
                var mx = v.wander ? v.wander.x : -dx, my = v.wander ? v.wander.y : -dy;
                if (cat && distance < 155) {
                    if (!v.playSide) v.playSide = Math.random() < 0.5 ? -1 : 1;
                    var radial = clamp((140 - distance) / 15, -1, 1);
                    mx = dx * radial - dy * v.playSide; my = dy * radial + dx * v.playSide;
                    if (v.node.getAttribute('data-curious') !== 'play') v.node.setAttribute('data-curious', 'play');
                    if (!coarsePointer.matches && !(now < v.playAfter)) {
                        v.playAfter = now + 4500;
                        v.node.style.setProperty('--paw-x', -dx / distance * 20 + 'px');
                        v.node.style.setProperty('--paw-y', -dy / distance * 20 + 'px');
                        v.node.style.setProperty('--paw-angle', Math.atan2(-dy, -dx) + 'rad');
                        react(v, 'play', now);
                    }
                }
                var motion = avoidKnownGhosts(v, mx, my), length = Math.hypot(motion.x, motion.y) || 1;
                v.x += motion.x / length * speed * delta; v.y += motion.y / length * speed * delta;
            }

            function finishRestore(effect) {
                window.clearTimeout(effect.timer);
                if (effect.remove) effect.node.remove();
                else effect.node.classList.remove('funny-restoring');
                restorations.splice(restorations.indexOf(effect), 1);
            }

            /** Keep teeth and crumbs at the mouth's bite position, including on inputs. */
            function markMeal(v, meal) {
                var r = meal.getBoundingClientRect(), node = document.createElement('div');
                node.className = 'funny-meal-mark';
                node.setAttribute('aria-hidden', 'true');
                node.style.left = clamp(v.x, r.left + 4, r.right - 4) + 'px';
                node.style.top = clamp(v.y + v.height * 0.15, r.top + 4, r.bottom - 4) + 'px';
                node.style.setProperty('--funny-teeth-width', (2 + Math.floor(Math.random() * 4)) * 8 + 'px');
                var count = 1 + Math.floor(Math.random() * 6);
                for (var i = 0; i < count; i++) {
                    var crumb = document.createElement('i');
                    crumb.style.width = random(2, 5) + 'px';
                    crumb.style.height = random(2, 4) + 'px';
                    crumb.style.transform = 'translate(' + random(-16, 15) + 'px,' + random(11, 20) + 'px) rotate(' + random(-35, 35) + 'deg)';
                    node.appendChild(crumb);
                }
                stage.appendChild(node);
                weatherTrace(node, 'crumbs', 0);
                v.mealMarks.push(node);
            }

            /** Return the original appearance gently; inactive pages restore immediately. */
            function restoreEaten(v, keepLastCrumbs) {
                (v.eaten || []).forEach(function (el) {
                    restorations.filter(function (effect) { return effect.node === el; }).forEach(finishRestore);
                    if (active()) {
                        el.classList.add('funny-restoring');
                        var effect = {node:el, timer:window.setTimeout(function () { finishRestore(effect); }, 1500)};
                        restorations.push(effect);
                    }
                    el.classList.remove('funny-eaten');
                });
                var last = keepLastCrumbs && v.mealMarks[v.mealMarks.length-1];
                v.mealMarks.forEach(function (node) {
                    if (active()) {
                        var loose = node===last && !node.getAttribute('data-swept');
                        node.classList.add(loose?'funny-last-crumbs':'funny-meal-mark-restoring');
                        var effect = {node:node, remove:true, timer:window.setTimeout(function () { finishRestore(effect); }, loose?6500:1500)};
                        restorations.push(effect);
                    } else node.remove();
                });
                v.mealMarks = [];
                v.eaten = [];
            }

            /** Any key, scroll or click away from the monster returns the page and sends it away. */
            function retreatMunchers(event) {
                visitors.forEach(function (v) {
                    if (v.character !== 'muncher' || v.leaving) return;
                    if (event && typeof event.clientX === 'number' && Math.hypot(event.clientX - v.x, event.clientY - v.y) < 60) return;
                    restoreEaten(v);
                    v.exiting = true;
                    v.munchTarget = null;
                    v.eating = 0;
                    v.node.setAttribute('data-munching', '');
                });
            }

            /** Meals must not lead the monster through the stationary pointer's personal space. */
            function mealPoint(v, rect) {
                var point = {x:clamp(rect.left + rect.width / 2, v.width / 2, window.innerWidth - v.width / 2),
                    y:clamp(rect.top + rect.height / 2, v.height / 2, window.innerHeight - v.height / 2)};
                if (point.y < minimumY(v.height, v.outfit) || outsideWorkspace(point.x, point.y, v.width/2)) return null;
                return segmentDistance(pointer.x, pointer.y, v.x, v.y, point.x, point.y) < Math.max(90, v.width) ? null : point;
            }

            /** Mark each ancestor once even when many small meals share a container. */
            function markMealParents(el, parents) {
                for (var parent = el.parentElement; parent && parent !== document.body && !parents.has(parent); parent = parent.parentElement) parents.add(parent);
            }

            /** Eat visible inner content across the page before returning to its emptied containers. */
            function findMeal(v) {
                var nodes = (area ? content : document.body).querySelectorAll('*'), focus = document.activeElement;
                var meals = [], containers = new Set(), eatenParents = new Set(), hidden = new Set();
                for (var i = 0; i < nodes.length && i < 4000; i++) {
                    var el = nodes[i];
                    if (/^(SCRIPT|STYLE|LINK|META|BR|OPTION|NOSCRIPT|TEMPLATE)$/.test(el.tagName) || el.closest('.funny-eaten,.funny-stats,.funny-controls,[aria-hidden="true"]')) continue;
                    var style = window.getComputedStyle(el);
                    var parent = el.parentElement, closedDetails = parent && parent.tagName === 'DETAILS' && !parent.open && parent.querySelector('summary') !== el;
                    if (hidden.has(parent) || closedDetails || style.display === 'none' || style.contentVisibility === 'hidden' || Number(style.opacity) === 0) { hidden.add(el); continue; }
                    if (style.visibility === 'hidden' || style.visibility === 'collapse') continue;
                    var r = el.getBoundingClientRect();
                    if (r.width < 8 || r.height < 8 || r.bottom <= 0 || r.right <= 0 || r.top >= window.innerHeight || r.left >= window.innerWidth) continue;
                    meals.push({el:el, rect:r});
                    markMealParents(el, containers);
                }
                v.eaten.forEach(function (el) { if (el.isConnected) markMealParents(el, eatenParents); });
                meals = meals.filter(function (meal) {
                    // A bounded scan must not swallow a container whose children were not inspected.
                    return !containers.has(meal.el) && !(nodes.length > 4000 && meal.el.children.length);
                });
                var fresh = meals.filter(function (meal) { return !eatenParents.has(meal.el); });
                if (fresh.length) meals = fresh;
                var limit = 260 * Math.pow(1.35, v.eaten.length), best = null, nearest = Infinity, fallback = null, smallest = Infinity;
                meals.forEach(function (meal) {
                    var el = meal.el, r = meal.rect;
                    if (el.closest('.funny-restoring') || (focus && focus !== document.body && (el === focus || el.contains(focus)))) return;
                    var point = mealPoint(v, r);
                    if (!point) return;
                    var area = r.width * r.height;
                    if (r.width <= limit && r.height <= limit) {
                        var distance = Math.hypot(point.x - v.x, point.y - v.y);
                        if (distance < nearest) { nearest = distance; best = el; }
                    } else if (area < smallest) { smallest = area; fallback = el; }
                });
                return best || fallback;
            }

            /** Eats reachable elements at a readable pace; shared movement handles waiting and escape. */
            function munch(v, now, delta) {
                var dx = v.x - pointer.x, dy = v.y - pointer.y, distance = Math.hypot(dx, dy);
                // Chasing uses the shared escape path, including leaving the viewport.
                if (now < v.fleeUntil) { v.munchTarget = null; return false; }
                if (distance < Math.max(90, v.width)) { v.munchTarget = null; return true; }
                if (v.eating) {
                    if (now < v.eating) return true;
                    v.eating = 0;
                    v.node.setAttribute('data-munching', '');
                }
                var meal = v.munchTarget;
                if (!meal || !meal.isConnected || meal.closest('.funny-eaten,.funny-restoring')) {
                    if (now < v.mealSearchAfter) return false;
                    meal = v.munchTarget = findMeal(v);
                    if (!meal) {
                        if (v.eaten.length) {
                            if (!v.silent) playSound('burp');
                            react(v, 'hello', now);
                            v.exiting = true;
                        }
                        // Wait near the pointer without rescanning the whole page on every frame.
                        v.mealSearchAfter = now + 750;
                        return false;
                    }
                }
                var point = mealPoint(v, meal.getBoundingClientRect());
                if (!point) { v.munchTarget = null; return true; }
                var mx = point.x - v.x, my = point.y - v.y;
                var hurry = clamp((now - v.born - v.lifetime + 15000) / 15000, 0, 1);
                var gap = Math.hypot(mx, my), step = Math.min(200, 90 + v.eaten.length * 4) * (1 + hurry * 0.8) * delta;
                if (gap > Math.max(14, step)) { v.x += mx / gap * step; v.y += my / gap * step; return true; }
                // A refreshed container may gain inner content while the monster approaches it.
                if (meal.children.length && findMeal(v) !== meal) { v.munchTarget = null; return true; }
                meal.classList.add('funny-eaten');
                v.eaten.push(meal);
                markMeal(v, meal);
                v.munchTarget = null;
                // Gradually hurry during the final 15 seconds, keeping each bite visible.
                var chewing = 1 - hurry * 0.5;
                v.eating = now + Math.max(800, 1200 - v.eaten.length * 20) * chewing;
                v.node.style.setProperty('--funny-chomp-duration', (0.2 * chewing) + 's');
                v.node.setAttribute('data-munching', 'true');
                burst(v, 'crumb');
                if (!v.silent) playSound('munch');
                return true;
            }

            function movePointer(event) {
                pointerSeen = typeof event.clientX === 'number' && typeof event.clientY === 'number';
                if (pointerSeen && outsideWorkspace(event.clientX, event.clientY, 0)) {
                    pointerSeen = false;
                    pointer.x = event.clientX; pointer.y = event.clientY;
                    clearPointerHeat();
                    return;
                }
                if (pointerHeat && pointerSeen) {
                    // Fast travel sheds heat; normalize by the viewport so resolution does not change the gesture.
                    var now = performance.now(), travel = Math.hypot(event.clientX-pointer.x,event.clientY-pointer.y)/Math.hypot(window.innerWidth,window.innerHeight);
                    var speed = travel*1000/clamp(now-pointerHeat.moveAt,16,100);
                    pointerHeat.coolingBonus += travel*10000*clamp((speed-0.25)/1.5,0,1);
                    pointerHeat.moveAt = now;
                }
                touchMarks(event.clientX, event.clientY, pointer.x, pointer.y);
                visitors.forEach(function (visitor) {
                    if (visitor.launched || visitor.leaving) return;
                    if ((visitor.insect || visitor.feeds) && segmentDistance(visitor.x, visitor.y, pointer.x, pointer.y, event.clientX, event.clientY) < (visitor.insect ? 20 : 30)) { catchVisitor(visitor); return; }
                    if (visitor.perch && Math.hypot(event.clientX - visitor.x, event.clientY - visitor.y) < 150) { takeOff(visitor, performance.now()); return; }
                    // A fast pointer sweep must still catch the character between two events.
                    var dx = event.clientX - pointer.x, dy = event.clientY - pointer.y;
                    var length = dx * dx + dy * dy;
                    if (segmentDistance(visitor.x, visitor.y, pointer.x, pointer.y, event.clientX, event.clientY) < 30) catchVisitor(visitor);
                    else if (length > 1 && dx * (visitor.x - pointer.x) + dy * (visitor.y - pointer.y) > 0) {
                        visitor.fleeUntil = performance.now() + 900;
                    }
                });
                pointer.x = event.clientX;
                pointer.y = event.clientY;
                if (peeker && Math.hypot(pointer.x - peeker.x, pointer.y - peeker.y) < 160) hidePeek();
            }

            /** Returning to focus starts fresh, even if an automatic appearance was nearly due before leaving. */
            function syncActivity(event) {
                if (event && event.type === 'strength') {
                    gentle = scene.gentle();
                    visitors.forEach(function (v) { v.node.classList[gentle ? 'add' : 'remove']('funny-gentle'); });
                    return;
                }
                // Some browsers still report hasFocus() during blur; the event must win immediately.
                if (event && event.type === 'blur') focused = false;
                if (event && (event.type === 'focus' || event.type === 'pageshow')) focused = true;
                if (area) menuLight(event);
                lastActivityPointer = null;
                if (!active()) {
                    idleSince = Infinity;
                    window.clearTimeout(timer);
                    timer = 0;
                    clearVisitors(event && event.type === 'blur' && document.visibilityState === 'visible' && !printing && !reducedMotion.matches);
                    if (!event || (event.type !== 'focusin' && event.type !== 'focusout')) resetStats();
                    touchStart = lastTap = null;
                    stopSound();
                } else {
                    departures.slice().forEach(clearDeparture);
                    activity({type: 'focus'});
                }
            }

            function isBlank(target) {
                if (area && !content.contains(target)) return false;
                if (!(target instanceof Element) || target.closest('a,button,input,textarea,select,label,summary,[role="button"],[role="link"],[role="textbox"],[contenteditable]:not([contenteditable="false"]),[onclick],[ondblclick],[tabindex],[draggable="true"]')) return false;
                if (String(window.getSelection() || '').trim()) return false;
                for (var i = 0; i < target.childNodes.length; i++) {
                    if (target.childNodes[i].nodeType === 3 && target.childNodes[i].textContent.trim()) return false;
                }
                return true;
            }

            /** Releases unique visitors in under two seconds, using a distant portal for automatic appearances. */
            function summon(reason) {
                if (reason === 'manual' && outsideWorkspace(pointer.x, pointer.y, 0)) return false;
                if (!charactersEnabled) {
                    if (reason === 'manual' && active() && window.funnyWeather) window.funnyWeather.trigger(reason);
                    return false;
                }
                var cooldown = reason === 'random' && frequent ? 10000 : 45000;
                if (!active() || (reason !== 'manual' && (visitors.length || portals.length || peeker || performance.now() - lastAppearance < cooldown))) return false;
                if (reason === 'manual') removePeek();
                skyBottom = readSkyBottom(true);
                var pool = characters();
                var count = Math.min(gentle ? 1 : 1 + Math.floor(Math.random() * 7), pool.length, visitorLimit() - visitors.length);
                if (count <= 0) return false;
                var width = Math.min(pool.indexOf('sleigh') !== -1 ? 120 : 76, Math.min(window.innerWidth, window.innerHeight) * 0.25);
                var outfit = skyBottom && window.funnyWeather && window.funnyWeather.current().indexOf('rain') >= 0 ? 'umbrella' : '';
                var height = width * 5 / 6;
                var origin = reason === 'manual' ? {x: pointer.x, y: Math.max(pointer.y, minimumY(height, outfit))} : safePosition(width, height, null, outfit);
                if (!origin) return false;
                var delay = 0, portal = null;
                var summonedAt = performance.now();
                var group = [], pairs = [], forecast = window.funnyWeather ? window.funnyWeather.current() : '';
                if (count > 1) forecast.split(' ').forEach(function (kind) { if (forecastPairs[kind]) pairs = pairs.concat(forecastPairs[kind]); });
                for (var j = 0; j < count; j++) {
                    var character = chooseCharacter(pool, group, pairs);
                    group.push(character);
                    if (j === 0) {
                        if (!show(reason, false, character, origin)) return false;
                        // Delayed visitors must not restart weather stopped by the user's input.
                        if (window.funnyWeather) window.funnyWeather.trigger(reason);
                        appearedSinceActivity = true;
                        lastAppearance = summonedAt;
                        if (reason === 'random') startPointerHeat();
                        if (count === 1 && character === 'spiders') return true;
                        portal = createPortal(origin);
                    } else {
                        delay += random(Math.min(250, 1200 / (count - 1)), 1400 / (count - 1));
                        (function (selected) {
                            portal.timers.push(window.setTimeout(function () {
                                if (performance.now() - summonedAt < 2000) show(reason, true, selected, origin);
                            }, delay));
                        }(character));
                    }
                }
                closePortal(portal, delay);
                return true;
            }

            function blankDoubleClick(event) {
                if (!active() || performance.now() - lastTouch < 800 || event.button !== 0 || event.ctrlKey || event.altKey || event.metaKey || event.shiftKey || !isBlank(event.target)) return;
                if (openPresent(event)) return;
                movePointer(event);
                summon('manual');
            }

            function touchEnd(event) {
                if (event.pointerType !== 'touch' || !touchStart) return;
                var start = touchStart;
                touchStart = null;
                lastTouch = performance.now();
                if (!active() || lastTouch - start.time > 350 || Math.hypot(event.clientX - start.x, event.clientY - start.y) > 12 || !isBlank(event.target)) {
                    lastTap = null;
                    return;
                }
                pointer.x = event.clientX;
                pointer.y = event.clientY;
                var doubleTap = lastTap && lastTouch - lastTap.time < 350 && Math.hypot(pointer.x - lastTap.x, pointer.y - lastTap.y) < 24;
                if (doubleTap && openPresent(event)) { lastTap = null; return; }
                if (splitImp(event)) { lastTap = null; return; }
                var caught = touchMarks(pointer.x, pointer.y, pointer.x, pointer.y);
                visitors.forEach(function (v) {
                    if (v.character === 'present') return;
                    if ((v.insect || v.feeds) && !v.launched && Math.hypot(v.x - pointer.x, v.y - pointer.y) < 30) { catchVisitor(v); caught = true; return; }
                    if (v.perch) { takeOff(v, performance.now()); caught = true; return; }
                    if (!v.launched && Math.hypot(v.x - pointer.x, v.y - pointer.y) < 40) { catchVisitor(v); caught = true; }
                });
                if (!caught && doubleTap) {
                    summon('manual');
                    lastTap = null;
                } else lastTap = {x: pointer.x, y: pointer.y, time: lastTouch};
            }

            if (notifications && typeof window.render_notificationsCnt === 'function') {
                var originalCounter = window.render_notificationsCnt;
                window.render_notificationsCnt = function (data) {
                    var result = originalCounter.apply(this, arguments);
                    if (data && data.id === 'nCntLink') {
                        var count = Number(data.cnt), time = Number(data.notifyTime) || 0;
                        var isNew = lastCount !== null && (count > lastCount ||
                            (count > 0 && lastNotifyTime !== null && time > lastNotifyTime));
                        lastCount = count;
                        lastNotifyTime = time;
                        // Always update the baseline. Never replay notifications received while busy or away.
                        if (isNew && active() && performance.now() - idleSince >= minimumIdle) summon('notification');
                    }
                    return result;
                };
            }

            // Mobile keyboards and IMEs may edit text without delivering keydown.
            ['pointermove', 'pointerdown', 'pointerup', 'keydown', 'keyup', 'beforeinput', 'input', 'paste', 'cut', 'drop',
                'compositionstart', 'compositionupdate', 'compositionend', 'focusin', 'focusout', 'wheel', 'touchmove', 'scroll'].forEach(function (name) {
                document.addEventListener(name, activity, {passive: true, capture: true});
            });
            ['input', 'compositionstart', 'focusin'].forEach(function (name) {
                document.addEventListener(name, function () { retreatMunchers(); }, {passive:true});
            });
            document.addEventListener('pointermove', function (event) {
                if (event.pointerType !== 'touch') movePointer(event);
            }, {passive: true});
            document.addEventListener('pointerdown', function (event) {
                hidePeek();
                retreatMunchers(event);
                if (event.pointerType !== 'touch') splitImp(event);
                if (event.pointerType === 'touch') { clearPointerHeat(); pointerSeen = false; touchStart = {x: event.clientX, y: event.clientY, time: performance.now()}; }
                else movePointer(event);
                unlockSound();
            }, {passive: true});
            document.addEventListener('pointerup', touchEnd, {passive: true});
            document.addEventListener('pointercancel', function () { touchStart = null; lastTap = null; }, {passive: true});
            document.addEventListener('keydown', function (event) {
                unlockSound();
                if (event.key === 'Escape') { clearVisitors(); stopSound(); } else retreatMunchers();
            });
            document.addEventListener('dblclick', blankDoubleClick);
            document.addEventListener('scroll', function () {
                clearPointerHeat();
                visitors.forEach(endWeatherAct);
                marks.slice().forEach(removeMark);
                removePeek(); retreatMunchers(); visitors.forEach(function (v) { if (v.swallowed) v.remainsCancelled = true; releaseThread(v); takeOff(v, performance.now()); });
            }, {passive: true, capture: true});
            document.addEventListener('visibilitychange', syncActivity);
            window.addEventListener('blur', syncActivity);
            window.addEventListener('focus', syncActivity);
            window.addEventListener('pagehide', function () { printing = true; syncActivity(); });
            window.addEventListener('pageshow', function () { printing = false; syncActivity({type:'pageshow'}); });
            window.addEventListener('beforeprint', function () { printing = true; syncActivity(); });
            window.addEventListener('afterprint', function () { printing = false; syncActivity(); });
            window.addEventListener('resize', clearVisitors);
            if (scene) scene.subscribe(syncActivity);
            if (area) scene.onLayout(moveWorkspace);
            reducedMotion.addEventListener('change', syncActivity);
            schedule();
        }
    };
}(window, document));
