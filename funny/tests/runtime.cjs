'use strict';
// Isolated behavior checks: no browser, database or external requests.
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const sceneSource = fs.readFileSync(require('node:path').join(__dirname, '../js/scene.js'), 'utf8');
const weatherSource = fs.readFileSync(require('node:path').join(__dirname, '../js/weather.js'), 'utf8');
const source = fs.readFileSync(require('node:path').join(__dirname, '../js/funny.js'), 'utf8');
function environment(settings = {}, config = {}) {
    let now = 0, serial = 0, seed = config.seed || 73;
    const timers = new Map(), raf = new Map(), audio = [], sounds = [], volumes = [], buffers = [];
    class Target {
        constructor() { this.listeners = {}; }
        addEventListener(type, fn) { (this.listeners[type] ||= []).push(fn); }
        emit(type, event = {}) { (this.listeners[type] || []).forEach(fn => fn({type,...event})); }
    }
    class Element extends Target {
        constructor() { super(); this.createdAt = now; this.children = []; this.childNodes = []; this.style = {setProperty(key,value){this[key]=value;},getPropertyValue(key){return this[key] || '';},getPropertyPriority(){return '';},removeProperty(key){delete this[key];}}; this.attrs = {}; this.className = ''; this.classList = {add: name => { this.className += ' ' + name; }, remove: name => { this.className = this.className.split(' ').filter(c=>c!==name).join(' '); }}; }
        get firstChild() { return this.children[0]; }
        get parentElement() { return this.parent || null; }
        querySelector(selector) { return this.children.find(child=>child.tagName===selector.toUpperCase()) || null; }
        getBoundingClientRect() { return this.rect || {left:100,right:300,top:180,bottom:380,width:200,height:200}; }
        appendChild(child) { this.children.push(child); child.parent = this; }
        remove() { if (this.parent) this.parent.children.splice(this.parent.children.indexOf(this), 1); }
        setAttribute(key, value) { this.attrs[key] = value; (this.history ||= []).push([key,value]); }
        getAttribute(key) { return this.attrs[key] === undefined ? null : this.attrs[key]; }
        closest(selector) {
            for(let el=this;el;el=el.parentElement) {
                if(selector.includes('details:not([open])') && ((el.tagName==='DETAILS' && !el.open) || el.attrs.hidden !== undefined)) return el;
                if(selector.includes('.funny-')) {
                    if(['funny-eaten','funny-restoring','funny-stats'].some(name=>selector.includes('.'+name) && el.className.split(' ').includes(name)) ||
                        (selector.includes('[aria-hidden="true"]') && el.attrs['aria-hidden']==='true')) return el;
                } else if(el.interactive) return el;
            }
            return null;
        }
        contains(node) { return this===node || this.children.some(child=>child.contains(node)); }
    }
    function param() { return {value: 0, setValueAtTime(value) { this.value = value; }, linearRampToValueAtTime(value) { assert(value <= 0.065); volumes.push(value); this.peak = Math.max(this.peak || 0,value); }, exponentialRampToValueAtTime() {}, cancelScheduledValues() {this.cancelled=true;}}; }
    class AudioContext {
        constructor() { this.state = 'running'; this.destination = {}; audio.push(this); }
        get sampleRate() { return 44100; }
        get currentTime() { return now / 1000; }
        resume() { return Promise.resolve(); }
        close() { this.state = 'closed'; return Promise.resolve(); }
        createOscillator() { const node = {frequency: param(), connect() {}, disconnect() {}, start(time) { this.startTime = time; }, stop(time) { assert(time - this.startTime < 1); sounds.push({type:this.type, frequency:this.frequency.value, start:this.startTime, time}); }}; return node; }
        createGain() { return {gain:param(), connect(node) {this.next=node;}, disconnect() {this.disconnected=true;}}; }
        createBiquadFilter() { return {frequency:param(), Q:param(), connect(node) {this.next=node;}, disconnect() {this.disconnected=true;}}; }
        createBuffer(channels, length) { const data=new Float32Array(length); return {getChannelData:()=>data}; }
        createBufferSource() { const node={connect(next){this.next=next;},disconnect(){this.disconnected=true;},start(time){this.startTime=time;},stop(time){sounds.push({type:'noise',start:this.startTime,time,buffer:this.buffer});}};buffers.push(node);return node; }
    }
    const window = new Target(), document = new Target();
    const storage = config.storage || new Map();
    window.localStorage = {getItem:key=>{if(config.blockStorage) throw new Error('blocked');return storage.get(key) || null;},setItem:(key,value)=>{if(config.blockStorage) throw new Error('blocked');storage.set(key,value);}};
    const reduced = new Target(); reduced.matches = !!config.reduced;
    const coarse = {matches:!!config.coarse};
    const block = new Element();
    block.isConnected=true;
    Object.assign(document, {visibilityState:config.visibilityState || 'visible', focused:config.focused !== false, body:new Element(), hasFocus() {return this.focused;}, querySelectorAll:()=>Array.isArray(config.blocks)?config.blocks:config.blocks?[block]:[], getElementById() {return {textContent:'5'};}, createElement() {return new Element();}, createElementNS() {return new Element();}});
    if(config.heat) document.elementFromPoint=(x,y)=>{const r=block.getBoundingClientRect();return x>=r.left&&x<=r.right&&y>=r.top&&y<=r.bottom?block:null;};
    document.querySelector=selector=>selector==='.v2-topbar > .v2-notify' && config.bell || null;
    if(config.focus) document.activeElement=config.focus;
    document.body.querySelectorAll = () => config.meals ? [block] : [];
    Object.assign(window, {innerWidth:config.width || 1000, innerHeight:config.height || 800, AudioContext,
        getComputedStyle:el=>Object.assign({visibility:'visible',opacity:'1'},el.computedStyle),
        matchMedia: query => query.includes('reduced') ? reduced : coarse, getSelection: () => '',
        setTimeout(fn, ms) { const id = ++serial; timers.set(id, {fn, at:now+ms}); return id; }, clearTimeout: id => timers.delete(id),
        requestAnimationFrame(fn) { const id = ++serial; raf.set(id, fn); return id; }, cancelAnimationFrame:id => raf.delete(id),
        render_notificationsCnt(data) { window.originalCalls = (window.originalCalls || 0) + 1; return data.cnt; }
    });
    // Small synthetic v2 shell. Keep actual viewport coordinates, including its scrollbar.
    const shell=config.v2;
    if(shell) {
        const app=new Element(),header=new Element(),side=new Element(),panel=new Element(),content=new Element();
        Object.assign(shell,{app,header,side,panel,content});
        document.documentElement=new Element();
        document.documentElement.clientWidth=window.innerWidth-15;
        for(const node of [document.documentElement,app,panel])node.classList.contains=name=>node.className.split(' ').includes(name);
        header.rect={left:240,right:985,bottom:54};side.rect={right:240};
        panel.rect={width:345};panel.className='v2-side-panel v2-aida';
        content.querySelectorAll=()=>[];
        app.querySelector=selector=>({'.v2-topbar':header,'.v2-sidebar':side,'.v2-side-panel':panel,'.v2-content':content})[selector];
        document.querySelector=selector=>selector==='.v2-app'?app:selector==='.v2-topbar > .v2-notify'?{parentNode:header}:
            shell.popup && selector.includes(shell.popup)?panel:null;
        document.querySelectorAll=selector=>shell.picker && selector.includes(shell.picker)?[{getClientRects:()=>[{}]}]:[];
        header.insertBefore=node=>{shell.menu=node;};
        window.sessionStorage={getItem:key=>storage.get(key),setItem:(key,value)=>storage.set(key,value)};
    }
    window.top = window.self = window;
    const traces=[], weatherTriggers=[];
    if(config.weather) window.funnyWeather={current:()=>config.weather,trace:(...args)=>traces.push(args),trigger:reason=>weatherTriggers.push(reason),wind:()=>config.wind || {x:0,y:0,speed:0}};
    const math = Object.create(Math); math.random = config.random || (() => ((seed = seed * 16807 % 2147483647) - 1) / 2147483646);
    class ClockDate extends Date { constructor() {super(config.date || '2026-10-30T12:00:00');} }
    // Place exact combinations in the VM without introducing public test controls into the plugin.
    const actorSource = config.place ? source.replace('if (area) scene.onLayout(moveWorkspace);', `
        window.place = function (character, x, y) {
            if (!show('manual', true, character, {x:x,y:y})) throw new Error(character);
            var v = visitors[visitors.length - 1];
            v.x=x;v.y=y;v.launched=false;releaseThread(v);v.born-=1600;
            return v;
        };
        if (area) scene.onLayout(moveWorkspace);`) : source;
    vm.runInNewContext((config.scene ? sceneSource : '') + (config.realWeather ? weatherSource : '') + actorSource, {window,document,Element,performance:{now:()=>now},Math:math,Date:ClockDate});
    if (config.realWeather) window.funnyWeather.init({mode:'on',icon:'cloudy',expires:Infinity,standalone:settings.mode==='off',frequency:'normal',...config.sky});
    const options=Object.assign({mode:'auto', characters:['ghost'], trigger:'random',sound:'yes',spriteUrl:'/characters.svg',easterDates:{2026:'2026-04-12',2027:'2027-05-02'}},settings);
    window.funnyEffects.init(options);
    const visitors = () => (shell ? window.funnyScene.stage() : document.body).children.filter(n => n.className.includes('funny-visitor'));
    const center = node => {const m = node.style.transform.match(/translate\(([-\d.]+)px,([-\d.]+)px\)/); return {x:Number(m[1])+parseFloat(node.style.width)/2,y:Number(m[2])+parseFloat(node.style.height)/2};};
    function tick(ms, step=16) {
        const end = now+ms;
        while(now<end) {
            now = Math.min(end,now+step);
            for(const [id,timer] of Array.from(timers)) if(timer.at<=now) {timers.delete(id);timer.fn();}
            const frames = Array.from(raf.values()); raf.clear(); frames.forEach(fn=>fn(now));
        }
    }
    const blank = new Element();
    if(shell)shell.content.appendChild(blank);
    const event = (extra={}) => Object.assign({target:blank,button:0,clientX:500,clientY:400,pointerType:'mouse'},extra);
    const click = extra => {document.emit('pointerdown',event(extra));document.emit('dblclick',event(extra));};
    const touch = (x,y) => {document.emit('pointerdown',event({pointerType:'touch',clientX:x,clientY:y}));tick(50);document.emit('pointerup',event({pointerType:'touch',clientX:x,clientY:y}));};
    return {options,window,document,reduced,visitors,center,tick,event,click,touch,timers,raf,audio,sounds,volumes,buffers,blank,block,traces,weatherTriggers,storage, Element, now:()=>now};
}
/** Send a new counter value once the page has been idle long enough for an effect. */
function idleNotification(e, cnt=6, notifyTime=1000) {
    const wait=e.options.frequency==='frequent'?10000:60000;
    e.tick(wait,wait);
    return e.window.render_notificationsCnt({id:'nCntLink',cnt,notifyTime});
}
let checks = 0;
/** Let completed audio promises release each VM fixture before starting the next check. */
function check(name, fn) { if (process.env.FUNNY_TEST_PATTERN && !new RegExp(process.env.FUNNY_TEST_PATTERN).test(name)) return; setImmediate(()=>{ fn(); checks++; console.log('PASS '+name); }); }
check('every idle interval uses the selected range after automatic and manual groups', () => {
    for (const [frequency,min,max] of [['normal',60000,120000],['frequent',10000,24000]]) {
        for (const manual of [true,false]) {
            const e=environment({frequency,sound:false,mode:'selected',characters:['ghost']});
            if (manual) e.click();
            for (let group=0;group<4;group++) {
                if (group || !manual) {
                    const delay=Math.max(...[...e.timers.values()].map(timer=>timer.at))-e.now();
                    assert(delay>=min && delay<=max,frequency+' delay '+delay);
                    e.tick(delay-1);assert.equal(e.visitors().length,0);
                    e.tick(1);
                }
                assert.equal(e.visitors().length,1);
                for(let age=0;age<181000 && e.visitors().length;age+=16) e.tick(16);
                assert.equal(e.visitors().length,0);
            }
        }
    }
});
check('a page first loaded in the background waits a full initial interval after both visibility and focus arrive',()=>{
    for(const frequency of ['normal','frequent']) for(const wait of [60000,3600000,43200000]) for(const focusFirst of [false,true]) {
        const e=environment({frequency,sound:'yes'},{visibilityState:'hidden',focused:false,weather:'clouds'});
        const min=frequency==='frequent'?10000:60000,max=frequency==='frequent'?24000:120000;
        assert.equal(e.timers.size,0);e.window.emit('pageshow');e.tick(wait,wait);
        assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);assert.equal(e.visitors().length,0);assert.equal(e.audio.length,0);
        if(focusFirst){e.document.focused=true;e.window.emit('focus');}else{e.document.visibilityState='visible';e.document.emit('visibilitychange');}
        e.tick(60000,60000);assert.equal(e.timers.size,0);assert.equal(e.visitors().length,0);assert.equal(e.weatherTriggers.length,0);
        if(focusFirst){e.document.visibilityState='visible';e.document.emit('visibilitychange');}else{e.document.focused=true;e.window.emit('focus');}
        assert.equal(e.timers.size,1);const delay=[...e.timers.values()][0].at-e.now();assert(delay>=min && delay<=max);
        e.tick(delay-1);assert.equal(e.visitors().length,0);assert.equal(e.weatherTriggers.length,0);
        e.tick(1);assert(e.visitors().length>0);assert.deepEqual(e.weatherTriggers,['random']);
    }
});
check('automatic appearances require uninterrupted inactivity after mouse, keyboard, touch and scroll input',()=>{
    for(const frequency of ['normal','frequent']) for(const type of ['pointermove','pointerdown','keydown','wheel','touchmove','scroll']) {
        const e=environment({frequency,sound:'no'},{weather:'rain'}),min=frequency==='frequent'?10000:60000,max=frequency==='frequent'?24000:120000;
        for(let i=0;i<40;i++) {e.tick(min-100);e.document.emit(type,e.event({clientX:100+i,clientY:50,key:'a'}));assert.equal(e.visitors().length,0,type);assert.equal(e.weatherTriggers.length,0);assert.equal(e.timers.size,1);}
        const delay=[...e.timers.values()][0].at-e.now();assert(delay>=min && delay<=max);
        e.tick(min-100);assert.equal(e.visitors().length,0);e.tick(delay-(min-100)+20);assert(e.visitors().length>0);assert.deepEqual(e.weatherTriggers,['random']);
    }
});
check('activity restarts the initial interval after an appearance and repeated pointer coordinates do not postpone it',()=>{
    const e=environment({frequency:'frequent',sound:'no',mode:'selected',characters:['ghost']});e.tick([...e.timers.values()][0].at);while(e.visitors().length)e.tick(32);
    e.document.emit('pointermove',e.event({clientX:100,clientY:100}));const due=Math.max(...[...e.timers.values()].map(t=>t.at));
    assert(due-e.now()>=10000 && due-e.now()<=24000);e.tick(4000);e.document.emit('pointermove',e.event({clientX:100,clientY:100}));assert.equal(Math.max(...[...e.timers.values()].map(t=>t.at)),due);
    e.tick(due-e.now()+20);assert(e.visitors().length>0);
});
check('frequent, fully disabled and double-click-only modes keep their separate triggers', () => {
    const frequent=environment({frequency:'frequent'});
    const first=[...frequent.timers.values()][0].at;assert(first>=10000 && first<=24000);
    frequent.tick(first);assert.equal(frequent.visitors().length,1);frequent.tick(2000);
    frequent.document.emit('keydown',{key:'Escape'});
    const next=[...frequent.timers.values()][0].at-frequent.now();assert(next>=10000 && next<=24000);
    frequent.tick(next);assert.equal(frequent.visitors().length,1);
    const off=environment({frequency:'off',trigger:'both'});assert.equal(off.timers.size,0);
    off.window.render_notificationsCnt({id:'nCntLink',cnt:6,notifyTime:1000});off.click();off.tick(900000);
    assert.equal(off.visitors().length,0);assert.equal(off.audio.length,0);
    const manual=environment({frequency:'frequent',trigger:'manual'});assert.equal(manual.timers.size,0);
    manual.window.render_notificationsCnt({id:'nCntLink',cnt:6,notifyTime:1000});assert.equal(manual.visitors().length,0);
    manual.tick(900000);assert.equal(manual.visitors().length,0);manual.click();assert.equal(manual.visitors().length,1);
});
check('each double click adds an independent group at different positions', () => {
    const e=environment({trigger:'notification'});
    for(let i=0;i<3;i++) {const before=e.visitors().length;e.click();const added=e.visitors().length-before;assert(added>=1 && added<=3);e.tick(700);}
    assert(e.visitors().length>=3);
    const points=e.visitors().map(e.center);assert(new Set(points.map(p=>`${Math.round(p.x)},${Math.round(p.y)}`)).size>=3);
    e.tick(200000,250);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);
});
check('each group has unique characters, with one visitor for a single available character', () => {
    for (const pool of [['ghost'], ['ghost','ghost','unknown'], ['ghost','casper'], ['ghost','casper','zombie','bat'], ['ghost','casper','zombie','sleigh','elf','deer','pumpkin','bat']]) {
        const e=environment({mode:'selected',characters:pool,trigger:'notification'});
        const available=new Set(pool.filter(c=>c!=='unknown')).size;
        let multi=false, largest=0;
        for(let i=0;i<30;i++) {
            e.document.emit('keydown',{key:'Escape'});
            e.click();e.tick(2000);
            const group=e.visitors().map(v=>v.className);
            assert(group.length>=1 && group.length<=Math.min(7,available));
            assert.equal(new Set(group).size,group.length);
            if(available===1) assert.equal(group.length,1);
            multi ||= group.length>1;largest=Math.max(largest,group.length);
        }
        assert.equal(multi,available>1);assert.equal(largest,Math.min(7,available));
    }
    const empty=environment({mode:'selected',characters:[],trigger:'notification'});empty.click();assert.equal(empty.visitors().length,0);
});
check('a shared portal staggers unique visitors, retains the click origin and closes within two seconds', () => {
    let groups=0;
    for(let seed=10;seed<20;seed++) {
        const e=environment({mode:'selected',characters:['ghost','casper','bat'],trigger:'notification'},{seed});
        const portals=()=>e.document.body.children.filter(n=>n.className.includes('funny-portal'));
        e.click();assert.equal(e.visitors().length,1);assert.equal(portals().length,1);
        e.document.emit('pointermove',e.event({clientX:600,clientY:400}));
        let count=1;
        for(let time=50;time<=2000;time+=50) {
            e.tick(50);
            if(e.visitors().length>count) {
                const added=e.visitors().slice(count);assert.equal(portals().length,1);
                for(const v of added) {assert(v.createdAt>=250 && v.createdAt<=1450);assert(e.center(v).x<560,'delayed visitor must start at the original portal');}
                count=e.visitors().length;
            }
        }
        assert.equal(portals().length,0);assert.equal(e.timers.size,e.document.body.children.filter(n=>n.className.includes('funny-character-trail')).length);
        if(count>1) groups++;
    }
    assert(groups>0);
    const e=environment({trigger:'notification'});e.click();e.document.focused=false;e.window.emit('blur');
    e.document.focused=true;e.window.emit('focus');e.tick(3000);
    assert.equal(e.visitors().length,0);assert.equal(e.timers.size,0);
    assert(e.document.body.children.every(n=>n.className==='funny-stats'));
});
check('seven unique visitors share one portal, stagger their launches and cancel on focus loss',()=>{
    const pool=['ghost','casper','zombie','sleigh','elf','deer','pumpkin','bat'];let found=false;
    for(let seed=1;seed<=80 && !found;seed++) {
        const e=environment({mode:'selected',characters:pool,trigger:'manual'},{seed:seed*7919});e.click();
        const nodes=watchVisitors(e,2000);if(nodes.length!==7) continue;found=true;
        assert.equal(new Set(nodes.map(n=>n.className)).size,7);
        for(let i=1;i<nodes.length;i++) {assert(nodes[i].createdAt-nodes[i-1].createdAt>=190);assert(nodes[i].createdAt<=1450);}
        assert(!e.document.body.children.some(n=>n.className.includes('funny-portal')));
        e.click();e.window.emit('blur');e.tick(2500);assert.equal(e.visitors().length,0);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
    assert(found,'seven visitors actually emerge');
});
check('focused score counts each catch once, counts exits and ignores Escape', () => {
    const e=environment({trigger:'manual',mode:'selected',characters:['ghost']});
    const score=()=>e.document.body.children.find(n=>n.className==='funny-stats').children.slice(0,2).map(n=>n.textContent);
    e.click();e.tick(200000,250);assert(!e.document.body.children.some(n=>n.className==='funny-stats'));
    e.click();assert(!e.document.body.children.some(n=>n.className==='funny-stats'));e.tick(700);
    const p=e.center(e.visitors()[0]);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));
    e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));e.tick(300);
    assert.deepEqual(score(),['Уцелени: 1','Избягали: 0']);
    e.click();e.document.emit('keydown',{key:'Escape'});e.tick(3000);assert.deepEqual(score(),['Уцелени: 1','Избягали: 0']);
    e.click();e.tick(200000,250);assert.deepEqual(score(),['Уцелени: 1','Избягали: 1']);assert.equal(e.raf.size,0);
    const reset=environment({trigger:'manual'});reset.click();
    assert(!reset.document.body.children.some(n=>n.className==='funny-stats'));
});
check('blur or a hidden tab resets the score, blocks background catches and starts a fresh score on return',()=>{
    for(const hidden of [false,true]) {
        const storage=new Map(),key='funny.best.focus.fixture';
        const e=environment({trigger:'manual',mode:'selected',characters:['ghost'],scoreKey:key},{storage});
        const stats=()=>e.document.body.children.find(n=>n.className==='funny-stats');
        function catchOne(){e.click();e.tick(700);const p=e.center(e.visitors()[0]);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));e.tick(300);}
        catchOne();catchOne();e.click();e.tick(200000,250);assert.deepEqual(stats().children.map(n=>n.textContent),['Уцелени: 2','Избягали: 1','Рекорд: 2']);
        e.click();e.tick(700);const p=e.center(e.visitors()[0]);
        if(hidden)e.document.visibilityState='hidden';else e.document.focused=false;
        // Input queued before the blur/visibility handler must not count as a catch.
        e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));assert.equal(stats().children[0].textContent,'Уцелени: 2');
        if(hidden)e.document.emit('visibilitychange');else e.window.emit('blur');
        assert(!stats());assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);e.tick(500);assert.equal(e.timers.size,0);
        e.click();e.tick(900000);assert(!stats());assert.equal(e.visitors().length,0);assert.equal(storage.get(key),'2');
        e.document.visibilityState='visible';e.document.focused=true;e.window.emit('focus');assert(!stats());
        e.click();e.tick(200000,250);assert(!stats());catchOne();
        assert.deepEqual(stats().children.map(n=>n.textContent),['Уцелени: 1','Избягали: 0','Рекорд: 2']);
    }
});
check('personal best survives refresh, stays per user, tolerates invalid or blocked storage and starts on first catch', () => {
    const storage=new Map(),settings={trigger:'manual',mode:'selected',characters:['ghost'],scoreKey:'funny.best.fixture.1'};
    function catchOne(e) {e.click();e.tick(700);const p=e.center(e.visitors()[0]);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));e.tick(300);}
    const best=e=>e.document.body.children.find(n=>n.className==='funny-stats')?.children[2].textContent;
    const first=environment(settings,{storage});catchOne(first);catchOne(first);assert.equal(best(first),'Рекорд: 2');assert.equal(storage.get(settings.scoreKey),'2');
    const refresh=environment(settings,{storage});assert.equal(best(refresh),undefined);catchOne(refresh);assert.equal(best(refresh),'Рекорд: 2');
    const other=environment({...settings,scoreKey:'funny.best.fixture.2'},{storage});catchOne(other);assert.equal(best(other),'Рекорд: 1');assert.equal(storage.get(settings.scoreKey),'2');
    for(const invalid of ['NaN','Infinity','-5','2.5','9007199254740992']) {storage.set(settings.scoreKey,invalid);const e=environment(settings,{storage});catchOne(e);assert.equal(best(e),'Рекорд: 1');assert.equal(storage.get(settings.scoreKey),'1');}
    const blocked=environment(settings,{blockStorage:true});catchOne(blocked);assert.equal(best(blocked),'Рекорд: 1');
});
check('gentle characters emerge one at a time with quieter audio and smaller bursts',()=>{
    const settings={mode:'selected',characters:['ghost','casper','bat'],trigger:'manual'},normal=environment(settings),gentle=environment({...settings,strength:'gentle'});
    for(let i=0;i<10;i++) {gentle.click();gentle.tick(2000);assert.equal(gentle.visitors().length,1);assert(gentle.visitors()[0].className.includes('funny-gentle'));gentle.document.emit('keydown',{key:'Escape'});}
    normal.click();gentle.click();assert(Math.max(...gentle.volumes)<Math.max(...normal.volumes));
    gentle.tick(700);const p=gentle.center(gentle.visitors()[0]);gentle.document.emit('pointermove',gentle.event({clientX:p.x,clientY:p.y}));
    assert.equal(gentle.document.body.children.find(n=>n.className.startsWith('funny-burst ')).children.length,4);
    gentle.document.focused=false;gentle.window.emit('blur');assert.equal(gentle.visitors().length,0);assert.equal(gentle.raf.size,0);
});
check('automatic groups emerge from a distant portal with unique characters and silent notifications', () => {
    for(const trigger of ['random','notification']) for(let seed=10;seed<20;seed++) {
        const e=environment({trigger},{seed});
        e.document.emit('pointerdown',e.event());
        if(trigger==='random') e.tick([...e.timers.values()][0].at);
        else idleNotification(e);
        const portal=e.document.body.children.find(n=>n.className==='funny-portal');assert.equal(e.visitors().length,1);
        const node=e.visitors()[0],first=e.center(node);
        if(node.className.includes('funny-spiders')) {assert(first.y<0);assert(e.document.body.children.some(n=>n.className==='funny-spider-line'));}
        else {assert(portal);assert(Math.hypot(first.x-parseFloat(portal.style.left),first.y-parseFloat(portal.style.top))<4);}
        if(portal) assert(Math.hypot(parseFloat(portal.style.left)-500,parseFloat(portal.style.top)-400)>=160);
        e.tick(2000);const group=e.visitors().map(v=>v.className);
        assert(group.length>=1 && group.length<=7);assert.equal(new Set(group).size,group.length);
        assert(!e.document.body.children.includes(portal));
        if(trigger==='notification') assert.equal(e.sounds.length,0);
        else assert(e.sounds.length>0);
    }
});
check('proportional distance, slow approach, faster escape and burst on pointer sweep', () => {
    const e=environment({trigger:'notification',mode:'selected'});e.click();e.tick(700);
    const node=e.visitors()[0], first=e.center(node);
    assert(Math.hypot(first.x-500,first.y-400)>=155);
    assert(Math.hypot(first.x-500,first.y-400)<=280);
    e.tick(500);const second=e.center(node);assert(Math.hypot(second.x-500,second.y-400)<Math.hypot(first.x-500,first.y-400));
    const px=500+(second.x-500)*.15,py=400+(second.y-400)*.15;
    e.document.emit('pointermove',e.event({clientX:px,clientY:py}));e.tick(500);
    const third=e.center(node);assert(Math.hypot(third.x-second.x,third.y-second.y)>40);
    e.document.emit('pointermove',e.event({clientX:third.x,clientY:third.y}));
    assert(e.document.body.children.some(n=>n.className.startsWith('funny-burst ')));e.tick(300);assert(!e.visitors().includes(node));
});
check('nearby visitors repel after emerging instead of converging through each other', () => {
    const e=environment({trigger:'manual',mode:'selected',characters:['ghost']});
    for(let i=0;i<6;i++){e.click();e.tick(16);}
    e.tick(2000);
    for(let step=0;step<20;step++) {
        e.tick(100);const points=e.visitors().map(e.center);
        for(let i=0;i<points.length;i++) for(let j=i+1;j<points.length;j++) {
            assert(Math.hypot(points[i].x-points[j].x,points[i].y-points[j].y)>=76,'visitors overlap');
        }
    }
    e.tick(200000,250);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);
});
check('returning to a visible focused tab restarts the full initial interval, even one second before a due appearance',()=>{
    for(const frequency of ['normal','frequent']) for(const hidden of [false,true]) {
        const e=environment({frequency,sound:'no'},{weather:'clouds'}),min=frequency==='frequent'?10000:60000,max=frequency==='frequent'?24000:120000;
        e.tick([...e.timers.values()][0].at-1000);
        if(hidden) {e.document.visibilityState='hidden';e.document.emit('visibilitychange');} else {e.document.focused=false;e.window.emit('blur');}
        e.tick(60000);assert.equal(e.timers.size,0);assert.equal(e.visitors().length,0);
        e.document.visibilityState='visible';e.document.focused=false;e.document.emit('visibilitychange');assert.equal(e.timers.size,0,'visibility alone is not focus');
        e.document.focused=true;e.window.emit('focus');
        const delay=[...e.timers.values()][0].at-e.now();assert(delay>=min && delay<=max);
        e.tick(min-100);assert.equal(e.visitors().length,0);assert.equal(e.weatherTriggers.length,0);
        e.tick(delay-(min-100)+20);assert(e.visitors().length>0);assert.deepEqual(e.weatherTriggers,['random']);
        e.document.focused=false;e.window.emit('blur');assert.equal(e.visitors().length,0);
        e.document.focused=true;e.window.emit('focus');const next=[...e.timers.values()][0].at-e.now();assert(next>=min && next<=max);
    }
});
check('background and unfocused tabs stop effects and close sound without replay', () => {
    const e=environment();e.click();assert(e.sounds.length>0);
    e.document.focused=false;e.window.emit('blur');assert.equal(e.visitors().length,0);assert.equal(e.audio[0].state,'closed');
    const count=e.sounds.length;e.tick(900000);assert.equal(e.sounds.length,count);assert.equal(e.timers.size,0);
    e.document.focused=true;e.window.emit('focus');assert.equal(e.visitors().length,0);
    e.document.visibilityState='hidden';e.document.emit('visibilitychange');e.click();assert.equal(e.visitors().length,0);assert.equal(e.sounds.length,count);
});
check('counter refreshes respect focused idle time during typing, tab switches and background loading',()=>{
    for(const trigger of ['notification','both']) for(const [frequency,min] of [['normal',60000],['frequent',10000]]) {
        const e=environment({trigger,frequency,mode:'selected',characters:['ghost']},{scene:true,realWeather:true,random:()=>0.5});
        let cnt=5;
        const update=()=>assert.equal(e.window.render_notificationsCnt({id:'nCntLink',cnt:++cnt,notifyTime:cnt*1000}),cnt);
        const quiet=()=>{assert.equal(e.visitors().length,0);assert(!e.window.funnyWeather.visible());assert.equal(e.sounds.length,0);};
        update();quiet();
        for(const type of ['focusin','keydown','beforeinput','input','keyup','compositionstart','compositionupdate','compositionend','paste','cut','drop','focusout','pointermove','wheel','scroll','touchmove']) {
            e.tick(min-1,min);e.document.emit(type,e.event());update();quiet();
        }
        e.document.focused=false;e.window.emit('blur');e.document.visibilityState='hidden';e.document.emit('visibilitychange');
        e.tick(3600000,3600000);update();quiet();
        e.document.visibilityState='visible';e.document.emit('visibilitychange');update();quiet();
        e.document.focused=true;e.window.emit('focus');update();quiet();
        e.tick(min-1,min);update();quiet();
        e.tick(1);e.window.render_notificationsCnt({id:'nCntLink',cnt,notifyTime:cnt*1000});quiet();
        update();assert.equal(e.visitors().length,1);assert(e.window.funnyWeather.visible());assert.equal(e.sounds.length,0);
        assert.equal(e.window.originalCalls,cnt-5+1);
    }
});
check('an embedded editor can retain focus on tab activation without starting either idle timer',()=>{
    for(const mode of ['selected','off']) {
        const e=environment({mode,trigger:'both',characters:['ghost']},{scene:true,realWeather:true,random:()=>0.5});
        e.window.emit('blur');e.document.activeElement={tagName:'IFRAME'};
        e.window.emit('focus');assert(e.document.hasFocus());assert.equal(e.timers.size,0);
        idleNotification(e);assert.equal(e.visitors().length,0);assert(!e.window.funnyWeather.visible());
        e.document.activeElement=e.document.body;e.window.emit('focus');
        e.tick(89999,89999);assert(!e.window.funnyWeather.visible());assert.equal(e.visitors().length,0);
        e.tick(1);assert(e.window.funnyWeather.visible());assert.equal(e.visitors().length,mode==='off'?0:1);
    }
});
check('untouched list autofocus permits idle scenes, but explicit input stops both controllers until blur',()=>{
    for (const mode of ['selected','off']) for (const type of ['pointerdown','keydown','beforeinput','input','compositionstart','paste','cut','drop']) {
        const field={tagName:'INPUT',matches:selector=>selector.includes('input:read-write')};
        const e=environment({mode,trigger:'both',characters:['ghost','elf']},{focus:field,scene:true,realWeather:true,random:()=>0.5});
        e.document.emit('focusin',{target:field});
        e.tick(90000,90000);assert(e.window.funnyWeather.visible());assert.equal(e.visitors().length,mode==='off'?0:1);
        e.document.emit(type,e.event({target:field,key:'a'}));
        assert(e.window.funnyScene.paused());assert.equal(e.timers.size,0);assert.equal(e.visitors().length,0);
        e.window.emit('blur');e.window.emit('focus');e.tick(300000,300000);idleNotification(e);
        assert.equal(e.visitors().length,0);assert(!e.window.funnyWeather.visible());
        e.document.activeElement=e.document.body;e.document.emit('focusout',{target:field});
        e.tick(89999,89999);assert(!e.window.funnyWeather.visible());
        e.tick(1);assert(e.window.funnyWeather.visible());
    }
});
check('Tab into a filter, ordinary editors and forced scanner focus all protect writing',()=>{
    for(const kind of ['tab','editor','scanner']) {
        const e=environment({trigger:'both'},{scene:true});
        if(kind==='tab')e.document.emit('keydown',{target:e.document.body,key:'Tab'});
        const field={tagName:'INPUT',matches(selector){
            if(kind==='editor' && selector.includes('.listFilter'))return false;
            if(kind==='scanner' && selector.includes(':not([data-focus="forceFocus"])'))return false;
            return selector.includes('input:read-write');
        }};
        e.document.activeElement=field;e.document.emit('focusin',{target:field});
        e.tick(180000,180000);idleNotification(e);
        assert(e.window.funnyScene.paused());assert.equal(e.visitors().length,0);assert.equal(e.timers.size,0);
    }
});
check('v2 inserts a single non-blocking menu beside the bell and preserves pause and resume',()=>{
    const header=[],bell={parentNode:{insertBefore(node,before){assert.equal(before,bell);header.push(node);}}};
    const e=environment({mode:'selected',characters:['cat']},{scene:true,bell});
    e.click();e.click();assert.equal(header.length,1);
    const menu=header[0],actions=menu.children[1];
    assert(!e.document.body.children.includes(menu));assert.equal(actions.className,'funny-actions');
    menu.open=true;e.document.emit('pointerdown',e.event());assert(!menu.open);
    menu.open=true;actions.children[1].emit('click');e.click();assert.equal(e.visitors().length,0);
    assert(menu.className.includes('funny-paused'));assert(!menu.open);
    actions.children[2].emit('click');assert(!menu.className.includes('funny-paused'));
    e.click();assert.equal(e.visitors().length,1);assert.equal(header.length,1);
});
check('v2 pickers, dialogs, Aida and dragging release both controllers only after a fresh wait',()=>{
    for(const kind of ['.v2-dropdown.open','.select2-container--open','dialog[open]','.datepick-popup','#v2-combo-options','dragstart','pointermove','aida']) {
        const shell={},e=environment({trigger:'both',mode:'selected',characters:['elf','cat']},{v2:shell,scene:true,realWeather:true,random:()=>.5});
        e.click();e.tick(40);assert(e.window.funnyWeather.visible());assert(e.visitors().length);
        if(kind==='dragstart'||kind==='pointermove')e.document.emit(kind,e.event({buttons:1}));
        else if(kind==='aida'){
            shell.app.classList.add('v2-panel-open');shell.app.emit('transitionend',{target:shell.panel});
            shell.panel.emit('pointerenter');
        } else {
            if(['.datepick-popup','#v2-combo-options'].includes(kind))shell.picker=kind;else shell.popup=kind;
            e.document.emit('click');
        }
        e.tick(50);assert(e.window.funnyScene.paused(),kind);assert(!e.window.funnyWeather.visible());assert.equal(e.visitors().length,0);
        e.tick(150000,150000);idleNotification(e);assert.equal(e.visitors().length,0);assert(!e.window.funnyWeather.visible());
        shell.picker=shell.popup=null;e.document.emit('dragend');shell.panel.emit('pointerleave');e.tick(16);
        assert(!e.window.funnyScene.paused());e.tick(89999,89999);assert.equal(e.visitors().length,0);
        e.tick(1);assert(e.window.funnyWeather.visible());assert(e.visitors().length);
    }
});
check('v2 controls use a forecast snapshot, a timed pause, tab mute and temporary gentle strength',()=>{
    const shell={},storage=new Map(),settings={mode:'selected',characters:['cat','elf'],scoreKey:'profile',forecast:{expires:Infinity,icon:'rain',temperature:8.7},labels:{rain:'Rain',forecast:'Forecast',minute:'min'}};
    const e=environment(settings,{v2:shell,scene:true,realWeather:true,storage,random:()=>.5});
    e.click();e.tick(1800);const [summary,menu]=shell.menu.children;
    assert(summary.title.includes('Forecast - Rain · 9 °C'));
    const [pause,,resume,mute,gentle]=menu.children;
    mute.emit('click');assert.equal(mute.attrs['aria-pressed'],'true');
    assert(!e.window.funnyScene.cue(0,200,()=>{},'wind'));assert(!e.window.funnyScene.cue(1,200,()=>{},'elf'));
    gentle.emit('click');assert(e.visitors().every(n=>n.className.includes('funny-gentle')));
    pause.emit('click');assert(summary.title.includes('15 min'));
    e.tick(61100,1000);assert(summary.title.includes('14 min'));assert(e.window.funnyScene.paused());
    resume.emit('click');e.click();e.tick(1800);assert.equal(e.visitors().length,1);
    const next=environment(settings,{scene:true,v2:{},storage});
    assert(!next.window.funnyScene.gentle());assert(!next.window.funnyScene.cue(1,200,()=>{},'elf'));
    const other=environment(settings,{scene:true,v2:{}});
    assert(other.window.funnyScene.cue(1,200,()=>{},'elf'));
});
check('v2 first catch shows the score beside the bell, keeps the record in the menu and clears both on blur',()=>{
    const shell={},e=environment({mode:'selected',characters:['cat'],labels:{caught:'Hit',escaped:'Out',best:'Best'}},{scene:true,v2:shell});
    e.click();e.tick(1000);
    const [summary,menu]=shell.menu.children;
    assert.equal(summary.children.length,1);
    const {x,y}=e.center(e.visitors()[0]);e.document.emit('pointermove',e.event({clientX:x,clientY:y}));
    assert.equal(summary.children[1].children[0].textContent,'1');assert.equal(menu.children.at(-1).textContent,'Best: 1');
    assert(!e.document.body.children.some(n=>n.className==='funny-stats'));
    shell.menu.open=true;e.document.emit('toggle');e.tick(16);assert.equal(e.visitors().length,0);
    menu.children[0].emit('click');e.document.emit('toggle');e.tick(16);
    assert.equal(summary.children[1].children[0].textContent,'1');
    e.window.emit('blur');assert.equal(summary.children.length,1);assert.equal(menu.children.length,5);
});
check('v2 stage keeps portals beneath the bar, spiders tethered to it and effects outside navigation',()=>{
    const shell={},e=environment({mode:'selected',characters:['spiders']},{scene:true,v2:shell,realWeather:true});
    const stage=e.window.funnyScene.stage();
    assert.equal(stage.style.clipPath,'inset(54px 0px 0px 240px)');
    e.click({clientX:40,target:shell.side});assert.equal(e.visitors().length,0);assert(!e.window.funnyWeather.visible());
    e.click();e.tick(300);
    const thread=stage.children.find(n=>n.className==='funny-spider-line');
    assert.equal(thread.style.top,'54px');assert(e.center(e.visitors()[0]).y>186);
    shell.app.classList.add('v2-panel-open');shell.app.emit('transitionend',{target:shell.panel});
    assert.equal(stage.style.clipPath,'inset(54px 345px 0px 240px)');
    e.tick(2000);assert(e.center(e.visitors()[0]).x<=640);assert(!stage.children.includes(thread));
});
check('v2 cats peek, ghosts pass behind the sidebar and nearby visitors jump on collapse',()=>{
    for(const character of ['cat','ghost','elf']) {
        const shell={},e=environment({mode:'selected',characters:[character]},{scene:true,v2:shell,random:()=>.5});
        e.click();e.tick(800);
        const actor=e.visitors()[0];
        assert(e.center(actor).x<370);
        if(character==='elf'){
            shell.side.rect.right=shell.header.rect.left=0;
            shell.app.emit('transitionend',{target:shell.side});
            assert.equal(actor.attrs['data-reaction'],'jump');
        } else {
            e.tick(3700);
            assert.equal(actor.attrs['data-panel'],character==='cat'?'cat':'pass');
            assert(e.center(actor).x<240);
            e.tick(2000);assert.equal(actor.attrs['data-panel'],'');assert(e.center(actor).x>=240);
        }
        assert.equal(e.visitors().length,1);
    }
});
check('v2 Aida invites a single existing visitor, but actual panel focus has priority',()=>{
    const shell={},e=environment({mode:'selected',characters:['elf']},{scene:true,v2:shell,random:()=>.5});
    e.click({clientX:900});e.tick(1000);
    shell.app.classList.add('v2-panel-open');shell.app.emit('transitionend',{target:shell.panel});
    e.tick(1100);assert.equal(e.visitors().length,1);assert.equal(e.visitors()[0].attrs['data-panel'],'aida');
    const field=new e.Element();shell.panel.appendChild(field);e.document.activeElement=field;
    e.document.emit('focusin',{target:field});e.tick(16);
    assert(e.window.funnyScene.paused());assert.equal(e.visitors().length,0);
});
check('a focused editor blocks visitors and standalone weather until a full idle interval after focusout',()=>{
    for(const mode of ['selected','off']) {
        const e=environment({mode,trigger:'both',characters:['ghost','cat','elf']},{scene:true,realWeather:true,random:()=>0.5});
        e.tick(90000,90000);assert(e.window.funnyWeather.visible());
        const quiet=()=>{
            assert.equal(e.visitors().length,0);assert(!e.window.funnyWeather.visible());
            assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
        };
        for(const field of [{tagName:'TEXTAREA'},{isContentEditable:true}]) {
            e.document.activeElement=field;e.document.emit('focusin',{target:field});quiet();
            e.tick(300000,300000);e.click();quiet();
            e.window.emit('blur');e.window.emit('focus');idleNotification(e);quiet();
            e.document.activeElement=e.document.body;e.document.emit('focusout',{target:field});
        }
        e.tick(89999,89999);assert(!e.window.funnyWeather.visible());assert.equal(e.visitors().length,0);
        e.tick(1);assert(e.window.funnyWeather.visible());assert.equal(e.visitors().length,mode==='off'?0:1);
    }
});
check('notifications in a focused field are consumed and leaving it restarts the threshold',()=>{
    for(const [frequency,min] of [['normal',60000],['frequent',10000]]) {
        const e=environment({frequency,trigger:'notification',mode:'selected',characters:['cat']},{scene:true,realWeather:true});
        e.document.activeElement=e.block;e.block.tagName='TEXTAREA';e.document.emit('focusin',{target:e.block});
        idleNotification(e);assert.equal(e.visitors().length,0);assert(!e.window.funnyWeather.visible());
        e.document.activeElement=e.document.body;e.document.emit('focusout',{target:e.block});
        e.tick(min-1,min);e.window.render_notificationsCnt({id:'nCntLink',cnt:7});assert.equal(e.visitors().length,0);
        e.tick(1);e.window.render_notificationsCnt({id:'nCntLink',cnt:7});assert.equal(e.visitors().length,0);
        e.window.render_notificationsCnt({id:'nCntLink',cnt:8});assert.equal(e.visitors().length,1);assert(e.window.funnyWeather.visible());
    }
});
check('editor focus and a timed menu pause can end in either order without resuming early',()=>{
    for(const editorFirst of [true,false]) {
        const e=environment({mode:'selected',characters:['ghost']},{scene:true,random:()=>0.5});
        e.click();e.tick(800);
        const controls=e.document.body.children.find(n=>n.className==='funny-controls');
        controls.children[1].emit('click');
        e.document.activeElement={tagName:'TEXTAREA'};e.document.emit('focusin');
        const leave=()=>{e.document.activeElement=e.document.body;e.document.emit('focusout');};
        if(editorFirst)leave();else e.tick(900000,900000);
        assert(e.window.funnyScene.paused());assert.equal(e.visitors().length,0);
        if(editorFirst)e.tick(900000,900000);else leave();
        assert(!e.window.funnyScene.paused());e.tick(89999,89999);assert.equal(e.visitors().length,0);
        e.tick(1);assert.equal(e.visitors().length,1);
    }
});
check('editing interrupts an automatic group including pending visitors and starts a fresh interval',()=>{
    for(const type of ['focusin','keydown','beforeinput','input','compositionstart']) {
        const e=environment({trigger:'both',mode:'selected',characters:['ghost','cat','elf']},{realWeather:true,random:()=>0.5});
        e.tick(90000,90000);assert.equal(e.visitors().length,1);assert(e.window.funnyWeather.visible());
        e.block.interactive=true;e.document.emit(type,{target:e.block});
        e.tick(2000);assert.equal(e.visitors().length,0);assert(!e.window.funnyWeather.visible());
        e.tick(87999,87999);assert.equal(e.visitors().length,0);
        e.tick(1);assert.equal(e.visitors().length,1);
    }
});
check('notifications are silent including burst and ignore background changes', () => {
    const e=environment({mode:'selected',characters:['ghost'],trigger:'notification'});e.document.emit('pointerdown',e.event());
    assert.equal(idleNotification(e),6);assert.equal(e.visitors().length,1);assert.equal(e.sounds.length,0);
    e.tick(2000);const victim=e.visitors()[0],p=e.center(victim);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));
    assert(e.document.body.children.some(n=>n.className.startsWith('funny-burst ')));assert.equal(e.sounds.length,0);e.tick(50000);
    e.document.focused=false;e.window.emit('blur');e.window.render_notificationsCnt({id:'nCntLink',cnt:7,notifyTime:2000});
    e.document.focused=true;e.window.emit('focus');e.window.render_notificationsCnt({id:'nCntLink',cnt:7,notifyTime:2000});assert.equal(e.visitors().length,0);
    idleNotification(e,7,3000);assert.equal(e.visitors().length,1);
});
check('links, controls, text and disabled effects do not summon visitors', () => {
    const e=environment({trigger:'notification'});e.blank.interactive=true;e.click();assert.equal(e.visitors().length,0);
    e.blank.interactive=false;e.blank.childNodes=[{nodeType:3,textContent:'Business text'}];e.click();assert.equal(e.visitors().length,0);
    const off=environment({mode:'off'});off.click();assert.equal(off.visitors().length,0);
    const reduced=environment({}, {reduced:true});reduced.click();reduced.tick(100000);assert.equal(reduced.visitors().length,0);
});
check('touch double tap summons, scrolling and synthetic double-click do not duplicate', () => {
    const e=environment({mode:'selected',characters:['ghost'],trigger:'notification'}, {coarse:true});e.touch(500,400);e.tick(100);e.touch(500,400);const first=e.visitors().length;assert.equal(first,1);
    e.document.emit('dblclick',e.event());assert.equal(e.visitors().length,first);e.tick(2000);const n=e.visitors().length;
    const p=e.center(e.visitors()[0]);e.touch(p.x,p.y);e.tick(300);assert(e.visitors().length<n);
    e.document.emit('pointerdown',e.event({pointerType:'touch'}));e.document.emit('pointercancel');e.touch(500,700);assert(e.visitors().length<n);
});
check('touches on controls, scroll gestures and long presses do not summon characters or weather',()=>{
    for(const gesture of ['control','scroll','hold']) {
        const e=environment({trigger:'manual'},{coarse:true,weather:'snow clouds'});
        e.blank.interactive=gesture==='control';
        for(let i=0;i<2;i++) {
            e.document.emit('pointerdown',e.event({pointerType:'touch'}));e.tick(gesture==='hold'?500:50);
            e.document.emit('pointerup',e.event({pointerType:'touch',clientY:gesture==='scroll'?480:400}));e.tick(50);
        }
        assert.equal(e.visitors().length,0,gesture);assert.equal(e.weatherTriggers.length,0,gesture);
    }
});
check('every character has a sprite and a distinct, short sound signature', () => {
    const signatures = new Set();
    const characters=['ghost','ghostgirl','ghostplay','casper','zombie','sleigh','elf','snowmaiden','deer','pumpkin','vampire','bat','spiderweb','spiders','cat','blackcat','witch','muncher','wolf','imp','snowman','martenitsa','stork','bunny','chick','butterfly','firefly','fly','mosquito','polarbear','penguin','mouse','snail','squirrel','robin','frog','hedgehog'];
    const sprites=fs.readFileSync(require('node:path').join(__dirname,'../img/characters.svg'),'utf8');
    for(const character of characters) {
        const e=environment({mode:'selected',characters:[character],trigger:'notification'});e.click();assert(e.visitors()[0].className.includes('funny-'+character));
        assert(sprites.includes(`id="${character}"`));
        signatures.add(JSON.stringify(e.sounds));assert(e.sounds.every(s=>s.time<1));
    }
    assert.equal(signatures.size,characters.length);
});
check('season boundaries, moving Orthodox Easter and manual choices outside the season', () => {
    const halloween=['hedgehog','squirrel','ghost','ghostgirl','ghostplay','casper','zombie','pumpkin','vampire','bat','spiderweb','spiders','blackcat','witch','muncher','imp'];
    const christmas=['sleigh','elf','snowmaiden','deer','snowman','present','spiders'], winter=['snowman','casper','spiders'];
    const march=['martenitsa','stork','spiders'], easter=['bunny','chick','butterfly','spiders'], spring=['stork','butterfly','chick','spiders'];
    const summer=['butterfly','firefly','mosquito','spiders'], normal=['ghost','ghostgirl','ghostplay','casper','cat','muncher','wolf','spiders','imp','squirrel','hedgehog'];
    for(const [date,pool] of [['2026-10-14',normal],['2026-10-15',halloween],['2026-11-02',halloween],['2026-11-03',normal],
        ['2026-12-01',christmas],['2027-01-07',christmas],['2027-01-08',winter],['2026-02-28',winter],
        ['2026-03-01',march],['2026-03-28',march],['2026-03-29',easter],['2026-04-19',easter],['2026-04-20',spring],
        ['2027-04-17',spring],['2027-04-18',easter],['2027-05-09',easter],['2027-05-10',spring],['2026-06-01',summer],['2026-08-31',summer],['2026-09-01',normal]]) {
        const e=environment({trigger:'notification'},{date:date+'T12:00:00'}), seen=new Set();
        if(!pool.includes('wolf')) pool.push('wolf');
        if(!pool.includes('mouse')) pool.push('mouse');
        for(const guest of ['imp','muncher'])if(!pool.includes(guest))pool.push(guest);
        for(let i=0;i<40;i++) {
            e.document.emit('keydown',{key:'Escape'});e.click();e.tick(2000);
            const group=e.visitors().map(v=>v.className.split(' ')[1].replace('funny-',''));
            assert.equal(new Set(group).size,group.length);
            group.forEach(c=>{assert(pool.includes(c),date+': '+c);seen.add(c);});
        }
        // Rare year-round guests need not appear in every finite seasonal sample.
        pool.filter(name=>!['wolf','spiders','mouse','present'].includes(name) && !(['squirrel','hedgehog'].includes(name) && pool===halloween) && (pool===halloween || !['imp','muncher'].includes(name))).forEach(name=>assert(seen.has(name),date+': '+name));
    }
    const manual=environment({mode:'selected',characters:['sleigh'],trigger:'notification'},{date:'2026-07-01T12:00:00'});
    manual.click();assert(manual.visitors()[0].className.includes('funny-sleigh'));
});
check('muncher restores eaten elements on input, capture, loss of focus and its hard deadline',()=>{
    for(const exit of ['click','key','scroll','catch','blur','hidden','escape','timeout']) {
        const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'},{meals:true});
        e.block.className='original';e.click();e.tick(660);
        const p=e.center(e.visitors()[0]);
        e.block.rect={left:p.x-10,right:p.x+10,top:p.y-10,bottom:p.y+10,width:20,height:20};
        e.tick(50);assert(e.block.className.includes('funny-eaten'),exit);
        if(exit==='click') e.document.emit('pointerdown',e.event({clientX:0,clientY:0}));
        if(exit==='key') e.document.emit('keydown',{key:'a'});
        if(exit==='scroll') e.document.emit('scroll');
        if(exit==='catch') e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));
        if(exit==='blur') {e.document.focused=false;e.window.emit('blur');}
        if(exit==='hidden') {e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(exit==='escape') e.document.emit('keydown',{key:'Escape'});
        e.tick(exit==='timeout'?80000:2000,exit==='timeout'?80000:16);
        e.tick(1500);
        assert.equal(e.block.className,'original',exit);assert.equal(e.block.isConnected,true);
        e.tick(80000,80000);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);
    }
});
check('muncher leaves the focused control and its container visible',()=>{
    for(const parent of [false,true]) {
        const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'},{meals:true});
        e.document.activeElement=parent?e.blank:e.block;
        if(parent) e.block.appendChild(e.blank);
        e.click();e.tick(5000);assert(!e.block.className.includes('funny-eaten'));
    }
});
/** Nested meals keep parents closer than siblings, reproducing premature container bites. */
function nestedMeals(e) {
    e.click();e.tick(650);
    const p=e.center(e.visitors()[0]), nodes=[];
    function meal(x,width=20) {
        const node=e.document.createElement('div');node.isConnected=true;node.tagName='DIV';
        node.rect={left:p.x+x-width/2,right:p.x+x+width/2,top:p.y-20,bottom:p.y+20,width,height:40};
        nodes.push(node);return node;
    }
    const outer=meal(2,240), group=meal(1,180), first=meal(0), second=meal(60), third=meal(85), uncle=meal(110), other=meal(145,70), otherInner=meal(140);
    e.document.body.appendChild(outer);outer.appendChild(group);outer.appendChild(uncle);
    e.document.body.appendChild(other);other.appendChild(otherInner);
    group.appendChild(first);group.appendChild(second);group.appendChild(third);
    e.document.body.querySelectorAll=()=>nodes;
    return {outer,group,first,second,third,uncle,other,otherInner,nodes};
}
check('muncher finishes inner content across the page before any emptied container',()=>{
    const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'}),tree=nestedMeals(e),order=[];
    for(let i=0;i<500;i++) {
        e.tick(40);
        for(const node of tree.nodes) if(node.className.includes('funny-eaten') && !order.includes(node)) order.push(node);
        if(order.length===tree.nodes.length) break;
    }
    assert.deepEqual(order,[tree.first,tree.second,tree.third,tree.uncle,tree.otherInner,tree.other,tree.group,tree.outer]);
    e.document.emit('keydown',{key:'Escape'});e.tick(1500);
    assert(tree.nodes.every(node=>!node.className.includes('funny-eaten') && !node.className.includes('funny-restoring')));
});
check('a closer container is skipped when it still has visible inner content',()=>{
    const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'}),tree=nestedMeals(e);
    tree.first.rect.left+=25;tree.first.rect.right+=25;
    e.tick(500);
    assert(tree.first.className.includes('funny-eaten'));
    assert(!tree.group.className.includes('funny-eaten'));assert(!tree.outer.className.includes('funny-eaten'));
});
check('inner content inserted while approaching a container is eaten before the container',()=>{
    const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'});
    e.click();e.tick(650);const p=e.center(e.visitors()[0]);
    const container=e.block,child=e.document.createElement('span');child.isConnected=true;
    container.rect={left:p.x+80,right:p.x+120,top:p.y-20,bottom:p.y+20,width:40,height:40};
    child.rect={left:p.x+100,right:p.x+120,top:p.y-10,bottom:p.y+10,width:20,height:20};
    e.document.body.querySelectorAll=()=>[container];e.tick(16);
    container.appendChild(child);e.document.body.querySelectorAll=()=>[container,child];
    let first=null;
    for(let i=0;i<200 && !first;i++){e.tick(16);first=[container,child].find(n=>n.className.includes('funny-eaten'));}
    assert.equal(first,child);
});
check('unfinished protected or unreachable siblings never disappear inside a parent bite',()=>{
    for(const blocked of ['pointer','focus','restoring']) {
        const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'}),tree=nestedMeals(e);
        e.tick(50);assert(tree.first.className.includes('funny-eaten'));
        if(blocked==='pointer') tree.second.rect={left:490,right:510,top:390,bottom:410,width:20,height:20};
        if(blocked==='focus') e.document.activeElement=tree.second;
        if(blocked==='restoring') tree.second.classList.add('funny-restoring');
        e.tick(7000);
        assert(!tree.second.className.includes('funny-eaten'),blocked);
        assert(!tree.group.className.includes('funny-eaten'),blocked);
        assert(!tree.outer.className.includes('funny-eaten'),blocked);
    }
});
check('hidden and removed content is skipped without blocking container cleanup',()=>{
    for(const absent of ['hidden','removed','transparent','visibility']) {
        const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'}),tree=nestedMeals(e);
        e.tick(50);assert(tree.first.className.includes('funny-eaten'));
        if(absent==='hidden') tree.second.rect={left:0,right:0,top:0,bottom:0,width:0,height:0};
        if(absent==='removed') {tree.second.remove();tree.second.isConnected=false;tree.nodes.splice(tree.nodes.indexOf(tree.second),1);}
        if(absent==='transparent') tree.second.computedStyle={opacity:'0'};
        if(absent==='visibility') tree.second.computedStyle={visibility:'hidden'};
        let completed=false;
        for(let i=0;i<400;i++){e.tick(40);if(tree.group.className.includes('funny-eaten')){completed=true;break;}}
        assert(completed,absent);assert(tree.third.className.includes('funny-eaten'));
    }
});
check('collapsed details keep their unpainted contents out of the meal order',()=>{
    const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'}),tree=nestedMeals(e);
    tree.group.tagName='DETAILS';tree.group.open=false;tree.first.tagName='SUMMARY';
    let completed=false;
    for(let i=0;i<400;i++) {
        e.tick(40);
        assert(!tree.second.className.includes('funny-eaten'));assert(!tree.third.className.includes('funny-eaten'));
        if(tree.group.className.includes('funny-eaten')){completed=true;break;}
    }
    assert(completed);assert(tree.first.className.includes('funny-eaten'));
});
check('teeth and crumbs stay at the mouth bite position and fade or clear with restoration',()=>{
    for(const stop of ['escape','blur','print']) {
        const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'},{meals:true});
        e.click();e.tick(650);const p=e.center(e.visitors()[0]);
        e.block.rect={left:p.x-10,right:p.x+10,top:p.y-10,bottom:p.y+10,width:20,height:20};
        e.tick(50);
        const mark=e.document.body.children.find(n=>n.className==='funny-meal-mark');
        assert(mark);assert.equal(mark.attrs['aria-hidden'],'true');
        assert(Math.abs(parseFloat(mark.style.left)-p.x)<1);assert.equal(mark.style.top,(p.y+6)+'px');
        const left=mark.style.left,top=mark.style.top;e.tick(500);
        assert.equal(mark.style.left,left);assert.equal(mark.style.top,top);
        if(stop==='escape') {
            e.document.emit('keydown',{key:'Escape'});
            assert(mark.className.includes('funny-meal-mark-restoring'));e.tick(1000);
            assert(e.document.body.children.includes(mark));e.tick(500);
        } else if(stop==='blur') {e.document.focused=false;e.window.emit('blur');}
        else e.window.emit('beforeprint');
        assert(!e.document.body.children.includes(mark));
    }
});
check('each bite has a bounded random number of teeth and stationary crumbs',()=>{
    const teeth=new Set(),crumbs=new Set();
    for(let seed=1;seed<=20;seed++) {
        const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'},{meals:true,seed});
        e.click();e.tick(650);const p=e.center(e.visitors()[0]);
        e.block.rect={left:p.x-10,right:p.x+10,top:p.y-10,bottom:p.y+10,width:20,height:20};e.tick(50);
        const mark=e.document.body.children.find(n=>n.className==='funny-meal-mark');assert(mark);
        const toothCount=parseFloat(mark.style['--funny-teeth-width'])/8;
        assert(toothCount>=2 && toothCount<=5);assert(mark.children.length>=1 && mark.children.length<=6);
        teeth.add(toothCount);crumbs.add(mark.children.length);
        const positions=mark.children.map(n=>n.style.transform);e.tick(500);
        assert.deepEqual(mark.children.map(n=>n.style.transform),positions);
    }
    assert(teeth.size>1);assert(crumbs.size>1);
});
check('muncher gradually walks and chews faster near departure without extending its deadline',()=>{
    const distances=[],durations=[];
    for(const elapsed of [1000,70000,76000]) {
        const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'});
        e.click();e.tick(650);const v=e.visitors()[0],p=e.center(v);
        // Keep food ahead and away from the stationary pointer throughout the comparison.
        e.block.isConnected=true;e.block.rect={left:p.x+90,right:p.x+110,top:p.y-10,bottom:p.y+10,width:20,height:20};
        e.document.body.querySelectorAll=()=>[e.block];
        e.tick(elapsed-650,elapsed-650);
        const before=e.center(v);e.tick(100);const after=e.center(v);
        distances.push(Math.hypot(after.x-before.x,after.y-before.y));
        e.block.rect={left:after.x-10,right:after.x+10,top:after.y-10,bottom:after.y+10,width:20,height:20};
        e.tick(16);assert(e.block.className.includes('funny-eaten'));
        durations.push(parseFloat(v.style['--funny-chomp-duration']));
        e.tick(80000,80000);assert.equal(e.visitors().length,0);
    }
    assert(distances[1]>distances[0] && distances[2]>distances[1]);
    assert(durations[1]<durations[0] && durations[2]<durations[1]);
    assert(durations[2]>=.1,'the final bite remains readable');
});
check('muncher can stay beyond 40 seconds, ends by 80 and restores gently only while active',()=>{
    const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'});
    e.click();e.tick(41000);assert.equal(e.visitors().length,1);
    e.tick(39000,39000);assert.equal(e.visitors().length,0);
    for(const stop of ['finish','blur']) {
        const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'},{meals:true});
        e.block.className='original';e.click();e.tick(650);const p=e.center(e.visitors()[0]);
        e.block.rect={left:p.x-10,right:p.x+10,top:p.y-10,bottom:p.y+10,width:20,height:20};
        e.tick(50);assert(e.block.className.includes('funny-eaten'));
        e.document.emit('keydown',{key:'Escape'});assert(!e.block.className.includes('funny-eaten'));assert(e.block.className.includes('funny-restoring'));
        e.tick(1000);assert(e.block.className.includes('funny-restoring'));
        if(stop==='blur'){e.document.focused=false;e.window.emit('blur');}else e.tick(500);
        assert.equal(e.block.className,'original');assert.equal(e.timers.size,0);
    }
});
check('muncher eating and finishing sounds respect silent notifications',()=>{
    for(const notification of [false,true]) {
        const e=environment({mode:'selected',characters:['muncher'],trigger:'notification'},{meals:true});
        e.document.emit('pointerdown',e.event());
        if(notification) idleNotification(e); else e.click();
        const initial=e.sounds.length;e.tick(650);const p=e.center(e.visitors()[0]);
        e.block.rect={left:p.x-10,right:p.x+10,top:p.y-10,bottom:p.y+10,width:20,height:20};
        e.tick(50);assert(e.block.className.includes('funny-eaten'));e.tick(700);
        assert.equal(e.visitors()[0].attrs['data-munching'],'true','the bite remains visible before moving on');
        assert.equal(e.sounds.length-initial,notification?0:3);
        e.tick(600);
        assert.equal(e.sounds.length-initial,notification?0:5);
    }
});
check('a chased muncher leaves the edge instead of staying clamped inside it',()=>{
    const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'},{meals:true});
    e.click();e.tick(660);
    for(let i=0;i<80 && e.visitors().length;i++) {
        const p=e.center(e.visitors()[0]);
        e.document.emit('pointermove',e.event({clientX:p.x-110,clientY:p.y+80}));
        e.tick(100);
    }
    assert.equal(e.visitors().length,0);assert(!e.block.className.includes('funny-eaten'));
});
check('muncher approaches but never eats through or collides with a stationary pointer',()=>{
    for(const behind of [false,true]) {
        const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'},{meals:true});
        e.click();e.tick(650);const v=e.visitors()[0],start=e.center(v);
        const x=behind?1000-start.x:500,y=behind?800-start.y:400;
        e.block.rect={left:x-10,right:x+10,top:y-10,bottom:y+10,width:20,height:20};
        for(let i=0;i<60;i++) {
            e.tick(100);const p=e.center(v);
            assert(Math.hypot(p.x-500,p.y-400)>=90);assert(!v.className.includes('funny-leaving'));
        }
        assert(e.visitors().includes(v));assert(!e.block.className.includes('funny-eaten'));
        const near=e.center(v);assert(Math.hypot(near.x-500,near.y-400)<Math.hypot(start.x-500,start.y-400));
        e.document.emit('pointermove',e.event({clientX:near.x,clientY:near.y}));e.tick(300);
        assert.equal(e.visitors().length,0,'a deliberate pointer hit still catches it');
    }
});
check('food crumbs start with a bite, follow movement, stay bounded and clear on Escape or blur',()=>{
    for(const strength of ['normal','gentle']) for(const stop of ['escape','blur']) {
        const e=environment({mode:'selected',characters:['muncher'],trigger:'manual',strength},{meals:true});
        const crumbs=()=>e.document.body.children.filter(n=>n.className==='funny-crumbs');
        e.click();e.tick(650);const p=e.center(e.visitors()[0]);assert.equal(crumbs().length,0);
        e.block.rect={left:p.x-10,right:p.x+10,top:p.y-10,bottom:p.y+10,width:20,height:20};
        e.tick(50);const first=crumbs()[0];assert(first);assert.equal(first.children.length,strength==='gentle'?2:4);
        const point=e.center(e.visitors()[0]);e.blank.isConnected=true;
        const x=point.x>500?point.x+120:point.x-120;
        e.blank.rect={left:x-10,right:x+10,top:point.y-10,bottom:point.y+10,width:20,height:20};
        e.document.body.querySelectorAll=()=>[e.block,e.blank];
        e.tick(1600);assert(crumbs().some(c=>c!==first),'walking after eating leaves crumbs');
        e.tick(500);assert(!crumbs().includes(first),'old crumbs expire');assert(crumbs().length<=12);
        if(stop==='escape') e.document.emit('keydown',{key:'Escape'});
        else {e.document.focused=false;e.window.emit('blur');}
        assert.equal(crumbs().length,0);assert.equal(e.raf.size,0);e.tick(3000);assert.equal(crumbs().length,0);
    }
});
check('rare glass knocks are brief, respect sound and notifications, and have a page cooldown',()=>{
    let chosen=0;
    for(let seed=1;seed<=100 && !chosen;seed++) {
        const e=environment({mode:'selected',characters:['casper'],trigger:'manual'},{seed});
        e.click();e.tick(4100);
        if(e.document.body.children.some(n=>n.className==='funny-knock')) chosen=seed;
    }
    assert(chosen,'at least one deterministic visitor knocks');
    for(const sound of ['yes','scary','no']) {
        const e=environment({mode:'selected',characters:['casper'],trigger:'manual',sound},{seed:chosen});
        e.click();const initial=e.sounds.length;e.tick(4100);const v=e.visitors()[0];
        assert.equal(v.attrs['data-reaction'],'knock');const ring=e.document.body.children.find(n=>n.className==='funny-knock');
        assert.equal(ring.children.length,2);
        const taps=e.sounds.slice(initial);
        if(sound==='no') assert.equal(taps.length,0);
        else {
            const starts=[...new Set(taps.map(t=>t.start))];
            assert.equal(starts.length,2,'two taps, each with layered glass resonances');
            assert(Math.abs(starts[1]-starts[0]-.26)<.001);
            for(const start of starts) {
                const partials=taps.filter(t=>t.start===start);
                assert(partials.some(t=>t.frequency>2000),'bright glass attack');
                assert(partials.some(t=>t.frequency<1000),'short body resonance');
                assert(partials.every(t=>t.time-start<.2),'no sustained ringing');
            }
        }
        e.tick(1050);assert(e.document.body.children.includes(ring),'ripples linger visibly');
        e.tick(450);assert(!e.document.body.children.includes(ring));
        e.document.emit('keydown',{key:'Escape'});
        for(let i=0;i<5;i++){e.click();e.tick(4100);assert(!e.document.body.children.some(n=>n.className==='funny-knock'));e.document.emit('keydown',{key:'Escape'});}
    }
    let silentKnock=false;
    for(let seed=1;seed<=100 && !silentKnock;seed++) {
        const e=environment({mode:'selected',characters:['casper'],trigger:'notification'},{seed});
        e.document.emit('pointerdown',e.event());idleNotification(e);e.tick(4100);
        silentKnock=e.document.body.children.some(n=>n.className==='funny-knock');assert.equal(e.sounds.length,0);
        if(silentKnock){e.document.focused=false;e.window.emit('blur');assert(!e.document.body.children.some(n=>n.className==='funny-knock'));assert.equal(e.raf.size,0);}
    }
    assert(silentKnock);
});
check('new characters support scarves and glasses and restore normal sprites on forecast change',()=>{
    for(const character of ['ghostgirl','ghostplay','spiders','cat','blackcat','witch','muncher','snowmaiden','wolf','imp']) for(const [weather,kind] of [['cold','scarf'],['sun','glasses']]) {
        const config={weather},e=environment({mode:'selected',characters:[character],trigger:'manual'},config);
        e.click();const v=e.visitors()[0];assert.equal(v.attrs['data-weather'],kind);
        assert(v.children.some(n=>n.firstChild.attrs.href.endsWith('#accessory-'+kind)));
        config.weather='clouds';e.tick(1100);assert.equal(v.attrs['data-weather'],'');assert.equal(v.children.length,1);
    }
});
check('scary sound is opt-in, short, silent for notifications and stops on blur', () => {
    const normal=environment({mode:'selected',characters:['ghost'],trigger:'notification'});normal.click();
    const scary=environment({mode:'selected',characters:['ghost'],trigger:'notification',sound:'scary'});scary.click();
    assert.notDeepEqual(scary.sounds,normal.sounds);assert(scary.sounds.every(s=>s.time<1));
    scary.document.focused=false;scary.window.emit('blur');assert.equal(scary.audio[0].state,'closed');
    const notification=environment({trigger:'notification',sound:'scary'});notification.document.emit('pointerdown',notification.event());
    idleNotification(notification);assert.equal(notification.sounds.length,0);
    for(const sound of ['no',false]) {const silent=environment({sound});silent.click();assert.equal(silent.audio.length,0);assert.equal(silent.sounds.length,0);}
});
check('a stalled frame never keeps visitors beyond their hard lifetime', () => {
    for(const character of ['casper','muncher']) {
        const e=environment({trigger:'notification',mode:'selected',characters:[character]});
        e.click();const elapsed=character==='muncher'?80000:180000;e.tick(elapsed,elapsed);assert.equal(e.visitors().length,0);
    }
});
check('weather outfits follow the forecast, update visitors and leave bounded trails',()=>{
    for(const [weather,kind] of [['rain clouds','umbrella'],['snow clouds','scarf'],['sun','glasses'],['fog','']]) {
        const config={weather}, e=environment({trigger:'manual',mode:'selected',characters:['casper']},config);
        e.click();const v=e.visitors()[0];assert.equal(v.attrs['data-weather'],kind);
        if(kind) assert(v.children.some(n=>n.firstChild.attrs.href.endsWith('#accessory-'+kind)));
        e.tick(2000);assert(e.traces.length>0 && e.traces.length<8);
        config.weather='';e.tick(1100);assert.equal(v.attrs['data-weather'],'');assert.equal(v.children.length,1);
    }
    const e=environment({trigger:'manual'});e.click();assert.equal(e.visitors()[0].children.length,1);
});
check('sleigh runners and deer hooves leave bounded, fading directional tracks without requiring weather',()=>{
    for(const character of ['sleigh','deer']) for(const strength of ['normal','gentle']) for(const weather of ['', 'snow clouds']) {
        const e=environment({trigger:'manual',mode:'selected',characters:[character],strength},{weather});
        const tracks=()=>e.document.body.children.filter(n=>n.className.includes('funny-'+character+'-track'));
        e.click();assert.equal(tracks().length,0,'no marks inside the portal');e.tick(2500);
        assert(tracks().length>0,character);const first=tracks()[0];
        assert.equal(first.attrs['aria-hidden'],'true');assert.equal(first.style['--funny-track-opacity'],strength==='gentle'?'0.4':'0.7');
        assert(Number.isFinite(parseFloat(first.style.left)) && Number.isFinite(parseFloat(first.style.top)));
        assert.match(first.style.transform,/^rotate\([-\d.]+rad\)$/);
        if(character==='sleigh') assert(parseFloat(first.style.width)>=14 && parseFloat(first.style.width)<=80);
        assert.equal(e.traces.length,0,'winter tracks replace generic weather footprints');
        e.tick(12100);assert(!e.document.body.children.includes(first),'each mark expires within twelve seconds');
        for(let i=0;i<10;i++) {e.click();e.tick(500);assert(tracks().length<=(strength==='gentle'?12:24));}
        e.tick(200000,250);assert.equal(tracks().length,0);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});
check('winter tracks clear on scroll, escape, resize, lost focus, hiding, print and reduced motion',()=>{
    for(const exit of ['scroll','escape','resize','blur','hidden','print','reduced','pagehide']) {
        const e=environment({trigger:'manual',mode:'selected',characters:['deer']});e.click();e.tick(2500);
        const tracks=()=>e.document.body.children.filter(n=>n.className.includes('funny-character-trail'));assert(tracks().length>0);
        if(exit==='scroll') e.document.emit('scroll');
        if(exit==='escape') e.document.emit('keydown',{key:'Escape'});
        if(exit==='resize') e.window.emit('resize');
        if(exit==='blur') {e.document.focused=false;e.window.emit('blur');}
        if(exit==='hidden') {e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(exit==='print') e.window.emit('beforeprint');
        if(exit==='reduced') {e.reduced.matches=true;e.reduced.emit('change');}
        if(exit==='pagehide') e.window.emit('pagehide');
        assert.equal(tracks().length,0,exit);
    }
});
check('all roaming characters leave their own short traces without weather and share one global cap',()=>{
    const kinds={ghost:'mist',ghostgirl:'mist',ghostplay:'mist',casper:'mist',zombie:'dust',sleigh:'runners',elf:'boots',snowmaiden:'magic',deer:'hooves',pumpkin:'seeds',bat:'echo',spiderweb:'web',cat:'paws',blackcat:'paws',wolf:'paws',imp:'paws',witch:'magic',snowman:'snow',martenitsa:'thread',stork:'feather',bunny:'paws',chick:'bird',butterfly:'pollen',firefly:'glow'};
    for(const [character,kind] of Object.entries(kinds)) {
        const e=environment({trigger:'manual',mode:'selected',characters:[character]});e.click();e.tick(2500);
        const tracks=e.document.body.children.filter(n=>n.className.includes('funny-character-trail'));
        assert(tracks.length>0,character);assert(tracks.every(n=>n.className.includes('funny-trail-'+kind) && n.attrs['aria-hidden']==='true'));
        e.tick(12100);assert(tracks.every(n=>!e.document.body.children.includes(n)),character+' trace expired');
        e.document.focused=false;e.window.emit('blur');assert(!e.document.body.children.some(n=>n.className.includes('funny-character-trail')));
    }
    for(const strength of ['normal','gentle']) {
        const e=environment({trigger:'manual',mode:'selected',characters:Object.keys(kinds),strength});
        for(let i=0;i<20;i++) {e.click();e.tick(500);assert(e.document.body.children.filter(n=>n.className.includes('funny-character-trail')).length<=(strength==='gentle'?12:24));}
        e.tick(200000,250);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});
check('a caught snowman melts once, leaves a temporary puddle and stops on focus loss',()=>{
    for(const trigger of ['manual','notification']) {
        const e=environment({trigger,mode:'selected',characters:['snowman']},{weather:'snow clouds'});
        if(trigger==='manual') e.click();else idleNotification(e);
        e.tick(800);const v=e.visitors()[0],p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));
        assert(v.className.includes('funny-melting'));assert(!e.document.body.children.some(n=>n.className.startsWith('funny-burst')));
        const puddle=e.document.body.children.find(n=>n.className==='funny-melt-puddle');assert(puddle);assert.equal(puddle.attrs['aria-hidden'],'true');
        const frozen=e.center(v);e.tick(1000);assert(e.visitors().includes(v));assert.deepEqual(e.center(v),frozen);
        e.document.emit('pointermove',e.event({clientX:p.x+1,clientY:p.y}));assert.equal(e.document.body.children.find(n=>n.className==='funny-stats').children[0].textContent,'Уцелени: 1');
        e.tick(500);assert.equal(e.visitors().length,0);assert(e.document.body.children.includes(puddle));
        e.tick(10600);assert(!e.document.body.children.includes(puddle));
        if(trigger==='notification') assert.equal(e.sounds.length,0);
        e.click();e.tick(800);const next=e.center(e.visitors()[0]);e.document.emit('pointermove',e.event({clientX:next.x,clientY:next.y}));
        e.document.focused=false;e.window.emit('blur');assert.equal(e.visitors().length,0);assert(!e.document.body.children.some(n=>n.className==='funny-melt-puddle'));assert.equal(e.timers.size,0);
    }
});
check('catch effects match the character, finish promptly and clean up on blur',()=>{
    const effects={ghost:'puff',ghostgirl:'puff',ghostplay:'puff',casper:'puff',zombie:'smoke',sleigh:'star',elf:'confetti',snowmaiden:'star',deer:'dust',pumpkin:'pumpkin',bat:'smoke',spiderweb:'web',spiders:'web',cat:'puff',blackcat:'smoke',witch:'star',muncher:'puff',martenitsa:'thread',stork:'feather',bunny:'puff',chick:'puff',butterfly:'petal',firefly:'glow'};
    for(const [character,kind] of Object.entries(effects)) {
        const e=environment({trigger:'manual',mode:'selected',characters:[character]});e.click();e.tick(800);
        const p=e.center(e.visitors()[0]);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));
        const burst=e.document.body.children.find(n=>n.className==='funny-burst funny-burst-'+kind);
        assert(burst,character);assert.equal(burst.children.length,7);e.tick(300);assert.equal(e.visitors().length,0);assert(e.document.body.children.includes(burst));
        e.tick(500);assert(!e.document.body.children.includes(burst));assert.equal(e.timers.size,0);
        e.click();e.tick(800);const next=e.center(e.visitors()[0]);e.document.emit('pointermove',e.event({clientX:next.x,clientY:next.y}));
        e.document.focused=false;e.window.emit('blur');assert(e.document.body.children.every(n=>n.className==='funny-stats'));assert.equal(e.timers.size,0);
    }
});
check('rare silent peeking is automatic only, away from the pointer and once per page',()=>{
    function findPeek(e) {
        for(let i=0;i<20000;i++) {
            e.tick(250,50);
            const peek=e.document.body.children.find(n=>n.className==='funny-peeker');if(peek) return peek;
        }
        throw new Error('No peek in deterministic fixture');
    }
    for(const exit of ['approach','touch','scroll','timeout','blur']) {
        const e=environment({frequency:'frequent',mode:'selected',characters:['casper']},{blocks:true});
        e.document.emit('pointerdown',e.event());const peek=findPeek(e);assert(e.now()>90000);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);
        const soundCount=e.sounds.length;
        if(exit==='approach') e.document.emit('pointermove',e.event({clientX:200,clientY:170}));
        if(exit==='touch') e.document.emit('pointerdown',e.event({pointerType:'touch'}));
        if(exit==='scroll') e.document.emit('scroll');
        if(exit==='blur') {e.document.focused=false;e.window.emit('blur');}
        e.tick(exit==='timeout'?5500:250);assert(!e.document.body.children.includes(peek));assert.equal(e.sounds.length,soundCount);
        e.document.focused=true;e.window.emit('focus');
        for(let i=0;i<1200;i++) {e.tick(250,50);assert(!e.document.body.children.some(n=>n.className==='funny-peeker'));}
    }
    for(const settings of [{trigger:'manual'},{frequency:'off'},{mode:'off'}]) {
        const e=environment(settings,{blocks:true});e.tick(600000,1000);assert(!e.document.body.children.some(n=>n.className==='funny-peeker'));
    }
    const near=environment({frequency:'frequent'},{blocks:true});
    near.block.rect={left:400,right:600,top:400,width:200,height:200};
    for(let i=0;i<1800;i++) {near.tick(250,50);assert(!near.document.body.children.some(n=>n.className==='funny-peeker'),'never peek close to the pointer');}
});
check('delayed group members do not restart weather after typing, scrolling or touching a control',()=>{
    let delayedGroups=0;
    for(const type of ['input','compositionstart','focusin','keydown','scroll','touchmove','pointerdown']) for(let seed=10;seed<20;seed++) {
        const e=environment({trigger:'manual',mode:'selected',characters:['ghost','casper','elf']},{seed,coarse:true,weather:'rain clouds'});
        e.click();assert.deepEqual(e.weatherTriggers,['manual']);
        e.document.emit(type,e.event({pointerType:'touch'}));e.tick(2000);
        if(e.visitors().length>1) delayedGroups++;
        assert.deepEqual(e.weatherTriggers,['manual'],'late arrivals must not restart the interrupted weather');
        e.click();e.tick(2000);assert.deepEqual(e.weatherTriggers,['manual','manual']);
    }
    assert(delayedGroups>0);
});
check('each group can start weather; disabled characters retain blank double-click and double-tap',()=>{
    const enabled=environment({trigger:'manual'},{weather:'rain clouds'});enabled.click();enabled.tick(2000);
    assert.deepEqual(enabled.weatherTriggers,['manual']);
    const before=enabled.weatherTriggers.length;enabled.click();assert.equal(enabled.weatherTriggers.length,before+1);
    for(const settings of [{mode:'off'},{frequency:'off'}]) {
        const e=environment(settings,{weather:'rain clouds'});e.click();assert.deepEqual(e.weatherTriggers,['manual']);assert.equal(e.visitors().length,0);assert.equal(e.audio.length,0);
        e.blank.interactive=true;e.click();assert.equal(e.weatherTriggers.length,1);e.blank.interactive=false;
        e.touch(400,300);e.touch(400,300);assert.equal(e.weatherTriggers.length,2);assert.equal(e.visitors().length,0);
        e.document.focused=false;e.window.emit('blur');e.click();assert.equal(e.weatherTriggers.length,2);
    }
    const notification=environment({trigger:'notification'},{weather:'rain clouds'});
    idleNotification(notification);assert.deepEqual(notification.weatherTriggers,['notification']);
});
check('weather gestures happen once, stay brief and never delay escape or the hard lifetime',()=>{
    for(const [weather,reaction] of [['snow clouds','shiver'],['clouds cold','shiver'],['wind clouds','shiver'],['rain clouds','shake'],['sun','adjust']]) {
        const e=environment({trigger:'manual',mode:'selected',characters:['casper']},{weather});e.click();e.tick(2500);
        const v=e.visitors()[0];assert.equal(v.attrs['data-reaction'],reaction);e.tick(1000);assert.equal(v.attrs['data-reaction'],'');
        assert.equal(v.history.filter(a=>a[0]==='data-reaction' && a[1]===reaction).length,1);
        e.tick(200000,250);assert.equal(e.visitors().length,0);
    }
});
check('nearby characters greet in pairs once without overlapping',()=>{
    const e=environment({trigger:'manual',mode:'selected',characters:['casper']});
    for(let i=0;i<8;i++) {e.click();e.tick(20);}
    const group=e.visitors().slice();e.tick(4000);
    const greetings=group.map(v=>(v.history||[]).filter(a=>a[0]==='data-reaction' && a[1]==='hello').length);
    assert(greetings.filter(n=>n===1).length>=2);assert(greetings.every(n=>n<=1));
    const free=e.visitors().filter(v=>!v.className.includes('funny-leaving')).map(e.center);
    for(let i=0;i<free.length;i++) for(let j=i+1;j<free.length;j++) assert(Math.hypot(free[i].x-free[j].x,free[i].y-free[j].y)>=76);
});
check('flying characters land on a block and leave on approach, touch, scroll, replacement or timeout',()=>{
    for(const exit of ['approach','touch','scroll','replacement','timeout']) {
        const e=environment({trigger:'manual',mode:'selected',characters:['butterfly']},{blocks:true});e.click();e.tick(700);
        const v=e.visitors()[0], p=e.center(v);
        e.block.rect={left:Math.max(0,p.x-150),right:Math.min(1000,p.x+150),top:p.y+50,width:300,height:200};
        for(let i=0;i<25 && v.attrs['data-perched']!=='true';i++) e.tick(100);
        assert.equal(v.attrs['data-perched'],'true',exit);const landed=e.center(v);e.tick(100);assert.deepEqual(e.center(v),landed);
        if(exit==='approach') e.document.emit('pointermove',e.event({clientX:landed.x+100,clientY:landed.y}));
        if(exit==='touch') e.touch(landed.x+100,landed.y);
        if(exit==='scroll') e.document.emit('scroll');
        if(exit==='replacement') e.block.isConnected=false;
        e.tick(exit==='timeout'?2500:600);assert.equal(v.attrs['data-perched'],'');
        e.tick(200000,250);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);
    }
});

/** A surface near the initial flight makes landing tests independent of random destinations. */
function landInsect(character, config = {}, settings = {}) {
    const e = environment(Object.assign({mode:'selected',characters:[character],trigger:'manual'}, settings), Object.assign({blocks:true}, config));
    e.block.tagName = 'INPUT';
    e.click(); e.tick(character==='spiders'?1750:700);
    const v = e.visitors()[0], p = e.center(v);
    e.block.rect = {left:p.x-60,right:p.x+60,top:p.y+20,bottom:p.y+52,width:120,height:32};
    for(let i=0;i<30 && v.attrs['data-perched']!=='true';i++) e.tick(100);
    assert.equal(v.attrs['data-perched'],'true',character+' should land on a control');
    return {e,v};
}
check('flies require a fresh sunny forecast above 9C; manual selection ignores season and weather',()=>{
    for(const [icon,temperature,expires,eligible] of [
        ['clear-day',10,Infinity,true],['partly-cloudy-day',9.1,Infinity,true],['clear-day',9,Infinity,false],
        ['clear-day',null,Infinity,false],['clear-day','15',Infinity,false],['clear-night',20,Infinity,false],
        ['rain',20,Infinity,false],['showers-day',20,Infinity,false],['cloudy',20,Infinity,false],['clear-day',20,0,false]
    ]) {
        const e=environment({trigger:'manual',forecast:{icon,temperature,expires}},{date:'2026-04-25T12:00:00'});
        const seen=new Set();
        for(let i=0;i<35;i++) { e.click();e.tick(2000);e.visitors().forEach(v=>seen.add(v.className));e.document.emit('keydown',{key:'Escape'}); }
        assert.equal(seen.has('funny-visitor funny-fly'),eligible,JSON.stringify([icon,temperature,expires]));
    }
    for(const character of ['fly','mosquito']) {
        const e=environment({mode:'selected',characters:[character],trigger:'manual'},{date:'2026-01-15T00:00:00'});
        e.click();assert(e.visitors()[0].className.includes('funny-'+character));
    }
});
check('warm out-of-season insects remain rare even when all eligible characters fit a group',()=>{
    const total={fly:0,mosquito:0};
    for(const [date,temperature,icon] of [['2026-03-15',15,'clear-day'],['2026-11-15',15,'clear-day'],['2026-11-15',10,'clear-day'],['2026-11-15',15,'cloudy']]) {
        const e=environment({trigger:'manual',forecast:{icon,temperature,expires:Infinity}},{date:date+'T12:00:00'});
        const counts={fly:0,mosquito:0};
        for(let i=0;i<240;i++) {
            e.click();e.tick(2000);e.visitors().forEach(v=>{if(v.className.includes('funny-fly')) counts.fly++;if(v.className.includes('funny-mosquito')) counts.mosquito++;});
            e.document.emit('keydown',{key:'Escape'});
        }
        for(const name of ['fly','mosquito']) {
            if(temperature<=10 || (name==='fly' && icon==='cloudy')) assert.equal(counts[name],0,name);
            else {assert(counts[name]<36,JSON.stringify({date,counts}));total[name]+=counts[name];}
        }
    }
    assert(total.fly>0 && total.mosquito>0,'rare guests remain possible across the seasonal samples');
});
check('first picks favor flies in daytime and mosquitoes at dusk without duplicate group members',()=>{
    function sample(hour) {
        const e=environment({trigger:'manual',forecast:{icon:'clear-day',temperature:24,expires:Infinity}},{date:'2026-07-15T'+hour+':00:00'});
        const count={fly:0,mosquito:0};
        for(let i=0;i<160;i++) {
            e.click();e.tick(2000);const group=e.visitors().map(v=>v.className.split(' ')[1].replace('funny-',''));
            assert.equal(group.length,new Set(group).size);if(group[0] in count) count[group[0]]++;
            e.document.emit('keydown',{key:'Escape'});
        }
        return count;
    }
    const day=sample('12'),dusk=sample('20');assert(day.fly>dusk.fly*1.3);assert(dusk.mosquito>day.mosquito*1.3);
});
check('insects ignore hidden and collapsed content, focused controls and removed landing targets',()=>{
    for(const reason of ['details','hidden','focus','removed']) {
        const e=environment({mode:'selected',characters:['fly'],trigger:'manual'},{blocks:true});
        const container=new e.blank.constructor();container.tagName=reason==='details'?'DETAILS':'DIV';
        if(reason==='hidden') container.attrs.hidden='';
        container.appendChild(e.block);if(reason==='focus') e.document.activeElement=e.block;
        e.click();e.tick(700);const v=e.visitors()[0],p=e.center(v);
        e.block.rect={left:p.x-60,right:p.x+60,top:p.y+20,bottom:p.y+52,width:120,height:32};
        if(reason==='removed') e.block.isConnected=false;
        e.tick(4000);assert.notEqual(v.attrs['data-perched'],'true',reason);
        assert(!e.document.body.children.some(n=>n.className.includes('funny-insect-mark')));
    }
});
check('flies rub their legs before walking and leave bounded temporary tracks at their feet',()=>{
    const {e,v}=landInsect('fly');const p=e.center(v);
    assert.equal(v.attrs['data-insect'],'rubbing');e.tick(500);assert.deepEqual(e.center(v),p);
    e.tick(1800);assert.equal(v.attrs['data-insect'],'walking');assert(Math.abs(e.center(v).x-p.x)>5);
    const tracks=e.document.body.children.filter(n=>n.className.includes('funny-insect-tracks'));
    assert(tracks.length>=2 && tracks.length<=24);
    for(const node of tracks) {assert.equal(node.attrs['aria-hidden'],'true');assert(parseFloat(node.style.left)>=e.block.rect.left);assert(parseFloat(node.style.left)<=e.block.rect.right);assert(parseFloat(node.style.top)>=e.block.rect.top);assert(parseFloat(node.style.top)<=e.block.rect.bottom);}
    e.tick(2000);assert.equal(v.attrs['data-perched'],'');e.tick(200000,250);
    assert.equal(e.visitors().length,0);assert(!e.document.body.children.some(n=>n.className.includes('funny-insect-mark')));assert.equal(e.raf.size,0);
});
check('mosquitoes feed once, turn red, leave a bite at the proboscis and resume flight',()=>{
    const {e,v}=landInsect('mosquito');assert.equal(v.attrs['data-insect'],'feeding');e.tick(1900);
    assert.equal(v.attrs['data-fed'],'true');
    const bites=e.document.body.children.filter(n=>n.className.includes('funny-insect-bite'));assert.equal(bites.length,1);
    const p=e.center(v);assert(Math.abs(parseFloat(bites[0].style.left)-(p.x-58*.13))<.1);assert(Math.abs(parseFloat(bites[0].style.top)-(p.y+58/1.2*.3))<.1);
    e.tick(2000);assert.equal(v.attrs['data-perched'],'');const flying=e.center(v);e.tick(600);assert.notDeepEqual(e.center(v),flying);
    e.tick(200000,250);assert.equal(e.visitors().length,0);assert(!e.document.body.children.some(n=>n.className.includes('funny-insect-mark')));
});
check('a pointer hit squashes landed insects once, stays briefly and disappears without counting an escape',()=>{
    for(const character of ['fly','mosquito']) {
        const {e,v}=landInsect(character);const p=e.center(v);
        e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));
        assert(v.className.includes('funny-squashed'));assert(!v.className.includes('funny-leaving'));
        assert.equal(v.firstChild.firstChild.attrs.href,'/characters.svg#'+character+'-splat');
        e.tick(1000);assert(e.visitors().includes(v));const frozen=e.center(v);
        e.document.emit('pointermove',e.event({clientX:p.x+1,clientY:p.y}));e.tick(500);assert.deepEqual(e.center(v),frozen);
        const stats=e.document.body.children.find(n=>n.className==='funny-stats');assert.equal(stats.children[0].textContent,'Уцелени: 1');
        e.tick(2500);assert.equal(e.visitors().length,0);assert.equal(stats.children[1].textContent,'Избягали: 0');
    }
});
check('mosquito splat blood grows with partial feeding and is absent before the first sip',()=>{
    const samples=[];
    for(const wait of [0,450,1100,2000]) {
        const {e,v}=landInsect('mosquito');if(wait) e.tick(wait);
        const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));
        const blood=v.children.find(n=>n.attrs.class==='funny-insect-blood');
        if(!wait) {assert(!blood);samples.push(0);}
        else {assert(blood);samples.push(Number(v.style['--funny-blood-scale']));}
    }
    assert(samples[0]<samples[1] && samples[1]<samples[2] && samples[2]<samples[3]);
    assert(samples[3]<=1.1);
});
check('insect marks, splats and audio stop on blur, hidden pages, reduced motion and Escape',()=>{
    for(const exit of ['blur','hidden','reduced','escape','scroll']) {
        const {e,v}=landInsect('mosquito');e.tick(1900);assert(e.document.body.children.some(n=>n.className.includes('funny-insect-mark')));
        const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));assert(v.className.includes('funny-squashed'));
        if(exit==='blur') {e.document.focused=false;e.window.emit('blur');}
        if(exit==='hidden') {e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(exit==='reduced') {e.reduced.matches=true;e.reduced.emit('change');}
        if(exit==='escape') e.document.emit('keydown',{key:'Escape'});
        if(exit==='scroll') e.document.emit('scroll');
        assert(!e.document.body.children.some(n=>n.className.includes('funny-insect-mark')));
        if(exit!=='scroll') {assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);assert(e.audio.every(a=>a.state==='closed'));}
    }
});
check('insect buzz is quiet, distinct, optional and suppressed for notifications and unfocused pages',()=>{
    for(const character of ['fly','mosquito']) {
        const e=environment({mode:'selected',characters:[character],trigger:'both'});e.click();
        assert(e.sounds.length>0);assert(e.volumes.every(v=>v<=.02));
        const silent=environment({mode:'selected',characters:[character],sound:'no',trigger:'manual'});silent.click();assert.equal(silent.sounds.length,0);
        const n=environment({mode:'selected',characters:[character],trigger:'both'});n.document.emit('pointerdown',n.event());
        idleNotification(n);n.tick(700);const p=n.center(n.visitors()[0]);
        n.document.emit('pointermove',n.event({clientX:p.x,clientY:p.y}));assert.equal(n.sounds.length,0);
        const bg=environment({mode:'selected',characters:[character]},{focused:false});bg.click();assert.equal(bg.sounds.length,0);assert.equal(bg.visitors().length,0);
    }
});


check('mosquitoes and vampires progressively drain elements, preserve content and restore original styles',()=>{
    for(const character of ['mosquito','vampire']) {
        const {e,v}=landInsect(character);const el=e.block;
        el.className='original';el.textContent='Visible content';el.style.opacity='.8';
        el.style.setProperty('--funny-drained-opacity','.91');el.style.setProperty('--funny-soil','.07');
        el.computedStyle={opacity:'.8'};
        e.tick(700);const first=Number(el.style['--funny-drained-opacity']);assert(first<.8 && first>.48);
        e.tick(1200);const full=Number(el.style['--funny-drained-opacity']);assert(full<first && full>=.479);
        assert(el.className.includes('funny-drained'));assert.equal(el.style.opacity,'.8');assert.equal(el.textContent,'Visible content');
        assert.equal(v.attrs['data-fed'],'true');const bite=e.document.body.children.find(n=>n.className.includes('funny-insect-bite'));
        if(character==='vampire') {assert(bite.className.includes('funny-vampire-bite'));const center=e.center(v);assert(Math.abs(parseFloat(bite.style.top)-(center.y-76/1.2*.05))<.1);}
        e.tick(8200);assert(el.className.includes('funny-surface-restoring'));assert.equal(Number(el.style['--funny-drained-opacity']),.8);
        e.tick(1600);assert.equal(el.className,'original');assert.equal(el.style['--funny-drained-opacity'],'.91');assert.equal(el.style['--funny-soil'],'.07');assert.equal(el.style.opacity,'.8');
    }
});
check('a walking fly gradually soils the element as well as leaving tracks, then both clean up',()=>{
    const {e}=landInsect('fly');e.tick(500);assert(!e.block.className.includes('funny-soiled'));
    e.tick(600);const first=Number(e.block.style['--funny-soil']);assert(first>0 && first<.2);
    e.tick(1800);const later=Number(e.block.style['--funny-soil']);assert(later>first && later<=.2);
    assert(e.document.body.children.some(n=>n.className.includes('funny-insect-tracks')));
    e.tick(12000);assert(!e.block.className.includes('funny-soiled'));assert.equal(e.block.style.getPropertyValue('--funny-soil'),'');
});
check('drained and dirty surfaces clean immediately on all inactive exits without stale cleanup after return',()=>{
    for(const character of ['mosquito','fly','vampire']) for(const exit of ['blur','hidden','escape','print','reduced','pagehide']) {
        const {e}=landInsect(character);e.tick(2100);assert(/funny-drained|funny-soiled/.test(e.block.className));
        if(exit==='blur') e.window.emit('blur');
        if(exit==='hidden') {e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(exit==='escape') e.document.emit('keydown',{key:'Escape'});
        if(exit==='print') e.window.emit('beforeprint');
        if(exit==='reduced') {e.reduced.matches=true;e.reduced.emit('change');}
        if(exit==='pagehide') e.window.emit('pagehide');
        assert(!/funny-drained|funny-soiled|funny-surface-restoring/.test(e.block.className));
        assert.equal(e.block.style.getPropertyValue('--funny-drained-opacity'),'');assert.equal(e.block.style.getPropertyValue('--funny-soil'),'');
        e.block.style.opacity='.7';e.tick(20000);assert.equal(e.block.style.opacity,'.7');
    }
});
check('vampire blood splats grow with feeding, preserve optional sound and never regain weather accessories',()=>{
    const scales=[];
    for(const delay of [0,800,2000]) {
        const config={weather:'sun',date:'2026-10-30T22:00:00'};const {e,v}=landInsect('vampire',config);e.tick(delay);
        const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));assert(v.className.includes('funny-squashed'));
        const splat=v.children.find(n=>n.firstChild && n.firstChild.attrs.href==='/characters.svg#vampire-splat');assert(splat);
        scales.push(Number(v.style['--funny-blood-scale'] || 0));e.window.funnyWeather.current=()=> 'rain';e.tick(1100);
        assert(!v.children.some(n=>n.attrs.class==='funny-accessory'));e.tick(3000);assert.equal(e.visitors().length,0);
    }
    assert(scales[0]===0 && scales[1]>0 && scales[2]>scales[1]);
});
check('spiders weave one bounded web between nearby separate visible elements and release it on scroll or blur',()=>{
    for(const exit of ['timeout','scroll','blur','escape']) {
        const {e,v}=landInsect('spiders');const a=e.block.rect;
        const neighbor=new e.blank.constructor();neighbor.isConnected=true;neighbor.rect={left:a.right+30,right:a.right+90,top:a.top,bottom:a.bottom,width:60,height:32};
        e.document.querySelectorAll=()=>[e.block,neighbor];e.tick(700);
        const webs=()=>e.document.body.children.filter(n=>n.className.includes('funny-spider-thread'));
        assert.equal(webs().length,1);assert.equal(webs()[0].attrs['aria-hidden'],'true');assert(parseFloat(webs()[0].style.width)>=16 && parseFloat(webs()[0].style.width)<=180);
        e.tick(1500);assert.equal(webs().length,1);
        if(exit==='scroll') e.document.emit('scroll');
        if(exit==='blur') e.window.emit('blur');
        if(exit==='escape') e.document.emit('keydown',{key:'Escape'});
        if(exit==='timeout') e.tick(16000);
        assert.equal(webs().length,0);assert(!e.block.className.includes('funny-drained'));assert(!e.block.className.includes('funny-soiled'));
    }
});
check('spiders skip distant, hidden and nested web anchors',()=>{
    for(const type of ['distant','hidden','nested']) {
        const {e}=landInsect('spiders');const a=e.block.rect,neighbor=new e.blank.constructor();neighbor.isConnected=true;
        neighbor.rect={left:a.right+(type==='distant'?250:30),right:a.right+(type==='distant'?310:90),top:a.top,bottom:a.bottom,width:60,height:32};
        if(type==='hidden') neighbor.attrs.hidden='';if(type==='nested') e.block.appendChild(neighbor);
        e.document.querySelectorAll=()=>[e.block,neighbor];e.tick(1000);
        assert(!e.document.body.children.some(n=>n.className.includes('funny-spider-thread')));
    }
});
check('blur wins over stale hasFocus, exits visible visitors and clears suspended exits on refocus',()=>{
    for(const hidden of [false,true]) {
        const e=environment({mode:'selected',characters:['mosquito'],frequency:'normal'});e.click();e.tick(700);
        if(hidden) e.document.visibilityState='hidden';
        // hasFocus() intentionally stays true during the blur event.
        e.window.emit('blur');assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);assert(e.audio.every(a=>a.state==='closed'));
        const exits=()=>e.document.body.children.filter(n=>n.className.includes('funny-departing'));
        assert.equal(exits().length,hidden?0:1);e.click();assert.equal(e.visitors().length,0);
        e.document.visibilityState='visible';e.window.emit('focus');assert.equal(exits().length,0);assert.equal(e.visitors().length,0);
        const due=[...e.timers.values()][0].at-e.now();assert(due>=60000 && due<=120000);
        e.tick(due-1);assert.equal(e.visitors().length,0);e.tick(1);assert.equal(e.visitors().length,1);
    }
    const e=environment({mode:'selected',characters:['ghost'],trigger:'manual'});e.click();e.tick(700);e.window.emit('blur');
    assert(e.document.body.children.some(n=>n.className.includes('funny-departing')));e.tick(500);
    assert(!e.document.body.children.some(n=>n.className.includes('funny-departing')));assert.equal(e.timers.size,0);
});
check('mobile keyboard input without keydown restarts idle time and restores a muncher meal',()=>{
    for(const type of ['input','compositionstart','focusin']) {
        const e=environment({mode:'selected',characters:['ghost'],frequency:'normal'},{coarse:true});
        for(let i=0;i<5;i++) {e.tick(59000,59000);e.document.emit(type,{target:e.block});assert.equal(e.visitors().length,0);}
        const delay=[...e.timers.values()][0].at-e.now();assert(delay>=60000 && delay<=120000);
        e.tick(delay-1,delay-1);assert.equal(e.visitors().length,0);e.tick(1);assert.equal(e.visitors().length,1);
        const m=environment({mode:'selected',characters:['muncher'],trigger:'manual'},{coarse:true,meals:true});m.click();m.tick(700);
        const p=m.center(m.visitors()[0]);m.block.rect={left:p.x-10,right:p.x+10,top:p.y-10,bottom:p.y+10,width:20,height:20};
        m.tick(50);assert(m.block.className.includes('funny-eaten'));m.document.emit(type,{target:m.block});assert(!m.block.className.includes('funny-eaten'));
    }
});
check('ordinary visitors stay two minutes when unchased and traces outlive the former four-second limit',()=>{
    for(const coarse of [false,true]) {
        const e=environment({trigger:'manual',mode:'selected',characters:['ghost']},{coarse});e.click();e.tick(116000);
        assert.equal(e.visitors().length,1);e.tick(3900);assert.equal(e.visitors().length,1);
        e.tick(60100);assert.equal(e.visitors().length,0);e.tick(13000);assert.equal(e.timers.size,0);
    }
    const e=environment({trigger:'manual',mode:'selected',characters:['deer']});e.click();e.tick(2500);
    const track=e.document.body.children.find(n=>n.className.includes('funny-character-trail'));
    e.tick(5000);assert(e.document.body.children.includes(track));e.tick(7100);assert(!e.document.body.children.includes(track));
});
check('a snowman uses only fresh numeric temperature for drips and keeps snow in freezing or unknown weather',()=>{
    for(const [temperature,expires,water] of [[22,Infinity,true],[.1,Infinity,true],[0,Infinity,false],[-4,Infinity,false],[22,0,false],[null,Infinity,false],['22',Infinity,false]]) {
        const e=environment({mode:'selected',characters:['snowman'],trigger:'manual',forecast:{temperature,expires}});
        e.click();e.tick(2500);const v=e.visitors()[0];assert.equal(v.attrs['data-thawing'],water?'true':'');
        const tracks=e.document.body.children.filter(n=>n.className.includes('funny-character-trail'));
        assert(tracks.length);assert(tracks.every(n=>n.className.includes('funny-trail-snow')));
        assert(tracks.every(n=>water ? n.attrs['data-weathering']==='thaw' : !n.attrs['data-weathering']));
        if(water) {e.tick(4100);assert(tracks.every(n=>n.className.includes('funny-trail-water')));}
    }
});
/** Observe natural public summons, retaining detached nodes only in the test for transition assertions. */
function watchVisitors(e, duration) {
    const actors=new Set(e.visitors());
    for(let ms=0;ms<duration;ms+=50) {e.tick(50);e.visitors().forEach(v=>actors.add(v));}
    return [...actors];
}
check('nearby cats briefly pursue flies, respect pointer pursuit priority and clean up without extending deadlines',()=>{
    let found=0;
    for(let seed=1;seed<=25 && found<3;seed++) {
        const e=environment({mode:'selected',characters:['cat','blackcat','fly'],trigger:'manual'},{seed:seed*997});
        e.click();const actors=watchVisitors(e,6000),cats=actors.filter(v=>v.history.some(([key,value])=>key==='data-encounter' && value==='chasing'));
        if(!cats.length) continue;found++;e.tick(2500);
        assert(actors.some(v=>v.history.some(([key,value])=>key==='data-encounter' && value==='evading')));
        assert(cats.every(v=>v.history.some(([key,value])=>key==='data-encounter' && value==='')),'pursuit must end');
        assert(!e.document.body.children.some(n=>n.className==='funny-stats'),'stationary pointer never catches a pursuit');
        e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);assert.equal(e.visitors().length,0);assert.equal(e.timers.size,0);
    }
    assert(found>=1,'at least one nearby encounter');
});
/** Find a natural encounter through public summons, without changing controller state. */
function pursuitFixture(hunter, prey) {
    for(let seed=1;seed<=50;seed++) {
        const e=environment({mode:'selected',characters:[hunter,prey],trigger:'manual'},{seed:seed*997});
        e.click();
        for(let t=0;t<6000;t+=32) {
            e.tick(32);
            const chasing=e.visitors().find(v=>v.attrs['data-encounter']==='chasing');
            const evading=e.visitors().find(v=>v.attrs['data-encounter']==='evading');
            if(chasing && evading) return {e,chasing,evading};
        }
    }
    assert.fail('No natural encounter: '+hunter+' / '+prey);
}
check('waiting hunters notice compatible visitors summoned ten seconds after their own arrival',()=>{
    for(const [hunter,prey,seed] of [['wolf','bunny',538492],['cat','fly',649358],['blackcat','spiders',649358],
        ['ghost','ghostgirl',87109],['casper','ghostgirl',87109],['bunny','butterfly',649358],['stork','mosquito',649358]]) {
        const e=environment({mode:'selected',characters:[hunter,prey],trigger:'manual',sound:'no'},{seed});
        e.click();e.tick(2000);assert.equal(e.visitors().length,1);const actor=e.visitors()[0];
        assert.equal(actor.className,'funny-visitor funny-'+hunter);e.tick(8000);const before=actor.history.length;
        e.click();e.tick(6000);assert(e.visitors().includes(actor),hunter);
        assert(actor.history.slice(before).some(([k,v])=>k==='data-encounter' && v==='chasing'),hunter+' notices the later group');
        e.tick(200000,250);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});
/** Find a normal encounter using only public summons and a seeded clock. */
function fearFixture(character, ghost, config={}, settings={}) {
    for(let seed=1;seed<=40;seed++) {
        const e=environment(Object.assign({mode:'selected',characters:[character,ghost],trigger:'manual',sound:'no'},settings),Object.assign({seed:seed*7919},config));
        e.click();if(config.coarse) {e.tick(800);e.click();}
        for(let t=0;t<6000;t+=32) {
            e.tick(32);
            const actor=e.visitors().find(v=>v.attrs['data-encounter']==='afraid');
            const spirit=e.visitors().find(v=>v.className==='funny-visitor funny-'+ghost);
            if(actor && spirit) return {e,actor,spirit};
        }
    }
    assert.fail('No fear encounter: '+character+' / '+ghost);
}
check('wolves and munchers retreat from all four ghosts and never eat them',()=>{
    for(const character of ['wolf','muncher']) for(const ghost of ['ghost','ghostgirl','ghostplay','casper']) {
        const {e,actor,spirit}=fearFixture(character,ghost);
        const p=e.center(actor),g=e.center(spirit),before=Math.hypot(p.x-g.x,p.y-g.y);
        assert(before<230);assert.notEqual(actor.attrs['data-munching'],'true');e.tick(160);
        const q=e.center(actor),h=e.center(spirit);assert(Math.hypot(q.x-h.x,q.y-h.y)>before+5,'retreat increases clearance');
        const actors=watchVisitors(e,12000);
        assert(![actor,...actors].some(v=>(v.history||[]).some(([k,val])=>k==='data-reaction' && val==='gulp')));
        assert(!spirit.className.includes('funny-leaving'),'ghost is never swallowed');
        assert.equal(e.audio.length,0);e.tick(200000,250);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);
    }
});
check('a wolf chases an unfamiliar ghost, recognizes it close up and gives one quiet short cue',()=>{
    for(const sound of ['yes','no','scary']) {
        const {e,actor,spirit}=fearFixture('wolf','casper',{}, {sound});
        assert(actor.history.some(([k,v])=>k==='data-encounter' && v==='chasing'),'the wolf chases before recognizing the ghost');
        assert(!spirit.className.includes('funny-leaving'));
        const signature=sound==='scary'?740*.65:740;
        const cues=()=>e.sounds.filter(s=>s.frequency===signature);
        assert.equal(cues().length,sound==='no'?0:1);
        if(sound!=='no') {assert(cues()[0].time-cues()[0].start<0.11);assert(e.volumes.includes(0.065*.35));}
        const starts=actor.history.filter(([k,v])=>k==='data-encounter' && v==='chasing').length;
        e.tick(12000);assert.equal(cues().length,sound==='no'?0:1);
        assert.equal(actor.history.filter(([k,v])=>k==='data-encounter' && v==='chasing').length,starts);
    }
});
check('one wolf retreats from a group of four ghosts once, then resumes hunting without repeated panic',()=>{
    let fixture;
    for(let seed=1;seed<=80 && !fixture;seed++) {
        const e=environment({mode:'selected',characters:['wolf','ghost','ghostgirl','ghostplay','casper','bunny'],trigger:'manual',sound:'yes'},{seed:seed*7919,width:1400,height:1000});
        e.click();let first,actor;
        for(let t=0;t<6000;t+=32) {
            e.tick(32);actor=e.visitors().find(v=>v.className==='funny-visitor funny-wolf');
            if(actor && actor.attrs['data-encounter']==='afraid' && !first) first=e.center(actor);
            const ghosts=e.visitors().filter(v=>['ghost','ghostgirl','ghostplay','casper'].some(c=>v.className==='funny-visitor funny-'+c));
            if(first && ghosts.length===4) {fixture={e,actor,first};break;}
        }
    }
    assert(fixture,'a complete ghost group appeared');const {e,actor,first}=fixture;
    e.tick(4300);const away=e.center(actor);
    assert(Math.hypot(away.x-first.x,away.y-first.y)>180,'retreat clears the whole nearby group');
    assert.equal(actor.history.filter(([k,v])=>k==='data-encounter' && v==='afraid').length,1);
    assert.equal(e.sounds.filter(s=>s.frequency===740).length,1);
    const resumed=actor.attrs['data-encounter']==='chasing',previous=actor.history.length;e.click();e.tick(8000);
    assert(resumed || actor.history.slice(previous).some(([k,v])=>k==='data-encounter' && v==='chasing'),'hunting resumes after the retreat');
    assert.equal(actor.history.filter(([k,v])=>k==='data-encounter' && v==='afraid').length,1,'no second visual panic');
});
check('ghost avoidance respects pointer capture, focus, reduced motion and mobile deadlines',()=>{
    for(const character of ['wolf','muncher']) for(const exit of ['pointer','blur','hidden','escape','reduced','mobile']) {
        const {e,actor}=fearFixture(character,'casper',exit==='mobile'?{coarse:true,width:390,height:844}:{});
        if(exit==='pointer') {const p=e.center(actor);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));assert(actor.className.includes('funny-leaving'));}
        if(exit==='blur') {e.document.focused=false;e.window.emit('blur');}
        if(exit==='hidden') {e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(exit==='escape') e.document.emit('keydown',{key:'Escape'});
        if(exit==='reduced') {e.reduced.matches=true;e.reduced.emit('change');}
        e.tick(200000,250);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});
check('wolf hunting swallows a visitor briefly without recording a pointer catch',()=>{
    for(const sound of ['yes','no']) {
        const e=environment({trigger:'manual',mode:'selected',characters:['wolf','bunny'],sound},{seed:7919});
        e.click();e.click();let swallowed=null;
        for(let t=0;t<10000 && !swallowed;t+=16) {e.tick(16);swallowed=e.visitors().find(v=>v.className.includes('funny-leaving'));}
        assert(swallowed);const wolf=e.visitors().find(v=>v.attrs['data-reaction']==='gulp');assert(wolf);
        const w=e.center(wolf),p=e.center(swallowed);assert(Math.hypot(w.x-p.x,w.y-p.y)<30,'the wolf reaches its prey before eating');
        const before=e.sounds.length;e.tick(300);assert(e.visitors().includes(swallowed));e.tick(1000);assert(!e.visitors().includes(swallowed));
        assert(!e.document.body.children.some(v=>v.className==='funny-stats'));
        if(sound==='no') assert.equal(before,0);else assert(before>0);
        e.window.emit('blur');e.tick(500);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});
/** Wait for a real meal; the fixture never selects the wolf's target directly. */
function wolfMealFixture(character, strength='normal', config={}) {
    for(let seed=1;seed<=50;seed++) {
        const e=environment({trigger:'manual',mode:'selected',characters:['wolf',character],sound:'no',strength},{...config,seed:seed*7919});
        e.click();
        for(let t=0;t<12000;t+=32) {
            if(strength==='gentle' && t===1024) e.click();
            e.tick(32);
            const prey=e.visitors().find(v=>v.className.includes('funny-'+character+' ') && v.attrs['data-swallowed']==='true');
            if(prey) return {e,prey};
        }
    }
    assert.fail('No natural wolf meal: '+character);
}
check('slow wolf meals leave bounded themed remains only after swallowing, with normal expiry',()=>{
    for(const [character,kind] of [['elf','cloth'],['chick','feather'],['bunny','fur'],['snowman','snow'],['pumpkin','seed'],['spiders','thread']]) for(const strength of ['normal','gentle']) {
        const {e,prey}=wolfMealFixture(character,strength);
        const remains=()=>e.document.body.children.filter(n=>n.className==='funny-meal-remains');
        const before=remains();e.tick(900);assert(e.visitors().includes(prey));assert.deepEqual(remains(),before);
        e.tick(350);assert(!e.visitors().includes(prey));const mark=remains().find(n=>!before.includes(n));assert(mark,character);
        assert(mark.children.some(n=>n.className==='funny-remain-'+kind));assert(mark.children.length>=(strength==='gentle'?3:4));assert(mark.children.length<=6);
        assert.equal(mark.attrs['aria-hidden'],'true');
        assert(mark.children.some(n=>n.className==='funny-remain-blood')===['elf','chick','bunny'].includes(character));
        if(character==='snowman') assert(mark.children.some(n=>n.className==='funny-remain-cloth'));
        e.tick(12100);assert(!e.document.body.children.includes(mark));
    }
});
check('pending and visible wolf meal remains clear on activity without reappearing',()=>{
    for(const pending of [true,false]) for(const exit of ['blur','hidden','escape','scroll','reduced']) {
        const {e}=wolfMealFixture('chick');if(!pending) e.tick(1300);
        if(exit==='blur') e.window.emit('blur');
        if(exit==='hidden') {e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(exit==='escape') e.document.emit('keydown',{key:'Escape'});
        if(exit==='scroll') e.document.emit('scroll');
        if(exit==='reduced') {e.reduced.matches=true;e.reduced.emit('change');}
        e.tick(1500);assert(!e.document.body.children.some(n=>n.className==='funny-meal-remains'));
        e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});
check('wolf hunting pauses the muncher and preserves its already eaten content until removal',()=>{
    const e=environment({trigger:'manual',mode:'selected',characters:['wolf','muncher'],sound:'no'},{seed:31676,meals:true});
    e.click();e.click();let hunted=false;
    for(let t=0;t<14000;t+=32) {
        e.tick(32);
        for(const v of e.visitors()) if(v.className.includes('funny-muncher') && v.attrs['data-encounter']==='evading' && !v.className.includes('funny-leaving')) {
            hunted=true;assert.notEqual(v.attrs['data-munching'],'true','the prey stops eating while fleeing');
        }
    }
    assert(hunted);e.document.emit('keydown',{key:'Escape'});e.tick(6000);
    assert(!e.block.className.includes('funny-eaten'));assert(!e.block.className.includes('funny-restoring'));
});
check('wolf meals leave an active score unchanged and notification fear stays silent',()=>{
    const e=environment({mode:'selected',characters:['wolf','bunny'],trigger:'manual',sound:'no'},{seed:7919});
    e.click();e.tick(700);const p=e.center(e.visitors()[0]);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));
    e.document.emit('keydown',{key:'Escape'});
    const stats=e.document.body.children.find(n=>n.className==='funny-stats'),before=stats.children.map(n=>n.textContent);
    e.click();e.click();let eaten;
    for(let t=0;t<10000 && !eaten;t+=16) {e.tick(16);eaten=e.visitors().find(v=>v.className.includes('funny-leaving'));}
    assert(eaten);e.tick(1300);assert.deepEqual(stats.children.map(n=>n.textContent),before);
    const n=environment({mode:'selected',characters:['wolf','casper'],trigger:'notification',sound:'yes'},{seed:7919});
    n.document.emit('pointerdown',n.event());idleNotification(n);let scared;
    for(let t=0;t<12000 && !scared;t+=16) {n.tick(16);scared=n.visitors().find(v=>v.attrs['data-encounter']==='afraid');}
    assert(scared);assert.equal(n.sounds.length,0);
});
check('compatible cats, storks and ghosts pursue their partners faster without swapping roles or catching them',()=>{
    for(const [hunter,prey] of [['cat','fly'],['cat','spiders'],['blackcat','spiders'],['cat','butterfly'],['blackcat','butterfly'],['stork','mosquito'],['ghost','ghostgirl'],['casper','ghostgirl'],['imp','butterfly'],['imp','firefly']]) {
        const {e,chasing,evading}=pursuitFixture(hunter,prey);
        assert(chasing.className.includes('funny-'+hunter));assert(evading.className.includes('funny-'+prey));
        assert(!evading.attrs['data-descending'],'a spider finishes its descent first');
        assert(!evading.attrs['data-perched'],'a perched partner takes off');
        const before=e.center(evading);e.tick(80);const after=e.center(evading);
        assert(Math.hypot(after.x-before.x,after.y-before.y)>15,'evasion is faster than the old 140 px/s');
        e.tick(3000);assert.equal(chasing.attrs['data-encounter'],'');assert.equal(evading.attrs['data-encounter'],'');
        assert(!e.document.body.children.some(n=>n.className==='funny-stats'),'chases never count as pointer catches');
        e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});
check('the pursuer pants for three seconds, then recovers; a pointer chase or page exit stops the rest',()=>{
    for(const end of ['recover','pointer','blur','hidden','escape','resize','print','reduced']) {
        const {e,chasing,evading}=pursuitFixture('ghost','ghostgirl');
        for(let t=0;t<3000 && chasing.attrs['data-reaction']!=='tired';t+=16) e.tick(16);
        assert.equal(chasing.attrs['data-reaction'],'tired');assert.notEqual(evading.attrs['data-reaction'],'tired');
        const p=e.center(chasing);e.tick(1000);
        assert.equal(chasing.attrs['data-reaction'],'tired');assert(Math.hypot(e.center(chasing).x-p.x,e.center(chasing).y-p.y)<7,'resting body only bobs');
        if(end==='recover') {e.tick(2016);assert.notEqual(chasing.attrs['data-reaction'],'tired');e.tick(1000);assert.notEqual(chasing.attrs['data-encounter'],'chasing','cooldown prevents immediate repeats');}
        if(end==='pointer') {const d=Math.hypot(p.x-500,p.y-400);e.document.emit('pointermove',e.event({clientX:500+(p.x-500)/d*10,clientY:400+(p.y-400)/d*10}));e.tick(32);assert.notEqual(chasing.attrs['data-reaction'],'tired');}
        if(end==='hidden') {e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(end==='escape') e.document.emit('keydown',{key:'Escape'});
        if(end==='resize') e.window.emit('resize');
        if(end==='print') e.window.emit('beforeprint');
        if(end==='reduced') {e.reduced.matches=true;e.reduced.emit('change');}
        if(end==='blur') e.window.emit('blur');
        if(['recover','pointer'].includes(end)) e.window.emit('blur');
        e.tick(500);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});
check('unrelated characters never pursue each other',()=>{
    for(const pair of [['cat','chick'],['stork','butterfly'],['ghost','cat']]) {
        const e=environment({mode:'selected',characters:pair,trigger:'manual'},{seed:997});e.click();
        const actors=watchVisitors(e,6000);assert(actors.every(v=>!(v.history || []).some(([key,value])=>key==='data-encounter' && value==='chasing')));
    }
});
/** Sample normal nearby meetings; fixtures alter only page content, never actor internals. */
function friendlyFixture(pool, reaction, settings={}, config={}) {
    for(let seed=1;seed<=70;seed++) {
        const e=environment(Object.assign({mode:'selected',characters:pool,trigger:'manual',forecast:{temperature:22,expires:Infinity}},settings),Object.assign({seed:seed*7919},config));
        e.click();let mealsPlaced=false,mealNodes=[];
        for(let t=0;t<15000;t+=32) {
            if(settings.strength==='gentle' && (t===1024 || t===2048 || t===3072)) e.click();
            const previous=e.document.body.children.slice();e.tick(32);
            if(config.meals && !mealsPlaced && t>=2048) {
                const witch=e.visitors().find(n=>n.className.includes('funny-witch'));
                if(witch) {
                    const p=e.center(witch), meals=[e.block];
                    for(let i=1;i<16;i++) {const meal=new e.blank.constructor();meal.isConnected=true;meals.push(meal);}
                    meals.forEach((meal,i)=>{const x=p.x-25+(i%4)*16,y=p.y+Math.floor(i/4)*14;meal.rect={left:x-10,right:x+10,top:y-6,bottom:y+6,width:20,height:12};});
                    e.document.body.querySelectorAll=()=>meals;mealNodes=meals;mealsPlaced=true;
                }
            }
            const actor=e.visitors().find(n=>n.attrs['data-reaction']===reaction);
            if(actor) return {e,actor,previous,seed,mealNodes};
        }
    }
    assert.fail('No nearby '+reaction+' for '+pool.join(','));
}
check('witches gather nearby dust once into a bounded pile that disperses without extra sounds',()=>{
    for(const strength of ['normal','gentle']) {
        const {e,actor,previous}=friendlyFixture(['witch','zombie'],'sweep',{strength});
        const pile=e.document.body.children.find(n=>n.className==='funny-interaction funny-swept-pile');assert(pile);
        assert(pile.children.length>=2 && pile.children.length<=(strength==='gentle'?3:6));
        assert(previous.some(n=>n.className.includes('funny-trail-dust') && !e.document.body.children.includes(n)));
        const sounds=e.sounds.length;e.tick(2800);assert(!e.document.body.children.includes(pile));assert.equal(e.sounds.length,sounds);
        e.tick(6000);assert.equal(actor.history.filter(([key,value])=>key==='data-reaction' && value==='sweep').length,1);
        e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});
check('sweeping meal crumbs retains the bite outline and restores the original element normally',()=>{
    const {e,mealNodes}=friendlyFixture(['witch','muncher'],'sweep',{}, {meals:true});
    const tooth=e.document.body.children.find(n=>n.className.includes('funny-meal-mark') && n.attrs['data-swept']==='true');
    assert(tooth,'only the loose crumbs on the meal mark are hidden');assert(tooth.children.length>0);assert(mealNodes.some(n=>n.className.includes('funny-eaten')));
    e.document.emit('keydown',{key:'Escape'});e.tick(1600);assert(mealNodes.every(n=>!n.className.includes('funny-eaten')));assert(!e.document.body.children.includes(tooth));assert.equal(e.timers.size,0);
});
check('a cat taps a gift once, then jumps; the gift keeps its original lifetime and remains openable',()=>{
    for(const open of [false,true]) {
        const {e,actor}=friendlyFixture(['cat','elf'],'paw');
        const gift=e.document.body.children.find(n=>n.attrs['data-nudged']==='true');assert(gift);assert(!gift.className.includes('funny-gift-open'));
        const sounds=e.sounds.length;e.tick(600);assert.equal(actor.attrs['data-reaction'],'jump');assert.equal(e.sounds.length,sounds);
        if(open) {e.document.emit('pointermove',e.event({clientX:parseFloat(gift.style.left),clientY:parseFloat(gift.style.top)}));assert(gift.className.includes('funny-gift-open'));e.tick(850);assert(!e.document.body.children.includes(gift));}
        else {const remaining=gift.createdAt+16000-e.now();e.tick(remaining+32);assert(!e.document.body.children.includes(gift));}
        assert.equal(actor.history.filter(([key,value])=>key==='data-reaction' && value==='paw').length,1);
        e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);
    }
});
check('Snow Maiden cools a warm snowman once for eight seconds, with a thank-you and bounded flakes',()=>{
    for(const strength of ['normal','gentle']) {
        const {e,actor}=friendlyFixture(['snowmaiden','snowman'],'cool',{strength});
        const snowman=e.visitors().find(n=>n.className.includes('funny-snowman'));assert(snowman);
        e.tick(32);assert.equal(snowman.attrs['data-thawing'],'');assert.equal(snowman.attrs['data-cooled'],'true');assert.equal(snowman.attrs['data-reaction'],'thanks');
        const flakes=e.document.body.children.find(n=>n.className==='funny-interaction funny-cooling-flakes');assert.equal(flakes.children.length,strength==='gentle'?3:5);
        const sounds=e.sounds.length;e.tick(1300);assert(!e.document.body.children.includes(flakes));assert.equal(snowman.attrs['data-cooled'],'true');assert.equal(e.sounds.length,sounds);
        e.tick(7000);assert.equal(snowman.attrs['data-cooled'],'');assert.equal(snowman.attrs['data-thawing'],'true');
        assert.equal(actor.history.filter(([key,value])=>key==='data-reaction' && value==='cool').length,1);
        e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
    const e=environment({mode:'selected',characters:['snowmaiden','snowman'],trigger:'manual',forecast:{temperature:-4,expires:Infinity}},{seed:7919});
    e.click();const actors=watchVisitors(e,10000);assert(actors.every(n=>!n.history.some(([key,value])=>key==='data-reaction' && value==='cool')));
});
check('chicks peck only pumpkin seeds once and the rabbit chases a butterfly then rests',()=>{
    const {e,actor,previous}=friendlyFixture(['chick','pumpkin'],'peck');
    const seeds=e.document.body.children.find(n=>n.attrs['data-pecked']==='true');assert(seeds);assert(seeds.className.includes('funny-trail-seeds'));
    const other=previous.filter(n=>n.className.includes('funny-trail-seeds') && n!==seeds);assert(other.every(n=>!n.attrs['data-pecked']));
    e.tick(1400);assert(!e.document.body.children.includes(seeds));e.tick(5000);assert.equal(actor.history.filter(([key,value])=>key==='data-reaction' && value==='peck').length,1);
    const pair=pursuitFixture('bunny','butterfly');assert(pair.chasing.className.includes('funny-bunny'));
    for(let t=0;t<3000 && pair.chasing.attrs['data-reaction']!=='tired';t+=32) pair.e.tick(32);
    assert.equal(pair.chasing.attrs['data-reaction'],'tired');
});
check('crowded traces keep reserved seeds until arrival, without extending their original deadline',()=>{
    const {e}=friendlyFixture(['chick','pumpkin'],'forage');
    const seed=e.document.body.children.find(n=>n.attrs['data-forage']==='true');assert(seed);
    for(let i=0;i<7;i++) e.click();
    let full=false;
    for(let t=0;t<3000;t+=32) {
        e.tick(32);const marks=e.document.body.children.filter(n=>n.className.includes('funny-character-trail'));
        if(marks.length>=24) full=true;
        if(seed.attrs['data-forage']==='true') assert(e.document.body.children.includes(seed),'reserved seed survives cap pressure');
    }
    assert(full,'the shared cap was exercised');assert.notEqual(seed.attrs['data-forage'],'true');
    e.tick(Math.max(0,seed.createdAt+12032-e.now()));assert(!e.document.body.children.includes(seed));
    e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);
});
check('a chick abandons vanished seeds and an interrupted approach without pecking empty space',()=>{
    for(const exit of ['scroll','pointer','blur']) {
        const {e,actor}=friendlyFixture(['chick','pumpkin'],'forage');const p=e.center(actor);
        if(exit==='scroll') e.document.emit('scroll');
        if(exit==='pointer') {const d=Math.hypot(p.x-500,p.y-400);e.document.emit('pointermove',e.event({clientX:500+(p.x-500)/d*10,clientY:400+(p.y-400)/d*10}));}
        if(exit==='blur') e.window.emit('blur');
        e.tick(1600);assert(!actor.history.some(([key,value])=>key==='data-reaction' && value==='peck'));
        e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});
check('new friendly effects yield to pointer pursuit and clear on scroll, focus loss and Escape',()=>{
    for(const [pool,reaction] of [[['witch','zombie'],'sweep'],[['cat','elf'],'paw'],[['snowmaiden','snowman'],'cool'],[['chick','pumpkin'],'peck']]) {
        for(const exit of ['pointer','scroll','blur','hidden','escape']) {
            const {e,actor}=friendlyFixture(pool,reaction);const p=e.center(actor);
            if(exit==='pointer') {const d=Math.hypot(p.x-500,p.y-400);e.document.emit('pointermove',e.event({clientX:500+(p.x-500)/d*10,clientY:400+(p.y-400)/d*10}));e.tick(32);assert.notEqual(actor.attrs['data-reaction'],reaction);}
            if(exit==='scroll') {e.document.emit('scroll');assert(!e.document.body.children.some(n=>n.className.includes('funny-interaction')));}
            if(exit==='hidden') {e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
            if(exit==='escape') e.document.emit('keydown',{key:'Escape'});
            e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);assert.equal(e.visitors().length,0);
        }
    }
});
function wovenFixture(settings={},config={}) {
    const {e,v}=landInsect('spiders',config,settings),a=e.block.rect,neighbor=new e.blank.constructor();neighbor.isConnected=true;
    neighbor.rect={left:a.right+50,right:a.right+110,top:a.top,bottom:a.bottom,width:60,height:32};
    e.document.querySelectorAll=()=>[e.block,neighbor];e.tick(700);
    const web=e.document.body.children.find(n=>n.className.includes('funny-spider-thread'));assert(web);
    return {e,v,web,x:parseFloat(web.style.left)+parseFloat(web.style.width)/2,y:parseFloat(web.style.top)};
}
check('webs tremble nearby, unravel on fast crossings and expire even with no mouse movement',()=>{
    for(const crossing of [false,true]) {
        const {e,web,x,y}=wovenFixture();
        e.document.emit('pointermove',e.event({clientX:x,clientY:y-60}));assert.equal(web.attrs['data-web'],'tremble');
        e.document.emit('pointermove',e.event({clientX:x,clientY:crossing?y+60:y+15}));assert.equal(web.attrs['data-web'],'unravel');
        e.tick(400);assert(e.document.body.children.includes(web));e.tick(450);assert(!e.document.body.children.includes(web));
    }
    const {e,web}=wovenFixture();e.tick(9000);assert(e.document.body.children.includes(web));e.tick(7100);assert(!e.document.body.children.includes(web));
});
check('elf gifts open once on pointer or blank touch, stay silent when disabled and clear on inactive exits',()=>{
    for(const [sound,touch,trigger] of [['yes',false,'manual'],['no',false,'manual'],['yes',true,'manual'],['yes',false,'notification']]) {
        let sample;
        for(let seed=1;seed<=30 && !sample;seed++) {
            const e=environment({mode:'selected',characters:['elf'],trigger,sound},{seed:seed*631});
            if(trigger==='notification') {e.document.emit('pointerdown',e.event());idleNotification(e);} else e.click();
            e.tick(7000);const gift=e.document.body.children.find(n=>n.className==='funny-gift');if(gift) sample={e,gift};
        }
        assert(sample,'gift appears occasionally');const {e,gift}=sample,before=e.sounds.length;
        const x=parseFloat(gift.style.left),y=parseFloat(gift.style.top);
        if(touch) e.touch(x,y);else e.document.emit('pointermove',e.event({clientX:x,clientY:y}));
        assert(gift.className.includes('funny-gift-open'));assert(e.document.body.children.some(n=>n.className==='funny-burst funny-burst-confetti'));
        const after=e.sounds.length;assert.equal(after>before,sound==='yes' && trigger!=='notification');
        e.document.emit('pointermove',e.event({clientX:x,clientY:y}));assert.equal(e.sounds.length,after);
        e.tick(900);assert(!e.document.body.children.includes(gift));
        e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});
check('cats jump at meltwater and elves slip on runner tracks during natural nearby encounters',()=>{
    for(const [pool,reaction] of [[['cat','snowman'],'jump'],[['elf','sleigh'],'slip']]) {
        let found=0;
        for(let seed=1;seed<=50 && !found;seed++) {
            const e=environment({mode:'selected',characters:pool,trigger:'manual',forecast:{temperature:22,expires:Infinity}},{seed:seed*991});
            e.click();e.tick(2000);e.click();const actors=watchVisitors(e,18000);
            found=actors.filter(v=>v.history.some(([key,value])=>key==='data-reaction' && value===reaction)).length;
            if(found) {assert(!e.document.body.children.some(n=>n.className==='funny-stats'));e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);}
        }
        assert(found,reaction+' happens without moving the pointer or altering actor state');
    }
});
check('flies avoid existing webs without landing on them or requiring pointer movement',()=>{
    let found=0;
    for(let seed=1;seed<=30 && !found;seed++) {
        const e=environment({mode:'selected',characters:['spiders','fly'],trigger:'manual'},{seed:seed*1877,blocks:true});
        e.click();e.tick(2000);const spider=e.visitors().find(v=>v.className==='funny-visitor funny-spiders');if(!spider) continue;
        const p=e.center(spider);e.block.rect={left:p.x-50,right:p.x+50,top:p.y+20,bottom:p.y+52,width:100,height:32};
        const neighbor=new e.blank.constructor();neighbor.isConnected=true;neighbor.rect={left:p.x+90,right:p.x+140,top:p.y+20,bottom:p.y+52,width:50,height:32};
        e.document.querySelectorAll=()=>[e.block,neighbor];
        const actors=watchVisitors(e,16000);
        found=actors.filter(v=>v.history.some(([key,value])=>key==='data-encounter' && value==='avoiding-web')).length;
        e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);
    }
    assert(found,'a naturally nearby fly avoids a woven web');
});

check('fleeing visitors still leave sparse short traces and retain the same expiry and input cleanup',()=>{
    for(const character of ['cat','sleigh','snowman','imp']) {
        const e=environment({mode:'selected',characters:[character],trigger:'manual'},{width:2400,height:1600});
        e.click({clientX:1200,clientY:800});e.tick(700);const v=e.visitors()[0];
        const start=e.center(v),dx=start.x-1200,dy=start.y-800,length=Math.hypot(dx,dy),nx=dx/length,ny=dy/length;
        const records=new Set();
        for(let ms=0;ms<3500 && e.visitors().includes(v);ms+=100) {
            e.document.emit('pointermove',e.event({clientX:1200+nx*(ms/100+1),clientY:800+ny*(ms/100+1)}));e.tick(100);
            e.document.body.children.filter(n=>n.className.includes('funny-character-trail')).forEach(n=>records.add(n));
        }
        assert(records.size>0,character+' leaves a trace when chased');assert(records.size<=3,'escape traces are sparse');
        const marks=[...records];for(let i=1;i<marks.length;i++) assert(marks[i].createdAt-marks[i-1].createdAt>=1100);
        if(character==='sleigh') assert(marks.every(n=>parseFloat(n.style.width)<=24.001),'no long lines behind a fast sleigh');
        assert(!e.document.body.children.some(n=>n.className==='funny-stats'));e.document.emit('scroll');assert(marks.every(n=>!e.document.body.children.includes(n)));
    }
});

check('a fly chased toward a web bends around it while increasing distance from the pointer',()=>{
    let verified=0;
    for(let seed=1;seed<=40 && !verified;seed++) {
        const e=environment({mode:'selected',characters:['spiders','fly'],trigger:'manual'},{seed:seed*1877,blocks:true});
        e.click();e.tick(2000);const spider=e.visitors().find(v=>v.className==='funny-visitor funny-spiders');if(!spider) continue;
        const p=e.center(spider);e.block.rect={left:p.x-50,right:p.x+50,top:p.y+20,bottom:p.y+52,width:100,height:32};
        const neighbor=new e.blank.constructor();neighbor.isConnected=true;neighbor.rect={left:p.x+90,right:p.x+140,top:p.y+20,bottom:p.y+52,width:50,height:32};
        e.document.querySelectorAll=()=>[e.block,neighbor];
        for(let t=0;t<15000 && !verified;t+=50) {
            e.tick(50);const fly=e.visitors().find(v=>v.attrs['data-encounter']==='avoiding-web');
            const web=e.document.body.children.find(v=>v.className.includes('funny-spider-thread'));if(!fly || !web) continue;
            const f=e.center(fly),x=parseFloat(web.style.left),y=parseFloat(web.style.top),width=parseFloat(web.style.width),angle=parseFloat(web.style.transform.slice(7));
            const end={x:x+Math.cos(angle)*width,y:y+Math.sin(angle)*width};
            const projection=Math.max(0,Math.min(1,((f.x-x)*(end.x-x)+(f.y-y)*(end.y-y))/(width*width)));
            const q={x:x+(end.x-x)*projection,y:y+(end.y-y)*projection};
            const distance=Math.hypot(f.x-q.x,f.y-q.y),nx=(f.x-q.x)/distance,ny=(f.y-q.y)/distance;
            if(distance>=100 || distance<30) continue;
            const mouse={x:f.x+nx*100,y:f.y+ny*100};
            e.document.emit('pointermove',e.event({clientX:mouse.x,clientY:mouse.y}));
            if(fly.className.includes('funny-squashed') || web.attrs['data-web']==='unravel') break;
            e.document.emit('pointermove',e.event({clientX:mouse.x-nx*3,clientY:mouse.y-ny*3}));
            e.tick(160);const next=e.center(fly),dx=next.x-f.x,dy=next.y-f.y;
            assert(fly.attrs['data-encounter']==='avoiding-web');
            assert(Math.hypot(next.x-mouse.x+nx*3,next.y-mouse.y+ny*3)>97,'escape remains away from the pointer');
            assert(Math.abs(dx*-ny+dy*nx)>Math.abs(dx*nx+dy*ny),'head-on escape bends sideways around the web');
            verified++;
        }
    }
    assert(verified,'a head-on chase was exercised through public pointer events');
});

check('portals, visitors and descending spiders stay below the visible sky from their first frame',()=>{
    for (const height of [360, 800]) for (const character of ['spiders','sleigh','ghost','cat']) {
        const e=environment({mode:'selected',characters:[character],trigger:'manual'},{realWeather:true,height});
        e.click({clientY:12});
        const v=e.visitors()[0], band=e.window.funnyWeather.skyBottom();
        assert(v && band>0);
        const portal=e.document.body.children.find(n=>n.className==='funny-portal');
        if (character==='spiders') {
            const thread=e.document.body.children.find(n=>n.className==='funny-spider-line');
            assert.equal(parseFloat(thread.style.top),band);
        } else assert(parseFloat(portal.style.top)>=band);
        for (let i=0;i<200;i++) {
            assert(e.center(v).y-parseFloat(v.style.height)/2>=band,character);
            e.tick(32);
        }
    }
});
check('spiders descend on passive threads away from the pointer, then resume landing without an empty portal',()=>{
    for(const coarse of [false,true]) {
        const e=environment({mode:'selected',characters:['spiders'],trigger:'manual'},{coarse});e.click();
        const v=e.visitors()[0],initial=e.center(v),line=e.document.body.children.find(n=>n.className==='funny-spider-line');
        assert(line);assert.equal(line.attrs['aria-hidden'],'true');assert.equal(line.children.length,3);
        assert(initial.y<0 && Math.abs(initial.x-500)>=110);assert(!e.document.body.children.some(n=>n.className==='funny-portal'));
        e.tick(700);const midway=e.center(v);assert(midway.y>initial.y);assert.equal(v.attrs['data-descending'],'true');
        assert(parseFloat(line.style.height)>0);e.tick(1200);assert(!e.document.body.children.includes(line));assert.equal(v.attrs['data-descending'],'');
        assert(e.visitors().includes(v));assert(e.center(v).y>=midway.y);assert.equal(e.visitors().length,1);
    }
});
check('a descending spider can be caught, interrupted by a chase, or cleared without orphan threads',()=>{
    for(const exit of ['catch','chase','scroll','blur','hidden','escape','resize','print','reduced','pagehide']) {
        const e=environment({mode:'selected',characters:['spiders'],trigger:'manual'});e.click();e.tick(750);
        const v=e.visitors()[0],p=e.center(v);assert(e.document.body.children.some(n=>n.className==='funny-spider-line'));
        if(exit==='catch') e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));
        if(exit==='chase') {const d=Math.hypot(p.x-500,p.y-400);e.document.emit('pointermove',e.event({clientX:500+(p.x-500)/d*3,clientY:400+(p.y-400)/d*3}));e.tick(32);}
        if(exit==='scroll') e.document.emit('scroll');if(exit==='blur') e.window.emit('blur');
        if(exit==='hidden') {e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(exit==='escape') e.document.emit('keydown',{key:'Escape'});if(exit==='resize') e.window.emit('resize');
        if(exit==='print') e.window.emit('beforeprint');if(exit==='reduced') {e.reduced.matches=true;e.reduced.emit('change');}if(exit==='pagehide') e.window.emit('pagehide');
        assert(!e.document.body.children.some(n=>n.className==='funny-spider-line'),exit);e.tick(200000,250);assert.equal(e.raf.size,0);
    }
});
check('rain gradually washes dust while sun dries puddles; night and ongoing rain do not evaporate them',()=>{
    for(const weather of ['rain clouds','clouds']) {
        const e=environment({mode:'selected',characters:['zombie'],trigger:'manual'},{weather});e.click();e.tick(2000);
        const mark=e.document.body.children.find(n=>n.className.includes('funny-trail-dust'));assert(mark);
        assert.equal(mark.attrs['data-weathering'],weather==='rain clouds'?'wash':undefined);
        e.tick(2000);assert(e.document.body.children.includes(mark));e.tick(4000);assert.equal(e.document.body.children.includes(mark),weather==='clouds');
        e.window.emit('blur');assert(!e.document.body.children.includes(mark));
    }
    for(const [weather,hour,dry] of [['sun',12,true],['sun',22,false],['rain sun clouds',12,false],['moon',22,false]]) {
        const e=environment({mode:'selected',characters:['snowman'],trigger:'manual'},{weather,date:'2026-10-30T'+hour+':00:00'});e.click();e.tick(800);
        const v=e.visitors()[0],p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));
        const puddle=e.document.body.children.find(n=>n.className==='funny-melt-puddle');assert(puddle);assert.equal(puddle.attrs['data-weathering'],dry?'dry':undefined);
        e.tick(3000);assert(e.document.body.children.includes(puddle));e.tick(4100);assert.equal(e.document.body.children.includes(puddle),!dry);
    }
});
check('warm snow traces melt before becoming jumpable water, then dry in sunshine without extending their deadline',()=>{
    for(const temperature of [-4,4]) {
        const e=environment({mode:'selected',characters:['snowman'],trigger:'manual',forecast:{icon:'clear-day',temperature,expires:Infinity}},{weather:'sun'});
        e.click();e.tick(2000);const trace=e.document.body.children.find(n=>n.className.includes('funny-trail-snow'));assert(trace);
        assert.equal(trace.attrs['data-weathering'],temperature>0?'thaw':undefined);
        e.tick(4200);assert.equal(trace.className.includes('funny-trail-water'),temperature>0);
        if(temperature>0) assert.equal(trace.attrs['data-weathering'],'dry');
        assert(e.document.body.children.includes(trace));e.tick(8000);assert(!e.document.body.children.includes(trace));
    }
});
check('snow continues melting after its visitor is gone, without keeping a frame loop or surviving blur',()=>{
    for(const blur of [false,true]) {
        const e=environment({mode:'selected',characters:['snowman'],trigger:'manual',forecast:{icon:'clear-day',temperature:22,expires:Infinity}},{weather:'sun'});
        e.click();e.tick(2000);const trace=e.document.body.children.find(n=>n.className.includes('funny-trail-snow'));assert(trace);
        const p=e.center(e.visitors()[0]);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));e.tick(1500);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);
        if(blur) e.window.emit('blur');e.tick(4000);
        if(blur) assert(!e.document.body.children.includes(trace));
        else {assert(e.document.body.children.includes(trace));assert(trace.className.includes('funny-trail-water'));assert.equal(trace.attrs['data-weathering'],'dry');}
        e.tick(12000);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});
check('rain washes the monster crumbs but keeps the readable bite and restoration lifecycle',()=>{
    const e=environment({mode:'selected',characters:['muncher'],trigger:'manual'},{weather:'rain clouds',meals:true});
    e.click();e.tick(650);const p=e.center(e.visitors()[0]);e.block.rect={left:p.x-10,right:p.x+10,top:p.y-10,bottom:p.y+10,width:20,height:20};
    e.tick(1000);const meal=e.document.body.children.find(n=>n.className==='funny-meal-mark');assert(meal);assert.equal(meal.attrs['data-weathering'],'wash');
    assert(e.block.className.includes('funny-eaten'));assert(meal.style['--funny-teeth-width']);
    const crumbs=e.document.body.children.find(n=>n.className==='funny-crumbs');assert(crumbs);assert.equal(crumbs.attrs['data-weathering'],'wash');
    e.window.emit('blur');assert(!e.block.className.includes('funny-eaten'));assert(!e.document.body.children.includes(meal));e.tick(500);assert.equal(e.timers.size,0);
});
check('vampires raise their cloak and leave in daytime sun, but feed normally at night and under clouds',()=>{
    for(const [weather,icon,hour,expires,hides] of [['sun','clear-day',12,Infinity,true],['','clear-day',12,Infinity,true],['sun','clear-day',20,Infinity,false],['clouds','cloudy',12,Infinity,false],['moon','clear-night',22,Infinity,false],['','clear-day',12,0,false],['','unknown',12,Infinity,false]]) {
        const e=environment({mode:'selected',characters:['vampire'],trigger:'manual',forecast:{icon,expires}},{weather,date:'2026-10-30T'+hour+':00:00'});e.click();e.tick(1700);
        const v=e.visitors()[0];assert(v);assert.equal(v.attrs['data-sun-hiding'],hides?'true':undefined);
        if(hides) {assert(v.children.some(n=>n.attrs.class==='funny-vampire-cloak'));assert(!v.children.some(n=>n.attrs.class==='funny-accessory'));}
        e.tick(7000);assert.equal(e.visitors().includes(v),!hides);assert(!e.document.body.children.some(n=>n.className==='funny-stats'));
    }
    const {e,v}=landInsect('vampire',{weather:'moon',date:'2026-10-30T22:00:00'});e.tick(2000);assert.equal(v.attrs['data-fed'],'true');assert(!v.attrs['data-sun-hiding']);
});
check('sun interrupts vampire feeding, preserves a partial blood splat, and stays silent for notifications',()=>{
    const {e,v}=landInsect('vampire',{weather:'clouds'});e.tick(900);e.window.funnyWeather.current=()=> 'sun';
    for(let t=0;t<1200 && !v.attrs['data-sun-hiding'];t+=50) e.tick(50);
    assert.equal(v.attrs['data-sun-hiding'],'true');assert.notEqual(v.attrs['data-perched'],'true');
    const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));
    assert(v.className.includes('funny-squashed'));assert(v.children.some(n=>n.attrs.class==='funny-insect-blood'));assert(!v.children.some(n=>n.attrs.class==='funny-vampire-cloak'));
    e.window.emit('blur');e.tick(500);assert.equal(e.visitors().length,0);assert.equal(e.timers.size,0);
    const silent=environment({mode:'selected',characters:['vampire'],trigger:'notification'},{weather:'sun'});silent.document.emit('pointerdown',silent.event());idleNotification(silent);silent.tick(10000);assert.equal(silent.sounds.length,0);
});

/** Exercise natural groups, recording actors even after they have left the document. */
function wolfScene(predicate, config={}, settings={}) {
    for(let seed=1;seed<=60;seed++) {
        const e=environment({trigger:'manual',mode:'selected',characters:['wolf','bunny','chick','elf','snowmaiden','deer','cat'],sound:'no',...settings},{...config,seed:seed*7919});
        if(settings.trigger==='notification') {e.document.emit('pointerdown',e.event());idleNotification(e);} else e.click();
        const actors=new Set();
        for(let t=0;t<20000;t+=32) {
            e.tick(32);e.visitors().forEach(v=>actors.add(v));
            const v=[...actors].find(v=>predicate(v,e));if(v) return {e,v,actors};
        }
    }
    assert.fail('No natural group reached the requested behavior');
}
check('a wolf becomes full after two or three meals, licks and hiccups once, then leaves without another hunt',()=>{
    for(const [sound,trigger] of [['yes','manual'],['no','manual'],['yes','notification']]) {
        const {e,v}=wolfScene(v=>v.attrs['data-sated']==='true',{}, {sound,trigger});
        const meals=Number(v.attrs['data-meals']);assert(meals===2 || meals===3);
        assert(Number(v.style['--funny-wolf-belly'])>1 && Number(v.style['--funny-wolf-belly'])<=1.36);
        const first=e.sounds.length,history=v.history.length;
        for(let t=0;t<5000 && !v.attrs['data-satisfied-exit'];t+=32) e.tick(32);
        assert.equal(v.attrs['data-satisfied-exit'],'true');
        for(const reaction of ['lick','hiccup']) assert.equal(v.history.filter(([k,x])=>k==='data-reaction' && x===reaction).length,1);
        assert(!v.history.slice(history).some(([k,x])=>k==='data-encounter' && x==='chasing'));
        assert.equal(Number(v.attrs['data-meals']),meals);
        const p=e.center(v);e.tick(200);const q=e.center(v);assert(Math.hypot(q.x-p.x,q.y-p.y)<30,'satisfied exit is slower than an ordinary escape');
        if(sound==='no' || trigger==='notification') assert.equal(e.sounds.length,0);else assert(e.sounds.slice(first).some(s=>s.type==='triangle' && s.frequency===180 && s.time-s.start<.2));
        e.tick(200000,250);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});
check('a prey gets at most one lateral escape and warns just one nearby friend without an alarm chain',()=>{
    const {e,v,actors}=wolfScene(v=>!!v.attrs['data-dodge']);const p=e.center(v),kind=v.attrs['data-dodge'];
    assert(['hop','slip','turn'].includes(kind));e.tick(160);const q=e.center(v);assert(Math.hypot(q.x-p.x,q.y-p.y)>25);
    for(let t=0;t<12000;t+=32) {e.tick(32);e.visitors().forEach(x=>actors.add(x));}
    for(const actor of actors) assert(actor.history.filter(([k,x])=>k==='data-dodge' && x).length<=1);
    const warned=wolfScene(v=>v.attrs['data-reaction']==='warning');const start=warned.e.center(warned.v);
    warned.e.tick(300);const end=warned.e.center(warned.v);assert(Math.hypot(end.x-start.x,end.y-start.y)>15);
    warned.e.tick(1600);assert.notEqual(warned.v.attrs['data-reaction'],'warning');
    warned.e.tick(10000);assert.equal(warned.v.history.filter(([k,x])=>k==='data-reaction' && x==='warning').length,1);
    e.window.emit('blur');warned.e.window.emit('blur');e.tick(500);warned.e.tick(500);assert.equal(e.timers.size+warned.e.timers.size,0);
});
check('meal scraps follow wind, rain washes only blood and pawprints, and snow gradually covers remains',()=>{
    for(const weather of ['wind','rain','snow']) {
        const {e}=wolfMealFixture('chick','normal',{weather,wind:{x:-1,y:0,speed:25}});
        const before=new Set(e.document.body.children);e.tick(1250);
        const mark=e.document.body.children.find(n=>n.className==='funny-meal-remains' && !before.has(n));assert(mark);
        const feathers=mark.children.filter(n=>n.className==='funny-remain-feather'),blood=mark.children.find(n=>n.className==='funny-remain-blood');
        assert(feathers.every(n=>parseFloat(n.style['--drift-x'])<0));assert(!blood.style['--drift-x']);
        if(weather==='rain') {assert.equal(blood.attrs['data-weathering'],'wash');assert.equal(blood.style.animationDuration,'6000ms');assert(feathers.every(n=>n.attrs['data-weathering']!=='wash'));}
        if(weather==='snow') assert.equal(mark.attrs['data-weathering'],'cover');
        const paw=e.document.body.children.find(n=>n.className.includes('funny-wolf-track'));assert(paw);
        assert.equal(paw.attrs['data-weathering'],weather==='rain'?'wash':weather==='snow'?'cover':undefined);
        e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert(!e.document.body.children.includes(mark));
    }
});
check('curious characters turn away from a still pointer while cats stay nearby and play',()=>{
    for(const character of ['ghost','elf','wolf','cat','blackcat']) {
        const e=environment({trigger:'manual',mode:'selected',characters:[character],sound:'no'});e.click();const v=e.visitors()[0];
        for(let t=0;t<16000 && !v.attrs['data-curious'];t+=32) e.tick(32);
        const cat=['cat','blackcat'].includes(character);assert.equal(v.attrs['data-curious'],cat?'play':'wander',character);
        const p=e.center(v),d=Math.hypot(p.x-500,p.y-400);e.tick(1800);const q=e.center(v),after=Math.hypot(q.x-500,q.y-400);
        if(cat) {assert(after>120 && after<160);assert(v.history.some(([k,x])=>k==='data-reaction' && x==='play'));}
        else assert(after>d+15,character+' moves away after noticing the pointer');
        assert(!e.document.body.children.some(n=>n.className==='funny-stats'));e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);
    }
});
/** Put a synthetic visible control above a naturally spawned animal, away from the pointer. */
function shelterFixture(character='cat', config={}) {
    const e=environment({trigger:'manual',mode:'selected',characters:[character],sound:'no'},{weather:'rain',blocks:true,...config});
    e.click();e.tick(700);const v=e.visitors()[0],p=e.center(v);
    e.block.rect={left:p.x-70,right:p.x+70,top:p.y-65,bottom:p.y-35,width:140,height:30};
    return {e,v};
}
check('animals shelter briefly under visible controls in rain, then release on activity or changed weather',()=>{
    for(const character of ['cat','blackcat','bunny','chick']) {
        const {e,v}=shelterFixture(character);e.tick(1300);assert.equal(v.attrs['data-shelter'],'true',character);
        assert(e.center(v).y>e.block.rect.bottom);const p=e.center(v);e.tick(500);assert.deepEqual(e.center(v),p);
        e.tick(4500);assert.notEqual(v.attrs['data-shelter'],'true');e.tick(4000);assert.equal(v.history.filter(([k,x])=>k==='data-shelter' && x==='true').length,1);
        e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);
    }
    for(const stop of ['scroll','sun','removed','focus','hidden']) {
        const {e,v}=shelterFixture();if(stop==='focus') e.document.activeElement=e.block;
        if(stop==='hidden') e.block.computedStyle={visibility:'hidden'};
        e.tick(1300);
        if(stop==='scroll') e.document.emit('scroll');if(stop==='sun') e.window.funnyWeather.current=()=> 'sun';if(stop==='removed') e.block.isConnected=false;
        e.tick(1100);assert.notEqual(v.attrs['data-shelter'],'true',stop);
    }
});
check('new wolf poses clear on inactive pages and reduced motion',()=>{
    for(const stop of ['blur','hidden','escape','reduced']) {
        const {e}=wolfScene(v=>v.attrs['data-sated']==='true');
        if(stop==='blur') e.window.emit('blur');if(stop==='hidden') {e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(stop==='escape') e.document.emit('keydown',{key:'Escape'});if(stop==='reduced') {e.reduced.matches=true;e.reduced.emit('change');}
        e.tick(10000);assert.equal(e.visitors().length,0);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});

check('seasonal actors dominate whole groups, guests remain possible and manual choices stay uniform',()=>{
    const fixtures=[['2026-01-20',['snowman','casper']],['2026-03-01',['martenitsa','stork']],
        ['2026-04-12',['bunny','chick','butterfly']],['2026-07-01',['butterfly','firefly','mosquito']],
        ['2026-10-30',['ghost','ghostgirl','ghostplay','casper','zombie','pumpkin','vampire','bat','spiderweb','spiders','blackcat','witch','muncher','imp']],
        ['2026-12-15',['sleigh','elf','snowmaiden','deer','snowman','present']]];
    for(const [date,seasonal] of fixtures) {
        const e=environment({trigger:'manual',sound:'no'},{date:date+'T12:00:00'});
        let primary=0, guests=0, first=0;const samples=480;
        for(let i=0;i<samples;i++) {
            e.document.emit('keydown',{key:'Escape'});e.click();
            if(seasonal.includes(e.visitors()[0].className.split(' ')[1].slice(6))) first++;
            const actors=watchVisitors(e,1500).map(v=>v.className.split(' ')[1].slice(6));
            assert.equal(new Set(actors).size,actors.length);
            actors.forEach(name=>{if(seasonal.includes(name)) primary++;else guests++;});
        }
        assert(primary>guests*3,date+' prioritizes the season throughout the group');
        assert(guests>0,date+' still permits year-round guests');assert(first>samples*5/6,date+' normally starts with its seasonal theme');
    }
    const pool=['snowman','casper','wolf','spiders'], e=environment({mode:'selected',characters:pool,trigger:'manual',strength:'gentle',sound:'no'},{date:'2026-01-20T12:00:00'});
    const counts=Object.fromEntries(pool.map(name=>[name,0]));
    for(let i=0;i<600;i++) {e.document.emit('keydown',{key:'Escape'});e.click();counts[e.visitors()[0].className.split(' ')[1].slice(6)]++;}
    assert(Object.values(counts).every(n=>n>110 && n<190),'manual mode does not bias winter actors');
});

/** Exercise gremlins through the same pointer, clock and notification entry points as other actors. */
function gremlinFixture(config={}, settings={}) {
    const e=environment(Object.assign({mode:'selected',characters:['imp'],trigger:'manual',sound:'no'},settings),config);
    if(settings.trigger==='notification') {e.document.emit('pointerdown',e.event());idleNotification(e);}
    else e.click();
    e.tick(700);
    return e;
}
check('gremlin clicks add one copy with a cooldown, preserve notification silence and do not count as catches',()=>{
    for(const settings of [{sound:'yes'},{sound:'no'},{sound:'yes',trigger:'notification'}]) {
        const e=gremlinFixture({},settings), original=e.visitors()[0], p=e.center(original);
        e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));assert.equal(e.visitors().length,1);
        const sounds=e.sounds.length;
        e.document.emit('pointerdown',e.event({clientX:p.x,clientY:p.y}));assert.equal(e.visitors().length,2);
        e.document.emit('pointerdown',e.event({clientX:p.x,clientY:p.y}));assert.equal(e.visitors().length,2);
        assert.equal(e.sounds.length>sounds,settings.sound==='yes' && settings.trigger!=='notification');
        e.tick(700);const copy=e.visitors().find(v=>v!==original), q=e.center(copy), before=e.sounds.length;
        e.document.emit('pointerdown',e.event({clientX:q.x,clientY:q.y}));assert.equal(e.visitors().length,3);
        if(settings.trigger==='notification') assert.equal(e.sounds.length,before);
        assert(!e.document.body.children.some(n=>n.className==='funny-stats'));
        e.window.emit('blur');e.tick(500);assert.equal(e.visitors().length,0);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});
/** Seed a lone holiday gift so unrelated arrival sounds do not occupy the shared cue slot. */
function presentFixture(config={}, settings={}) {
    const e=environment({trigger:'manual',sound:'no',...settings},{date:'2026-12-25T12:00:00',seed:settings.trigger==='notification'?175:settings.strength==='gentle'?327:1703,...config});
    if(settings.trigger==='notification') {e.document.emit('pointerdown',e.event());idleNotification(e);}
    else e.click({clientX:e.window.innerWidth/2,clientY:e.window.innerHeight/2});
    e.tick(2100);
    const present=e.visitors().find(v=>v.className.includes('funny-present'));
    assert(present,'seeded holiday group contains the present');
    return {e,present};
}
check('presents are rare Christmas and New Year surprises, never manual selections or winter guests',()=>{
    for(const date of ['2026-11-30','2026-12-01','2026-12-31','2027-01-07','2027-01-08','2026-02-01','2026-07-01']) {
        const e=environment({trigger:'manual',sound:'no'},{date:date+'T12:00:00',seed:175});e.click();e.tick(2000);
        assert.equal(e.visitors().some(v=>v.className.includes('funny-present')),['2026-12-01','2026-12-31','2027-01-07'].includes(date),date);
    }
    const manual=environment({mode:'selected',characters:['present'],trigger:'manual'},{date:'2026-12-25T12:00:00'});manual.click();assert.equal(manual.visitors().length,0);
    const e=environment({trigger:'manual',sound:'no'},{date:'2026-12-25T12:00:00'});let gifts=0;
    for(let i=0;i<1000;i++) {
        e.document.emit('keydown',{key:'Escape'});e.click();e.tick(2000,100);
        if(e.visitors().some(v=>v.className.includes('funny-present')))gifts++;
    }
    assert(gifts>0 && gifts<30,'rare but reachable: '+gifts+' gifts per 1000 groups');
});
check('a present keeps its appearance, ignores hovering and expires without scoring a hit',()=>{
    const {e,present}=presentFixture({}, {strength:'gentle'}), start=e.center(present);assert.equal(parseFloat(present.style.width),200);
    e.tick(10000);const moved=e.center(present);
    assert(Math.hypot(moved.x-start.x,moved.y-start.y)<80,'slow drift');
    e.document.emit('pointermove',e.event({clientX:moved.x,clientY:moved.y}));assert(!present.className.includes('funny-leaving'));
    while(e.visitors().includes(present) && e.now()<151000)e.tick(100);
    assert(e.now()>=120000 && e.now()<=150700,'unopened gift uses the normal 120-150 second lifetime');
    assert(!e.visitors().includes(present));assert(present.className.includes('funny-present-fading'));
    assert(!e.document.body.children.some(n=>n.className==='funny-stats'));
});
check('automatic holiday presents fit narrow screens with the pointer inside the viewport',()=>{
    for(const [width,height] of [[320,568],[390,844],[844,390]]) {
        const e=environment({sound:'no'},{width,height,date:'2026-12-25T12:00:00',seed:175});
        e.tick([...e.timers.values()][0].at+2100,100);
        const gift=e.visitors().find(v=>v.className.includes('funny-present'));assert(gift,width+'x'+height);
        const p=e.center(gift),w=parseFloat(gift.style.width),h=parseFloat(gift.style.height);
        assert(p.x>=w/2 && p.x<=width-w/2 && p.y>=h/2 && p.y<=height-h/2);
    }
});
check('a present requires a blank-space double click or double tap, ignoring single clicks and touch gestures',()=>{
    for(const action of ['control','text','right','modified','scroll','hold','cancel','click','tap','doubleclick','doubletap']) {
        const {e,present}=presentFixture({coarse:['scroll','hold','cancel','tap','doubletap'].includes(action)}), p=e.center(present);
        const event=e.event({clientX:p.x,clientY:p.y});
        if(action==='control') {e.block.interactive=true;event.target=e.block;}
        if(action==='text') {e.blank.childNodes=[{nodeType:3,textContent:'Important document text'}];}
        if(action==='right')event.button=2;if(action==='modified')event.ctrlKey=true;
        if(['scroll','hold','cancel','tap','doubletap'].includes(action)) {
            event.pointerType='touch';e.document.emit('pointerdown',event);e.tick(action==='hold'?500:50);
            if(action==='cancel')e.document.emit('pointercancel');
            if(action==='scroll')event.clientY+=30;
            e.document.emit('pointerup',event);
            if(action==='doubletap') {e.tick(80);e.document.emit('pointerdown',event);e.tick(50);e.document.emit('pointerup',event);}
        } else {
            e.document.emit('pointerdown',event);
            if(action!=='click')e.document.emit('dblclick',event);
        }
        assert.equal(e.visitors().includes(present),!['doubleclick','doubletap'].includes(action),action);
        assert(!e.document.body.children.some(n=>n.className==='funny-stats'),'opening is not a kill');
    }
    const css=fs.readFileSync(require('node:path').join(__dirname,'../css/funny.css'),'utf8');
    assert(!/\.funny-visitor\.funny-present[^}]+pointer-events:\s*auto/.test(css));
});
check('present contents are staggered, mixed, mainly gremlins and bounded by each screen and gentle mode',()=>{
    for(const [width,height,strength] of [[1920,1080,'normal'],[1000,800,'normal'],[390,844,'normal'],[320,568,'normal'],[390,844,'gentle']]) {
        const {e,present}=presentFixture({width,height},{strength}), before=e.visitors().filter(v=>v!==present), p=e.center(present);
        const limit=Math.max(4,Math.min(50,Math.floor(width*height/40000*(strength==='gentle'?.5:1))));
        e.click({clientX:p.x,clientY:p.y});
        assert.equal(e.visitors().length,before.length,'the lid opens before the first arrival');
        const box=e.document.body.children.find(n=>n.className==='funny-present-open');assert(box);
        assert.equal(box.children[0].children[0].attrs.href,'/characters.svg#present-open');
        assert.equal(box.children[1].children[0].attrs.href,'/characters.svg#present-lid');
        assert.equal(e.visitors().length,before.length,'opening double click creates no extra group');
        const released=new Set();let maximum=e.visitors().length,lastArrival=0,closingAt=0;
        for(let t=0;t<16000;t+=20) {
            e.tick(20);maximum=Math.max(maximum,e.visitors().length);
            for(const v of e.visitors().filter(v=>!before.includes(v))) if(!released.has(v)) {
                assert(e.document.body.children.includes(box),'the box remains for every arrival');
                assert(!closingAt,'no characters arrive while the empty box collapses');
                if(lastArrival)assert(v.createdAt-lastArrival>=640,'characters leave one after another');
                lastArrival=v.createdAt;released.add(v);
            }
            if(lastArrival && e.now()-lastArrival<650) {
                assert(e.document.body.children.includes(box),'the last arrival has time to clear the box');
                assert(!box.className.includes('funny-portal-closing'));
            }
            if(!closingAt && box.className.includes('funny-portal-closing'))closingAt=e.now();
            if(closingAt && e.now()-closingAt<980)assert(e.document.body.children.includes(box),'the box stays for the full collapse and fade');
        }
        assert(closingAt,'the empty box begins its collapse');
        assert(!e.document.body.children.includes(box),'the collapsed box fades away');
        assert(maximum<=limit,'viewport limit '+width+' '+strength+': '+maximum);
        const children=[...released];assert(children.length<= (strength==='gentle'?5:16));
        if(limit-before.length>=2) {
            assert(children.length>=2);assert(children.some(v=>!v.className.includes('funny-imp')),'mixed group');
            const imps=children.filter(v=>v.className.includes('funny-imp'));assert(imps.length>=children.length/2);
            assert(children[1].createdAt>children[0].createdAt,'delayed second arrival');
        }
        assert(children.every(v=>['imp','sleigh','elf','snowmaiden','deer','snowman'].some(c=>v.className.split(' ').includes('funny-'+c))));
        e.window.emit('blur');e.tick(3000);assert.equal(e.visitors().length,0);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});
check('delayed present contents stop on blur, hidden page, Escape, resize, reduced motion and a stale timer',()=>{
    for(const stop of ['blur','hidden','escape','resize','reduced','late']) {
        const {e,present}=presentFixture(), p=e.center(present);
        e.click({clientX:p.x,clientY:p.y});
        if(stop==='blur')e.window.emit('blur');if(stop==='hidden'){e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(stop==='escape')e.document.emit('keydown',{key:'Escape'});if(stop==='resize')e.window.emit('resize');
        if(stop==='reduced'){e.reduced.matches=true;e.reduced.emit('change');}
        const before=e.visitors().slice();e.tick(4000,stop==='late'?4000:16);
        if(stop==='late') {
            assert(e.visitors().filter(v=>!before.includes(v)).length<=1,'a stalled frame cannot replay a crowd');
            e.tick(20000,20000);assert(!e.document.body.children.some(n=>n.className.includes('funny-present-open')));
        }
        else {assert.equal(e.visitors().length,0);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);assert(!e.document.body.children.some(n=>n.className.includes('funny-present-open')));}
    }
});
check('present opening uses one short shared cue and notification gifts keep all contents silent',()=>{
    for(const notification of [false,true]) {
        const {e,present}=presentFixture({scene:true},{sound:'yes',trigger:notification?'notification':'manual'});e.tick(2500);const p=e.center(present);
        // Measure the opening before released visitors can make their own later catch sounds.
        const before=e.sounds.length;e.click({clientX:p.x,clientY:p.y});e.tick(100);
        assert.equal(e.sounds.length-before,notification?0:3);
        if(notification){e.tick(15000);assert.equal(e.sounds.length,0);}
    }
});
check('paper crumpling sounds once at collapse, respects settings and never queues after interruption or a busy cue',()=>{
    for(const state of ['normal','scary','gentle','off','notification','blur','hidden','busy','late']) {
        const {e,present}=presentFixture({scene:true},{sound:state==='off'?'no':state==='scary'?'scary':'yes',strength:state==='gentle'?'gentle':'normal',trigger:state==='notification'?'notification':'manual'});
        e.tick(2500);const p=e.center(present);e.click({clientX:p.x,clientY:p.y});
        const box=e.document.body.children.find(n=>n.className==='funny-present-open');assert(box);
        if(state==='blur')e.window.emit('blur');
        if(state==='hidden'){e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(state==='busy'){e.tick(1600);assert(e.window.funnyScene.cue(1,20000,()=>{},'busy'));}
        if(state==='late')e.tick(20000,20000);
        for(let t=0;t<16000;t+=20) {
            if(!box.className.includes('funny-portal-closing'))assert(!e.sounds.some(s=>s.type==='noise'),'paper starts only with the collapse');
            e.tick(20);
        }
        const paper=e.sounds.filter(s=>s.type==='noise'), audible=['normal','scary','gentle'].includes(state);
        assert.equal(paper.length,audible?1:0,state);
        if(audible){assert(Math.abs(paper[0].time-paper[0].start-.55)<.001);const data=paper[0].buffer.getChannelData(0);assert(data.some(v=>Math.abs(v)>.1));assert(data.every(v=>Number.isFinite(v)&&Math.abs(v)<=1));}
        e.tick(10000);assert.equal(e.sounds.filter(s=>s.type==='noise').length,paper.length,'no deferred replay');
    }
});
check('gremlins ignore controls, modified clicks and touch scrolling; a short blank tap splits once',()=>{
    for(const action of ['control','right','modified','scroll','hold','cancel','tap']) {
        const e=gremlinFixture({coarse:['scroll','hold','cancel','tap'].includes(action)}), p=e.center(e.visitors()[0]);
        const event=e.event({clientX:p.x,clientY:p.y});
        if(action==='control') {e.block.interactive=true;event.target=e.block;}
        if(action==='right') event.button=2;
        if(action==='modified') event.ctrlKey=true;
        if(['scroll','hold','cancel','tap'].includes(action)) event.pointerType='touch';
        e.document.emit('pointerdown',event);assert.equal(e.visitors().length,1);
        if(event.pointerType==='touch') {
            e.tick(action==='hold'?400:50);
            if(action==='scroll') event.clientY+=80;
            e.document.emit(action==='cancel'?'pointercancel':'pointerup',event);
        }
        assert.equal(e.visitors().length,action==='tap'?2:1,action);
    }
});
check('manual portals also obey the fifty-gremlin cap and only a deliberate click catches one at the cap',()=>{
    const e=environment({mode:'selected',characters:['imp'],trigger:'manual',sound:'no'},{width:6000,height:4000});
    for(let i=0;i<55;i++) e.document.emit('dblclick',e.event({clientX:3000,clientY:2000}));
    assert.equal(e.visitors().length,50);e.tick(700,700);
    const p=e.center(e.visitors()[0]);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));
    assert(e.visitors().every(v=>!v.className.includes('funny-leaving')));
    e.document.emit('pointerdown',e.event({clientX:p.x,clientY:p.y}));
    assert.equal(e.visitors().filter(v=>v.className.includes('funny-leaving')).length,1);
    e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
});
check('rain splits slowly, each new copy waits twelve seconds and the family expires together',()=>{
    const e=gremlinFixture({weather:'rain clouds',width:2400,height:1600});
    const original=e.visitors()[0], all=new Set([original]);let first=null;
    for(let t=700;t<61000;t+=32) {
        e.tick(32);assert(e.raf.size<=1,'multiplying inside a frame must not create a second animation loop');
        for(const v of e.visitors()) if(!all.has(v)) {
            all.add(v);if(!first) first=v;
            assert.equal(v.attrs['data-rain-born'],'true','rain copies emerge through the water bubble');
            assert(e.document.body.children.some(n=>n.className.includes('funny-burst-bubble')));
        }
        if(e.now()<12000) assert.equal(all.size,1);
        if(first && e.now()<first.createdAt+12000) assert.equal(all.size,2,'a copy must wait its own full interval');
    }
    assert(first && first.createdAt>=12000 && first.createdAt<=18032);
    assert(all.size>2,'rain can split the family again');assert(e.visitors().length>0);
    e.tick(180000-e.now(),180000-e.now());assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);
    e.tick(20000);assert.equal(e.timers.size,0);
});
check('dry weather, expired forecasts and background pages never multiply gremlins',()=>{
    for(const config of [{weather:'sun'},{weather:'clouds'},{}]) {
        const e=gremlinFixture(config,{forecast:{icon:'rain',temperature:12,expires:0}});
        assert.equal(watchVisitors(e,60000).length,1);
    }
    for(const exit of ['blur','hidden','escape']) {
        const e=gremlinFixture({weather:'rain clouds'});
        if(exit==='blur') e.window.emit('blur');
        if(exit==='hidden') {e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(exit==='escape') e.document.emit('keydown',{key:'Escape'});
        e.tick(81000);assert.equal(e.visitors().length,0);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});
check('gremlins leave normal bounded tracks, wash them in rain and rest after chasing lights',()=>{
    const e=gremlinFixture({weather:'rain clouds'});e.tick(3000);
    const tracks=e.document.body.children.filter(n=>n.className.includes('funny-imp-track'));
    assert(tracks.length);assert(tracks.every(n=>n.className.includes('funny-trail-paws') && n.attrs['data-weathering']==='wash'));
    e.document.emit('scroll');assert(tracks.every(n=>!e.document.body.children.includes(n)));
    for(const prey of ['butterfly','firefly']) {
        const pair=pursuitFixture('imp',prey);pair.e.tick(3000);
        assert.equal(pair.chasing.attrs['data-reaction'],'tired');pair.e.tick(3100);
        assert.notEqual(pair.chasing.attrs['data-reaction'],'tired');
    }
    const meal=wolfMealFixture('imp');assert(meal);
});

check('viewport crowd limits include pending groups and copies, and release capacity after a catch',()=>{
    for(const [width,height,limit] of [[390,844,8],[1000,800,20],[1920,1080,50]]) {
        const e=environment({mode:'selected',characters:['ghost','casper','elf'],trigger:'manual',sound:'no'},{width,height});
        for(let i=0;i<60;i++) e.click({clientX:width/2,clientY:height/2});
        assert.equal(e.visitors().length,limit);e.tick(2000);
        assert(e.visitors().length<=limit,'delayed portal launches share the same cap');
        const victim=e.visitors()[0],p=e.center(victim);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));e.tick(300);
        const before=e.visitors().length;e.click({clientX:width/2,clientY:height/2});
        assert(e.visitors().length>before && e.visitors().length<=limit);
        e.window.innerWidth=200;e.window.innerHeight=300;
        assert.doesNotThrow(()=>e.click(),'a smaller viewport can be observed before its resize cleanup runs');
        e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
    const e=environment({mode:'selected',characters:['imp'],trigger:'manual',sound:'no'},{width:390,height:844});
    for(let i=0;i<8;i++) e.click({clientX:195,clientY:422});e.tick(700,700);
    const p=e.center(e.visitors()[0]);e.document.emit('pointerdown',e.event({clientX:p.x,clientY:p.y}));
    assert.equal(e.visitors().length,8);assert(e.visitors().every(v=>!v.className.includes('funny-leaving')));
    assert(!e.document.body.children.some(n=>n.className.includes('funny-burst')),'a full small screen neither splits nor catches the gremlin');
});
check('small viewports bound trails and discard their timers on resize',()=>{
    const e=environment({mode:'selected',characters:['imp'],trigger:'manual',sound:'no'},{width:390,height:844});
    for(let i=0;i<8;i++) e.click({clientX:195,clientY:422});
    let peak=0;
    for(let t=0;t<15000;t+=50) {
        e.tick(50);const n=e.document.body.children.filter(n=>n.className.includes('funny-character-trail')).length;
        peak=Math.max(peak,n);assert(n<=9);
    }
    assert(peak>0);e.window.emit('resize');e.tick(1000);assert.equal(e.visitors().length,0);assert.equal(e.timers.size,0);
});
check('lightning gives free actors one brief silent pose and yields to pointer movement and inactive pages',()=>{
    for(const end of ['recover','pointer','blur','hidden','escape']) {
        const e=environment({mode:'selected',characters:['ghost'],trigger:'manual',sound:'yes'});e.click();e.tick(700);
        const v=e.visitors()[0],sounds=e.sounds.length;e.window.funnyEffects.lightning();
        assert(['startled','duck'].includes(v.attrs['data-reaction']));assert.equal(e.sounds.length,sounds);
        const reaction=v.attrs['data-reaction'];e.window.funnyEffects.lightning();assert.equal(v.attrs['data-reaction'],reaction);
        if(end==='recover') {e.tick(950);assert(!['startled','duck'].includes(v.attrs['data-reaction']));}
        if(end==='pointer') {const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));e.tick(300);assert(!e.visitors().includes(v));}
        if(end==='hidden') {e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(end==='escape') e.document.emit('keydown',{key:'Escape'});
        e.window.emit('blur');e.window.funnyEffects.lightning();e.tick(500);
        assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
    const pair=pursuitFixture('cat','fly');pair.e.window.funnyEffects.lightning();
    assert.equal(pair.chasing.attrs['data-encounter'],'chasing');assert(!['startled','duck'].includes(pair.chasing.attrs['data-reaction']));
});

check('strong rain wind flips a free umbrella once, follows its direction and restores it silently',()=>{
    for(const direction of [-1,1]) for(const strength of ['normal','gentle']) {
        const e=environment({mode:'selected',characters:['casper'],trigger:'manual',sound:'no',strength},{seed:997,weather:'rain clouds wind',wind:{x:direction,y:0,speed:28}});
        e.click();const v=e.visitors()[0];e.tick(7000);assert(!v.history.some(([k,x])=>k==='data-reaction'&&x==='umbrella'));
        for(let i=0;i<120 && v.attrs['data-reaction']!=='umbrella';i++) e.tick(50);
        assert.equal(v.attrs['data-reaction'],'umbrella');
        const prop=v.children.find(n=>n.attrs['class']==='funny-accessory');assert(prop.firstChild.attrs.href.endsWith('#accessory-umbrella-flipped'));
        assert.equal(Math.sign(parseFloat(v.style['--funny-gust-angle'])),direction);
        e.tick(1700);assert(prop.firstChild.attrs.href.endsWith('#accessory-umbrella'));
        e.tick(22000);assert.equal(v.history.filter(([k,x])=>k==='data-reaction'&&x==='umbrella').length,1);assert.equal(e.sounds.length,0);
    }
});
check('umbrella poses require strong rainy wind and yield to weather changes, catches and inactive pages',()=>{
    for(const [weather,speed] of [['rain',8],['rain',19],['wind clouds',28],['sun',28]]) {
        const e=environment({mode:'selected',characters:['casper'],trigger:'manual'},{weather,wind:{x:1,y:0,speed}});e.click();const v=e.visitors()[0];e.tick(20000);
        assert(!v.history.some(([k,x])=>k==='data-reaction'&&x==='umbrella'));
    }
    for(const end of ['calm','dry','pointer','blur','escape']) {
        const config={seed:997,weather:'rain wind',wind:{x:1,y:0,speed:28}},e=environment({mode:'selected',characters:['casper'],trigger:'manual'},config);
        e.click();const v=e.visitors()[0];for(let i=0;i<260&&v.attrs['data-reaction']!=='umbrella';i++)e.tick(50);
        assert.equal(v.attrs['data-reaction'],'umbrella');
        if(end==='calm') config.wind={x:1,y:0,speed:5};
        if(end==='dry') config.weather='sun';
        if(end==='pointer'){const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));}
        if(end==='blur')e.window.emit('blur');
        if(end==='escape')e.document.emit('keydown',{key:'Escape'});
        e.tick(1200);
        if(end==='calm'||end==='dry') {assert.notEqual(v.attrs['data-reaction'],'umbrella');assert(!v.children.some(n=>n.firstChild?.attrs.href.endsWith('#accessory-umbrella-flipped')));}
        else assert.equal(e.visitors().length,0);
        e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});
check('fog lights only fireflies and changes their halo state without adding nodes or timers',()=>{
    for(const character of ['firefly','butterfly']) {
        const config={weather:'fog'},e=environment({mode:'selected',characters:[character],trigger:'manual',sound:'no'},config);
        e.click();const v=e.visitors()[0];e.tick(2000);
        assert.equal(v.attrs['data-fog-glow'],character==='firefly'?'true':undefined);
        assert.equal(v.children.length,1);e.tick(2000);
        if(character==='firefly')assert.equal(v.history.filter(([k])=>k==='data-fog-glow').length,1);
        config.weather='clouds';e.tick(1100);assert.notEqual(v.attrs['data-fog-glow'],'true');
        e.window.emit('blur');e.tick(500);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});
check('snow builds on heads and ears gradually, shakes off once and melts when the forecast changes',()=>{
    for(const character of ['casper','cat','blackcat','imp']) for(const strength of ['normal','gentle']) {
        const config={seed:997,weather:'snow clouds'},e=environment({mode:'selected',characters:[character],trigger:'manual',strength,sound:'no'},config);
        e.click();const v=e.visitors()[0];assert(!v.children.some(n=>n.attrs['class']==='funny-snow-cover'));
        e.tick(1500);const cover=v.children.find(n=>n.attrs['class']==='funny-snow-cover');assert(cover);const early=Number(cover.style.opacity);
        e.tick(4000);assert(Number(cover.style.opacity)>early);assert(Number(cover.style.opacity)<0.5);
        for(let i=0;i<300&&v.attrs['data-reaction']!=='snowshake';i++)e.tick(50);
        assert.equal(v.attrs['data-reaction'],'snowshake');assert(Number(cover.style.opacity)<0.12);
        const flakes=e.document.body.children.find(n=>n.className.includes('funny-snow-shower'));assert(flakes);assert.equal(flakes.children.length,3);
        e.tick(2500);assert(!e.document.body.children.includes(flakes));const before=Number(cover.style.opacity);assert(before>0.12);
        config.weather='clouds';e.tick(5000);assert(!v.children.includes(cover));assert.equal(e.sounds.length,0);
        assert.equal(v.history.filter(([k,x])=>k==='data-reaction'&&x==='snowshake').length,1);
        e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});
check('snow stays off insects and umbrellas, and clearing a scene removes its covers and flakes',()=>{
    for(const [character,weather] of [['fly','snow clouds'],['casper','snow rain']]) {
        const e=environment({mode:'selected',characters:[character],trigger:'manual'},{weather});e.click();e.tick(116000);
        assert(e.visitors().every(v=>!v.children.some(n=>n.attrs['class']==='funny-snow-cover')));
    }
    for(const end of ['pointer','hidden','escape']) {
        const e=environment({mode:'selected',characters:['casper'],trigger:'manual'},{seed:997,weather:'snow clouds'});e.click();const v=e.visitors()[0];e.tick(5000);
        assert(v.children.some(n=>n.attrs['class']==='funny-snow-cover'));
        if(end==='pointer'){const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));}
        if(end==='hidden'){e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(end==='escape')e.document.emit('keydown',{key:'Escape'});
        e.tick(500);assert.equal(e.visitors().length,0);
        e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});

check('polar visitors require a fresh temperature below zero in seasonal mode, but manual selection is free',()=>{
    for(const temperature of [-4,0,4,null,'-4']) {
        const e=environment({trigger:'manual',forecast:{temperature,icon:'snow',expires:Infinity}},{date:'2026-07-15T12:00:00'}),seen=new Set();
        for(let i=0;i<70;i++){e.click();e.tick(1700);e.visitors().forEach(v=>seen.add(v.className.split(' ')[1]));e.document.emit('keydown',{key:'Escape'});}
        for(const c of ['polarbear','penguin'])assert.equal(seen.has('funny-'+c),typeof temperature==='number'&&temperature<0);
    }
    for(const c of ['polarbear','penguin','mouse']){const e=environment({trigger:'manual',mode:'selected',characters:[c]});e.click();assert.equal(e.visitors().length,1);}
});
check('polar bears chase penguins without catching them and wolves leave both polar visitors alone',()=>{
    const {e,chasing,evading}=pursuitFixture('polarbear','penguin'),a=e.center(chasing),b=e.center(evading);
    e.tick(100);const aa=e.center(chasing),bb=e.center(evading);
    assert(Math.hypot(bb.x-b.x,bb.y-b.y)>Math.hypot(aa.x-a.x,aa.y-a.y));e.tick(6500);assert(!evading.className.includes('swallowed'));assert(!evading.className.includes('burrowing'));
    const w=environment({trigger:'manual',mode:'selected',characters:['wolf','polarbear','penguin'],sound:'no'},{seed:23757,width:1400,height:1000});w.click();
    const actors=watchVisitors(w,20000),wolves=actors.filter(v=>v.className.includes('funny-wolf'));
    assert(wolves.length);assert(wolves.every(v=>!v.history.some(([k,x])=>k==='data-encounter'&&x==='chasing')));
    w.window.emit('blur');w.tick(500);assert.equal(w.raf.size,0);
});
check('rain companions share one umbrella and every interruption releases both participants',()=>{
    for(const end of ['timeout','pointer','weather','blur']) {
        const config={seed:23757,weather:'rain',width:1400,height:1000};
        const e=environment({trigger:'manual',mode:'selected',characters:['elf','chick'],sound:'no'},config);e.click();
        for(let t=0;t<16000&&!e.visitors().some(v=>v.attrs['data-pair']==='share');t+=50)e.tick(50);
        const host=e.visitors().find(v=>v.attrs['data-pair']==='share'),guest=e.visitors().find(v=>v.attrs['data-pair']==='guest');assert(host&&guest);
        if(end==='pointer'){const p=e.center(host);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));}
        if(end==='weather')config.weather='clouds';
        if(end==='blur')e.window.emit('blur');
        e.tick(end==='timeout'?5000:1300);assert.equal(host.attrs['data-pair'],'');assert.equal(guest.attrs['data-pair'],'');
        e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});
check('a snowball exchange uses one bounded projectile and yields to a departing partner',()=>{
    const e=environment({trigger:'manual',mode:'selected',characters:['snowmaiden','snowman'],sound:'no'},{seed:23757,weather:'snow',width:1400,height:1000});e.click();
    for(let t=0;t<16000&&!e.document.body.children.some(n=>n.className.includes('funny-snowball'));t+=50)e.tick(50);
    const ball=e.document.body.children.find(n=>n.className.includes('funny-snowball'));assert(ball);assert.equal(ball.children.length,1);
    const partners=e.visitors().filter(v=>v.attrs['data-pair']==='snowball');assert.equal(partners.length,2);e.tick(900);assert(!e.document.body.children.includes(ball));
    assert(partners.some(v=>['duck','thanks'].includes(v.attrs['data-reaction'])));e.tick(1500);assert(partners.every(v=>!v.attrs['data-pair']));
});
check('cats nudge an existing resting leaf only once and stop if that leaf disappears',()=>{
    for(const vanishes of [false,true]) {
        const e=environment({trigger:'manual',mode:'selected',characters:['cat'],sound:'no'},{weather:'wind',seed:23757,width:1400,height:1000});let kicked=0,valid=true;
        e.window.funnyWeather.leafNear=(x,y)=>({x:x+(x>700?55:-55),y:y+20,valid:()=>valid,kick:()=>{kicked++;valid=false;return true;}});
        e.click();for(let t=0;t<15000&&!e.visitors().some(v=>v.attrs['data-leaf-play']==='stalking');t+=50)e.tick(50);
        const cat=e.visitors().find(v=>v.attrs['data-leaf-play']==='stalking');assert(cat);if(vanishes)valid=false;e.tick(3000);
        assert.equal(kicked,vanishes?0:1);assert.equal(cat.attrs['data-leaf-play'],'');e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);
    }
});
check('mice nibble several visible elements, leave tiny teeth and escape through one temporary hole',()=>{
    const config={blocks:[],seed:7919,width:1400,height:1000},e=environment({trigger:'manual',mode:'selected',characters:['mouse'],sound:'no'},config);
    for(const x of [70,350,900,1150])for(const y of [180,400,700]){const b=new e.Element();b.isConnected=true;b.textContent='Intact';b.rect={left:x,right:x+160,top:y,bottom:y+80,width:160,height:80};config.blocks.push(b);}
    e.click();const seen=new Set(),bites=[],holes=[];
    for(let t=0;t<50000;t+=50){e.tick(50);for(const n of e.document.body.children)if(!seen.has(n)){seen.add(n);if(n.className.includes('funny-nibbles'))bites.push(n);if(n.className==='funny-mouse-hole')holes.push(n);}}
    assert(bites.length>=3&&bites.length<=5);assert.equal(holes.length,1);assert(bites.every(n=>n.children.length>=2&&n.children.length<=4));
    assert(new Set(bites.map(n=>n.style.left+':'+n.style.top)).size>=3);assert(config.blocks.every(b=>b.textContent==='Intact'&&!b.className));
    assert.equal(e.visitors().length,0);e.tick(16000);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
});
check('cats catch mice at contact, eat briefly and never count their meal as a pointer hit',()=>{
    const e=environment({trigger:'manual',mode:'selected',characters:['cat','mouse'],sound:'no'},{seed:7919,width:1400,height:1000});e.click();let mouse,cat,caught=false;
    for(let t=0;t<15000&&!caught;t+=16){e.tick(16);mouse=e.visitors().find(v=>v.className.includes('funny-mouse'))||mouse;cat=e.visitors().find(v=>v.className.includes('funny-cat'))||cat;caught=!!mouse?.className.includes('funny-burrowing');}
    assert(caught);assert.equal(cat.attrs['data-reaction'],'gulp');assert(Math.hypot(e.center(cat).x-e.center(mouse).x,e.center(cat).y-e.center(mouse).y)<25);
    e.tick(800);assert(!e.visitors().includes(mouse));assert(!e.document.body.children.some(n=>n.className==='funny-stats'));
});
check('cold breath and spring flowers use cached temperatures and remain bounded',()=>{
    for(const temperature of [-4,0,null]) {
        const e=environment({trigger:'manual',mode:'selected',characters:['cat'],sound:'no',forecast:{temperature,expires:Infinity}},{weather:'clouds',seed:997});e.click();let breaths=0;const seen=new Set();
        for(let t=0;t<14000;t+=50){e.tick(50);for(const n of e.document.body.children)if(n.className.includes('funny-cold-breath')&&!seen.has(n)){seen.add(n);breaths++;}}
        assert.equal(breaths>0,temperature===-4);assert(breaths<5);
    }
    for(const date of ['2026-04-25','2026-10-30']) {
        const e=environment({trigger:'manual',mode:'selected',characters:['butterfly'],sound:'no',forecast:{temperature:22,expires:Infinity}},{weather:'sun',date:date+'T12:00:00',seed:997});e.click();const flowers=new Set();
        for(let t=0;t<20000;t+=50){e.tick(50);e.document.body.children.filter(n=>n.className.includes('funny-spring-flower')).forEach(n=>flowers.add(n));}
        assert.equal(flowers.size>0,date.includes('-04-'));assert(flowers.size<=2);
    }
});
check('solar shadows reverse from morning to evening and ghosts never acquire one',()=>{
    const offsets=[];for(const hour of ['08','12','17'])for(const character of ['cat','ghost']) {
        const e=environment({trigger:'manual',mode:'selected',characters:[character]},{weather:'sun',date:'2026-04-25T'+hour+':00:00'});e.click();e.tick(1000);
        const shadow=e.visitors()[0].children.find(n=>n.attrs['class']==='funny-sun-shadow');assert.equal(!!shadow,character==='cat');if(shadow)offsets.push(parseFloat(shadow.style.transform.slice(11)));
    }assert(offsets[0]<0&&offsets[1]===0&&offsets[2]>0);
});
check('shared pause blocks manual and automatic heroes, survives focus changes and resumes with a full wait',()=>{
    for(const choice of [0,1]) {
        const e=environment({mode:'selected',characters:['cat'],sound:'yes'},{scene:true});e.click();e.tick(800);const controls=e.document.body.children.find(n=>n.className==='funny-controls');assert(controls);
        controls.children[choice+1].emit('click');e.tick(800);assert.equal(e.visitors().length,0);e.click();e.tick(5000);assert.equal(e.visitors().length,0);
        e.window.emit('blur');assert.equal(e.timers.size,0);e.window.emit('focus');e.click();assert.equal(e.visitors().length,0);
        if(choice===0)e.tick(900000,900000);else controls.children[3].emit('click');
        assert(!e.window.funnyScene.paused());const due=[...e.timers.values()][0].at-e.now();assert(due>=60000&&due<=120000);
        e.click();assert.equal(e.visitors().length,1);
    }
});
check('shared sound arbitration yields weather, lets foreground cues finish and stays silent in the background',()=>{
    const e=environment({trigger:'manual',sound:'no'},{scene:true}),s=e.window.funnyScene;let hushed=0;
    assert(s.cue(0,3000,()=>hushed++));assert(s.cue(1,800,()=>hushed++));assert.equal(hushed,1);assert(!s.cue(1,800,()=>{}));assert(!s.cue(0,3000,()=>{}));
    assert(!s.cue(3,800,()=>hushed++));assert.equal(hushed,1);e.window.emit('blur');assert.equal(hushed,2);assert(!s.cue(3,800,()=>{}));
    e.window.emit('focus');assert(!s.cue(0,100,()=>{}));e.tick(1400);assert(s.cue(0,100,()=>{}));
});
check('sound bursts share a rolling budget, quiet gaps and repeat cooldowns without replaying rejected cues',()=>{
    const e=environment({trigger:'manual',sound:'no'},{scene:true}),s=e.window.funnyScene;let accepted=0;
    for(let n=0;n<150;n++){if(s.cue(1,500,()=>{},'voice-'+(n%6)))accepted++;e.tick(100);}
    assert.equal(accepted,4);assert.equal(e.timers.size,0);assert(s.cue(2,100,()=>{},'pop'));e.tick(800);assert(!s.cue(2,100,()=>{},'pop'));
    e.tick(3200);assert(s.cue(2,100,()=>{},'pop'));
});
check('rapid actual groups remain visual but cannot flood the shared audio channel',()=>{
    const e=environment({trigger:'manual',mode:'selected',characters:['ghostplay'],sound:'yes'},{scene:true,width:3000,height:2000});
    for(let n=0;n<8;n++){e.click();e.tick(200);}assert(e.visitors().length>1);assert.equal(e.sounds.length,4);
    e.window.emit('blur');assert(e.audio.every(a=>a.state==='closed'));e.tick(5000);assert.equal(e.sounds.length,4);
});
check('audio release holds the current envelope and ends before the next cue starts',()=>{
    const e=environment({trigger:'manual',sound:'no'},{scene:true}),calls=[];
    const param={value:.012,cancelAndHoldAtTime:t=>calls.push(['hold',t]),linearRampToValueAtTime:(v,t)=>calls.push(['ramp',v,t])};
    e.window.funnyScene.fade(param,2);assert.deepEqual(calls,[['hold',2],['ramp',0,2.02]]);
    delete param.cancelAndHoldAtTime;param.cancelScheduledValues=t=>calls.push(['cancel',t]);param.setValueAtTime=(v,t)=>calls.push(['set',v,t]);calls.length=0;
    e.window.funnyScene.fade(param,2);assert.deepEqual(calls,[['cancel',2],['set',.012,2],['ramp',0,2.02]]);
});
check('sustained slow frames reduce shared quality, stable frames restore it gradually and long gaps do not count',()=>{
    const e=environment({trigger:'manual',sound:'no'},{scene:true}),s=e.window.funnyScene;let t=100;
    for(let i=0;i<90;i++){s.sample(t);s.sample(t);t+=60;}assert(s.quality()<=0.7&&s.quality()>=0.4);const low=s.quality();
    t+=20000;s.sample(t);assert.equal(s.quality(),low);for(let i=0;i<550;i++){t+=16;s.sample(t);}assert(s.quality()>low&&s.quality()<1);
    for(let i=0;i<2000;i++){t+=16;s.sample(t);}assert.equal(s.quality(),1);
});

check('web dew grows only in wet weather and dries without altering the web lifetime',()=>{
    const config={weather:'fog'}, {e,web}=wovenFixture({},config);e.tick(1100);const dew=web.children.find(n=>n.className==='funny-web-dew');assert(dew);assert.equal(dew.children.length,4);assert.equal(dew.style.opacity,'1');
    e.window.funnyWeather.current=()=>'sun';e.tick(1100);assert.equal(dew.style.opacity,'0');e.window.emit('blur');e.tick(500);assert(!e.document.body.children.includes(web));assert.equal(e.timers.size,0);
});
check('one mouse hole attracts the other mice, cancels their gnawing and expires without renewal',()=>{
    const config={blocks:[],seed:7919,width:1400,height:1000},e=environment({trigger:'manual',mode:'selected',characters:['mouse'],sound:'no'},config);
    for(const x of [70,350,900,1150])for(const y of [180,400,700]){const b=new e.Element();b.isConnected=true;b.rect={left:x,right:x+160,top:y,bottom:y+80,width:160,height:80};config.blocks.push(b);}
    for(let i=0;i<4;i++){e.click();e.tick(700);}const mice=e.visitors().slice();let hole;
    for(let t=0;t<45000&&!hole;t+=50){e.tick(50);hole=e.document.body.children.find(n=>n.className==='funny-mouse-hole');}assert(hole);
    const survivors=e.visitors().filter(v=>!v.className.includes('funny-burrowing'));assert(survivors.length);e.tick(1200);
    assert(survivors.every(v=>v.className.includes('funny-burrowing')||v.history.some(([k,x])=>k==='data-hole-running'&&x==='true')));
    assert(e.document.body.children.some(n=>n.className.includes('funny-mouse-track')&&n.createdAt>=hole.createdAt));
    e.tick(10500);assert(!e.document.body.children.includes(hole));assert(mice.filter(v=>v.className.includes('funny-burrowing')).length>=2);
    e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
});
check('puddles reflect one nearby solid visitor and discard its silhouette when that visitor leaves',()=>{
    const e=environment({trigger:'manual',mode:'selected',characters:['snowman'],sound:'no',forecast:{temperature:22,expires:Infinity}},{weather:'clouds',seed:997});e.click();const v=e.visitors()[0];let puddle;
    for(let t=0;t<14000&&!puddle;t+=100){e.tick(100);puddle=e.document.body.children.find(n=>n.children.some(c=>c.attrs['class']==='funny-reflection'));}assert(puddle);
    assert.equal(puddle.children.filter(c=>c.attrs['class']==='funny-reflection').length,1);
    const point=e.center(v);e.document.emit('pointermove',e.event({clientX:point.x,clientY:point.y}));e.tick(1600);
    assert(!puddle.children.some(c=>c.attrs['class']==='funny-reflection'));e.window.emit('blur');assert.equal(e.raf.size,0);
});

check('mice stay inside the viewport under wind and flee through a fallback hole on empty pages',()=>{
    for(const width of [390,1400]) {
        const e=environment({trigger:'manual',mode:'selected',characters:['mouse'],sound:'no'},{width,height:900,weather:'wind',wind:{x:1,y:1,speed:60},seed:7919});e.click();const mouse=e.visitors()[0];let hole=false;
        for(let t=0;t<50000;t+=50){e.tick(50);if(!e.visitors().includes(mouse))break;if(mouse.className.includes('funny-burrowing')){hole=true;continue;}if(t<700)continue;const p=e.center(mouse);assert(p.x>=29&&p.x<=width-29);assert(p.y>=25&&p.y<=875);}
        assert(hole);assert.equal(e.visitors().length,0);e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});

check('wolves never hunt their own kind and still notice later prey',()=>{
    const choices=['wolf'],e=environment({trigger:'manual',mode:'selected',characters:choices,sound:'no'},{seed:7919});
    e.click();e.tick(700);e.click();const wolves=e.visitors().slice();e.tick(6000);
    assert.equal(e.visitors().length,2);assert(wolves.every(v=>!v.attrs['data-meals']&&!v.history.some(([k,x])=>k==='data-encounter'&&x==='chasing')));
    choices.splice(0,1,'bunny');e.click();e.tick(3000);assert(wolves.some(v=>v.history.some(([k,x])=>k==='data-encounter'&&x==='chasing')));
});
check('crowded mice all use a hole before the hard deadline, even when one exit is congested',()=>{
    for(const seed of [73,997,7919,23757]) {
        const e=environment({trigger:'manual',mode:'selected',characters:['mouse'],sound:'no'},{seed});
        for(let i=0;i<6;i++){e.click();e.tick(700);}const mice=e.visitors().slice();e.tick(60000);
        assert.equal(mice.length,6);assert(mice.every(n=>n.className.includes('funny-burrowing')),String(seed));assert.equal(e.visitors().length,0);
        e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});

check('all selectable characters keep finite positions and release effects across weather and input lifecycles',()=>{
    const names=['ghost','ghostgirl','ghostplay','casper','zombie','sleigh','elf','snowmaiden','deer','pumpkin','vampire','bat','spiderweb','spiders','cat','blackcat','witch','muncher','wolf','imp','snowman','martenitsa','stork','bunny','chick','butterfly','firefly','fly','mosquito','polarbear','penguin','mouse','snail','squirrel','robin','frog','hedgehog'];
    for(const weather of ['sun','rain wind','snow cold','fog'])for(const character of names) {
        const e=environment({trigger:'manual',mode:'selected',characters:[character],sound:'yes',forecast:{temperature:weather==='snow cold'?-4:18,expires:Infinity}},
            {seed:7919,scene:true,weather,wind:{x:-1,y:0.1,speed:30},coarse:weather==='fog',width:weather==='fog'?390:1000,height:800});
        e.click({clientX:e.window.innerWidth/2,clientY:400});
        assert.equal(e.visitors().length,1,character);
        for(let i=0;i<15;i++){e.tick(500);for(const actor of e.visitors()){const p=e.center(actor);assert(Number.isFinite(p.x)&&Number.isFinite(p.y),character);}}
        e.document.emit('scroll');e.document.emit('input');e.window.emit('blur');e.tick(500);
        assert.equal(e.visitors().length,0,character);assert.equal(e.timers.size,0,character);assert.equal(e.raf.size,0,character);assert(e.audio.every(a=>a.state==='closed'),character);
        assert(!e.document.body.children.some(n=>/funny-(?:character-trail|insect-mark|mouse-hole|interaction|departing)/.test(n.className)),character);
    }
});
check('combined controllers stop on blur, preserve weather across manual groups and restart idle time on focus',()=>{
    for(const mode of ['selected','off']) {
        const e=environment({trigger:'both',mode,characters:['ghost'],sound:'no'},{scene:true,realWeather:true});
        const layers=()=>e.document.body.children.filter(n=>n.className.includes('funny-weather-layer'));
        e.click();e.tick(2000);const layer=layers()[0];assert(layer);e.click();assert.equal(layers().length,1);assert.equal(layers()[0],layer);
        e.window.emit('blur');e.tick(500);assert.equal(layers().length,0);assert.equal(e.visitors().length,0);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
        e.click();assert.equal(layers().length,0);e.tick(120000,1000);assert.equal(e.timers.size,0);
        e.window.emit('focus');const due=[...e.timers.values()][0].at-e.now();assert(due>=60000&&due<=120000);e.tick(due-1);assert.equal(layers().length,0);e.tick(1);assert.equal(layers().length,1);
        e.document.visibilityState='hidden';e.document.emit('visibilitychange');assert.equal(layers().length,0);assert.equal(e.timers.size,0);
    }
});
check('mixed crowds remain bounded, catchable and disposable with late arrivals and repeated weather changes',()=>{
    for(const coarse of [false,true])for(const seed of [73,7919,23757]) {
        const config={seed,scene:true,coarse,width:coarse?390:1200,height:900,weather:'rain wind',wind:{x:1,y:0,speed:35}},e=environment({trigger:'manual',mode:'selected',sound:'no',characters:['cat','blackcat','mouse','wolf','polarbear','penguin','ghost','ghostgirl','muncher','imp','elf','chick','spiders','fly']},config);
        for(let n=0;n<8;n++){e.click({clientX:e.window.innerWidth/2,clientY:450});e.tick(1000);assert(e.visitors().length<=Math.max(4,Math.floor(e.window.innerWidth*900/40000)));}
        e.window.funnyWeather.current=()=>'snow cold';e.tick(7000);e.document.emit('scroll');
        e.window.funnyWeather.current=()=>'sun';e.tick(7000);e.document.emit('keydown',{key:'Escape'});e.tick(2000);
        assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});

/** Natural actors with a small deposit-provider double; no controller state is exposed. */
function weatherActorFixture(kind, seed=997) {
    const config={seed,weather:kind==='hat'?'wind':kind==='scent'?'rain':'snow',wind:{x:1,y:0,speed:kind==='hat'||kind==='huddle'?28:8},width:1400,height:1000};
    const choices=kind==='slide'?['polarbear','penguin']:kind==='scent'?['wolf','bunny','chick']:kind==='huddle'?['penguin']:kind==='hat'?['elf']:['snowman'];
    const forecast={temperature:-5,expires:Infinity};
    const e=environment({trigger:'manual',mode:'selected',characters:choices,sound:'no',forecast},config);
    let valid=true,collections=0;
    if(kind==='slide'||kind==='gather') e.window.funnyWeather.surfaceNear=(x,y)=>({x,y,valid:()=>valid,collect:()=>{if(!valid)return false;collections++;return true;}});
    e.click();if(kind==='huddle'){e.tick(700);e.click();e.tick(700);e.click();}
    return {e,config,forecast,choices,invalidate:()=>{valid=false;},collections:()=>collections};
}
function waitWeatherAct(e, kind, duration=20000) {
    for(let t=0;t<duration;t+=32){e.tick(32);const actor=e.visitors().find(v=>v.attrs['data-weather-act']===kind);if(actor)return actor;}
    assert.fail('Missing weather scene: '+kind);
}
check('weather scenes: icy penguins accelerate, bears brake and neither catches nor blocks the pointer',()=>{
    const {e}=weatherActorFixture('slide',10967),penguin=waitWeatherAct(e,'slide');
    const bear=e.visitors().find(v=>v.attrs['data-weather-act']==='brake');assert(bear);
    const a=e.center(penguin),b=e.center(bear);e.tick(100);const aa=e.center(penguin),bb=e.center(bear);
    assert(Math.hypot(aa.x-a.x,aa.y-a.y)>Math.hypot(bb.x-b.x,bb.y-b.y)*2);
    assert(!penguin.attrs['data-swallowed']);e.tick(1700);assert(!penguin.attrs['data-weather-act']);assert(!bear.attrs['data-weather-act']);
    e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
});
check('weather scenes: snow repair consumes one real deposit, fills gradually and melts in warmth',()=>{
    const {e,config,forecast,collections}=weatherActorFixture('gather'),v=waitWeatherAct(e,'packing');
    assert.equal(collections(),1);e.tick(500);const early=Number(v.style['--funny-snow-body']);assert(early>0.88&&early<1);
    e.tick(1400);assert.equal(v.attrs['data-snow-repaired'],'true');assert.equal(Number(v.style['--funny-snow-body']),1);
    config.weather='sun';forecast.temperature=12;e.tick(3000);assert(Number(v.style['--funny-snow-body'])<1);assert(Number(v.style['--funny-snow-body'])>0.88);
    e.tick(5500);assert.equal(Number(v.style['--funny-snow-body']),0.88);assert.equal(collections(),1);
});
check('weather scenes: absent or expired deposits cannot start ice sliding or snow repair',()=>{
    for(const kind of ['slide','gather']){
        const {e}=weatherActorFixture(kind);e.window.funnyWeather.surfaceNear=()=>null;
        const actors=watchVisitors(e,20000);assert(actors.every(v=>!v.history.some(([k,x])=>k==='data-weather-act'&&/slide|packing/.test(x))));
        const trial=weatherActorFixture(kind,kind==='slide'?10967:997),v=waitWeatherAct(trial.e,kind==='slide'?'slide':'packing');
        if(kind==='slide'){trial.invalidate();trial.e.tick(32);assert(!v.attrs['data-weather-act']);}
        trial.e.window.emit('blur');trial.e.tick(500);assert.equal(trial.e.raf.size,0);
    }
});
check('weather scenes: a gust breaks one strand and its spider repairs it without extending the web deadline',()=>{
    const {e,v,web}=wovenFixture({sound:'no'},{seed:997,weather:'snow',wind:{x:1,y:0,speed:28},width:1400,height:1000});
    waitWeatherAct(e,'weaving');assert.equal(web.attrs['data-web-repair'],'mending');assert(web.firstChild.firstChild.attrs.href.endsWith('#spider-thread-broken'));
    const deadline=web.createdAt+16000;e.tick(1900);assert.equal(web.attrs['data-web-repair'],'done');assert(web.firstChild.firstChild.attrs.href.endsWith('#spider-thread'));
    assert.equal(web.history.filter(([k,x])=>k==='data-web-repair'&&x==='broken').length,1);e.tick(Math.max(0,deadline-e.now())+32);assert(!e.document.body.children.includes(web));assert(!v.attrs['data-weather-act']);
});
check('weather scenes: elf hat rolls with the wind, returns crooked and is always click-through',()=>{
    const {e}=weatherActorFixture('hat'),elf=waitWeatherAct(e,'hat'),hat=e.document.body.children.find(n=>n.className==='funny-wind-hat');assert(hat);
    const x=Number.parseFloat(hat.style.left);e.tick(600);assert(Number.parseFloat(hat.style.left)>x);
    assert.equal(elf.style['--funny-elf-hat-opacity'],'0');assert.equal(hat.attrs['aria-hidden'],'true');e.tick(3500);
    assert(!e.document.body.children.includes(hat));assert.equal(elf.style['--funny-elf-hat-opacity'],'1');assert.equal(elf.style['--funny-elf-hat-tilt'],'12deg');
    assert.equal(elf.history.filter(([k,x])=>k==='data-weather-act'&&x==='hat').length,1);assert.equal(e.sounds.length,0);
});
check('weather scenes: two or three penguins huddle briefly and release each other on input or weather change',()=>{
    for(const exit of ['timeout','weather','pointer','blur','escape','scroll','reduced']){
        const {e,config}=weatherActorFixture('huddle'),v=waitWeatherAct(e,'huddle'),group=e.visitors().filter(a=>a.attrs['data-weather-act']==='huddle');assert(group.length>=2&&group.length<=3);
        if(exit==='weather')config.weather='clouds';
        if(exit==='pointer'){const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));}
        if(exit==='blur')e.window.emit('blur');if(exit==='escape')e.document.emit('keydown',{key:'Escape'});if(exit==='scroll')e.document.emit('scroll');if(exit==='reduced'){e.reduced.matches=true;e.reduced.emit('change');}
        e.tick(exit==='timeout'?5000:1200);assert(group.every(a=>!a.attrs['data-weather-act']));
        e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});
check('weather scenes: pointer, Escape, focus loss, scroll and reduced motion release hats and repairs',()=>{
    for(const kind of ['hat','gather'])for(const exit of ['pointer','escape','blur','scroll','reduced']){
        const {e}=weatherActorFixture(kind),v=waitWeatherAct(e,kind==='hat'?'hat':'packing');
        if(exit==='pointer'){const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));}
        if(exit==='escape')e.document.emit('keydown',{key:'Escape'});if(exit==='blur')e.window.emit('blur');if(exit==='scroll')e.document.emit('scroll');if(exit==='reduced'){e.reduced.matches=true;e.reduced.emit('change');}
        e.tick(50);assert(!v.attrs['data-weather-act']);assert(!e.document.body.children.some(n=>n.className==='funny-wind-hat'));
        e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});

check('weather scenes: a lost wolf follows its prey tracks, sniffs when rain washes them away and moves on',()=>{
    const {e}=weatherActorFixture('scent',11964),wolf=waitWeatherAct(e,'scent');
    const first=e.center(wolf);e.tick(160);const next=e.center(wolf);assert(Math.hypot(next.x-first.x,next.y-first.y)>1);
    waitWeatherAct(e,'sniff',6000);e.tick(1500);assert(!wolf.attrs['data-weather-act']);
    assert.equal(wolf.history.filter(([k,x])=>k==='data-weather-act'&&x==='scent').length,1);assert.equal(e.sounds.length,0);
    e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
});
check('weather scenes: an approaching bear scatters the huddle in different directions without catching it',()=>{
    const {e,choices}=weatherActorFixture('huddle',9970);waitWeatherAct(e,'huddle');const penguins=e.visitors().slice();
    choices.splice(0,1,'polarbear');e.click();const v=waitWeatherAct(e,'scatter',5000),others=e.visitors().filter(a=>a.attrs['data-weather-act']==='scatter');assert(others.length>=2);
    const positions=others.map(e.center);e.tick(100);const directions=others.map((a,i)=>{const p=e.center(a);return Math.atan2(p.y-positions[i].y,p.x-positions[i].x);});
    assert(Math.abs(directions[0]-directions[1])>0.1);e.tick(2500);assert(penguins.every(a=>!a.attrs['data-swallowed']));assert(!v.attrs['data-weather-act']);
});
check('weather scenes: removing a web during repairs cancels its reservation and pose',()=>{
    for(const end of ['pointer','scroll','blur']){
        const {e,v,web,x,y}=wovenFixture({sound:'no'},{seed:997,weather:'fog',wind:{x:1,y:0,speed:28},width:1400,height:1000});waitWeatherAct(e,'weaving');
        if(end==='pointer')e.document.emit('pointermove',e.event({clientX:x,clientY:y}));if(end==='scroll')e.document.emit('scroll');if(end==='blur')e.window.emit('blur');
        e.tick(1000);assert(!v.attrs['data-weather-act']);e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});

/** Narrow weather-provider doubles exercise actors through public gestures, without private state hooks. */
function natureFixture(kind, seed=997, overrides={}) {
    const choices={reflection:['cat'],boat:['mouse'],guide:['firefly','bunny','chick'],thermal:['stork'],plow:['deer','elf'],howl:['wolf','bat']}[kind];
    const config={seed,width:1400,height:1000,weather:{reflection:'rain',boat:'rain',guide:'fog',thermal:'sun',plow:'snow',howl:'moon'}[kind],wind:{x:1,y:0,speed:8},date:kind==='howl'?'2026-11-24T23:00:00':'2026-10-30T12:00:00',...overrides};
    const e=environment({trigger:'manual',mode:'selected',characters:choices,sound:overrides.sound || 'yes',forecast:{temperature:kind==='plow'?-5:18,expires:Infinity}},config);
    let valid=true,steps=0,reserved=0,released=0,moves=[];
    e.window.funnyWeather.visible=()=>valid;
    e.window.funnyWeather.sky=()=>valid?{kind:kind==='howl'?'moon':'sun',phase:.5,x:1000,y:80}:null;
    e.window.funnyWeather.surfaceNear=(x,y,type)=>valid && (type==='water' ? ['boat','reflection'].includes(kind) : type==='snow' && kind==='plow')?{x,y,left:x-180,right:x+180,valid:()=>valid,step:()=>{steps++;return true;}}:null;
    if(kind==='boat')e.window.funnyWeather.leafNear=(x,y)=>reserved?null:({x,y,valid:()=>valid,reserve:()=>{reserved++;return true;},release:()=>{released++;},move:(x,y)=>moves.push({x,y})});
    e.click();return {e,config,choices,invalidate:()=>{valid=false;},stats:()=>({steps,reserved,released,moves})};
}
check('nature scenes: a cat paws its reflection once, splashes, recoils and releases the reflection',()=>{
    const {e}=natureFixture('reflection'),cat=waitWeatherAct(e,'reflection-paw');
    assert(e.document.body.children.some(n=>n.className==='funny-pool-reflection'));
    assert(e.document.body.children.some(n=>n.className.includes('funny-pool-ripple')));
    e.tick(800);assert.equal(cat.attrs['data-reaction'],'jump');assert(!cat.attrs['data-weather-act']);
    assert(!e.document.body.children.some(n=>n.className==='funny-pool-reflection'));
    assert(e.document.body.children.some(n=>n.className.includes('funny-pool-drops')));
    e.tick(8000);assert.equal(cat.history.filter(([k,v])=>k==='data-weather-act'&&v==='reflection-paw').length,1);
});
check('nature scenes: a mouse borrows one leaf, sails with either wind and still exits through a hole',()=>{
    for(const direction of [-1,1]) {
        const {e,stats}=natureFixture('boat',997,{wind:{x:direction,y:0,speed:8}}),mouse=waitWeatherAct(e,'sailing');
        const start=e.center(mouse);e.tick(500);const next=e.center(mouse);assert((next.x-start.x)*direction>10);assert(Math.abs(next.y-start.y)<12);assert(stats().moves.every(p=>p.y===stats().moves[0].y));
        e.tick(2400);assert.equal(stats().reserved,1);assert.equal(stats().released,1);assert(!mouse.attrs['data-weather-act']);
        assert(stats().moves.length>5);e.tick(60000);assert(mouse.className.includes('funny-burrowing'));assert.equal(e.visitors().length,0);
    }
});
check('nature scenes: missing water, missing leaves and blocked routes cannot conjure a boat or reflection',()=>{
    for(const kind of ['boat','reflection'])for(const missing of ['water','leaf']){
        if(kind==='reflection'&&missing==='leaf')continue;
        const {e,stats}=natureFixture(kind);if(missing==='water')e.window.funnyWeather.surfaceNear=()=>null;else e.window.funnyWeather.leafNear=()=>null;
        const actors=watchVisitors(e,15000);assert(actors.every(v=>!v.history.some(([k])=>k==='data-weather-act')));assert.equal(stats().reserved,0);
    }
    const {e,stats}=natureFixture('boat');e.window.funnyWeather.surfaceNear=()=>({x:500,y:400,left:300,right:700,valid:()=>true});
    e.tick(14000);assert.equal(stats().reserved,0);
});
check('nature scenes: one firefly briefly leads one or two companions only through visible fog',()=>{
    const {e,invalidate}=natureFixture('guide',7919),lead=waitWeatherAct(e,'guide'),followers=e.visitors().filter(v=>v.attrs['data-weather-act']==='guided');
    assert(followers.length>=1&&followers.length<=2);const start=e.center(lead);e.tick(300);assert(Math.hypot(e.center(lead).x-start.x,e.center(lead).y-start.y)>3);
    invalidate();e.tick(32);assert(!lead.attrs['data-weather-act']);assert(followers.every(v=>!v.attrs['data-weather-act']));
    const quiet=natureFixture('guide',7919);quiet.e.window.funnyWeather.visible=()=>false;const actors=watchVisitors(quiet.e,16000);assert(actors.every(v=>!v.history.some(([k])=>k==='data-weather-act')));
});
check('nature scenes: stork spreads its wings in a sunlit arc, banks with wind and releases the pose',()=>{
    const {e}=natureFixture('thermal'),stork=waitWeatherAct(e,'thermal'),start=e.center(stork);
    assert(stork.children.some(n=>n.attrs.class==='funny-soaring-wings'));e.tick(1700);assert(e.center(stork).y<start.y-25);assert(stork.style['--funny-glide-turn']);
    e.tick(2400);assert(!stork.attrs['data-weather-act']);assert(!stork.children.some(n=>n.attrs.class==='funny-soaring-wings'));
    for(const sky of [null,{kind:'moon',x:500,y:100}]){const trial=natureFixture('thermal');trial.e.window.funnyWeather.sky=()=>sky;assert(watchVisitors(trial.e,15000).every(v=>!v.history.some(([k])=>k==='data-weather-act')));}
});
check('nature scenes: deer makes spaced prints in existing snow and an elf follows until snow disappears',()=>{
    const {e,stats,invalidate}=natureFixture('plow'),deer=waitWeatherAct(e,'snow-path'),elf=e.visitors().find(v=>v.attrs['data-weather-act']==='snow-follow');assert(elf);
    e.tick(1200);assert(stats().steps>=2&&stats().steps<=4);assert(e.document.body.children.some(n=>n.className.includes('funny-deep-hoof')));
    invalidate();e.tick(32);assert(!deer.attrs['data-weather-act']);assert(!elf.attrs['data-weather-act']);
});
check('nature scenes: a near-full visible moon permits one short howl, while daytime and other phases do not',()=>{
    for(const phase of [.05,.25,.49,.5,.75]){
        const {e}=natureFixture('howl');e.window.funnyWeather.sky=()=>({kind:'moon',phase,x:900,y:80});
        const actors=watchVisitors(e,18000),howls=actors.flatMap(v=>v.history.filter(([k,a])=>k==='data-weather-act'&&a==='howl'));
        assert.equal(howls.length,phase===.49||phase===.5?1:0);
    }
    const {e}=natureFixture('howl',997,{date:'2026-11-24T12:00:00'});assert(watchVisitors(e,18000).every(v=>!v.history.some(([k,v])=>k==='data-weather-act'&&v==='howl')));
});
check('nature scenes: props and companion reservations stop on pointer, scroll, Escape, blur and reduced motion',()=>{
    for(const kind of ['reflection','boat','guide','thermal','plow','howl'])for(const ending of ['pointer','scroll','escape','blur','reduced']){
        const {e,stats}=natureFixture(kind,kind==='guide'?7919:997),actor=waitWeatherAct(e,kind==='boat'?'sailing':kind==='reflection'?'reflection-paw':kind==='plow'?'snow-path':kind);
        if(ending==='pointer'){const p=e.center(actor);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));}
        if(ending==='scroll')e.document.emit('scroll');if(ending==='escape')e.document.emit('keydown',{key:'Escape'});if(ending==='blur')e.window.emit('blur');if(ending==='reduced'){e.reduced.matches=true;e.reduced.emit('change');}
        e.tick(80);assert(!actor.attrs['data-weather-act'],kind+'/'+ending);if(kind==='boat')assert.equal(stats().released,1);
        assert(!e.document.body.children.some(n=>n.className==='funny-pool-reflection'));assert(!actor.children.some(n=>n.attrs.class==='funny-soaring-wings'));
        e.window.emit('blur');e.tick(500);assert.equal(e.timers.size,0);assert.equal(e.raf.size,0);
    }
});

check('nature scenes: a later cat watches the sailing mouse briefly and cannot swallow it aboard',()=>{
    const {e,choices}=natureFixture('boat'),mouse=waitWeatherAct(e,'sailing');choices.splice(0,1,'cat');e.click();
    const cat=waitWeatherAct(e,'boat-watch',4000);assert(!mouse.attrs['data-swallowed']);e.tick(2800);assert(!cat.attrs['data-weather-act']);
});
check('nature scenes: a howl interrupts a bat chase, scatters the bat and respects the page cooldown',()=>{
    const {e,choices}=natureFixture('howl',8973),bat=waitWeatherAct(e,'flutter'),wolf=e.visitors().find(n=>n.className.includes('funny-wolf'));
    assert.equal(wolf.attrs['data-weather-act'],'howl');assert(!bat.attrs['data-swallowed']);const first=e.center(bat),origin=e.center(wolf);e.tick(150);const next=e.center(bat);
    assert(Math.hypot(next.x-origin.x,next.y-origin.y)>Math.hypot(first.x-origin.x,first.y-origin.y));
    choices.splice(0,choices.length,'wolf');e.click();const actors=watchVisitors(e,18000);actors.push(wolf);
    assert.equal([...new Set(actors)].flatMap(n=>n.history.filter(([k,v])=>k==='data-weather-act'&&v==='howl')).length,1);
});
check('nature scenes: howl sound is short, quiet, optional and silenced on loss of focus',()=>{
    for(const sound of ['yes','no']){
        const {e}=natureFixture('howl',997,{sound,scene:true});const before=e.volumes.length;waitWeatherAct(e,'howl');
        const notes=e.sounds.filter(s=>s.type==='sine'&&(s.frequency===220||s.frequency===290));assert.equal(notes.length,sound==='yes'?2:0);
        if(sound==='yes'){assert(notes.at(-1).time-notes[0].start<.9);assert(e.volumes.slice(before).every(v=>v<=.023));}
        e.window.emit('blur');e.tick(500);assert(e.audio.every(a=>a.state==='closed'));const count=e.sounds.length;e.tick(70000);assert.equal(e.sounds.length,count);
    }
});

/** Public gestures and small surface doubles keep seasonal checks independent of page content. */
function seasonFixture(kind, seed=997, overrides={}) {
    const choices={hop:['bunny'],detour:['chick'],broom:['witch'],shade:['snowman'],lantern:['pumpkin','firefly'],tow:['sleigh','deer'],tassels:['martenitsa']}[kind];
    const config={seed,width:1400,height:1000,weather:{hop:'rain',detour:'rain',broom:'wind',shade:'sun',lantern:'fog',tow:'snow',tassels:'wind'}[kind],wind:{x:1,y:0,speed:28},...overrides};
    const forecast={temperature:kind==='tow'?-5:18,expires:Infinity};
    const e=environment({trigger:'manual',mode:'selected',characters:choices,sound:'no',forecast},config);
    let valid=true,steps=0;
    e.window.funnyWeather.visible=()=>valid;
    e.window.funnyWeather.sky=()=>valid?{kind:'sun',x:700,y:50}:null;
    e.window.funnyWeather.surfaceNear=(x,y,type)=>valid && type===(kind==='tow'?'snow':'water')?{x,y,left:x-180,right:x+180,valid:()=>valid,step:()=>{steps++;}}:null;
    e.click();
    if(kind==='shade') {
        e.tick(900);const p=e.center(e.visitors()[0]);config.blocks=[e.block];
        e.block.rect={left:p.x-100,right:p.x+100,top:p.y-70,bottom:p.y-40,width:200,height:30};
    }
    return {e,config,forecast,choices,invalidate:()=>{valid=false;},steps:()=>steps};
}
check('season scenes: bunny jumps a real puddle and lands with splashes, while chick pauses and walks around',()=>{
    for(const kind of ['hop','detour']){
        const {e}=seasonFixture(kind),v=waitWeatherAct(e,kind==='hop'?'hopping':'going-around'),start=e.center(v);
        e.tick(kind==='hop'?750:1700);const middle=e.center(v);assert(middle.y<start.y-15);assert(middle.x>start.x+15);
        e.tick(2200);assert(!v.attrs['data-weather-act']);
        assert.equal(v.history.filter(([k,x])=>k==='data-weather-act'&&x===(kind==='hop'?'puddle-hop':'puddle-around')).length,1);
        const dry=seasonFixture(kind);dry.e.window.funnyWeather.surfaceNear=()=>null;
        assert(watchVisitors(dry.e,16000).every(a=>!a.history.some(([k])=>k==='data-weather-act')));
    }
});
check('season scenes: broom recovers in either wind direction and calm weather cannot start a gust scene',()=>{
    for(const direction of [-1,1]){
        const {e}=seasonFixture('broom',997,{wind:{x:direction,y:0,speed:28}}),v=waitWeatherAct(e,'broom'),start=e.center(v);
        e.tick(1300);assert(e.center(v).y>start.y+10);assert(v.style['--funny-broom-turn']);
        e.tick(2400);assert((e.center(v).x-start.x)*direction>55);e.tick(400);assert(!v.attrs['data-weather-act']);
    }
    for(const direction of [-1,1]){
        const {e}=seasonFixture('broom',997,{wind:{x:0,y:direction,speed:28}}),v=waitWeatherAct(e,'broom'),start=e.center(v);
        e.tick(3800);const end=e.center(v);assert((end.y-start.y)*direction>35);assert(Math.abs(end.x-start.x)<8);
    }
    for(const kind of ['broom','tassels']){const {e}=seasonFixture(kind,997,{wind:{x:0,y:0,speed:5}});assert(watchVisitors(e,15000).every(v=>!v.history.some(([k])=>k==='data-weather-act')));}
});
check('season scenes: snowman borrows a real shade edge, melts slower there and releases removed edges',()=>{
    for(const end of ['timeout','removed','weather']){
        const {e,config}=seasonFixture('shade'),v=waitWeatherAct(e,'shade');
        for(let t=0;t<3000&&v.attrs['data-shade']!=='true';t+=32)e.tick(32);
        assert.equal(v.attrs['data-shade'],'true');const before=Number(v.style['--funny-snow-body']);e.tick(1000);
        const shaded=before-Number(v.style['--funny-snow-body']);assert(shaded>=0&&shaded<=.002);
        if(end==='removed')e.block.isConnected=false;if(end==='weather')config.weather='clouds';
        e.tick(end==='timeout'?6000:1200);assert(!v.attrs['data-weather-act']);assert(!v.attrs['data-shade']);
        const after=Number(v.style['--funny-snow-body']);e.tick(1000);assert(after-Number(v.style['--funny-snow-body'])>=.003);
    }
    const {e}=seasonFixture('shade');e.block.computedStyle={visibility:'hidden'};assert(watchVisitors(e,15000).every(v=>!v.history.some(([k])=>k==='data-weather-act')));
});
check('season scenes: firefly lights pumpkin only in visible fog or at night and both release together',()=>{
    for(const night of [false,true]){
        const {e,invalidate}=seasonFixture('lantern',997,night?{weather:'moon',date:'2026-11-24T23:00:00'}:{});
        const pumpkin=waitWeatherAct(e,'lantern'),fly=e.visitors().find(v=>v.attrs['data-weather-act']==='lantern-fly');assert(fly);
        e.tick(1000);assert(Number(pumpkin.style['--funny-lantern'])>0);const bright=pumpkin.style['--funny-lantern'];e.tick(250);assert.notEqual(pumpkin.style['--funny-lantern'],bright);
        invalidate();e.tick(32);assert(!pumpkin.attrs['data-weather-act']);assert(!fly.attrs['data-weather-act']);assert.equal(pumpkin.style['--funny-lantern'],'0');
    }
    const {e}=seasonFixture('lantern',997,{weather:'sun'});assert(watchVisitors(e,15000).every(v=>!v.history.some(([k])=>k==='data-weather-act')));
});
check('season scenes: deer pulls a stuck sleigh across real snow, leaving a bounded deeper track',()=>{
    const {e,steps}=seasonFixture('tow',7919),sleigh=waitWeatherAct(e,'unstuck'),deer=e.visitors().find(v=>v.attrs['data-weather-act']==='tow');assert(deer);
    const start=e.center(sleigh);e.tick(1000);assert(Math.abs(e.center(sleigh).x-start.x)>20);assert(steps()>0&&steps()<6);
    assert(e.document.body.children.some(n=>n.className.includes('funny-deep-runner')));e.tick(6000);assert(!sleigh.attrs['data-weather-act']);assert(!deer.attrs['data-weather-act']);
    const absent=seasonFixture('tow',7919);absent.e.window.funnyWeather.surfaceNear=()=>null;assert(watchVisitors(absent.e,15000).every(v=>!v.history.some(([k])=>k==='data-weather-act')));
});
check('season scenes: martenitsa tassels sway independently, stretch and return to the original sprite',()=>{
    for(const direction of [-1,1]){
        const {e}=seasonFixture('tassels',997,{wind:{x:direction,y:0,speed:28}}),v=waitWeatherAct(e,'tassels');e.tick(1500);
        assert(Number(v.style['--funny-thread-stretch'])>1);assert.notEqual(v.style['--funny-pizho-turn'],v.style['--funny-penda-turn']);
        assert(parseFloat(v.style['--funny-pizho-x'])<parseFloat(v.style['--funny-penda-x']));e.tick(3000);
        assert(!v.attrs['data-weather-act']);assert(!v.style['--funny-thread-stretch']);assert(!v.style['--funny-pizho-turn']);
    }
});
check('season scenes: gestures, removed surfaces, focus and motion preferences cancel every new scene',()=>{
    for(const kind of ['hop','detour','broom','shade','lantern','tow','tassels'])for(const end of ['pointer','scroll','escape','blur','reduced']){
        const {e}=seasonFixture(kind,kind==='tow'?7919:997),state={hop:'hopping',detour:'going-around',tow:'unstuck'}[kind]||kind,v=waitWeatherAct(e,state);
        if(end==='pointer'){const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));}
        if(end==='scroll')e.document.emit('scroll');if(end==='escape')e.document.emit('keydown',{key:'Escape'});if(end==='blur')e.window.emit('blur');if(end==='reduced'){e.reduced.matches=true;e.reduced.emit('change');}
        e.tick(80);assert(!v.attrs['data-weather-act'],kind+'/'+end);e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);assert.equal(e.sounds.length,0);
    }
});

check('season scenes: water interrupts only the approach to a rain shelter and never prolongs the visitor',()=>{
    for(const kind of ['hop','detour']){
        const {e,config}=seasonFixture(kind);e.tick(900);const actor=e.visitors()[0],p=e.center(actor);
        config.blocks=[e.block];e.block.rect={left:p.x-100,right:p.x+100,top:p.y-45,bottom:p.y-20,width:200,height:25};
        waitWeatherAct(e,kind==='hop'?'hopping':'going-around');e.tick(200000,250);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);
    }
});

check('scene turns: nearby actors wait for completion and a quiet interval, while distant scenes can overlap',()=>{
    for(const nearby of [true,false]){
        const {e}=seasonFixture('broom',nearby?2991:997);e.tick(700);e.click();
        const states=new Map(),starts=[],ends=[];let simultaneous=0;
        for(let t=0;t<18000;t+=32){
            e.tick(32);const actors=e.visitors();simultaneous=Math.max(simultaneous,actors.filter(v=>v.attrs['data-weather-act']==='broom').length);
            for(const v of actors){const active=v.attrs['data-weather-act']==='broom';if(active&&!states.get(v))starts.push(e.now());if(!active&&states.get(v))ends.push(e.now());states.set(v,active);}
        }
        assert.equal(starts.length,2);assert.equal(ends.length,2);
        if(nearby){assert.equal(simultaneous,1);assert(starts[1]-ends[0]>=2500);}else assert.equal(simultaneous,2);
        e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
});

/** Weather tricks use ordinary arrivals, real woven props and public weather snapshots. */
function trickFixture(kind, seed=997, overrides={}) {
    const choices={wolf:['wolf','cat'],bear:['polarbear','penguin'],butterfly:['butterfly'],ghost:['ghost'],mouse:['mouse']}[kind];
    const config={seed,width:1400,height:1000,weather:kind==='bear'||kind==='mouse'?'snow':kind==='ghost'?'wind':'rain',wind:{x:1,y:0,speed:kind==='ghost'?28:8},...overrides};
    const e=environment({trigger:'manual',mode:'selected',characters:choices,sound:overrides.sound || 'no',forecast:{temperature:config.weather==='snow'?-5:18,expires:Infinity}},config);
    const companion=kind==='wolf'?choices.pop():null;
    e.click();
    if(companion){e.tick(3200);choices.splice(0,choices.length,companion);e.click();}
    if(kind==='butterfly') {
        e.tick(900);const p=e.center(e.visitors()[0]);config.blocks=[e.block];
        e.block.rect={left:p.x-100,right:p.x+100,top:p.y-70,bottom:p.y-40,width:200,height:30};
    }
    return {e,config,choices};
}
check('weather tricks: soaked wolf shakes once, splashes the nearby cat and releases the pair',()=>{
    const {e}=trickFixture('wolf',7919),wolf=waitWeatherAct(e,'shaking-wet'),cat=e.visitors().find(v=>v.attrs['data-weather-act']==='wet-cat-jump');assert(cat);
    assert(e.now()>=5000);assert(e.document.body.children.some(n=>n.className.includes('funny-shed-drops')));
    const start=e.center(cat);e.tick(350);assert(Math.hypot(e.center(cat).x-start.x,e.center(cat).y-start.y)>10);
    e.tick(3000);assert(!wolf.attrs['data-weather-act']);assert(!cat.attrs['data-weather-act']);
    assert.equal(wolf.history.filter(([k,v])=>k==='data-weather-act'&&v==='shaking-wet').length,1);
});
check('weather tricks: snowflake makes a bear sneeze, penguin skids and optional sound stays bounded',()=>{
    for(const sound of ['no','yes']){
        const {e}=trickFixture('bear',10967,{sound,scene:true}),bear=waitWeatherAct(e,'sneeze');
        e.tick(32);assert(e.document.body.children.some(n=>n.className.includes('funny-nose-flake')));
        const before=e.sounds.length;waitWeatherAct(e,'sneezing');const penguin=waitWeatherAct(e,'sneeze-skid',2000);
        const start=e.center(penguin);e.tick(350);assert(Math.hypot(e.center(penguin).x-start.x,e.center(penguin).y-start.y)>15);
        assert(sound==='no'?e.sounds.length===0:e.sounds.length>before);e.tick(3000);assert(!bear.attrs['data-weather-act']);
    }
});
check('weather tricks: butterfly folds beneath an actual edge, sheds drops and flies away',()=>{
    const {e}=trickFixture('butterfly'),v=waitWeatherAct(e,'folded-wings');
    const start=e.center(v);assert(start.y>e.block.rect.bottom);e.tick(900);assert(e.document.body.children.some(n=>n.className.includes('funny-shed-drops')));
    waitWeatherAct(e,'dry-flight');e.tick(500);assert(Math.hypot(e.center(v).x-start.x,e.center(v).y-start.y)>15);
    e.tick(7000);assert(!v.attrs['data-weather-act']);
});
check('weather tricks: ghosts stretch in either wind, keep their face scale and restore every transform',()=>{
    for(const direction of [-1,1]){
        const {e}=trickFixture('ghost',997,{wind:{x:direction,y:0,speed:28}}),v=waitWeatherAct(e,'wind-ghost'),start=e.center(v);e.tick(1600);
        assert(Number(v.style['--funny-ghost-stretch'])>1.4);assert(Math.abs(Number(v.style['--funny-ghost-stretch'])*Number(v.style['--funny-ghost-face-scale'])-1)<.001);
        assert((e.center(v).x-start.x)*direction>15);e.tick(2500);assert(!v.attrs['data-weather-act']);assert(!v.style['--funny-ghost-stretch']);assert(!v.style['--funny-ghost-face-scale']);assert(!v.style['--funny-ghost-angle']);
    }
});
check('weather tricks: spiders tug existing wet webs, shed at most three drops and keep the original expiry',()=>{
    const {e,v,web}=wovenFixture({sound:'no'},{seed:997,weather:'rain',wind:{x:1,y:0,speed:8},width:1400,height:1000});
    waitWeatherAct(e,'tug-web');assert.equal(web.attrs['data-web-shake'],'true');e.tick(800);
    const drops=e.document.body.children.find(n=>n.className.includes('funny-shed-drops'));assert(drops);assert(drops.children.length>=1&&drops.children.length<=3);
    const dew=web.children.find(n=>n.className==='funny-web-dew');assert(dew.children.some(n=>n.style.opacity==='0'));
    e.tick(5000);assert(!v.attrs['data-weather-act']);assert(!web.attrs['data-web-shake']);e.tick(Math.max(0,web.createdAt+16500-e.now()));assert(!e.document.body.children.includes(web));
});

/** A later visitor reaches the naturally opened snowy hole, with its original ten-second deadline. */
function snowyHoleFixture() {
    const {e,config}=trickFixture('mouse');let hole;
    for(let t=0;t<50000&&!hole;t+=50){e.tick(50);hole=e.document.body.children.find(n=>n.className==='funny-mouse-hole');}
    assert(hole);e.tick(1400);e.click();e.tick(700);e.click();
    const v=waitWeatherAct(e,'snow-hole',7000);return {e,config,hole,v};
}
check('weather tricks: one mouse clears snow for followers, tiny steps persist and the hole never renews',()=>{
    const {e,hole,v}=snowyHoleFixture(),mice=e.visitors().slice();assert.equal(hole.attrs['data-snow-covered'],'true');
    e.tick(600);assert(Number(hole.style['--funny-hole-snow'])<.7);assert(e.document.body.children.some(n=>n.className.includes('funny-tiny-snow-steps')));
    e.tick(1500);assert(!hole.attrs['data-snow-covered']);assert(!v.attrs['data-weather-act']);assert(v.className.includes('funny-burrowing'));
    e.tick(Math.max(0,hole.createdAt+10500-e.now()));assert(!e.document.body.children.includes(hole));
    assert(mice.filter(a=>a.history.some(([k,x])=>k==='data-weather-act'&&x==='snow-hole')).length===1);
    e.tick(200000,250);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);
});
check('weather tricks: every new scene releases on pointer, scroll, Escape, focus loss and reduced motion',()=>{
    for(const kind of ['wolf','bear','butterfly','ghost','spider','mouse'])for(const exit of ['pointer','scroll','escape','blur','reduced']) {
        let e,v;
        if(kind==='mouse')({e,v}=snowyHoleFixture());
        else if(kind==='spider') {({e}=wovenFixture({sound:'no'},{seed:997,weather:'rain',wind:{x:1,y:0,speed:8},width:1400,height:1000}));v=waitWeatherAct(e,'tug-web');}
        else {({e}=trickFixture(kind,kind==='wolf'?7919:997));v=waitWeatherAct(e,{wolf:'wet-shake',bear:'sneeze',butterfly:'folded-wings',ghost:'wind-ghost'}[kind]);}
        if(exit==='pointer'){const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));}
        if(exit==='scroll')e.document.emit('scroll');if(exit==='escape')e.document.emit('keydown',{key:'Escape'});if(exit==='blur')e.window.emit('blur');
        if(exit==='reduced'){e.reduced.matches=true;e.reduced.emit('change');}
        e.tick(80);assert(!v.attrs['data-weather-act'],kind+'/'+exit);e.window.emit('blur');e.tick(500);
        assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);assert.equal(e.sounds.length,0);
    }
});
check('weather tricks: changed weather and removed props end scenes without stale transforms or reservations',()=>{
    for(const kind of ['wolf','bear','butterfly','ghost']) {
        const {e,config}=trickFixture(kind,kind==='wolf'?7919:997),v=waitWeatherAct(e,{wolf:'wet-shake',bear:'sneeze',butterfly:'folded-wings',ghost:'wind-ghost'}[kind]);
        if(kind==='butterfly')e.block.isConnected=false;else if(kind==='ghost')config.wind={x:0,y:0,speed:0};else config.weather='sun';
        e.tick(1200);assert(!v.attrs['data-weather-act'],kind);assert(!v.style['--funny-ghost-stretch']);
    }
    const {e,v,hole,config}=snowyHoleFixture();config.weather='rain';e.tick(1200);assert(!v.attrs['data-weather-act']);assert(!hole.attrs['data-snow-covered']);
    const webTrial=wovenFixture({sound:'no'},{seed:997,weather:'rain',wind:{x:1,y:0,speed:8},width:1400,height:1000});
    const spider=waitWeatherAct(webTrial.e,'tug-web');webTrial.e.document.emit('scroll');webTrial.e.tick(32);assert(!spider.attrs['data-weather-act']);assert(!webTrial.web.attrs['data-web-shake']);
});
check('weather tricks: dry weather, calm wind and missing shelter cannot start the wrong scenes',()=>{
    for(const kind of ['wolf','bear','butterfly','ghost']){
        const {e}=trickFixture(kind,997,{weather:'sun',wind:{x:1,y:0,speed:5}});
        assert(watchVisitors(e,12000).every(v=>!v.history.some(([k,x])=>k==='data-weather-act'&&/^(wet-shake|sneeze|dry-wings|wind-ghost)$/.test(x))));
    }
    const {e,config}=trickFixture('butterfly');config.blocks=[];assert(watchVisitors(e,12000).every(v=>!v.history.some(([k,x])=>k==='data-weather-act'&&x==='dry-wings')));
});

/** A fixed lottery tests the public idle path; production has no forced-heat switch. */
function heatFixture(settings={},config={}) {
    const e=environment({trigger:'both',frequency:'frequent',mode:'selected',characters:['cat'],sound:'no',...settings},{heat:true,random:()=>.01,...config});
    e.block.tagName='DIV';e.block.textContent='Original content';e.block.style.filter='contrast(1.1)';
    e.block.rect={left:0,right:e.window.innerWidth,top:0,bottom:e.window.innerHeight,width:e.window.innerWidth,height:e.window.innerHeight};
    e.document.emit('pointermove',e.event({clientX:400,clientY:300}));
    const heat=()=>e.document.body.children.find(n=>n.className==='funny-pointer-heat');
    return {e,heat};
}
check('pointer heat: full idle delay, gradual warmup and one 15-25 second cooldown after movement',()=>{
    const {e,heat}=heatFixture();e.tick(9000);assert(!heat());e.document.emit('keydown',{key:'a'});e.tick(9000);assert(!heat());
    e.tick(1200);assert(heat());const node=heat();e.tick(1800);assert(Number(node.style['--funny-heat'])>.5);
    e.document.emit('pointermove',e.event({clientX:402,clientY:300}));assert.equal(node.attrs['data-cooling'],'true');const power=Number(node.style['--funny-heat']);
    e.tick(14900);assert(heat());assert(Number(node.style['--funny-heat'])<power);
    e.document.emit('pointermove',e.event({clientX:404,clientY:300}));e.tick(500);assert(!heat(),'later moves never restart cooldown');
    assert.equal(e.block.textContent,'Original content');assert.equal(e.block.style.filter,'contrast(1.1)');
});
check('pointer heat: fast shaking cools sooner than slow movement and never extends the original fade',()=>{
    for(const width of [800,1600]) {
        const slow=heatFixture({}, {width,height:800}),fast=heatFixture({}, {width,height:800});slow.e.tick(13000);fast.e.tick(13000);
        for(let i=0;i<40;i++) {
            slow.e.document.emit('pointermove',slow.e.event({clientX:400+i*.1,clientY:300}));slow.e.tick(50);
            fast.e.document.emit('pointermove',fast.e.event({clientX:width*(i%2?.6:.4),clientY:300}));fast.e.tick(50);
        }
        assert(slow.heat(),'slow travel keeps the gradual cooldown');assert(!fast.heat(),'quick back-and-forth dissipates the heat');
        slow.e.tick(24000);assert(!slow.heat());
    }
});
check('pointer heat: normal idle timing and background activation never inherit elapsed background time',()=>{
    const normal=heatFixture({frequency:'normal'});normal.e.tick(60000);assert(!normal.heat());normal.e.tick(1000);assert(normal.heat());
    const {e,heat}=heatFixture({}, {focused:false,visibilityState:'hidden'});
    e.tick(3600000,3600000);assert(!heat());assert.equal(e.timers.size,0);
    e.document.visibilityState='visible';e.document.emit('visibilitychange');e.tick(20000);assert(!heat());
    e.document.focused=true;e.window.emit('focus');e.tick(9000);assert(!heat());e.tick(1500);assert(heat());
    e.window.emit('blur');assert(!heat());assert.equal(e.raf.size,0);
});
check('pointer heat: losing the rare lottery leaves ordinary automatic visitors unchanged',()=>{
    const {e,heat}=heatFixture({}, {random:()=>.5});const actors=watchVisitors(e,20000);
    assert(actors.length);assert(!heat());assert(actors.every(v=>!v.attrs['data-heat-flee']));
    assert(!e.document.body.children.some(n=>n.className==='funny-heat-scorch'));
});
check('pointer heat: moving burns other visible patches with bounded temporary click-through decoration',()=>{
    const {e,heat}=heatFixture();e.tick(13000);const first=e.document.body.children.filter(n=>n.className==='funny-heat-scorch');assert(first.length>0&&first.length<=10);
    e.document.emit('pointermove',e.event({clientX:700,clientY:500}));e.tick(300);const marks=e.document.body.children.filter(n=>n.className==='funny-heat-scorch');
    assert(marks.some(n=>parseFloat(n.style.left)>600));assert(marks.length<=10);assert(marks.every(n=>n.attrs['aria-hidden']==='true'&&n.style.clipPath.startsWith('inset(')));
    e.tick(50000);assert(!heat());assert(!e.document.body.children.some(n=>n.className==='funny-heat-scorch'));assert.equal(e.block.className,'');
});
check('pointer heat: rain and snow quench the glow, create steam and request only local deposit melting',()=>{
    const values=[];
    for(const weather of ['sun','rain','snow']) {
        const {e,heat}=heatFixture({}, {weather});let melts=0;e.window.funnyWeather.heat=(x,y,r,p)=>{assert(p>0&&p<=1&&r===90);melts++;};
        e.tick(13000);assert(heat());values.push(Number(heat().style['--funny-heat']));
        assert.equal(e.document.body.children.some(n=>n.className.includes('funny-heat-steam')),weather!=='sun');assert(melts>0);
        e.window.emit('blur');assert(!heat());assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
    }
    assert(values[0]>values[1]&&values[1]>values[2]);
});
check('pointer heat: every living character retreats, later arrivals react and mice use a hole',()=>{
    const names=['ghost','ghostgirl','ghostplay','casper','zombie','sleigh','elf','snowmaiden','deer','pumpkin','vampire','bat','spiderweb','spiders','cat','blackcat','witch','muncher','wolf','imp','snowman','martenitsa','stork','bunny','chick','butterfly','firefly','fly','mosquito','polarbear','penguin','mouse'];
    for(const name of names){
        const choices=[name],{e,heat}=heatFixture({characters:choices});const actors=watchVisitors(e,13000);assert(heat());
        assert(actors.length>0,name);assert(actors.every(v=>v.attrs['data-heat-flee']==='true'),name);
        e.click({clientX:400,clientY:300});const later=watchVisitors(e,1500).filter(v=>!actors.includes(v));
        assert(later.length>0,name+' late arrival');assert(later.every(v=>v.attrs['data-heat-flee']==='true'),name+' late retreat');
        e.tick(12000);if(name==='mouse')assert(actors.every(v=>v.className.includes('funny-burrowing')));else assert(actors.every(v=>!e.visitors().includes(v)),name);
    }
});
check('pointer heat: catching a fleeing animal preserves its ordinary burst, melting or splat',()=>{
    for(const name of ['cat','snowman','fly']){
        const {e,heat}=heatFixture({characters:[name]});e.tick(11000);assert(heat());const v=e.visitors()[0];assert(v,name);
        assert.equal(v.attrs['data-heat-flee'],'true');const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));
        assert.equal(v.attrs['data-heat-flee'],'');assert(v.className.includes({cat:'funny-leaving',snowman:'funny-melting',fly:'funny-squashed'}[name]));
        e.tick(4000);assert(!e.visitors().includes(v));
    }
});
check('pointer heat: controls, focus loss, scrolling, touch and motion preferences restore all effects',()=>{
    for(const exit of ['blur','hidden','escape','scroll','resize','print','touch','reduced']){
        const {e,heat}=heatFixture();e.tick(13000);assert(heat());
        if(exit==='blur')e.window.emit('blur');if(exit==='hidden'){e.document.visibilityState='hidden';e.document.emit('visibilitychange');}
        if(exit==='escape')e.document.emit('keydown',{key:'Escape'});if(exit==='scroll')e.document.emit('scroll');if(exit==='resize')e.window.emit('resize');
        if(exit==='print')e.window.emit('beforeprint');if(exit==='touch')e.document.emit('pointerdown',e.event({pointerType:'touch'}));
        if(exit==='reduced'){e.reduced.matches=true;e.reduced.emit('change');}assert(!heat(),exit);
        e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);assert.equal(e.block.textContent,'Original content');
    }
});
check('pointer heat: manual, notification, disabled, touch-only and unknown-pointer pages never start it',()=>{
    for(const settings of [{trigger:'manual'},{trigger:'notification'},{mode:'off'},{frequency:'off'}]) {
        const {e,heat}=heatFixture(settings);for(let i=0;i<3;i++){e.click();e.tick(15000);}assert(!heat());
    }
    const mobile=heatFixture({}, {coarse:true});mobile.e.tick(15000);assert(!mobile.heat());
    const e=environment({mode:'selected',frequency:'frequent',trigger:'random',characters:['cat']},{heat:true,random:()=>.01});e.tick(15000);assert(!e.document.body.children.some(n=>n.className==='funny-pointer-heat'));
});
check('pointer heat: it expires without input and cannot recur for ten minutes despite repeated idle resets',()=>{
    const {e,heat}=heatFixture();e.tick(13000);assert(heat());e.tick(50000);assert(!heat());
    for(let i=0;i<6;i++){e.document.emit('keydown',{key:'Escape'});e.tick(13000);assert(!heat());}
});
check('pointer heat audio: quiet crackling once, one wetter hiss and no overlap or repeated steam sound',()=>{
    for(const weather of ['sun','rain','snow'])for(const strength of ['normal','gentle']){
        const {e}=heatFixture({sound:'yes',strength},{weather,scene:true});e.document.emit('pointerdown',e.event({clientX:400,clientY:300}));e.tick(18000);
        const noise=e.sounds.filter(n=>n.type==='noise');assert.equal(noise.length,weather==='sun'?1:2);
        assert(Math.abs(noise[0].time-noise[0].start-.65)<.001);assert.equal(e.buffers[0].next.type,'lowpass');
        if(weather!=='sun'){assert(Math.abs(noise[1].time-noise[1].start-.8)<.001);assert(noise[1].start-noise[0].time>.6);assert.equal(e.buffers[1].next.type,'bandpass');}
        e.buffers.forEach((node,i)=>{
            const data=node.buffer.getChannelData(0);assert(data.every(x=>Number.isFinite(x)&&Math.abs(x)<=1));assert(new Set(data).size>100);
            assert.equal(node.next.next.gain.peak,(strength==='gentle'?.5:1)*(i?.028:.035));
        });
        e.tick(10000);assert.equal(e.sounds.filter(n=>n.type==='noise').length,noise.length);
    }
});
check('pointer heat audio: disabled and locked audio stay silent, scary mode keeps these cues quiet',()=>{
    for(const sound of ['no','yes','scary'])for(const unlocked of [false,true]){
        const {e}=heatFixture({sound},{weather:'rain',scene:true});if(unlocked)e.document.emit('pointerdown',e.event({clientX:400,clientY:300}));e.tick(18000);
        assert.equal(e.buffers.length,unlocked&&sound!=='no'?2:0);
        if(unlocked&&sound!=='no')assert(e.buffers.every(n=>n.next.next.gain.peak<=.035));
        if(!unlocked){e.document.emit('keydown',{key:'a'});e.tick(8000);assert.equal(e.buffers.length,0,'old heat sounds never replay after audio unlock');}
    }
});
check('pointer heat audio: busy shared cues skip both sounds without a delayed queue',()=>{
    const {e}=heatFixture({sound:'yes'},{weather:'rain',scene:true});e.document.emit('pointerdown',e.event({clientX:400,clientY:300}));e.tick(11850);
    assert(e.window.funnyScene.cue(2,6000,()=>{},'other-effect'));e.tick(20000);assert.equal(e.buffers.length,0);
});
check('pointer heat audio: ongoing weather yields its shared slot before the heating cue',()=>{
    const {e}=heatFixture({sound:'yes'},{weather:'rain',scene:true});e.document.emit('pointerdown',e.event({clientX:400,clientY:300}));e.tick(11850);
    let stopped=false;assert(e.window.funnyScene.cue(0,6000,()=>{stopped=true;},'weather'));e.tick(1000);
    assert(stopped);assert.equal(e.buffers.length,1);assert.equal(e.buffers[0].next.type,'lowpass');
});
check('pointer heat audio: interruptions mute the current noise and ended sources release their nodes',()=>{
    for(const exit of ['scroll','touch','blur','hidden','escape','reduced']){
        const {e,heat}=heatFixture({sound:'yes'},{weather:'rain',scene:true});e.document.emit('pointerdown',e.event({clientX:400,clientY:300}));e.tick(12200);
        const source=e.buffers[0];assert(source);const filter=source.next,gain=filter.next;
        if(exit==='scroll')e.document.emit('scroll');if(exit==='touch')e.document.emit('pointerdown',e.event({pointerType:'touch'}));if(exit==='blur')e.window.emit('blur');
        if(exit==='hidden'){e.document.visibilityState='hidden';e.document.emit('visibilitychange');}if(exit==='escape')e.document.emit('keydown',{key:'Escape'});
        if(exit==='reduced'){e.reduced.matches=true;e.reduced.emit('change');}assert(!heat());assert(gain.gain.cancelled);
        source.onended();assert(source.disconnected&&filter.disconnected&&gain.disconnected);e.tick(5000);assert.equal(e.buffers.length,1);
    }
});

check('seasonal priority: gremlins and monsters are rare guests outside Halloween while seasonal groups still lead',()=>{
    for(const date of ['2026-09-20T12:00:00','2026-11-17T12:00:00','2026-12-20T12:00:00']){
        const e=environment({trigger:'manual',mode:'auto',sound:'no'},{date,seed:997});let rare=0,total=0;
        for(let i=0;i<180;i++){e.document.emit('keydown',{key:'Escape'});e.click();watchVisitors(e,1500).forEach(v=>{total++;if(/funny-(imp|muncher)( |$)/.test(v.className))rare++;});}
        assert(rare>0&&rare<total*.05,date+' rare guests '+rare+'/'+total);
    }
    const e=environment({trigger:'manual',mode:'auto',sound:'no'},{date:'2026-10-30T12:00:00',seed:997});const seen=new Set();
    for(let i=0;i<40;i++){e.document.emit('keydown',{key:'Escape'});e.click();watchVisitors(e,1500).forEach(v=>seen.add(v.className));}
    assert(seen.has('funny-visitor funny-imp'));assert(seen.has('funny-visitor funny-muncher'));
});

process.once('beforeExit',()=>console.log(`${checks} behavioral checks passed`));

/** Garden fixtures keep real controller motion and supply only already accumulated weather surfaces. */
function gardenFixture(kind, seed=997) {
    const choices={snail:['snail'],nudge:['cat','snail'],stash:['squirrel'],theft:['squirrel'],groom:['cat'],mirror:['vampire'],ferry:['chick','stork']}[kind];
    const config={seed,width:1400,height:1000,weather:'rain',wind:{x:1,y:0,speed:8}};
    const e=environment({mode:'selected',trigger:'manual',characters:choices,sound:'no',forecast:{temperature:12,expires:Infinity}},config);
    let valid=true,reserved=0,released=0,water=null;
    e.window.funnyWeather.surfaceNear=(x,y,type)=>type==='water'&&valid?(water || {x,y,left:x-70,right:x+70,valid:()=>valid}):null;
    e.window.funnyWeather.leafNear=(x,y)=>['stash','theft'].includes(kind)&&!reserved&&valid?{x:x+25,y,valid:()=>valid,reserve(){reserved++;return true;},release(){released++;},move(){}}:null;
    if(['snail','nudge','stash','theft'].includes(kind)) e.window.funnyWeather.surfaceNear=()=>null;
    e.click();
    if(kind==='snail') {e.tick(700);const p=e.center(e.visitors()[0]);config.blocks=[e.block];e.block.rect={left:p.x-100,right:p.x+100,top:p.y+20,bottom:p.y+50,width:200,height:30};}
    return {e,config,choices,invalidate(){valid=false;},setWater(value){water=value;},stats:()=>({reserved,released})};
}
check('garden: snail crawls an edge, leaves slime and retracts near the pointer without blocking a hit',()=>{
    const {e}=gardenFixture('snail');
    let snail=e.visitors()[0];
    for(let i=0;i<150&&!snail.attrs['data-perched'];i++)e.tick(50);
    assert.equal(snail.attrs['data-perched'],'true');const p=e.center(snail);e.tick(1800);assert(Math.abs(e.center(snail).x-p.x)>10);
    assert(e.document.body.children.some(n=>n.className.includes('funny-trail-slime')));
    const q=e.center(snail);e.document.emit('pointermove',e.event({clientX:q.x+90,clientY:q.y}));e.tick(80);assert.equal(snail.attrs['data-shell'],'true');
    e.document.emit('pointermove',e.event({clientX:q.x,clientY:q.y}));e.tick(900);assert(!e.visitors().includes(snail));
});
check('garden: vampire checks twice without creating a reflection and stops on invalid water',()=>{
    const {e,invalidate}=gardenFixture('mirror');const vampire=waitWeatherAct(e,'mirror-check');
    assert(!e.document.body.children.some(n=>n.className==='funny-pool-reflection'));
    assert.equal(vampire.history.filter(([k,v])=>k==='data-weather-act'&&v==='mirror-check').length,1);
    invalidate();e.tick(32);assert(!vampire.attrs['data-weather-act']);
});
check('garden: wet paws leave water prints, shake and groom once then release on focus loss',()=>{
    const {e}=gardenFixture('groom',2);const cat=waitWeatherAct(e,'paw-shake');
    assert(e.document.body.children.some(n=>n.className.includes('funny-trail-wet-paws')));
    e.tick(800);assert.equal(cat.attrs['data-weather-act'],'paw-groom');
    e.document.focused=false;e.window.emit('blur');e.tick(1200);assert(!e.visitors().length);
    assert(!e.document.body.children.some(n=>n.className.includes('funny-trail-wet-paws')));
});
check('garden: squirrel hides one acorn under a borrowed leaf and wind uncovers it',()=>{
    const {e,config,stats}=gardenFixture('stash');waitWeatherAct(e,'bury-acorn');e.tick(800);
    const acorn=e.document.body.children.find(n=>n.className==='funny-acorn');assert(acorn);assert.equal(stats().reserved,1);assert.equal(stats().released,0);
    config.wind.speed=30;e.tick(1100);assert.equal(stats().released,1);assert.equal(acorn.attrs['data-uncovered'],'true');
    e.tick(11000);assert(!e.document.body.children.includes(acorn));assert.equal(stats().released,1);
});
check('garden: invalid leaves release before a stash and never leave an acorn',()=>{
    const {e,invalidate,stats}=gardenFixture('stash');const squirrel=waitWeatherAct(e,'stash');invalidate();e.tick(32);
    assert(!squirrel.attrs['data-weather-act']);assert.equal(stats().released,1);assert(!e.document.body.children.some(n=>n.className==='funny-acorn'));
});
check('garden: snowmaiden cools heat once while retreating at a safe distance',()=>{
    const {e,heat}=heatFixture({characters:['snowmaiden']});e.tick(11500);
    const maiden=e.visitors().find(n=>n.className.includes('funny-snowmaiden'));assert(maiden);assert.equal(maiden.attrs['data-heat-help'],'true');assert.equal(maiden.attrs['data-heat-flee'],'true');
    assert.equal(heat().attrs['data-cooling'],'true');assert(e.document.body.children.some(n=>n.className.includes('funny-cooling-throw')));
    e.tick(16000);assert(!heat());
});
check('garden: dry or freezing snapshots exclude snails and squirrels stay in autumn',()=>{
    for(const [date,icon,temperature,snail,squirrel] of [['2026-11-18','rain',12,true,true],['2026-07-15','rain',12,true,false],['2026-11-18','clear-day',12,false,true],['2026-01-15','rain',-2,false,false]]) {
        const e=environment({trigger:'manual',forecast:{icon,temperature,expires:Infinity}},{date:date+'T12:00:00'}),seen=new Set();
        for(let i=0;i<65;i++){e.document.emit('keydown',{key:'Escape'});e.click();e.tick(2000);e.visitors().forEach(v=>seen.add(v.className.split(' ')[1]));}
        assert.equal(seen.has('funny-snail'),snail);assert.equal(seen.has('funny-squirrel'),squirrel);
    }
});
check('garden: cat nudges a snail, shell retracts and the cat recoils only once',()=>{
    const {e}=gardenFixture('nudge',4);const cat=waitWeatherAct(e,'snail-paw'),snail=e.visitors().find(n=>n.className.includes('funny-snail'));
    assert.equal(snail.attrs['data-shell'],'true');e.tick(750);assert.equal(cat.attrs['data-reaction'],'jump');assert(!cat.attrs['data-weather-act']);assert(!snail.attrs['data-weather-act']);
});
check('garden: stork ferries a chick to a dry bank without clipping through the pointer',()=>{
    const {e}=gardenFixture('ferry',4);const stork=waitWeatherAct(e,'flying-chick'),chick=e.visitors().find(n=>n.className.includes('funny-chick'));
    assert.equal(chick.attrs['data-weather-act'],'carried');const start=e.center(stork);
    for(let i=0;i<8;i++){e.tick(150);const s=e.center(stork),c=e.center(chick);assert(Math.abs(s.x-c.x)<2);assert(Math.abs(c.y-s.y-45)<8);assert(Math.hypot(c.x-500,c.y-400)>120);}
    assert(Math.abs(e.center(stork).x-start.x)>20);e.tick(1800);assert(!stork.attrs['data-weather-act']);assert(!chick.attrs['data-weather-act']);
});
check('garden: small puddles cannot start a ferry, and interruption releases both actors',()=>{
    const missing=gardenFixture('ferry',4);missing.e.window.funnyWeather.surfaceNear=(x,y)=>({x,y,left:x-20,right:x+20,valid:()=>true});
    assert(!watchVisitors(missing.e,12000).some(n=>n.history?.some(([k,v])=>v==='flying-chick')));
    const {e,invalidate}=gardenFixture('ferry',4);waitWeatherAct(e,'flying-chick');invalidate();e.tick(32);assert(e.visitors().every(n=>!n.attrs['data-weather-act']));
});
check('garden: a mouse steals the stashed acorn, squirrel follows, and the mouse still escapes through a hole',()=>{
    const {e,choices,stats}=gardenFixture('theft',14);e.tick(6000);assert(e.document.body.children.some(n=>n.className==='funny-acorn'));
    choices.splice(0,choices.length,'mouse');e.click();const mouse=waitWeatherAct(e,'stolen-acorn');
    const squirrel=e.visitors().find(n=>n.className.includes('funny-squirrel'));assert.equal(squirrel.attrs['data-weather-act'],'acorn-chase');
    assert.equal(stats().released,1);assert(!e.document.body.children.some(n=>n.className==='funny-acorn'));
    const before=e.center(squirrel);e.tick(400);assert(Math.hypot(e.center(squirrel).x-before.x,e.center(squirrel).y-before.y)>5);
    e.tick(6000);assert(!mouse.attrs['data-weather-act']);assert(!squirrel.attrs['data-weather-act']);assert(!mouse.children.some(n=>n.attrs.class==='funny-held-acorn'));
    e.tick(55000);assert(mouse.className.includes('funny-burrowing'));assert(!e.visitors().includes(mouse));
    e.tick(180000,1000);assert.equal(e.visitors().length,0);
});
check('garden: focus loss releases the stashed leaf once and removes all garden props and timers',()=>{
    const {e,stats}=gardenFixture('stash');waitWeatherAct(e,'bury-acorn');e.tick(800);assert(e.document.body.children.some(n=>n.className==='funny-acorn'));
    e.document.focused=false;e.window.emit('blur');e.tick(1500);assert.equal(stats().released,1);assert(!e.visitors().length);assert(!e.timers.size);assert(!e.raf.size);
    assert(!e.document.body.children.some(n=>n.className==='funny-acorn'));
});
check('garden: new accessory anchors keep snail eyes above the scarf and retain independent squirrel placement',()=>{
    for(const character of ['snail','squirrel'])for(const weather of ['sun','cold']) {
        const e=environment({mode:'selected',characters:[character],trigger:'manual',sound:'no'},{weather});e.click();const v=e.visitors()[0],accessory=v.children.find(n=>n.attrs.class==='funny-accessory');assert(accessory);
        const transform=accessory.firstChild.attrs.transform;
        assert(transform.includes(character==='squirrel'?'translate(77 35)':weather==='sun'?'translate(92 23)':'translate(90 48)'));
    }
});

/** Shelter fixtures supply only forecast and visible surfaces; actors keep production motion. */
function refugeFixture(kind, seed=4) {
    const choices={bat:['vampire'],balance:['squirrel'],towel:['elf','imp'],lee:['chick','polarbear'],glasses:['bunny'],roof:['mouse']}[kind];
    const config={seed,width:1400,height:1000,weather:{bat:'sun',balance:'wind',towel:'rain',lee:'snow',glasses:'sun rain',roof:'rain'}[kind],wind:{x:1,y:0,speed:['balance','lee'].includes(kind)?30:8}};
    const e=environment({mode:'selected',trigger:'manual',characters:choices,sound:'no',forecast:{temperature:kind==='lee'?-4:12,expires:Infinity}},config);
    let valid=true,reserved=0,released=0;
    e.window.funnyWeather.surfaceNear=(x,y,type)=>kind==='roof'&&type==='water'&&valid?{x,y,valid:()=>valid}:null;
    e.window.funnyWeather.leafNear=(x,y)=>kind==='roof'&&!reserved&&valid&&e.document.body.children.some(n=>n.className==='funny-mouse-hole')?{x:x+30,y:y-15,valid:()=>valid,reserve(){reserved++;return true;},move(){},release(){released++;}}:null;
    e.click();
    if(kind==='bat') {e.tick(700);const p=e.center(e.visitors()[0]);config.blocks=[e.block];e.block.rect={left:p.x-120,right:p.x+120,top:p.y+25,bottom:p.y+45,width:240,height:20};}
    return {e,config,choices,invalidate(){valid=false;e.block.isConnected=false;},stats:()=>({reserved,released})};
}
check('shelter: a sunlit vampire flies as the same actor and restores its sprite in actual shade',()=>{
    const {e}=refugeFixture('bat');const v=waitWeatherAct(e,'shade-flight');
    assert.equal(e.visitors().length,1);assert.equal(v.firstChild.firstChild.attrs.href,'/characters.svg#bat');
    waitWeatherAct(e,'shade-rest');assert.equal(v.firstChild.firstChild.attrs.href,'/characters.svg#vampire');
    e.tick(2100);assert(!v.attrs['data-weather-act']);assert(!v.children.some(n=>n.attrs.class==='funny-vampire-cloak'));
});
check('shelter: lost shade and focus cancel the bat form without adding another visitor',()=>{
    for(const end of ['surface','blur','pointer']) {
        const {e,invalidate}=refugeFixture('bat'),v=waitWeatherAct(e,'shade-flight');
        if(end==='surface')invalidate();else if(end==='blur')e.window.emit('blur');else {const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x+70,clientY:p.y}));}
        e.tick(650);assert.equal(v.firstChild.firstChild.attrs.href,'/characters.svg#vampire');assert(!v.attrs['data-weather-act']);
    }
});
check('shelter: wind balances a squirrel tail and dropped acorns are retrieved once',()=>{
    let dropped=0;
    for(let seed=1;seed<=12;seed++) {
        const {e}=refugeFixture('balance',seed),v=waitWeatherAct(e,'balance');e.tick(800);
        assert(v.style['--funny-tail-turn']);
        if(e.document.body.children.some(n=>n.className==='funny-acorn')) {dropped++;waitWeatherAct(e,'acorn-retrieve');}
        e.tick(6000);assert(!v.attrs['data-weather-act']);assert(!v.style['--funny-carry-acorn']);assert(!e.document.body.children.some(n=>n.className==='funny-acorn'));
    }
    assert(dropped>0&&dropped<12);
});
check('shelter: an elf dries one gremlin, delaying only rain copies and preserving its family deadline',()=>{
    const {e}=refugeFixture('towel',4),elf=waitWeatherAct(e,'towel-wipe');const imp=e.visitors().find(n=>n.className.includes('funny-imp'));
    assert.equal(imp.attrs['data-weather-act'],'towel-wriggle');e.tick(2100);assert(!elf.attrs['data-weather-act']);assert(!imp.attrs['data-weather-act']);
    const count=e.visitors().filter(n=>n.className.includes('funny-imp')).length;e.tick(10000);assert(e.visitors().filter(n=>n.className.includes('funny-imp')).length<=count);
    e.tick(200000,250);assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);
});
check('shelter: wet glasses build up gradually, wipe once and return to the weather outfit',()=>{
    const {e}=refugeFixture('glasses');e.tick(1000);const v=e.visitors()[0];assert.equal(v.attrs['data-weather'],'glasses');
    assert(Number(v.style['--funny-lens-wet'])>0&&Number(v.style['--funny-lens-wet'])<0.65);
    waitWeatherAct(e,'wipe-glasses');e.tick(2200);assert.equal(v.attrs['data-weather'],'umbrella');assert(!v.style['--funny-lens-wet']);
    e.tick(5000);assert.equal(v.history.filter(([k,x])=>k==='data-weather-act'&&x==='wipe-glasses').length,1);
});
check('shelter: a chick uses the lee side of a bear and walks around it when wind reverses',()=>{
    const {e,config}=refugeFixture('lee',4),chick=waitWeatherAct(e,'sheltered-chick'),bear=e.visitors().find(n=>n.className.includes('funny-polarbear'));
    assert.equal(bear.attrs['data-weather-act'],'windbreak');e.tick(1200);assert(e.center(chick).x>e.center(bear).x);
    config.wind.x=-1;let crossed=false;
    for(let i=0;i<35;i++){e.tick(100);const a=e.center(chick),b=e.center(bear);if(Math.abs(a.x-b.x)<20){crossed=true;assert(a.y>b.y+35);}}
    assert(crossed);assert(e.center(chick).x<e.center(bear).x);e.window.emit('blur');e.tick(500);assert.equal(e.raf.size,0);
});
check('shelter: a mouse covers a wet shared entrance once, while other mice can still escape',()=>{
    const {e,stats}=refugeFixture('roof',14);e.tick(14000);
    // The first mouse digs the shared exit; later arrivals can shelter the entrance.
    let hole=e.document.body.children.find(n=>n.className==='funny-mouse-hole');
    for(let i=0;i<200&&!hole;i++){e.tick(250);hole=e.document.body.children.find(n=>n.className==='funny-mouse-hole');}
    assert(hole);e.click();const mouse=waitWeatherAct(e,'roof-pull',6000);e.tick(1600);
    assert.equal(hole.attrs['data-rain-roof'],'true');assert.equal(stats().reserved,1);e.tick(400);assert(mouse.className.includes('funny-burrowing'));
    e.window.emit('blur');e.tick(500);assert.equal(stats().released,1);assert.equal(e.raf.size,0);
});
check('shelter: paired scenes release both actors on weather loss, scrolling and focus loss',()=>{
    for(const kind of ['towel','lee'])for(const ending of ['weather','scroll','blur']) {
        const {e,config}=refugeFixture(kind,4);waitWeatherAct(e,kind==='towel'?'towel-wipe':'sheltered-chick');
        if(ending==='weather')config.weather='clouds';else if(ending==='scroll')e.document.emit('scroll');else e.window.emit('blur');
        e.tick(1200);assert(e.visitors().every(v=>!v.attrs['data-weather-act']),kind+' '+ending);
    }
});

check('shelter: fog wets existing glasses and wiping replaces only the accessory',()=>{
    const {e,config}=refugeFixture('glasses');config.weather='sun';e.tick(1400);const actor=e.visitors()[0];
    config.weather='fog';const v=waitWeatherAct(e,'wipe-glasses');assert.equal(v,actor);assert.equal(v.attrs['data-weather'],'glasses');
    e.tick(2200);assert.equal(v.attrs['data-weather'],'');assert.equal(v.firstChild.firstChild.attrs.href,'/characters.svg#bunny');
});
check('shelter: dry gremlins accept manual splitting and rain resumes after the towel delay',()=>{
    const {e}=refugeFixture('towel',4);waitWeatherAct(e,'towel-wipe');e.tick(2100);
    const imp=e.visitors().find(v=>v.className.includes('funny-imp')),p=e.center(imp),before=e.visitors().length;
    e.document.emit('pointerdown',e.event({clientX:p.x,clientY:p.y}));assert.equal(e.visitors().length,before+1);
    const rain=refugeFixture('towel',4).e;waitWeatherAct(rain,'towel-wipe');rain.tick(2100);let copied=false;
    for(let i=0;i<250;i++){rain.tick(100);if(rain.visitors().filter(v=>v.className.includes('funny-imp')).length>1)copied=true;}
    assert(copied);
});
check('shelter: a chick stays outside the bear body when the wind turns vertically',()=>{
    const {e,config}=refugeFixture('lee',4),chick=waitWeatherAct(e,'sheltered-chick'),bear=e.visitors().find(n=>n.className.includes('funny-polarbear'));
    e.tick(900);config.wind.x=0;config.wind.y=1;e.tick(900);config.wind.y=-1;
    for(let i=0;i<28;i++){e.tick(100);assert(Math.hypot(e.center(chick).x-e.center(bear).x,e.center(chick).y-e.center(bear).y)>48);}
});

/** Ecology fixtures reuse natural actors and provide only nearby weather deposits or a falling drop. */
function ecologyFixture(kind,seed=4) {
    const choices={ice:['polarbear','penguin'],drink:['deer'],frozen:['deer'],hunt:['bat','mosquito'],drip:['cat'],hat:['snowman','elf'],wind:['fly']}[kind];
    const config={seed,width:1400,height:1000,weather:{ice:'snow',drink:'rain',frozen:'snow',hunt:'moon',drip:'rain',hat:'clouds',wind:'wind'}[kind],wind:{x:1,y:0,speed:kind==='wind'?30:8},date:kind==='hunt'?'2026-07-15T22:00:00':'2026-11-18T12:00:00'};
    const forecast={temperature:['ice','frozen'].includes(kind)?-5:22,expires:Infinity};
    const e=environment({mode:'selected',trigger:'manual',characters:choices,sound:'no',forecast},config);
    let valid=true,water=null,drinks=0,cracks=0,caught=0,releases=0,drop=null;
    e.window.funnyWeather.surfaceNear=(x,y,type)=>valid&&(['ice','frozen'].includes(kind)&&['ice','frost'].includes(type)||kind==='drink'&&type==='water')?(water||{x,y,valid:()=>valid,drink(){drinks++;return valid;},crack(){cracks++;return valid;}}):null;
    e.window.funnyWeather.dripNear=(x,y)=>kind==='drip'&&!drop?(drop={valid:()=>valid&&e.now()<drop.until,until:e.now()+1200,reserve:()=>true,position:()=>({x:x+20,y}),catch(){caught++;valid=false;return true;},release(){releases++;}}):null;
    e.click();
    if(kind==='hat'||kind==='wind') {
        e.tick(1400);const actor=e.visitors().find(n=>n.className.includes(kind==='hat'?'funny-elf':'funny-fly'));
        if(actor){const p=e.center(actor);config.blocks=[e.block];e.block.rect=kind==='hat'?{left:p.x-120,right:p.x+120,top:p.y+50,bottom:p.y+70,width:240,height:20}:{left:p.x-125,right:p.x+35,top:p.y-15,bottom:p.y+15,width:160,height:30};}
    }
    return {e,config,forecast,choices,invalidate(){valid=false;e.block.isConnected=false;},stats:()=>({drinks,cracks,caught,releases}),setWater(value){water=value;}};
}
check('ecology: the bear cracks only accumulated ice, retreats and never catches the penguin',()=>{
    const {e,stats}=ecologyFixture('ice',10967),penguin=waitWeatherAct(e,'slide'),bear=waitWeatherAct(e,'ice-retreat');
    assert.equal(stats().cracks,1);const before=e.center(bear);e.tick(500);assert(Math.hypot(e.center(bear).x-before.x,e.center(bear).y-before.y)>20);
    assert(!penguin.className.includes('swallowed'));assert(!penguin.className.includes('burrowing'));e.tick(3500);assert.equal(stats().cracks,1);
});
check('ecology: a deer drinks once from water but only taps and refuses a frozen pool',()=>{
    for(const kind of ['drink','frozen']) {const {e,stats}=ecologyFixture(kind);const v=waitWeatherAct(e,kind==='drink'?'drinking':'hoof-tap');e.tick(1000);
        assert.equal(stats().drinks,kind==='drink'?1:0);if(kind==='frozen')assert.equal(v.attrs['data-weather-act'],'ice-refusal');e.tick(1600);assert(!v.attrs['data-weather-act']);}
    const {e,invalidate}=ecologyFixture('drink');invalidate();assert(watchVisitors(e,12000).every(v=>!v.history.some(([k,x])=>k==='data-weather-act'&&x==='drink')));
});
check('ecology: a cat catches an existing drop, splashes its nose and releases the borrowed drop',()=>{
    const {e,stats}=ecologyFixture('drip'),cat=waitWeatherAct(e,'nose-splash');assert.equal(stats().caught,1);
    assert(e.document.body.children.some(n=>n.className.includes('funny-shed-drops')));e.tick(1000);assert.equal(cat.attrs['data-reaction'],'lick');assert.equal(stats().releases,1);
});
check('ecology: a bat catches a mosquito once on a warm night without counting a pointer hit',()=>{
    const {e}=ecologyFixture('hunt',14);const bat=waitWeatherAct(e,'night-hunt'),mosquito=e.visitors().find(n=>n.className.includes('funny-mosquito'));
    e.tick(5500);assert(mosquito.className.includes('funny-caught-insect'));assert(!e.visitors().includes(mosquito));assert(!bat.attrs['data-weather-act']);
    assert(!e.document.body.children.some(n=>n.className==='funny-stats'));
});
check('ecology: daytime, cold, rain and strong wind cancel or prevent bat hunting',()=>{
    for(const change of ['day','cold','rain','wind']) {
        const {e,config,forecast}=ecologyFixture('hunt',14);if(change==='day')config.date='2026-07-15T12:00:00';if(change==='cold')forecast.temperature=10;if(change==='rain')config.weather='rain';if(change==='wind')config.wind.speed=30;
        const actors=watchVisitors(e,12000);assert(actors.every(v=>!v.history.some(([k,x])=>k==='data-weather-act'&&x==='night-hunt')),change);
    }
    const {e,config}=ecologyFixture('hunt',14);waitWeatherAct(e,'night-hunt');config.weather='rain';e.tick(1100);assert(e.visitors().every(v=>!v.attrs['data-weather-act']));
});
check('ecology: insects seek a real lee edge, rest their wings and leave when the gust stops',()=>{
    const {e,config}=ecologyFixture('wind',997),fly=waitWeatherAct(e,'insect-sheltered');assert(!fly.attrs['data-perched']);
    const spot=e.center(fly);e.tick(3000);assert(Math.hypot(e.center(fly).x-spot.x,e.center(fly).y-spot.y)<15,'a resting insect keeps its lee position');
    config.wind.speed=8;e.tick(1100);assert(!fly.attrs['data-weather-act']);
    const missing=ecologyFixture('wind',997);missing.invalidate();assert(watchVisitors(missing.e,10000).every(v=>!v.history.some(([k,x])=>k==='data-weather-act'&&x==='insect-sheltered')));
});
check('ecology: a gust interrupts mosquito feeding and preserves the blood already taken',()=>{
    const {e,v}=landInsect('mosquito',{weather:'clouds',wind:{x:1,y:0,speed:0}});e.tick(900);const blood=v.style['--funny-blood'];
    e.window.funnyWeather.wind=()=>({x:1,y:0,speed:30});e.tick(1100);assert.notEqual(v.attrs['data-perched'],'true');assert.notEqual(v.attrs['data-insect'],'feeding');
    assert.equal(v.style['--funny-blood'],blood);
});
check('ecology: an elf saves a melting snowman hat on a dry edge without renewing its expiry',()=>{
    const {e}=ecologyFixture('hat',4),elf=waitWeatherAct(e,'carrying-hat');const hat=e.document.body.children.find(n=>n.className==='funny-snow-hat');assert(hat);
    const snowman=e.visitors().find(n=>n.className.includes('funny-snowman'));assert.equal(snowman.style['--funny-snow-hat-opacity'],'0');
    e.tick(5000);assert.equal(hat.attrs['data-saved'],'true');assert(!elf.attrs['data-weather-act']);
    e.tick(Math.max(0,hat.createdAt+20500-e.now()));assert(!e.document.body.children.includes(hat));assert(!snowman.style['--funny-snow-hat-opacity']);
});
check('ecology: new scenes release actors and borrowed props on blur, scroll, pointer and reduced motion',()=>{
    for(const kind of ['drink','drip','hunt','wind'])for(const exit of ['blur','scroll','pointer','reduced']) {
        const {e}=ecologyFixture(kind,kind==='wind'?997:kind==='hunt'?14:4),v=waitWeatherAct(e,{drink:'drinking',drip:'nose-splash',hunt:'night-hunt',wind:'insect-sheltered'}[kind]);
        if(exit==='blur')e.window.emit('blur');if(exit==='scroll')e.document.emit('scroll');if(exit==='pointer'){const p=e.center(v);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));}if(exit==='reduced'){e.reduced.matches=true;e.reduced.emit('change');}
        e.tick(600);assert(!v.attrs['data-weather-act'],kind+' '+exit);
    }
});
check('ecology: a cooled snowman retrieves its saved hat if still nearby',()=>{
    const {e,config,forecast}=ecologyFixture('hat',27);waitWeatherAct(e,'carrying-hat');
    let hat;for(let i=0;i<100;i++){e.tick(50);hat=e.document.body.children.find(n=>n.className==='funny-snow-hat'&&n.attrs['data-saved']==='true');if(hat)break;}assert(hat);
    forecast.temperature=-5;config.weather='snow';const snowman=waitWeatherAct(e,'return-hat',10000);e.tick(4000);
    assert(!e.document.body.children.includes(hat));assert(!snowman.style['--funny-snow-hat-opacity']);
});
/** Drive the public spawn gesture using the same cached-weather contract as the page. */
function edgeFixture(kind,seed=4,sound='no') {
    const choices={cat:['cat','stork'],fog:['ghost','wolf'],shoe:['zombie'],chime:['snowmaiden'],pollen:['butterfly']};
    const config={seed,width:1400,height:1000,weather:{cat:'sun',shoe:'rain',fog:'fog',chime:'snow',pollen:'sun'}[kind],date:'2026-04-13T09:00:00'};
    const e=environment({mode:'selected',trigger:'manual',characters:choices[kind],forecast:{temperature:kind==='chime'?-4:16,expires:Infinity},sound},config);
    let valid=true,taps=[],released=0;
    const api=e.window.funnyWeather;
    api.visible=()=>valid;
    api.surfaceNear=(x,y,type)=>kind==='shoe'&&type==='water'&&valid?{x,y,valid:()=>valid}:null;
    api.iciclesNear=(x,y)=>kind==='chime'&&valid?{x,y,tips:[{x:x-10,y:y-2},{x:x+10,y:y+2}],valid:()=>valid,tap:i=>taps.push(i),release:()=>released++}:null;
    e.click();
    return {e,config,taps,invalidate(){valid=false;},releases:()=>released};
}

/** A pose must have been reached through the normal per-frame controller. */
function waitPose(e, step, duration=15000) {
    for (let at=0; at<duration; at+=32) {
        e.tick(32);
        const actor=e.visitors().find(v=>v.attrs['data-scene-step']===step);
        if (actor) return actor;
    }
    assert.fail('Missing pose '+step);
}
check('edge scenes: a cat pounces at the existing stork shadow and looks down then up',()=>{
    const {e}=edgeFixture('cat',997),cat=waitPose(e,'look-up');
    assert.deepEqual(cat.history.filter(([k,v])=>k==='data-scene-step'&&v).map(p=>p[1]),['pounce','look-down','look-up']);
    const stork=e.visitors().find(v=>v.className.includes('funny-stork'));
    assert(stork.children.some(n=>n.attrs.class==='funny-sun-shadow'));
    const night=edgeFixture('cat',997);night.config.date='2026-04-13T22:00:00';
    assert(watchVisitors(night.e,8000).every(v=>v.attrs['data-weather-act']!=='shadow-hunt'&&!v.history.some(([k,x])=>x==='pounce')));
});
check('edge scenes: a spider crosses downwind, reels in a gust and releases a disconnected anchor',()=>{
    for (const end of ['land','grip','removed']) {
        const wind={x:1,y:0,speed:17};
        const {e,v}=wovenFixture({sound:'no'},{seed:997,weather:'wind',wind,width:1400,height:1000});
        waitPose(e,'sail');const start=e.center(v);
        if(end==='grip') { wind.speed=38;waitPose(e,'grip');assert(v.history.some(([k,x])=>x==='reel')); }
        if(end==='land') {waitPose(e,'land');assert(e.center(v).x>start.x+30);}
        if(end==='removed') e.block.isConnected=false;
        e.tick(1000);
        assert(!v.attrs['data-weather-act']);assert(!e.document.body.children.some(n=>n.className.includes('funny-sailing-silk')));
    }
});
check('edge scenes: a zombie leaves its shoe in water and retrieves it before the ripple disappears',()=>{
    const {e}=edgeFixture('shoe',997),v=waitPose(e,'sock-step');
    const shoe=e.document.body.children.find(n=>n.className.includes('funny-lost-shoe'));assert(shoe);
    const start=e.center(v);waitPose(e,'notice-shoe');assert(Math.abs(e.center(v).x-start.x)>25);
    waitPose(e,'fetch-shoe');e.tick(550);assert(!e.document.body.children.includes(shoe));assert(!v.attrs['data-weather-act']);
    assert(e.document.body.children.some(n=>n.className.includes('funny-shoe-ripple')));
    const dry=edgeFixture('shoe',997);dry.invalidate();assert(watchVisitors(dry.e,7000).every(v=>!v.history.some(([k,x])=>x==='lost-shoe')));
});
check('edge scenes: the pursued ghost peeks behind the wolf in fog and triggers one normal retreat',()=>{
    const {e}=edgeFixture('fog',997);
    const ghost=waitWeatherAct(e,'fog-vanish'),wolf=e.visitors().find(v=>v.className.includes('funny-wolf'));
    const start=e.center(ghost),origin=e.center(wolf);assert.equal(wolf.attrs['data-weather-act'],'fog-search');
    assert.equal(waitPose(e,'peek'),ghost);const finish=e.center(ghost);
    assert((start.x-origin.x)*(finish.x-origin.x)+(start.y-origin.y)*(finish.y-origin.y)<0);
    e.tick(2300);assert(wolf.history.some(([k,x])=>x==='retreating'));assert.equal(ghost.history.filter(([k,x])=>x==='peek').length,1);
    const clear=edgeFixture('fog',997);clear.invalidate();assert(watchVisitors(clear.e,7000).every(v=>!v.history.some(([k,x])=>x==='fog-search')));
});
check('edge scenes: the snow maiden taps short then long with one optional descending chime',()=>{
    for(const sound of ['yes','no','scary']) {
        const {e,taps,releases}=edgeFixture('chime',997,sound);waitWeatherAct(e,'ice-music');
        const before=e.sounds.length;waitPose(e,'tap-long');assert.deepEqual(taps,[0,1]);e.tick(600);assert.equal(releases(),1);
        const notes=e.sounds.slice(before).filter(s=>s.frequency===988||s.frequency===740);
        assert.deepEqual(notes.map(s=>s.frequency),sound==='no'?[]:[988,740]);
        if(notes.length)assert(Math.abs(notes[1].start-notes[0].start-.35)<.001);
    }
});
check('edge scenes: spring pollen opens a different existing flower and both keep their deadlines',()=>{
    const {e}=edgeFixture('pollen',4);waitPose(e,'carry-pollen');
    const first=e.document.body.children.find(n=>n.className.includes('funny-spring-flower'));assert(first);
    waitPose(e,'flower-open');const opened=e.document.body.children.find(n=>n.attrs['data-pollinated']==='true');
    assert(opened);assert.notEqual(first,opened);assert(!first.attrs['data-pollinated']);e.tick(10000);
    assert(!e.document.body.children.includes(opened));assert(!e.document.body.children.includes(first));
});
check('edge scenes: interrupted scenes release both actors, their poses, props and future cues',()=>{
    for (const [kind,phase] of [['cat','pounce'],['fog','peek'],['shoe','sock-step'],['chime','tap-short'],['pollen','carry-pollen']]) {
        const {e,taps}=edgeFixture(kind,kind==='pollen'?4:997);const v=waitPose(e,phase);
        e.document.focused=false;e.window.emit('blur');e.tick(600);
        assert(!v.attrs['data-weather-act']);assert(!v.attrs['data-scene-step']);assert.equal(e.raf.size,0);
        assert(!e.document.body.children.some(n=>n.className.includes('funny-lost-shoe')));
        if (kind==='chime') assert.deepEqual(taps,[0]);
    }
});
/** Spawn through the real blank-space gesture and supply a fixed forecast and visible test geometry. */
function forecastFixture(kind, seed=997, overrides={}) {
    const settings={march:['martenitsa','stork'],bath:['chick'],echo:['bat'],carrot:['snowman','deer'],spark:['imp']};
    const config={seed,width:1400,height:1000,weather:{march:'sun',bath:'rain',echo:'fog',carrot:'snow',spark:'rain'}[kind],wind:{x:1,y:0,speed:7},date:'2026-03-12T11:00:00',...overrides};
    const e=environment({mode:'selected',trigger:'manual',characters:settings[kind],forecast:{expires:Infinity,temperature:kind==='carrot'?-5:12},sound:overrides.sound||'yes'},config);
    const api=e.window.funnyWeather; let visible=true, pool;
    api.visible=()=>visible;
    api.surfaceNear=(x,y,type)=>kind==='bath'&&type==='water'&&visible&&e.now()>4600?(pool||={x,y,left:x-30,right:x+30,valid:()=>visible}):null;
    e.click();e.tick(720);
    if((kind==='bath'||kind==='spark')&&overrides.companion!==false) e.click();
    if(kind==='march'||kind==='echo') {
        const p=e.center(e.visitors()[0]),left=Math.max(15,Math.min(config.width-175,p.x-70));
        const top=kind==='march'?p.y-65:p.y+72;
        e.block.rect={left,right:left+145,top,bottom:top+17,width:145,height:17};config.blocks=[e.block];
    }
    if(kind==='spark'){e.tick(1600);if(overrides.flash!==false)e.window.funnyEffects.lightning();}
    return {e,config,invalidate(){visible=false;e.block.isConnected=false;}};
}

check('forecast encounters: March stork carries the actual tassels and hangs them on an existing edge',()=>{
    const {e,invalidate}=forecastFixture('march');
    const ribbon=waitPose(e,'on-beak'),bird=e.visitors().find(n=>n.className.includes('funny-stork'));
    e.tick(64);const r=e.center(ribbon),b=e.center(bird);
    assert(Math.abs(r.x-b.x-parseFloat(bird.style.width)*.45)<8);
    assert.equal(waitPose(e,'hanging'),ribbon);assert(Math.abs(e.center(ribbon).y-parseFloat(ribbon.style.height)*.4-e.block.rect.bottom)<6);
    invalidate();e.tick(64);assert(!ribbon.attrs['data-weather-act']);assert(!bird.attrs['data-weather-act']);
    for(const change of [{date:'2026-04-12T11:00:00'},{weather:'clouds'},{blocks:[]}]) {
        const trial=forecastFixture('march',997,change);
        if(change.blocks) trial.config.blocks=[];
        assert(watchVisitors(trial.e,8000).every(n=>!n.history.some(([k,x])=>x==='on-beak')));
    }
});
check('forecast encounters: two bat arcs return from real foggy geometry and only the inside wing folds',()=>{
    const {e}=forecastFixture('echo'),v=waitPose(e,'send-echo');
    const pulse=e.document.body.children.find(n=>n.className.includes('funny-echo-out'));assert.equal(pulse.children.length,2);
    waitPose(e,'hear-echo');const echo=e.document.body.children.find(n=>n.className.includes('funny-echo-back'));assert.equal(echo.children.length,1);
    assert.equal(Number.parseFloat(echo.style.top),e.block.rect.top);
    waitPose(e,'clear-edge');assert(v.history.some(([k,x])=>/^fold-(left|right)$/.test(x)));
    assert(e.center(v).x<e.block.rect.left||e.center(v).x>e.block.rect.right);
    const lower=forecastFixture('echo');lower.e.window.innerHeight=lower.e.block.rect.bottom+9;
    waitPose(lower.e,'clear-edge');
    const narrow=forecastFixture('echo'),wall={closest:()=>({contains:()=>false})};
    narrow.e.document.elementFromPoint=x=>x<narrow.e.block.rect.left?wall:null;
    const around=waitPose(narrow.e,'clear-edge');assert(narrow.e.center(around).x>narrow.e.block.rect.right);
    const absent=forecastFixture('echo');absent.invalidate();assert(watchVisitors(absent.e,7000).every(n=>!n.history.some(([k,x])=>x==='send-echo')));
});
check('forecast encounters: the chick tests real water, flaps twice and its neighbour waits',()=>{
    const {e,invalidate}=forecastFixture('bath');
    const first=waitPose(e,'dip-toe'),second=e.visitors().find(n=>n!==first),before=e.center(second);
    for (const pose of ['flap-once','flap-twice']) {
        waitPose(e,pose); e.tick(160); assert(Number(first.style['--funny-chick-flap'])<0);
        e.tick(190); assert(Number(first.style['--funny-chick-flap'])>.4);
    }
    assert(!second.attrs['data-scene-step']);assert(Math.hypot(e.center(second).x-before.x,e.center(second).y-before.y)<8);
    assert.equal(e.document.body.children.filter(n=>n.className.includes('funny-bath-ripple')).length,2);
    assert.equal(waitPose(e,'bath-turn'),second);e.tick(350);assert(Math.abs(e.center(second).x-before.x)+Math.abs(e.center(second).y-before.y)>5);
    invalidate();e.tick(32);assert(!first.attrs['data-weather-act']&&!second.attrs['data-weather-act']);
    const dry=forecastFixture('bath');dry.invalidate();assert(watchVisitors(dry.e,7500).every(n=>!n.history.some(([k,x])=>x==='dip-toe')));
});
check('forecast encounters: snow slowly caps the carrot, deer uncovers it then the snowman turns',()=>{
    const {e}=forecastFixture('carrot',4);const deer=waitWeatherAct(e,'carrot-nudge'),man=e.visitors().find(n=>n.className.includes('funny-snowman'));
    assert(Number(man.style['--funny-carrot-snow'])>.2);waitPose(e,'brush-carrot');assert.equal(Number(man.style['--funny-carrot-snow']),0);
    waitPose(e,'try-carrot');waitPose(e,'turn-head');assert(e.visitors().some(n=>n.attrs['data-scene-step']==='miss-carrot'));
    e.tick(1100);assert(!deer.attrs['data-weather-act']&&!man.attrs['data-weather-act']);assert(Number(man.style['--funny-carrot-snow'])<.2);
    const clear=forecastFixture('carrot',4,{weather:'clouds'});assert(watchVisitors(clear.e,7000).every(n=>!n.history.some(([k,x])=>x==='carrot-nudge')));
});
check('forecast encounters: only charged gremlins in ear contact produce one optional short click',()=>{
    const {e}=forecastFixture('spark',3964);waitWeatherAct(e,'ear-spark');const actors=e.visitors(),before=e.sounds.length;
    waitPose(e,'discharge');const a=e.center(actors[0]),b=e.center(actors[1]);assert(Math.hypot(a.x-b.x,a.y-b.y)<(parseFloat(actors[0].style.width)+parseFloat(actors[1].style.width))*.5+5);
    assert(actors.every(n=>!n.attrs['data-static']));assert.equal(e.document.body.children.filter(n=>n.className.includes('funny-ear-spark')).length,1);
    assert.equal(e.sounds.slice(before).filter(s=>s.frequency===1300&&s.time-s.start<.06).length,1);e.tick(400);
    assert(Math.hypot(e.center(actors[0]).x-e.center(actors[1]).x,e.center(actors[0]).y-e.center(actors[1]).y)>Math.hypot(a.x-b.x,a.y-b.y)+10);
    const lone=forecastFixture('spark',997,{companion:false});assert.equal(lone.e.visitors().length,1);
    lone.e.tick(4800);assert(lone.e.visitors().every(n=>!n.attrs['data-static']));assert(!lone.e.sounds.some(s=>s.frequency===1300&&s.time-s.start<.06));
    const dry=forecastFixture('spark',3964,{flash:false});assert(watchVisitors(dry.e,6000).every(n=>!n.history.some(([k,x])=>x==='discharge')));
    const quiet=forecastFixture('spark',3964,{sound:'no'});waitPose(quiet.e,'discharge');assert.equal(quiet.e.sounds.length,0);
});
check('forecast encounters: a wolf samples the wind after losing prey and moves upwind or searches the last scent',()=>{
    for(const dir of [-1,1]) {
        const {e,config}=weatherActorFixture('scent',11964);config.wind.x=dir;config.wind.speed=18;
        let wolf;
        for(let i=0;i<480&&!wolf;i++){e.tick(50);wolf=e.visitors().find(n=>n.attrs['data-scene-step']==='nose-up');}
        assert(wolf);waitPose(e,dir>0?'upwind':'circle-scent');const start=e.center(wolf);e.tick(300);
        if(dir>0) assert(e.center(wolf).x<start.x-12);
        else {waitPose(e,'last-scent');waitPose(e,'give-up');}
    }
});
check('forecast encounters: focus loss clears paired actors and suppresses a later discharge or splash',()=>{
    for(const [kind,seed,phase] of [['march',997,'on-beak'],['bath',997,'dip-toe'],['echo',997,'send-echo'],['carrot',4,'brush-carrot']]){
        const {e}=forecastFixture(kind,seed),actor=waitPose(e,phase);e.window.emit('blur');e.tick(500);
        assert(!actor.attrs['data-weather-act']&&!actor.attrs['data-scene-step']);assert.equal(e.raf.size,0);
    }
    const {e}=forecastFixture('spark',3964),before=e.sounds.length;e.window.emit('blur');e.window.funnyEffects.lightning();e.tick(5000);
    assert.equal(e.sounds.length,before);assert.equal(e.raf.size,0);
});

/** Supply a bounded visible deposit and exercise the ordinary pointer gesture and animation clock. */
function smallEncounter(kind, options={}) {
    const snow=kind==='snow', light=kind==='light', cat=kind==='cat';
    const e=environment({mode:'selected',trigger:'manual',characters:snow?['penguin']:light?['firefly']:cat?['cat','fly']:['deer'],sound:'no',
        forecast:{temperature:snow?-5:18,expires:Infinity}}, {width:1400,height:1000,seed:cat?2991:997,weather:snow?'snow':light?'moon':cat?'sun':'wind',
        wind:{x:1,y:0,speed:kind==='deer'?18:6},date:light?'2026-10-10T21:00:00':'2026-10-10T12:00:00',...options});
    let bank, available=true, releases=0, points=[];
    e.window.funnyWeather.surfaceNear=(x,y,type,radius)=>{
        if(!available || type!==(snow?'snow':'water'))return null;
        bank||={x,y,left:x-120,right:x+120,valid:()=>available};
        return Math.hypot(x-bank.x,y-bank.y)<=radius?bank:null;
    };
    e.window.funnyWeather.flyingLeafNear=()=>available?{valid:()=>available,move:(x,y)=>points.push([x,y]),release:()=>{releases++;available=false;}}:null;
    e.click();if(snow){e.tick(720);e.click();}
    return {e,points,bank:()=>bank,releases:()=>releases,remove:()=>{available=false;}};
}
check('small encounters: wind blows only real swept meal crumbs away or back to the boots',()=>{
    for(const direction of [-1,1]){
        const {e}=friendlyFixture(['witch','muncher'],'sweep',{}, {meals:true,weather:'clouds',wind:{x:direction,y:0,speed:12}});
        const pile=e.document.body.children.find(n=>n.className.includes('funny-swept-pile'));
        assert.equal(pile.attrs['data-sweep-wind'],direction===1?'back':'away');
        assert.equal(Math.sign(parseFloat(pile.style['--sweep-x'])),direction);
    }
});
check('small encounters: calm night light mirrors the firefly before one ripple, missing water cancels',()=>{
    const {e}=smallEncounter('light');const fly=waitPose(e,'signal-pool');
    const mirror=e.document.body.children.find(n=>n.className.includes('funny-light-reflection'));
    assert(mirror.firstChild.firstChild.attrs.href.endsWith('#firefly'));waitPose(e,'broken-reflection');
    assert(!e.document.body.children.includes(mirror));assert(e.document.body.children.some(n=>n.className.includes('funny-bath-ripple')));assert.equal(e.visitors()[0],fly);
    for(const options of [{date:'2026-10-10T12:00:00'},{wind:{x:1,y:0,speed:22}},{}]){
        const t=smallEncounter('light',options);if(!Object.keys(options).length)t.remove();
        assert(watchVisitors(t.e,6500).every(n=>!n.history.some(([k,x])=>x==='signal-pool')));
    }
});
check('small encounters: a tickled cat swats its own nose after the actual fly has taken off',()=>{
    const {e}=smallEncounter('cat');const cat=waitPose(e,'twitch-ear'),fly=e.visitors().find(v=>v.className.includes('funny-fly'));
    const at=e.center(fly);assert(Math.hypot(at.x-e.center(cat).x,at.y-e.center(cat).y)<16);
    waitPose(e,'paw-on-nose');assert(Math.hypot(e.center(fly).x-at.x,e.center(fly).y-at.y)>20);
    assert(!fly.attrs['data-swallowed']);assert.equal(e.sounds.length,0);
});
check('small encounters: penguins share one groove, the follower goes farther and real snow covers it',()=>{
    const {e}=smallEncounter('snow');const first=waitPose(e,'carve-groove');e.tick(240);
    const groove=e.document.body.children.find(n=>n.className==='funny-snow-groove'),start=parseFloat(groove.style.width);
    assert(start>0);e.tick(750);const carved=parseFloat(groove.style.width);assert(carved>start);
    const second=waitPose(e,'follow-groove');assert.notEqual(first,second);e.tick(1100);assert(parseFloat(groove.style.width)>carved+12);
    assert.equal(e.document.body.children.filter(n=>n.className==='funny-snow-groove').length,1);
    e.tick(8500);assert(!e.document.body.children.includes(groove));
    const dry=smallEncounter('snow');dry.remove();assert(watchVisitors(dry.e,6000).every(n=>!n.history.some(([k,x])=>x==='carve-groove')));
});
check('small encounters: a flying leaf stays on the antler and releases once on shake or blur',()=>{
    for(const interrupted of [true,false]){
        const t=smallEncounter('deer');const deer=waitPose(t.e,'leaf-snag');t.e.tick(160);
        assert(Math.abs(t.points.at(-1)[0]-t.e.center(deer).x-parseFloat(deer.style.width)*.2)<5);
        if(interrupted)t.e.window.emit('blur');else waitPose(t.e,'shake-antlers');
        t.e.tick(1000);assert.equal(t.releases(),1);assert(!deer.attrs['data-scene-step']);
    }
});
check('small encounters: the owner plucks its strand only after the real drop intersects it',()=>{
    const {e,web,x,y}=wovenFixture({sound:'no'},{seed:997,weather:'rain',wind:{x:0,y:0,speed:4},width:1400,height:1000});
    let caught=0,released=0,contactY=y-18;
    e.window.funnyWeather.dripNear=()=>({valid:()=>!caught,reserve:()=>true,position:()=>({x,y:contactY}),catch:()=>++caught,release:()=>released++});
    waitWeatherAct(e,'web-signal',6000);assert(!web.attrs['data-signal']);contactY=y+3;
    waitPose(e,'test-strand');assert.equal(web.attrs['data-signal'],'test-strand');assert.equal(caught,1);
    e.tick(850);assert.equal(released,1);assert(!web.attrs['data-signal']);
});
check('small encounters: a real fly grazes the woven strand, the owner rushes in and the fly escapes',()=>{
    const characters=['spiders'];
    const {e,web,x,y}=wovenFixture({characters,sound:'no'},{seed:2991,weather:'clouds',width:1400,height:1000});
    characters[0]='fly';e.document.querySelectorAll=()=>[];e.click({clientX:x+180,clientY:y+45});
    waitPose(e,'rush-strand');assert.equal(web.attrs['data-signal'],'rush-strand');
    const fly=e.visitors().find(n=>n.className.includes('funny-fly')),contact=e.center(fly);e.tick(580);
    assert(Math.hypot(e.center(fly).x-contact.x,e.center(fly).y-contact.y)>24);
    e.window.emit('blur');e.tick(500);assert(!web.attrs['data-signal']);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
});
check('small encounters: blur releases borrowed water, snow, actors and pending poses',()=>{
    for(const [kind,phase] of [['light','signal-pool'],['cat','twitch-ear'],['snow','carve-groove']]){
        const {e}=smallEncounter(kind);waitPose(e,phase);
        e.document.focused=false;e.window.emit('blur');e.tick(600);
        assert.equal(e.visitors().length,0);assert.equal(e.raf.size,0);assert.equal(e.timers.size,0);
        assert(!e.document.body.children.some(n=>/funny-light-reflection|funny-snow-groove/.test(n.className)));
    }
});
check('small encounters: only the final unswept bite leaves loose crumbs after a natural departure',()=>{
    const e=environment({mode:'selected',characters:['muncher'],trigger:'manual',sound:'no'},{meals:true});
    e.click();e.tick(650);const p=e.center(e.visitors()[0]);
    e.block.rect={left:p.x-10,right:p.x+10,top:p.y-10,bottom:p.y+10,width:20,height:20};
    e.tick(1600);assert(e.block.className.includes('funny-eaten'));
    e.tick(180000,180000);assert.equal(e.visitors().length,0);assert(!e.block.className.includes('funny-eaten'));
    const loose=e.document.body.children.filter(n=>n.className.includes('funny-last-crumbs'));assert.equal(loose.length,1);
    e.tick(2000);assert(e.document.body.children.includes(loose[0]));e.tick(4600);assert(!e.document.body.children.includes(loose[0]));
});

/** A visible winter bank and the normal summon handler, with detachable snow and dry edges. */
function winterFixture(kind, options={}) {
    const cast={star:['snowmaiden'],angel:['penguin'],boots:['elf'],bell:['deer','sleigh']};
    const config={seed:kind==='bell'?4:997,width:1400,height:1000,weather:kind==='star'?'cold':kind==='bell'?'fog':'snow',...options};
    const e=environment({mode:'selected',characters:cast[kind],trigger:'manual',sound:options.sound || 'no',forecast:{expires:Infinity,temperature:-5}},config);
    let valid=true,bank,dry;
    e.window.funnyWeather.visible=()=>valid;
    e.window.funnyWeather.surfaceNear=(x,y,type)=>{
        if(!valid || options.bare)return null;
        if(type===(kind==='star'?'frost':'snow'))return bank||={x,y,left:x-90,right:x+90,valid:()=>valid};
        if(kind==='boots' && type==='dry' && !options.noDry)return dry||={x:x+80,y:y+10,left:x+60,right:x+160,valid:()=>valid};
        return null;
    };
    e.click();
    return {e,invalidate(){valid=false;}};
}
check('winter visits: a lone penguin sweeps twice and leaves a print on real snow',()=>{
    const {e}=winterFixture('angel'),p=waitPose(e,'angel-wings');
    e.tick(340);assert(parseFloat(p.style['--flipper-turn'])>25);e.tick(450);assert(parseFloat(p.style['--flipper-turn'])<4);
    e.tick(370);assert(parseFloat(p.style['--flipper-turn'])>25);waitPose(e,'stand-up');
    const mark=e.document.body.children.find(n=>n.className.includes('angel-print'));assert(mark);e.tick(8400);assert(!e.document.body.children.includes(mark));
});
check('winter visits: mitten draws a star through real frost and refills after the last stroke',()=>{
    const {e}=winterFixture('star');waitPose(e,'trace-star');e.tick(600);
    const mark=e.document.body.children.find(n=>n.className.includes('frost-drawing'));assert(mark);
    assert(parseFloat(mark.style['--star-dash'])>0 && parseFloat(mark.style['--star-dash'])<1);e.tick(1100);
    assert.equal(mark.attrs['data-filled'],'true');assert.equal(mark.children.length,2);
});
check('winter visits: boots leave three diminishing prints only on a dry edge after crossing snow',()=>{
    const {e}=winterFixture('boots');waitPose(e,'tap-boots');
    const prints=e.document.body.children.filter(n=>n.className.includes('funny-wet-boot'));assert.equal(prints.length,3);
    assert.deepEqual(prints.map(n=>Number(n.style['--wet-ink']).toFixed(2)),['0.85','0.59','0.33']);
    e.tick(750);assert(e.document.body.children.some(n=>n.className.includes('boot-snow')));
    assert(watchVisitors(winterFixture('boots',{noDry:true}).e,6500).every(v=>!v.history.some(([,x])=>x==='wet-boots')));
});
check('winter visits: absent or lost weather releases the print, the frost drawing and unfinished steps',()=>{
    for(const [kind,step] of [['angel','angel-wings'],['star','trace-star'],['boots','wet-boots']]){
        const {e,invalidate}=winterFixture(kind),v=waitPose(e,step);
        invalidate();e.tick(1000);assert(!v.attrs['data-weather-act']);assert(!e.document.body.children.some(n=>n.className.includes('funny-winter-mark')));
        assert(watchVisitors(winterFixture(kind,{bare:true}).e,6000).every(v=>!v.history.some(([,p])=>p===step)));
    }
});
check('winter visits: a silent or audible sleigh swings its bell and the deer finds it in fog',()=>{
    for(const sound of ['no','yes']){
        const {e}=winterFixture('bell',{sound}),sled=waitPose(e,'swing-bell');
        const deer=waitPose(e,'fog-peek');assert.notEqual(sled,deer);
        const highNotes=e.sounds.filter(n=>n.frequency===2093);
        assert.equal(highNotes.length,sound==='yes'?1:0);
        e.window.emit('blur');assert(!sled.attrs['data-weather-act']&&!deer.attrs['data-weather-act']);
    }
});
check('winter visits: only a fully opened box leaves one ribbon which reaches one pair of ears',()=>{
    const {e,present}=presentFixture({width:1400,height:1000}),p=e.center(present);
    const ribbons=()=>e.document.body.children.filter(n=>n.className.includes('funny-gift-ribbon'));
    e.click({clientX:p.x,clientY:p.y});e.document.emit('pointermove',e.event({clientX:5,clientY:5}));
    let opened=e.document.body.children.find(n=>n.className.includes('funny-present-open'));assert(opened);
    while(e.document.body.children.includes(opened) && e.now()<24000) {assert.equal(ribbons().length,0);e.tick(32);}
    assert.equal(ribbons().length,1);waitPose(e,'pull-ribbon');waitPose(e,'ribbon-ears');e.tick(1450);assert.equal(ribbons().length,0);
    const other=presentFixture();other.e.tick(40000);assert(!other.e.document.body.children.some(n=>n.className.includes('funny-gift-ribbon')));
});
check('winter visits: a mouse tunnels on a continuous bank and a cat strikes the vacated spot',()=>{
    let roll=null,seed=997;const choices=['mouse'];
    const e=environment({mode:'selected',characters:choices,trigger:'manual',sound:'no',forecast:{temperature:-5,expires:Infinity}},
        {width:1280,height:720,weather:'snow',random:()=>roll??((seed=seed*16807%2147483647)-1)/2147483646});
    e.window.funnyWeather.visible=()=>true;
    e.click();let hole;
    for(let t=0;t<48000&&!hole;t+=50){e.tick(50);hole=e.document.body.children.find(n=>n.className==='funny-mouse-hole');}
    assert(hole);const x=parseFloat(hole.style.left),y=parseFloat(hole.style.top),side=x<640?1:-1;
    const bank={x,y,left:x-190,right:x+190,valid:()=>true};
    e.window.funnyWeather.surfaceNear=(px,py,type,radius)=>type==='snow' && Math.abs(y-py)<radius?bank:null;
    // Put both launches on the far side of the bank so neither pointer crosses the entrance.
    roll=side>0?.5:0;const offset=side*720*(.23+.11*roll);
    choices[0]='cat';e.click({clientX:x+side*45+offset,clientY:y-85});e.tick(100);
    choices[0]='mouse';e.click({clientX:x+side*145+offset,clientY:y});roll=null;
    const mouse=waitPose(e,'under-snow');waitPose(e,'miss-mound');waitPose(e,'tail-at-hole');e.tick(550);
    assert(mouse.className.includes('funny-burrowing'));assert(!mouse.attrs['data-swallowed']);
    assert.equal(hole.createdAt,e.document.body.children.find(n=>n.className==='funny-mouse-hole').createdAt);
});

check('weather meetings: a grazing hoof must reach real snow before breaking the bank once',()=>{
    const e=environment({mode:'selected',characters:['deer'],trigger:'manual'},{weather:'snow',seed:997});
    let broken=0,ready=false,surface;
    e.window.funnyWeather.visible=()=>true;
    e.window.funnyWeather.corniceNear=(x,y)=>ready?(surface||={x:x+20,y,valid:()=>!broken,breakOff(){broken++;return true;}}):null;
    e.click();e.tick(2500);assert.equal(broken,0);
    ready=true;waitPose(e,'hoof-down');assert.equal(broken,0);
    waitPose(e,'cornice-falls');e.tick(1000);assert.equal(broken,1);
});
check('weather meetings: a real perched snail catches one reserved drop and releases it after rolling or blur',()=>{
    for(const stop of ['finished','blur','moved']){
        const {e}=gardenFixture('snail');let caught=0,released=0;
        e.window.funnyWeather.visible=()=>true;
        e.window.funnyWeather.dripNear=(x,y)=>{
            const at=e.now();
            return {position:()=>({x,y:y-13+(e.now()-at)*.07}),valid:()=>true,reserve:()=>true,catch(){caught++;return true;},release(){released++;}};
        };
        const snail=waitPose(e,'rain-on-shell');assert.equal(caught,1);
        const bead=()=>e.document.body.children.find(n=>n.className==='funny-shell-bead');assert(bead());
        if(stop==='finished'){waitPose(e,'wet-feelers');assert.equal(snail.attrs['data-shell'],'true');e.tick(1200);}
        if(stop==='blur'){e.document.focused=false;e.window.emit('blur');}
        if(stop==='moved'){e.block.rect.top+=7;e.tick(32);}
        assert.equal(released,1);assert(!bead());assert(!snail.attrs['data-shell']);
    }
});
check('weather meetings: a cold robin perches facing the gust and leaves an empty ledge intact',()=>{
    const config={weather:'cold',wind:{x:1,y:0,speed:18},seed:997,width:1400,height:1000};
    const e=environment({mode:'selected',characters:['robin'],trigger:'manual',forecast:{temperature:4,expires:Infinity}},config);
    e.click();e.tick(700);const p=e.center(e.visitors()[0]);config.blocks=[e.block];
    e.block.rect={left:p.x-75,right:p.x+75,top:p.y+35,bottom:p.y+55,width:150,height:20};
    const bird=waitPose(e,'puff-feathers');assert.equal(bird.attrs['data-robin-face'],'left');
    config.wind.x=-1;e.tick(400);assert.equal(bird.attrs['data-robin-face'],'right');
    e.tick(800);assert(!bird.history.some(([,step])=>step==='peck-crumb'));
    e.block.isConnected=false;e.tick(64);assert(!bird.attrs['data-weather-act']);assert(!bird.attrs['data-robin-face']);
});

/** Aim a normal manual summon from the far side without moving the pointer across the prop. */
function meetingFixture(first,weather,temperature=weather==='snow'?-4:12,options={}){
    const cast=[first];let roll=null,seed=997;
    const e=environment({mode:'selected',characters:cast,trigger:'manual',sound:'no',forecast:{temperature,expires:Infinity},...options.settings},
        {width:1400,height:1000,weather,...options.config,random:()=>roll??((seed=seed*16807%2147483647)-1)/2147483646});
    e.window.funnyWeather.visible=()=>true;e.click();
    return {e,summon(kind,x,y,side,tap){
        roll=side>0?.5:0;cast[0]=kind;
        const px=x+side*1000*(.23+.11*roll);
        if(tap){e.touch(px,y);e.touch(px,y);}else e.click({clientX:px,clientY:y});
        roll=null;
    }};
}
check('weather meetings: the mouse boards a moving runner, flutters at the turn and enters the existing hole',()=>{
    const {e,summon}=meetingFixture('mouse','clouds');
    let hole;
    for(let t=0;t<48000&&!hole;t+=32){e.tick(32);hole=e.document.body.children.find(n=>n.className==='funny-mouse-hole');}
    assert(hole);
    const x=parseFloat(hole.style.left),y=parseFloat(hole.style.top),side=x<700?1:-1;
    summon('sleigh',x+side*112,y,side);e.tick(1400);summon('mouse',x+side*245,y+12,side);
    const rider=waitPose(e,'on-runner'),p=e.center(rider);
    waitPose(e,'tail-in-wind');assert(Math.hypot(e.center(rider).x-p.x,e.center(rider).y-p.y)>30);
    waitPose(e,'hop-to-hole');e.tick(380);assert(!rider.className.includes('burrowing'));
    e.tick(700);assert(rider.className.includes('burrowing'));assert(e.document.body.children.includes(hole));
});
check('weather meetings: a penguin follows three existing tracks, and a returning bear interrupts it',()=>{
    for(const interrupt of [false,true]){
        const {e,summon}=meetingFixture('polarbear','snow');
        const tracks=()=>e.document.body.children.filter(n=>n.className.includes('funny-polarbear-track'));
        for(let t=0;t<9000&&tracks().length<4;t+=32)e.tick(32);
        assert(tracks().length>=4);
        const print=tracks()[1],x=parseFloat(print.style.left),y=parseFloat(print.style.top),side=x<700?1:-1;
        const bear=e.center(e.visitors()[0]);e.document.emit('pointermove',e.event({clientX:bear.x,clientY:bear.y}));
        summon('penguin',x,y-28,side);const penguin=waitPose(e,'long-step');
        if(interrupt){
            summon('polarbear',x+side*60,y-65,side);e.tick(1200);
            assert(!penguin.attrs['data-weather-act']);assert(!penguin.history.some(([,pose])=>pose==='belly-print'));
        }else{
            waitPose(e,'second-step');waitPose(e,'belly-hop');waitPose(e,'belly-print');
            assert(e.document.body.children.includes(print));
        }
    }
});

check('December encounters: only a focused Casper underneath the meteor follows it and checks his hands',()=>{
    const {e}=meetingFixture('casper','moon');
    e.tick(900);
    const ghost=e.visitors()[0],p=e.center(ghost),meteor=e.window.funnyEffects.meteor;
    meteor(p.x,p.y+80,250);assert(!ghost.attrs['data-scene-step']);
    meteor(p.x-100,p.y-150,250);waitPose(e,'follow-star');
    assert.equal(waitPose(e,'catch-star'),ghost);assert.equal(waitPose(e,'empty-palms'),ghost);
    e.window.emit('blur');assert(!ghost.attrs['data-weather-act']);
    meteor(p.x-100,p.y-150,250);assert(!ghost.attrs['data-weather-act']);
});

check('December encounters: both elf taps use one optional sound after securing the actual sleigh parcel',()=>{
    for(const sound of ['yes','no']){
        const {e,summon}=meetingFixture('sleigh','snow',-5,{settings:{sound}});
        e.tick(850);const sled=e.visitors()[0],p=e.center(sled),side=p.x<700?1:-1;
        let bank;
        e.window.funnyWeather.surfaceNear=(x,y,type)=>type==='snow'?(bank||={x,y,left:x-80,right:x+80,valid:()=>true}):null;
        summon('elf',p.x+85*side,p.y+6,side);
        assert.equal(waitPose(e,'tilted-box'),sled);const elf=waitPose(e,'brace-box');
        assert.equal(waitPose(e,'tap-sleigh'),elf);assert.equal(e.sounds.filter(n=>n.frequency===405).length,sound==='yes'?1:0);
        e.tick(1600);assert(!elf.attrs['data-weather-act']&&!sled.attrs['data-weather-act']);
    }
});

check('December encounters: the robin perches on the lee antler before the deer steps away',()=>{
    for(const dir of [-1,1]){
        const {e,summon}=meetingFixture('deer','wind',4,{config:{wind:{x:dir,y:0,speed:16}}});
        e.tick(850);const deer=e.visitors()[0],p=e.center(deer),side=p.x<700?1:-1;
        summon('robin',p.x+side*90,p.y-35,side);
        const bird=waitPose(e,'on-antler'),at=e.center(bird);
        assert.equal(deer.attrs['data-scene-step'],'eyes-up');assert(at.y<e.center(deer).y);
        assert(Math.abs(at.x-e.center(deer).x-(dir>0?.29:.12)*parseFloat(deer.style.width))<3);
        assert.equal(waitPose(e,'leave-antler'),bird);assert.equal(deer.attrs['data-scene-step'],'deer-step');
        e.window.emit('blur');assert(!deer.attrs['data-weather-act']&&!bird.attrs['data-weather-act']);
    }
});

check('December encounters: frog needs a warm visible pond, strikes only once and dives',()=>{
    for(const outcome of ['cold','catch','gone']){
        const temperature=outcome==='cold'?12:18;
        const {e,summon}=meetingFixture('mosquito','rain',temperature);
        e.tick(900);const bug=e.visitors()[0],p=e.center(bug),side=p.x<700?1:-1;
        const x=p.x+side*45,y=p.y+20;
        e.window.funnyWeather.surfaceNear=()=>({x,y,left:x-42,right:x+42,valid:()=>true});
        summon('frog',x,y,side);const frog=e.visitors().find(n=>n.className.includes('funny-frog'));assert(frog);
        if(temperature===12){assert(!frog.attrs['data-weather-act']);continue;}
        assert.equal(frog.attrs['data-scene-step'],'pond-eyes');
        assert.equal(waitPose(e,'tongue-strike'),frog);
        if(outcome==='gone'){
            // A tap removes the insect during the strike, then focus returns to a distant point.
            const at=e.center(bug);
            for(const point of [at,{x:10,y:10}]){
                const event=e.event({pointerType:'touch',clientX:point.x,clientY:point.y});
                e.document.emit('pointerdown',event);e.document.emit('pointerup',event);
            }
        }
        waitPose(e,'pond-dive');
        assert.equal(frog.history.filter(([,step])=>step==='tongue-strike').length,1);
        assert(frog.history.some(([,step])=>step===(outcome==='catch'?'frog-gulp':'pond-miss')));
        e.tick(920);assert(!e.visitors().includes(frog));
    }
});

check('December encounters: wolf breath requires both a chase and a real subzero edge',()=>{
    for(const temperature of [-5,1]){
        const {e,summon}=meetingFixture('wolf','clouds',temperature);let thaws=0;
        e.window.funnyWeather.surfaceNear=(x,y,type)=>type==='frost'?{x,y,valid:()=>true,thaw(){thaws++;return true;}}:null;
        e.tick(7300);assert.equal(thaws,0);const wolf=e.visitors()[0],p=e.center(wolf),side=p.x<700?1:-1;
        summon('bunny',p.x+side*185,p.y+10,side);
        if(temperature<0){assert.equal(waitPose(e,'warm-frost'),wolf);assert.equal(wolf.attrs['data-reaction'],'tired');}
        e.tick(3500);assert.equal(thaws,temperature<0?1:0);
    }
});

check('December encounters: a closer cat pins the loose gift ribbon and releases it after the tickle',()=>{
    let roll=null,seed=1703;
    const {e,present}=presentFixture({width:1400,height:1000,weather:'wind',wind:{x:1,y:0,speed:16},
        random:()=>roll??((seed=seed*16807%2147483647)-1)/2147483646});
    const p=e.center(present);e.click({clientX:p.x,clientY:p.y});
    const opened=e.document.body.children.find(n=>n.className.includes('funny-present-open'));assert(opened);
    while(!opened.className.includes('funny-portal-closing') && e.now()<24000)e.tick(32);
    e.options.mode='selected';e.options.characters=['cat'];const side=p.x<700?1:-1;
    roll=side>0?.5:0;e.click({clientX:p.x+side*1000*(.23+.11*roll),clientY:p.y+18});roll=null;
    const cat=waitPose(e,'pin-ribbon'),ribbon=e.document.body.children.find(n=>n.className.includes('funny-gift-ribbon'));assert(ribbon);
    assert.equal(waitPose(e,'tickled-nose'),cat);assert.equal(ribbon.attrs['data-pinned'],'true');
    e.tick(1150);assert(!ribbon.attrs['data-pinned']);assert(!cat.attrs['data-weather-act']);
});

check('weather encounters: stork shadow makes a pond frog submerge and peek out once',()=>{
    for(const weather of ['rain sun','rain']){
        const {e,summon}=meetingFixture('stork',weather,16);e.tick(850);
        const bird=e.visitors()[0],p=e.center(bird),y=p.y+parseFloat(bird.style.height)*.46,side=p.x<700?1:-1;
        e.window.funnyWeather.surfaceNear=()=>({x:p.x,y,left:p.x-45,right:p.x+45,valid:()=>true});
        summon('frog',p.x,y,side);
        const frog=e.visitors().find(n=>n.className.includes('funny-frog'));assert(frog);
        if(weather==='rain sun'){
            waitPose(e,'under-shadow');assert.equal(waitPose(e,'one-eye'),frog);
            assert(Math.abs(e.center(frog).y-(y-parseFloat(frog.style.height)*.23))<4);
            assert.equal(frog.history.filter(([,step])=>step==='sink-mouth').length,1);
        }else{e.tick(2500);assert(!frog.history.some(([,step])=>step==='sink-mouth'));}
    }
});

check('weather encounters: drying the boarded leaf is distinct from losing the ledge',()=>{
    for(const drains of [true,false]){
        const {e,stats}=natureFixture('boat');let wet=true,flat=0;
        const water=e.window.funnyWeather.surfaceNear,leaf=e.window.funnyWeather.leafNear;
        e.window.funnyWeather.surfaceNear=(...args)=>{const s=water(...args);return s && {...s,valid:()=>wet,drained:()=>drains&&!wet};};
        e.window.funnyWeather.leafNear=(...args)=>{const l=leaf(...args);return l && {...l,flatten(){flat++;}};};
        const mouse=waitWeatherAct(e,'sailing');wet=false;
        if(drains){waitPose(e,'last-paddle');waitPose(e,'look-at-keel');waitPose(e,'step-ashore');}
        e.tick(800);assert.equal(flat,drains?1:0);assert.equal(stats().released,1);assert(!mouse.attrs['data-weather-act']);
    }
});

check('weather encounters: a large flake loads one owned web, recoils once and respects sound and blur',()=>{
    for(const ending of ['silent','sound','blur']){
        const {e,web}=wovenFixture({sound:ending==='sound'?'yes':'no'},{weather:'snow',wind:{x:0,y:0,speed:5}});
        let caught=0;
        e.window.funnyWeather.visible=()=>true;
        e.window.funnyWeather.catchWebFlake=c=>{caught++;return {x:(c.x+c.toX)/2,y:(c.y+c.toY)/2,t:.5};};
        waitPose(e,'snow-on-silk');assert.equal(web.attrs['data-web-flake'],'caught');
        if(ending==='blur')e.window.emit('blur');else waitPose(e,'silk-recoil');
        e.tick(1000);assert.equal(web.attrs['data-web-flake'],'');assert.equal(caught,1);
        assert.equal(e.sounds.filter(n=>n.frequency===650).length,ending==='sound'?1:0);
    }
});

check('weather encounters: without an elf a scarf needs two pulls, calm air leaves it in place',()=>{
    for(const speed of [20,7]){
        const {e}=meetingFixture('snowman','wind',4,{config:{wind:{x:1,y:0,speed}}});
        const man=e.visitors()[0];
        if(speed===20){waitPose(e,'scarf-over-eyes');waitPose(e,'first-tug');waitPose(e,'scarf-clear');}
        e.tick(4200);assert(!man.attrs['data-weather-act']);
        assert.equal(man.history.some(([,s])=>s==='first-tug'),speed===20);
    }
});

check('weather encounters: the penguin stops short, peers down and goes around the end of the fracture',()=>{
    const {e}=meetingFixture('penguin','snow',-4);let crack;
    e.window.funnyWeather.crackAhead=(x,y,dx,dy)=>crack||={x:x+dx*45,y:y+dy*45,valid:()=>true};
    const bird=waitPose(e,'belly-brake');waitPose(e,'peer-in-ice');
    const before=e.center(bird);waitPose(e,'past-crack');
    const around=e.center(bird);assert(Math.abs(around.x-crack.x)>38);assert(Math.abs(before.x-around.x)>14);
    e.window.emit('blur');assert(!bird.attrs['data-weather-act']);
});

check('weather encounters: a returning mouse uses two real wolf prints and still exits through the hole',()=>{
    const {e,summon}=meetingFixture('mouse','snow');
    let hole;
    for(let n=0;n<48000&&!hole;n+=50){e.tick(50);hole=e.document.body.children.find(n=>n.className==='funny-mouse-hole');}
    assert(hole);const x=parseFloat(hole.style.left),y=parseFloat(hole.style.top),side=x<700?1:-1;
    summon('wolf',x+side*110,y-32,side);
    const prints=()=>e.document.body.children.filter(n=>n.className.includes('funny-wolf-track'));
    for(let n=0;n<4200 && prints().length<2;n+=32)e.tick(32);
    assert(prints().length>=2);
    const wolf=e.center(e.visitors().find(n=>n.className.includes('funny-wolf')));
    e.document.emit('pointermove',e.event({clientX:wolf.x,clientY:wolf.y}));
    const outer=prints().map(n=>({x:parseFloat(n.style.left),y:parseFloat(n.style.top)})).sort((a,b)=>Math.hypot(b.x-x,b.y-y)-Math.hypot(a.x-x,a.y-y))[0];
    const dx=outer.x-x,dy=outer.y-y,len=Math.hypot(dx,dy);
    summon('mouse',outer.x+dx/len*45,outer.y+dy/len*45-20,side);
    const mouse=waitPose(e,'step-in-print');
    const small=()=>e.document.body.children.filter(n=>n.className.includes('funny-mouse-track')).length;
    const count=small();e.tick(180);assert(small()<=count);
    e.tick(4000);assert(mouse.className.includes('burrowing'));assert(!e.visitors().includes(mouse));
});

check('autumn pile sheds one leaf downwind, curls in front of a wolf and stays silent',()=>{
    const {e,summon}=meetingFixture('hedgehog','wind',12,{settings:{sound:'scary'},config:{wind:{x:-1,y:0,speed:14}}});
    const hedgehog=e.visitors()[0];e.tick(3000);assert.equal(hedgehog.attrs['data-leaf-coat'],'peeking');
    e.window.funnyEffects.gust({x:-1,y:0,speed:14});e.tick(950);assert.equal(hedgehog.attrs['data-leaf-coat'],'one-leaf');
    assert(hedgehog.history.some(([,pose])=>pose==='peeking'));assert(parseFloat(hedgehog.style['--coat-drift'])<0);assert.equal(e.sounds.length,0);
    const p=e.center(hedgehog),side=p.x<700?1:-1;summon('wolf',p.x+side*78,p.y,side,true);
    e.tick(1800);assert(hedgehog.history.some(([,pose])=>pose==='curled'),JSON.stringify(e.visitors().map(n=>[n.className,e.center(n)])));assert.notEqual(hedgehog.attrs['data-encounter'],'evading');
    e.window.emit('blur');assert.equal(e.visitors().length,0);
});
check('vampire waits for visible cloud cover and raises its cloak only if the sun returns mid-crossing',()=>{
    for(const returns of [false,true]){
        const {e,config}=refugeFixture('bat'),edge=new e.Element(),r=e.block.rect;
        const sign=r.left>700?-1:1;
        edge.rect={...r,left:r.left+sign*160,right:r.right+sign*160,top:r.top+17,bottom:r.bottom+17};edge.isConnected=true;
        config.blocks.push(edge);let covered=false;e.window.funnyWeather.visible=()=>true;e.window.funnyWeather.sunCovered=()=>covered;
        const vampire=waitPose(e,'wait-cloud');e.tick(450);assert.equal(vampire.attrs['data-scene-step'],'wait-cloud');
        covered=true;waitPose(e,'cross-shade');if(returns){covered=false;waitPose(e,'cloak-last-steps');}
        waitPose(e,'next-shade');e.tick(720);assert.equal(vampire.history.some(([,step])=>step==='cloak-last-steps'),returns);
        assert(!vampire.children.some(n=>n.attrs.class==='funny-vampire-cloak'));
    }
});
check('two warm evening lanterns answer through their bellies, separate and clean up together',()=>{
    for(const [hour,temp,eligible] of [[20,18,true],[10,18,false],[20,5,false]]){
        const {e,summon}=meetingFixture('firefly','moon',temp,{config:{date:'2026-07-04T'+hour+':00:00'}});
        e.tick(720);const first=e.visitors()[0],p=e.center(first),side=p.x<700?1:-1;
        summon('firefly',p.x+side*100,p.y,side);
        if(!eligible){e.tick(3500);assert(!first.history.some(([,x])=>x==='lantern-call'));continue;}
        waitPose(e,'lantern-call');const nodes=e.visitors().slice(),lit=()=>nodes.filter(n=>n.style['--belly-light']==='1');
        const caller=lit()[0];assert(caller);assert.equal(lit().length,1);e.tick(320);assert.equal(lit().length,0);e.tick(180);assert.equal(lit()[0],caller);
        e.tick(600);assert.equal(lit().length,1);assert.notEqual(lit()[0],caller);
        e.tick(850);assert.equal(lit().length,2);waitPose(e,'lantern-farewell');
        const before=nodes.map(e.center);e.tick(510);const after=nodes.map(e.center);assert(Math.abs(after[0].x-after[1].x)>Math.abs(before[0].x-before[1].x));
        e.window.emit('blur');assert(nodes.every(n=>!n.style['--belly-light']));e.tick(500);assert.equal(e.timers.size,0);
    }
});
check('a gremlin collar drop only splits a due rain family and the shoulder copy is silent',()=>{
    for(const due of [false,true]){
        const e=gremlinFixture({weather:'rain',width:2000,height:1200,random:()=>.5},{sound:'yes'}),imp=e.visitors()[0];
        let spills=0;e.window.funnyWeather.visible=()=>true;
        e.window.funnyWeather.hangingDropNear=(x,y)=>e.now()<(due?14200:0)?null:{
            x:x-12,y,left:x-15,right:x+75,valid:()=>true,move(){},spill(){spills++;},release(){}
        };
        const before=e.sounds.length;waitPose(e,'blame-ledge',18000);
        const copy=e.visitors().find(n=>n!==imp);assert.equal(!!copy,due);assert.equal(spills,1);
        assert.equal(e.sounds.length,before);if(copy) assert.equal(copy.attrs['data-collar-copy'],'true');
        e.window.emit('blur');assert.equal(e.visitors().length,0);
    }
});
check('an empty mouse hole and two distinct landing drops are needed for the cat’s short paw sound',()=>{
    for(const sound of ['yes','no']){
        const {e,summon}=meetingFixture('mouse','rain',16,{settings:{sound}});
        let hole;
        for(let i=0;i<530 && !hole;i++){e.tick(100);hole=e.document.body.children.find(n=>n.className==='funny-mouse-hole');}
        assert(hole);e.tick(740);
        const x=parseFloat(hole.style.left),y=parseFloat(hole.style.top),side=x<700?1:-1;
        let caught=0,inUse=false,second=false;
        e.window.funnyWeather.dripNear=(px,py)=>{
            if(Math.abs(x-px)>16||Math.abs(py-y+20)>8||inUse||caught===2||caught===1&&!second)return null;
            const at=e.now();return {bottom:y,valid:()=>true,reserve(){return inUse=true;},position:()=>({x,y:y-25+25*Math.min(1,(e.now()-at)/320)}),
                catch(){caught++;return true;},release(){inUse=false;}};
        };
        summon('cat',x+side*70,y-18,side,true);waitPose(e,'offer-paw');e.tick(600);
        assert.equal(caught,1);assert(!e.sounds.some(n=>n.frequency===720));second=true;waitPose(e,'look-at-drip');
        assert.equal(caught,2);assert.equal(e.sounds.filter(n=>n.frequency===720).length,sound==='yes'?1:0);
    }
});
check('the elf returns the windblown tag to a closed gift and only a blank double click opens it',()=>{
    let roll=null,seed=1703;
    const {e,present}=presentFixture({width:1400,height:1000,weather:'wind',wind:{x:1,y:0,speed:14},
        random:()=>roll??((seed=seed*16807%2147483647)-1)/2147483646});
    e.window.funnyWeather.visible=()=>true;e.tick(1300);assert.equal(present.attrs['data-tag'],'loose');
    const p=e.center(present),label=present.children.find(n=>n.className==='funny-present-tag');
    const tx=p.x+parseFloat(label.style.left)-parseFloat(present.style.width)/2,ty=p.y+parseFloat(label.style.top)-parseFloat(present.style.height)/2;
    e.options.mode='selected';e.options.characters=['elf'];
    const side=tx<700?1:-1;roll=side>0?.5:0;
    const px=tx+side*(65+1000*(.23+.11*roll));e.touch(px,ty);e.touch(px,ty);roll=null;
    waitPose(e,'press-corners');const corners=new Set();
    for(let i=0;i<11;i++){e.tick(100);corners.add(label.style['--press-x']+label.style['--press-y']);}
    assert.equal(corners.size,4);assert.equal(present.attrs['data-tag'],'smooth');
    const pos=e.center(present),event=e.event({clientX:pos.x,clientY:pos.y});e.document.emit('pointerdown',event);e.document.emit('pointerup',event);
    assert(e.visitors().includes(present));
    e.document.emit('dblclick',{...event,target:Object.assign(new e.Element(),{interactive:true})});assert(e.visitors().includes(present));
    e.document.emit('dblclick',event);assert(!e.visitors().includes(present));assert(e.document.body.children.some(n=>n.className.includes('funny-present-open')));
});

check('companion weights change the second draw with snow while preserving group size, timing and the personal pool',()=>{
    function group(weather,roll,cast,automatic=false) {
        const e=environment({mode:'selected',characters:cast,trigger:automatic?'random':'manual'},{weather,random:()=>roll});
        if (automatic) {
            const delay=Array.from(e.timers.values())[0].at;
            e.tick(delay-1,delay-1);assert.equal(e.visitors().length,0);e.tick(1);
        } else e.click();
        e.tick(1550);
        return e.visitors().map(n=>({name:n.className.split(' ')[1],born:n.createdAt}));
    }
    const cast=['zombie','sleigh','penguin','ghost','pumpkin'];
    const dry=group('clouds',.24,cast), snow=group('snow clouds',.24,cast);
    assert.deepEqual(dry.map(v=>v.born),snow.map(v=>v.born));
    assert.equal(snow.length,2);assert.equal(dry[0].name,'funny-sleigh');assert.equal(snow[0].name,dry[0].name);
    assert.equal(dry[1].name,'funny-zombie');assert.equal(snow[1].name,'funny-penguin');
    assert.equal(new Set(snow.map(v=>v.name)).size,2);
    const autoDry=group('clouds',.24,cast,true), autoSnow=group('snow clouds',.24,cast,true);
    assert.deepEqual(autoDry.map(v=>v.born),autoSnow.map(v=>v.born));
    assert.deepEqual(autoSnow.map(v=>v.name),snow.map(v=>v.name));assert.deepEqual(autoDry.map(v=>v.name),dry.map(v=>v.name));
    const chase=group('clouds',.32,['zombie','cat','mouse','ghost']);
    assert.equal(chase[0].name,'funny-cat');assert.equal(chase[1].name,'funny-mouse');
    assert.deepEqual(group('snow',.1,cast),group('clouds',.1,cast));
    assert.deepEqual(group('snow',.8,['sleigh']).map(v=>v.name),['funny-sleigh']);
});
check('rain beads keep the vacated Casper outline at its original position and clear when rain is hidden',()=>{
    const {e}=meetingFixture('casper','rain');
    waitPose(e,'gather-drops');
    const outline=e.document.body.children.find(n=>n.className.includes('funny-rain-outline'));
    const x=outline.style.left, actor=waitPose(e,'leave-outline');e.tick(550);
    assert.equal(outline.style.left,x);assert(Math.abs(e.center(actor).x-parseFloat(x))>30);
    e.window.funnyWeather.visible=()=>false;e.tick(32);
    assert(!e.document.body.children.includes(outline));assert(!actor.attrs['data-scene-step']);
});
check('a moonlit cat only dips a paw in real water and releases its reflection when the pool dries',()=>{
    const {e}=meetingFixture('cat','moon'),api=e.window.funnyWeather;
    let wet=false,phase=0;api.sky=()=>({kind:'moon',phase});
    api.surfaceNear=(x,y,k)=>wet&&k==='water'?{x,y,valid:()=>wet}:null;
    e.tick(2000);wet=true;e.tick(350);assert(!e.visitors()[0].attrs['data-weather-act']);
    phase=.33;waitPose(e,'tap-moon');assert(e.document.body.children.some(n=>n.className.includes('moon-glint')));
    wet=false;e.tick(32);assert(!e.document.body.children.some(n=>n.className.includes('moon-glint')));
});
check('an icicle loses its tip only at the mouth, then ordinary munching can resume',()=>{
    const {e}=meetingFixture('muncher','snow',-5),api=e.window.funnyWeather;let ice=null,bites=0;
    api.iciclesNear=(x,y)=>ice ||= {tips:[{}, {x:x+14,y:y-3}],valid:()=>true,canBite:()=>!bites,
        biteTip:(a,b)=>{assert(Math.hypot(a-ice.tips[1].x,b-ice.tips[1].y)<=8);bites++;return true;}};
    waitPose(e,'cold-teeth');assert.equal(bites,1);e.tick(1800);assert(!e.visitors()[0].attrs['data-weather-act']);
});
check('a perched butterfly waits for real cloud cover to pass before spreading its wings',()=>{
    const {e}=meetingFixture('butterfly','sun clouds',18,{config:{blocks:true}});e.tick(720);
    const p=e.center(e.visitors()[0]);e.block.rect={left:p.x-78,right:p.x+78,top:p.y+32,bottom:p.y+50,height:18,width:156};
    let covered=false;e.window.funnyWeather.sunCovered=()=>covered;
    waitPose(e,'bask-folded');covered=true;waitPose(e,'bask-shade');e.tick(800);
    assert.equal(e.visitors()[0].attrs['data-scene-step'],'bask-shade');covered=false;waitPose(e,'sun-takeoff');
    e.window.emit('blur');assert.equal(e.visitors().length,0);
});

check('a moving runner collects actual snow once and a later penguin splits the pile only on contact',()=>{
    const {e,summon}=meetingFixture('sleigh','snow'),api=e.window.funnyWeather;
    let bank=null,collected=0;api.surfaceNear=(x,y,k,r)=>{
        if(k!=='snow')return null;
        if(!bank && r===12)bank={x,y,left:x-100,right:x+100,valid:()=>!collected,edgeValid:()=>true,collect:()=>++collected===1};
        return bank && !collected && Math.abs(y-bank.y)<=r?bank:null;
    };
    waitPose(e,'push-snow');e.tick(1300);assert.equal(collected,1);
    const pile=e.document.body.children.find(n=>n.className.includes('runner-drift'));
    const x=parseFloat(pile.style.left),y=parseFloat(pile.style.top),side=x<700?1:-1;
    summon('penguin',x+side*84,y-23,side,true);
    waitPose(e,'drift-runup');assert(!pile.attrs['data-gap']);waitPose(e,'drift-belly');assert.equal(pile.attrs['data-gap'],'true');
    e.window.emit('blur');assert(!e.document.body.children.includes(pile));
});
check('a snail cleans an actual zombie track where it crosses the ledge, then shakes the speck off',()=>{
    const {e,summon}=meetingFixture('zombie','clouds',12,{config:{blocks:true}});
    let dust;for(let i=0;i<120&&!dust;i++){e.tick(48);dust=e.document.body.children.find(n=>n.className.includes('funny-zombie-track'));}
    assert(dust);const x=parseFloat(dust.style.left),y=parseFloat(dust.style.top),side=x<700?1:-1;
    e.block.rect={left:x-70,right:x+70,top:y,bottom:y+17,width:140,height:17};
    summon('snail',x-16,y-14,side,true);
    const snail=waitPose(e,'shake-dust'),marked=e.document.body.children.filter(n=>n.attrs['data-wiped']);
    assert.equal(marked.length,1);assert(marked[0].className.includes('funny-zombie-track'));
    const at=e.center(snail);assert(Math.abs(parseFloat(marked[0].style.left)-at.x)<20);
    assert(snail.attrs['data-dust-nose']);e.tick(900);assert(!snail.attrs['data-dust-nose']);
});

/** One shared synthetic v2 page for deterministic encounters at fixed screen coordinates. */
function workspaceFixture(config={}, settings={}) {
    const shell={};
    const e=environment({mode:'selected',characters:['elf'],sound:'no',scoreKey:'record',...settings},
        {scene:true,v2:shell,place:true,random:()=>.5,...config});
    const tab=new e.Element();
    tab.isConnected=true;
    tab.rect={left:300,right:430,top:66,bottom:99,width:130,height:33};
    tab.computedStyle={getPropertyValue:()=>'#538ce0'};
    shell.content.querySelector=selector=>selector.includes('.tab.selected')?tab:null;
    const stage=e.window.funnyScene.stage();
    const props=name=>stage.children.filter(n=>n.className.includes(name));
    function collapse(){
        shell.side.rect.right=shell.header.rect.left=60;
        shell.app.emit('transitionend',{target:shell.side});
    }
    return Object.assign(e,{shell,stage,tab,props,collapse,place:e.window.place});
}
check('v2 paint follows the gremlin and elf back to the selected tab without mutating it',()=>{
    const e=workspaceFixture(),imp=e.place('imp',320,222),elf=e.place('elf',455,170);
    e.tick(900);
    assert.equal(imp.node.attrs['data-scene-step'],'paint-run');
    assert.equal(imp.node.style['--tab-paint'],'#538ce0');
    assert(e.props('funny-paint-drop').length);
    e.tick(6100);
    assert(elf.node.history.some(([key,val])=>key==='data-scene-step'&&val==='restored'));
    assert.equal(e.props('funny-tab-dab').length,0);
    assert.equal(imp.node.style['--tab-paint'],undefined);
    assert.equal(e.tab.children.length,0);assert.deepEqual(e.tab.attrs,{});
    assert.equal(e.visitors().length,2);
});
check('v2 only visible selected tabs host a peek, and the same visitor emerges at the far end',()=>{
    for(const kind of ['mouse','cat','blackcat','imp']) {
        const e=workspaceFixture({random:()=>.8}),v=e.place(kind,320,185);
        e.tick(550);assert.equal(v.node.attrs['data-scene-step'],'tab-peek',kind);
        e.tick(1400);assert(Math.abs(v.x-410)<8,kind);assert.equal(v.node.attrs['data-scene-step'],'emerge');
        e.document.emit('scroll');assert(!v.node.attrs['data-scene-step']);
    }
    const e=workspaceFixture({realWeather:true});e.window.funnyWeather.trigger('manual');
    const v=e.place('cat',320,220);e.tick(100);assert(!v.weatherAct);
});
check('v2 moving or replacing the selected tab releases its visitors and borrowed paint',()=>{
    for(const replace of [false,true]) {
        const e=workspaceFixture(),v=e.place('imp',320,222);
        e.tick(900);assert.equal(e.props('funny-tab-dab').length,1);
        if(replace)e.shell.content.querySelector=()=>null;
        else e.tab.rect={...e.tab.rect,left:380,right:510};
        e.tick(340);assert.equal(e.props('funny-tab-dab').length,0);
        assert(!v.weatherAct);assert(!v.node.style['--tab-paint']);
    }
});
check('v2 toolbar snow grows once and reacts only on the falling path',()=>{
    const e=workspaceFixture({realWeather:true,sky:{icon:'snow',temperature:-3}});
    e.Element.prototype.getContext=()=>({clearRect(){},beginPath(){},arc(){},fill(){},stroke(){}});
    e.window.funnyWeather.trigger('manual');
    const sky=e.props('weather-layer')[0];
    assert.equal(e.shell.menu.attrs['data-mood'],'cold');
    assert(sky.children.some(n=>n.className.includes('snow-shelf')));
    e.tick(17700,100);
    const man=e.place('snowman',785,433);
    e.tick(1920);assert(sky.children.some(n=>n.className.includes('snowball')));
    e.tick(1100);assert.equal(man.node.attrs['data-snow-grown'],'true');
    assert(!sky.children.some(n=>n.className.includes('snowball')));
    e.window.emit('blur');assert.equal(e.stage.children.length,0);assert(!e.shell.menu.attrs['data-mood']);
});
check('v2 a snow shelf makes cats shake, penguins slide and bystanders dodge',()=>{
    for(const [kind,pose] of [['cat','shake'],['penguin','slide'],['elf','scatter']]){
        const e=workspaceFixture(),v=e.place(kind,700,400);
        assert(!e.window.funnyEffects.landSnow(380,200,435,e.now()));
        assert(e.window.funnyEffects.landSnow(700,300,410,e.now()));
        assert.equal(v.node.attrs[kind==='cat'?'data-reaction':'data-weather-act'],pose);
    }
});
check('v2 a sidebar web briefly holds one fly and snaps when the menu withdraws',()=>{
    const e=workspaceFixture();
    e.block.rect={left:380,right:490,top:130,bottom:168,width:110,height:38};
    e.shell.content.querySelectorAll=()=>[e.block];
    const spider=e.place('spiders',397,125);
    e.tick(1600);assert.equal(e.props('funny-menu-web').length,1);
    const fly=e.place('fly',295,134);
    e.tick(250);assert.equal(fly.node.attrs['data-scene-step'],'snagged');
    e.collapse();assert.equal(e.props('funny-web-snap').length,1);
    assert(!fly.weatherAct);assert.equal(spider.node.attrs['data-reaction'],'swing');
    e.tick(1050);assert.equal(e.props('funny-menu-web').length,0);
});
check('v2 a firefly attracts cats and repels vampires only in dark mode',()=>{
    for(const dark of [false,true])for(const kind of ['cat','blackcat','vampire']){
        const e=workspaceFixture();if(dark)e.document.documentElement.classList.add('v2-dark');
        const v=e.place(kind,770,350);e.place('firefly',885,350);
        e.tick(50);assert.equal(!!(kind==='vampire'?v.weatherAct:v.pursuit),dark);
        if(dark&&kind==='vampire') assert(v.x<770);
    }
});
check('v2 mice share the sidebar hole and a free cat guards it without blocking the entrance',()=>{
    const e=workspaceFixture(),mouse=e.place('mouse',361,535);
    mouse.born-=5500;e.tick(2300);
    assert.equal(e.props('funny-menu-hole').length,1);
    assert(mouse.holeEscaped);
    const other=e.place('mouse',365,525);e.tick(1200);assert(other.holeEscaped);
    const cat=e.place('cat',420,532);e.tick(2800);
    assert.equal(cat.node.attrs['data-scene-step'],'tail-watch');assert(cat.node.style['--funny-tail-turn']);
    e.collapse();assert(!cat.node.style['--funny-tail-turn']);assert(!e.props('funny-menu-hole').length);
});
check('v2 strong panel drafts affect free actors and loose leaves without starting a scene',()=>{
    for (const [icon,speed,pose] of [['rain',24,'umbrella'],['wind',26,'flutter'],['rain',9,undefined]]){
        const e=workspaceFixture({realWeather:true,sky:{icon,wind:speed}});
        e.Element.prototype.getContext=()=>null;
        let gust;
        e.window.funnyWeather.trigger('manual');
        const layer=e.props('weather-layer')[0];
        layer.querySelectorAll=()=>[{animate:frames=>{gust=frames[1].translate;}}];
        const v=e.place('imp',820,365);
        e.tick(40);e.document.emit('pointermove',e.event());e.collapse();
        assert.equal(v.node.attrs['data-reaction'],pose);
        assert.equal(!!gust,speed>=20);assert(!e.window.funnyWeather.visible());
        if(gust)assert(gust.startsWith('-'));
        e.tick(2100);assert(!v.node.attrs['data-reaction']);
        assert.equal(e.visitors().length,1);
    }
});
check('v2 the icon responds to weather, wolf, a new record and pause without changing counts',()=>{
    for(const record of [0,5]){
        const e=workspaceFixture({realWeather:true,sky:{icon:'rain'},storage:new Map([['record',String(record)]])});
        e.Element.prototype.getContext=()=>null;
        e.window.funnyWeather.trigger('manual');
        const icon=e.shell.menu;
        assert.equal(icon.attrs['data-mood'],'rain');
        const wolf=e.place('wolf',730,454);e.tick(50);assert.equal(icon.attrs['data-mood'],'fear');
        const p=e.center(wolf.node);e.document.emit('pointermove',e.event({clientX:p.x,clientY:p.y}));e.tick(600);
        assert.equal(icon.attrs['data-mood'],record?'':'smile');
        e.tick(1800);assert(!icon.attrs['data-mood']);
        icon.children[1].children[1].emit('click');assert.equal(icon.attrs['data-mood'],'sleep');
        icon.children[1].children[2].emit('click');assert(!icon.attrs['data-mood']);
    }
});

/** Actual v2 anchor shapes, with deterministic positions and no changes to application controls. */
function landmarkFixture(weather='',temperature=14,value=.5) {
    const e=workspaceFixture({weather,random:()=>value},{forecast:{temperature,expires:Infinity}});
    const anchors=new Map();
    function anchor(selector,left,top,width=24,height=22,text='') {
        const node=new e.Element();
        node.isConnected=true;node.rect={left,top,width,height,right:left+width,bottom:top+height};node.textContent=text;
        if(!anchors.has(selector))anchors.set(selector,[]);
        anchors.get(selector).push(node);
        return node;
    }
    for(const root of [e.document,e.shell.content]){
        const original=root.querySelectorAll;
        root.querySelectorAll=selector=>anchors.get(selector)||original(selector);
    }
    if(weather)e.window.funnyWeather.visible=()=>true;
    const chrome=name=>e.document.body.children.filter(n=>n.className.includes(name));
    const refresh=()=>e.shell.app.emit('transitionend',{target:e.shell.side});
    return Object.assign(e,{anchor,chrome,refresh});
}
check('v2 landmarks: an enlarged fly startles a cat without redirecting search or changing hit boxes',()=>{
    const e=landmarkFixture(),icon=e.anchor('.v2-search-icon',342,15);
    const fly=e.place('fly',355,136),cat=e.place('cat',463,175);cat.chaseAfter=2500;
    e.tick(520);
    assert.equal(fly.node.attrs['data-scene-step'],'lens');
    assert(fly.y-fly.height >= e.shell.header.rect.bottom);
    assert.equal(cat.node.attrs['data-reaction'],'startled');
    assert(fly.node.children.some(n=>n.className==='funny-lens'));assert.equal(fly.width,58);
    assert.equal(icon.children.length,0);assert.deepEqual(icon.attrs,{});
    e.tick(1900);assert(!fly.node.children.some(n=>n.className==='funny-lens'));
    assert.equal(e.visitors().length,2);
});
check('v2 landmarks: an existing elf and firefly follow the stolen bookmark and return it',()=>{
    for(const friends of [true,false]){
        const e=landmarkFixture();
        const button=e.anchor('.v2-panel-toggle[aria-controls="v2-bookmark-panel"], .addBookmarkLink img',925,14);
        const imp=e.place('imp',924,156);let elf,light;
        if(friends){elf=e.place('elf',795,170);light=e.place('firefly',662,110);}
        e.tick(700);
        assert.equal(e.chrome('borrowed-star').length,1);assert.equal(imp.node.attrs['data-scene-step'],'star-thief');
        if(friends)assert.equal(light.node.attrs['data-weather-act'],'bookmark-star');
        e.tick(2300);
        if(friends)assert(elf.node.history.some(([k,v])=>k==='data-scene-step'&&v==='return-star'));
        else assert(e.props('burst-star').length);
        assert.equal(e.chrome('borrowed-star').length,0);
        assert.equal(e.visitors().length,friends?3:1);assert.deepEqual(button.attrs,{});
    }
});
check('v2 landmarks: the frog hops between numbers, the penguin glides only in snow',()=>{
    for(const [kind,weather] of [['frog','rain'],['penguin','snow'],['penguin','rain']]){
        const e=landmarkFixture(weather);
        const page=e.anchor('.pages a',300,235,30,26,'1');
        e.anchor('.pages a',340,235,30,26,'2');e.anchor('.pages a',380,235,30,26,'3');
        e.anchor('.pages a',420,235,30,26,'>');
        const v=e.place(kind,314,202);
        e.tick(240);
        if(kind==='penguin'&&weather==='rain'){assert.notEqual(v.node.attrs['data-weather-act'],'page-slide');continue;}
        assert.equal(v.node.attrs['data-scene-step'],kind==='frog'?'hop-pages':'glide-pages');
        if(kind==='frog')assert(v.y<v.weatherAct.y-15);
        e.tick(1000);assert(Math.abs(v.x-395)<16);
        assert(e.props(kind==='frog'?'page-ring':'page-frost').length>=2);
        assert.equal(page.textContent,'1');e.document.emit('scroll');assert(!e.props('funny-page-').length);
    }
});
check('v2 landmarks: switching the user menu theme reuses the same actors and original deadlines',()=>{
    for(const [dark,cast] of [[true,['bat','firefly','cat']],[false,['vampire','ghost','blackcat']]]){
        const e=landmarkFixture();
        if(!dark){e.document.documentElement.classList.add('v2-dark');e.refresh();}
        const actors=cast.map((kind,i)=>e.place(kind,315+245*i,220)),born=actors.map(v=>v.born);
        if(!dark)actors[0].perch={block:e.tab};
        e.shell.header.querySelector=selector=>selector.includes('v2-theme-toggle')?e.tab:null;
        e.shell.popup='.v2-dropdown.open';e.refresh();e.tick(650);assert(!e.visitors().length);
        e.document.documentElement.classList[dark?'add':'remove']('v2-dark');
        e.shell.popup=null;e.refresh();
        assert.deepEqual(e.visitors(),actors.map(v=>v.node));assert.deepEqual(actors.map(v=>v.born),born);
        if(!dark)assert(!actors[0].perch && actors[0].lightCloak);
        assert.deepEqual(actors.map(v=>v.node.attrs['data-light']),dark?['wake','shine','squint']:['cover','pale','squint']);
        e.tick(1500);assert(actors.every(v=>!v.lightCloak&&!v.node.attrs['data-light']));
    }
});
check('v2 landmarks: menus never resume a cast after blur, a long pause or no theme change',()=>{
    for(const reason of ['blur','wait','same']){
        const e=landmarkFixture();e.place('cat',362,450);
        e.shell.header.querySelector=()=>e.tab;e.shell.popup='.v2-dropdown.open';e.refresh();
        if(reason==='blur'){e.window.emit('blur');e.window.emit('focus');}
        if(reason==='wait')e.tick(10100,100);
        if(reason!=='same')e.document.documentElement.classList.add('v2-dark');
        e.shell.popup=null;e.refresh();assert(!e.visitors().length);
    }
});
check('v2 landmarks: cell arrows are decorative and a replaced button releases the pose',()=>{
    for(const kind of ['imp','ghost']){
        const e=landmarkFixture(),button=e.anchor('button.v2-cell-more',790,190);
        const v=e.place(kind,793,244);e.tick(550);
        assert.equal(v.node.attrs['data-scene-step'],'pull-arrows');
        button.isConnected=false;e.tick(400);assert(!v.weatherAct);assert.deepEqual(button.attrs,{});
    }
});
check('v2 landmarks: a hidden acorn falls on collapse, the mouse and squirrel race to it',()=>{
    const e=landmarkFixture(),icon=e.anchor('.v2-nav li > div > .arrow',18,196);
    const squirrel=e.place('squirrel',332,205);
    e.tick(1400);assert.equal(e.chrome('funny-stashed').length,1);assert.deepEqual(icon.attrs,{});
    const mouse=e.place('mouse',291,327);e.collapse();e.tick(40);
    assert.equal(mouse.node.attrs['data-weather-act'],'acorn-run');assert.equal(squirrel.node.attrs['data-weather-act'],'acorn-chase');
    assert(e.props('funny-acorn').length);e.tick(2450);assert.equal(mouse.node.attrs['data-weather-act'],'stolen-acorn');
    assert(!e.props('funny-acorn').length);e.window.emit('blur');assert(!e.chrome('funny-stashed').length);
});
check('v2 landmarks: row ice and species tracks require visible sub-zero weather and yield to scroll',()=>{
    for(const kind of ['penguin','wolf','polarbear'])for(const temp of [-3,0]){
        const e=landmarkFixture('clouds',temp);
        const row=e.anchor('table.listTable tbody > tr',275,251,600,29);
        const v=e.place(kind,322,222);e.tick(450);
        if(temp===0){assert(!e.props('funny-row-ice').length);continue;}
        const track=e.props('funny-row-ice')[0];assert.equal(track.attrs['data-track'],kind);
        e.tick(1200);assert(parseFloat(track.style['--track'])>0);
        assert.equal(v.node.attrs['data-scene-step'],kind==='wolf'?'lose-footing':'ice-'+kind);
        assert.deepEqual(row.attrs,{});e.document.emit('scroll');assert(!e.props('funny-row-ice').length);
    }
});
check('v2 landmarks: eyes under the avatar belong to a real ghost and scare a wolf only once',()=>{
    const e=landmarkFixture();e.anchor('.v2-user > .v2-dropdown-toggle',882,9,32,32);
    const ghost=e.place('ghost',885,131);e.tick(500);assert.equal(ghost.node.attrs['data-scene-step'],'avatar-peek');
    assert.equal(e.chrome('avatar-eyes').length,1);
    const wolf=e.place('wolf',730,120);e.tick(80);assert(wolf.knowsGhosts);
    const until=wolf.frightUntil;e.tick(400);assert.equal(wolf.frightUntil,until);assert.equal(e.visitors().length,2);
    e.document.emit('pointermove',e.event({clientX:ghost.x,clientY:ghost.y}));
    assert(!ghost.leaving);
    e.document.activeElement={tagName:'TEXTAREA'};e.document.emit('focusin');
    assert(!e.chrome('avatar-eyes').length);assert(!e.visitors().length);
});

// Short v2 plays use real cast members. Exercise both the approach and the release of every prop.
check('v2 plays: one spider lifts a passenger two or three rows and a broken thread drops it safely',()=>{
    for(const snap of [false,true]) {
        const e=landmarkFixture('',14,snap ? .1 : .5);
        for(let i=0;i<4;i++)e.anchor('td.rowtools-column .toolbar-btn',792,162+i*39,28,28);
        const spider=e.place('spiders',806,121),rider=e.place(snap?'mouse':'chick',806,293);
        e.tick(810);
        assert.equal(spider.weatherAct.kind,'silk-lift');assert(rider.y<260 && rider.y>191);
        assert(e.props('lift-line').length===1);
        e.tick(1450);assert(Math.abs(rider.y-(snap?293:176))<8);
        assert.equal(rider.node.attrs['data-scene-step'],snap?'tumble':'on-silk');
        e.tick(475);assert(!spider.weatherAct && !e.props('lift-line').length);assert.equal(e.visitors().length,2);
    }
});
check('v2 plays: a sort image guides the march, the gremlin bumps once and neutral sorting is ignored',()=>{
    for(const direction of ['down','up','none']){
        const e=landmarkFixture(),arrow=e.anchor('th .sortBtn',792,112,16,16);
        const src='icon_sort'+(direction==='none'?'':'_'+direction)+(direction==='up'?'_1224123456':'')+'.gif';
        arrow.setAttribute('src',src);
        const elf=e.place('elf',800,direction==='up'?344:170);
        const imp=e.place('imp',800,direction==='up'?170:344);
        e.tick(320);
        if(direction==='none'){assert(!elf.weatherAct && !imp.weatherAct);continue;}
        assert.equal(elf.node.attrs['data-scene-step'],'march-'+direction);
        assert.equal(imp.node.attrs['data-scene-step'],direction==='up'?'march-down':'march-up');
        e.tick(440);assert.equal(imp.node.attrs['data-scene-step'],'bumped');
        e.tick(800);assert(!elf.weatherAct && !imp.weatherAct);assert.equal(arrow.getAttribute('src'),src);
    }
});
check('v2 plays: the sidebar shadow requires darkness and a mouse, and vanishes on a light theme',()=>{
    for(const setup of ['light','dark','alone']){
        const e=landmarkFixture();
        if(setup!=='light'){e.document.documentElement.classList.add('v2-dark');e.refresh();}
        const light=e.place('firefly',408,172);
        if(setup!=='alone')e.place('mouse',303,172);
        const cat=e.place('cat',342,259);
        e.tick(850);assert.equal(e.chrome('giant-mouse').length,setup==='dark'?1:0);
        if(setup!=='dark') continue;
        assert.equal(cat.node.attrs['data-scene-step'],'shadow-fright');
        e.document.documentElement.classList.remove('v2-dark');e.refresh();e.tick(50);
        assert(!e.chrome('giant-mouse').length && !light.weatherAct);
    }
});
check('v2 plays: in the absence of a suitable play the cat still chases the mouse immediately',()=>{
    const e=landmarkFixture(),cat=e.place('cat',718,169),mouse=e.place('mouse',858,185);
    e.tick(30);
    assert.equal(cat.pursuit.other,mouse);
    assert(!cat.landmarkDone && !mouse.landmarkDone);
});
check('v2 plays: a snowy bridge supports the squirrel and releases both actors when either card moves',()=>{
    const e=landmarkFixture('snow clouds',-3);
    e.anchor('.portal > .legend',346,222,225,38);
    const right=e.anchor('.portal > .legend',602,222,231,38);
    const spider=e.place('spiders',522,208),squirrel=e.place('squirrel',471,202);
    e.tick(2000);assert.equal(squirrel.node.attrs['data-scene-step'],'tightrope');
    assert(squirrel.x>550 && squirrel.y>203);
    assert.equal(e.props('funny-bridge')[0].firstChild.firstChild.attrs.class,'snowy');
    assert(squirrel.node.style['--funny-tail-turn']);
    right.rect={...right.rect,top:257};e.tick(360);
    assert(!spider.weatherAct && !squirrel.weatherAct && !e.props('funny-bridge').length);
    assert(!squirrel.node.style['--funny-tail-turn']);
});
check('v2 plays: the empty bookmarks panel hosts a nest with an acorn or a stolen twig',()=>{
    for(const kind of ['imp','squirrel']){
        const e=landmarkFixture();
        e.shell.panel.className='v2-side-panel v2-bookmark-panel';
        e.shell.app.classList.add('v2-panel-open');e.refresh();
        const hint=e.anchor('.v2-panel-open .v2-bookmark-panel .v2-bookmarks-empty',656,98,288,36);
        const bird=e.place('robin',593,161),guest=e.place(kind,512,234);
        e.tick(3010);assert.equal(e.chrome('funny-nest')[0].children.length,3);
        e.tick(1160);assert.equal(guest.node.attrs['data-scene-step'],kind==='imp'?'nest-thief':'nest-acorn');
        if(kind==='imp')assert(guest.node.children.some(c=>c.className==='funny-stolen-twig'));
        else assert.equal(e.chrome('funny-nest')[0].children.length,4);
        hint.isConnected=false;e.tick(450);assert(!bird.weatherAct && !guest.weatherAct && !e.chrome('funny-nest').length);
    }
});
check('v2 plays: one Aida glint lands on each eligible species without touching the button',()=>{
    for(const [kind,pose] of [['ghost','fade'],['imp','hair'],['firefly','bright'],['snowman','thaw']]){
        const e=landmarkFixture(),button=e.anchor('a.v2-aida-toggle',749,9,83,36);
        const v=e.place(kind,817,159);e.tick(300);
        assert.equal(e.chrome('aida-glint').length,1);assert(!v.node.attrs['data-scene-step']);
        e.tick(1600);assert.equal(v.node.attrs['data-scene-step'],'spark-'+pose);
        assert.equal(e.props('melt-pool').length,kind==='snowman'?1:0);
        assert.deepEqual(button.attrs,{});assert.equal(e.visitors().length,1);
        e.window.emit('blur');assert(!e.chrome('aida-glint').length && !e.props('melt-pool').length);
    }
});
check('v2 plays: a running gutter attracts a frog but sends a cat around the spray',()=>{
    for(const kind of ['cat','frog']){
        const e=landmarkFixture('rain clouds');
        let running=true;
        e.window.funnyWeather.gutterNear=()=>({x:784,y:270,valid:()=>running});
        const v=e.place(kind,kind==='cat'?699:784,250);
        e.tick(860);
        assert.equal(v.node.attrs['data-scene-step'],kind==='cat'?'skip-water':'shower');
        if(kind==='cat')assert(v.y>305);else assert.equal(e.props('page-ring').length,1);
        running=false;e.tick(50);assert(!v.weatherAct);
    }
});
check('v2 plays: the mouse lifts a corner, the ghost peeks and the cat flattens only the overlay',()=>{
    const e=landmarkFixture(),card=e.anchor('.portal > .legend, .singleView, .document',528,186,320,240);
    const mouse=e.place('mouse',798,214),ghost=e.place('ghost',720,174),cat=e.place('cat',694,271);
    e.tick(1500);assert.equal(ghost.node.attrs['data-scene-step'],'paper-peek');assert(e.props('paper-fold').length);
    e.tick(1300);assert.equal(cat.node.attrs['data-scene-step'],'paper-paw');
    assert(e.props('paper-fold')[0].className.includes('funny-flatten'));
    e.tick(950);assert(!mouse.weatherAct && !e.props('paper-fold').length);
    assert.deepEqual(card.attrs,{});assert.equal(card.children.length,0);assert.equal(e.visitors().length,3);
});
check('v2 plays: no props when the route crosses the pointer or a user is editing',()=>{
    const e=landmarkFixture();
    e.anchor('a.v2-aida-toggle',481,384,42,37);
    const v=e.place('snowman',322,198);
    e.tick(2000);assert(!v.weatherAct && !e.chrome('aida-glint').length);
    e.document.activeElement={tagName:'TEXTAREA'};e.document.emit('focusin');
    e.tick(61000,1000);assert(!e.visitors().length && !e.chrome('aida-glint').length);
});
check('v2 plays: actual accumulated rain activates the portal stream, frost replaces it and blur removes it',()=>{
    for(const temperature of [8,-2]){
        const e=workspaceFixture({realWeather:true,sky:{icon:'rain',temperature,wind:0}});
        e.Element.prototype.getContext=()=>({clearRect(){},beginPath(){},moveTo(){},lineTo(){},stroke(){}});
        const card=new e.Element(),heading=new e.Element();card.appendChild(heading);heading.isConnected=true;
        card.rect={left:460,top:192,right:760,bottom:342,width:300,height:150};
        heading.rect={...card.rect,bottom:226,height:34};
        e.shell.content.querySelectorAll=s=>s.includes('.portal > .legend')?[heading]:[];
        const api=e.window.funnyWeather;
        api.trigger('manual');e.tick(6500,50);
        assert(!api.gutterNear(757,351,25));
        e.tick(15200,50);
        const bank=e.props('weather-layer')[0].children.find(n=>n.className==='funny-weather-bank');
        const stream=api.gutterNear(757,351,25);
        assert(bank.children.some(c=>c.className===(temperature<0?'funny-weather-frozen-gutter':'funny-weather-gutter')));
        if(temperature<0)assert(!stream);
        else{
            assert(stream && stream.valid());
            heading.isConnected=false;assert(!stream.valid());
        }
        e.window.emit('blur');assert(!api.gutterNear(757,351,25));assert(!e.props('weather-layer').length);
    }
});
