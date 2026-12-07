import test from 'node:test';
import assert from 'node:assert/strict';
import { LatestRequest } from '../../resources/js/maps/location-search.js';
import { routeCoordinates, createRouteRenderer } from '../../resources/js/maps/route-renderer.js';
import { initializeDiscovery, markerPlacesWithSelection } from '../../resources/js/maps/discovery.js';
import { createMarkerLayer } from '../../resources/js/maps/markers.js';

test('numbered route markers retain map bounds while search markers are replaced', () => {
    const originalDocument = globalThis.document;
    globalThis.document = { createElement: () => ({ append() {}, addEventListener() {}, classList: { toggle() {} } }) };
    const layers = [];
    const bounds = { isValid: () => true, extend() {} };
    const group = () => ({ clearLayers() { layers.length = 0; }, addLayer(layer) { layers.push(layer); }, addTo() { return this; }, getBounds: () => bounds });
    const L = { markerClusterGroup: group, featureGroup: group, divIcon: (value) => value,
        marker: (_point, options) => ({ options, bindTooltip() { return this; }, bindPopup() { return this; }, on() {}, getElement() { return null; } }) };
    const map = { addLayer() {}, removeLayer() {} };
    const markers = createMarkerLayer(L, map, () => {});
    markers.replace([{ id: 1, name: 'A', latitude: 27.7, longitude: 85.3 }]);
    markers.setRoutePoints([{ id: 'attraction:1', name: 'A', latitude: 27.7, longitude: 85.3 }]);
    assert.equal(markers.bounds().isValid(), true);
    assert.match(layers.at(-1).options.icon.html, />1</);
    markers.setRoutePoints([{ id: 'attraction:2', name: 'Day two place', latitude: 27.71, longitude: 85.31 }], '#b54756');
    assert.match(layers.at(-1).options.icon.html, />1</);
    assert.match(layers.at(-1).options.icon.html, /background:#b54756/);
    markers.destroy();
    if (originalDocument === undefined) delete globalThis.document;
    else globalThis.document = originalDocument;
});

test('a late response cannot overwrite the latest local search and destroy aborts pending work', async () => {
    const pending = [];
    const request = new LatestRequest((url, options) => new Promise((resolve) => pending.push({ url, options, resolve })));
    const first = request.get('/first'); const second = request.get('/second');
    assert.equal(pending[0].options.signal.aborted, true);
    pending[1].resolve({ ok: true, json: async () => ({ data: ['new'] }) });
    assert.deepEqual(await second, { data: ['new'] });
    pending[0].resolve({ ok: true, json: async () => ({ data: ['old'] }) });
    assert.equal(await first, null);
    const third = request.get('/third'); request.destroy();
    assert.equal(pending[2].options.signal.aborted, true);
    pending[2].resolve({ ok: true, json: async () => ({ data: ['removed'] }) });
    assert.equal(await third, null);
});

test('failed provider responses preserve their human-readable message', async () => {
    const request = new LatestRequest(async () => ({ ok: false, status: 503, json: async () => ({ message: 'No supported road route.' }) }));
    await assert.rejects(request.get('/route'), /No supported road route/);
});

test('GeoJSON coordinate conversion preserves direction and rejects malformed geometry', () => {
    assert.deepEqual(routeCoordinates({ type: 'LineString', coordinates: [[85.3, 27.7], [85.4, 27.8]] }), [[27.7, 85.3], [27.8, 85.4]]);
    for (const geometry of [null, { type: 'Point', coordinates: [85, 27] }, { type: 'LineString', coordinates: [[200, 27], [85, 27]] }, { type: 'LineString', coordinates: [[85, NaN], [85, 27]] }]) assert.throws(() => routeCoordinates(geometry));
});

test('replacing and clearing route layers removes stale geometry and fits the supported route', () => {
    const removed = []; const fitted = []; const created = [];
    const map = { removeLayer: (layer) => removed.push(layer), fitBounds: (bounds) => fitted.push(bounds) };
    const L = { polyline: (points) => { const line = { points, addTo: () => line, getBounds: () => points }; created.push(line); return line; } };
    const renderer = createRouteRenderer(L, map);
    const geometry = { type: 'LineString', coordinates: [[85.3, 27.7], [85.4, 27.8]] };
    renderer.show(geometry); renderer.show(geometry); renderer.clear(); renderer.clear();
    assert.deepEqual(removed, created); assert.equal(fitted.length, 2);
});

test('connected route renderer draws one road line for every attraction leg', () => {
    const removed = []; const fitted = []; const created = [];
    const map = { removeLayer: (layer) => removed.push(layer), fitBounds: (bounds) => fitted.push(bounds) };
    const L = {
        polyline: (points) => { const line = { points, addTo: () => line, getBounds: () => points }; created.push(line); return line; },
        featureGroup: (layers) => ({ getBounds: () => layers.flatMap((layer) => layer.points) }),
    };
    const renderer = createRouteRenderer(L, map);
    const segment = (from, to) => ({ geometry: { type: 'LineString', coordinates: [[from[1], from[0]], [to[1], to[0]]] } });
    renderer.showSegments([segment([27.7, 85.3], [27.71, 85.31]), segment([27.71, 85.31], [27.72, 85.32])], [
        { latitude: 27.7, longitude: 85.3 }, { latitude: 27.71, longitude: 85.31 }, { latitude: 27.72, longitude: 85.32 },
    ]);
    assert.equal(created.length, 2);
    assert.equal(fitted.length, 1);
    renderer.clear();
    assert.equal(removed.length, 2);
});

test('a selected place stays in a truncated marker set without exceeding the marker budget', () => {
    const rows = Array.from({length:250},(_,id)=>({id,latitude:27.7,longitude:85.3}));
    const selected = {id:999,latitude:27.71,longitude:85.31};
    const markers = markerPlacesWithSelection(rows,selected,250);
    assert.equal(markers.length,250);
    assert.equal(markers.at(-1),selected);
    assert.equal(markers.filter((place)=>place.id===999).length,1);
    assert.deepEqual(markerPlacesWithSelection(rows,null,250),rows);
    assert.deepEqual(markerPlacesWithSelection(rows,rows[0],250),rows);
});

test('map movement makes no requests while explicit catalog and nearby searches remain available', async () => {
    class ElementDouble {
        constructor() { this.listeners=new Map(); this.children=[]; this.dataset={}; this.classList={toggle(){}}; this.textContent=''; }
        addEventListener(name,callback) { this.listeners.set(name,callback); }
        append(...children) { this.children.push(...children); }
        replaceChildren(...children) { this.children=children; }
        querySelectorAll() { return []; }
        querySelector() { return null; }
        setAttribute() {}
    }
    const original = Object.fromEntries(['fetch','FormData','document','window','history','setTimeout','clearTimeout'].map((key)=>[key,globalThis[key]]));
    const timers=new Map(); let timerId=0;
    const requests=[];
    let discovery;
    try {
        globalThis.setTimeout=(callback)=>{ timers.set(++timerId,callback); return timerId; };
        globalThis.clearTimeout=(id)=>timers.delete(id);
        globalThis.fetch=(url,options)=>new Promise((resolve)=>requests.push({url:String(url),options,resolve}));
        globalThis.FormData=class { constructor(form){ this.form=form; } [Symbol.iterator](){return Object.entries(this.form.fields)[Symbol.iterator]();} };
        globalThis.document={createElement:()=>new ElementDouble()};
        globalThis.window={location:{origin:'https://planner.test'}};
        globalThis.history={replaceState(){}};
        const selectors=new Map();
        for (const selector of ['[data-place-search]','[data-place-list]','[data-place-pagination]','[data-search-status]','[data-selected-detail]','[data-suggestions]','[data-search-nearby]']) selectors.set(selector,new ElementDouble());
        const search=selectors.get('[data-place-search]'); search.fields={q:'museum',destination_id:'',category_id:''}; search.elements={q:new ElementDouble()}; search.elements.q.value='museum'; search.action='https://planner.test/explore';
        selectors.set('[data-nearby-radius]',{value:'5000'});
        const root=new ElementDouble(); root.querySelector=(selector)=>selectors.get(selector)||null;
        const mapListeners=new Map();
        let shownPlaces=[];
        const manager={config:{places:[],searchUrl:'https://planner.test/api/places/search',nearbyUrl:'https://planner.test/api/places/nearby',boundsUrl:'https://planner.test/api/places/bounds'}, markers:{select(){}},setPlaces(places){ shownPlaces=places; },fit(){},map:{on:(name,callback)=>mapListeners.set(name,callback),off(){},getCenter:()=>({lat:27.7,lng:85.3}),getBounds:()=>({getSouth:()=>27.6,getNorth:()=>27.8,getWest:()=>85.2,getEast:()=>85.4})}};
        discovery=initializeDiscovery(root,manager);
        for (const action of ['search','nearby']) {
            mapListeners.get('moveend')();
            assert.equal(timers.size,0, 'panning cannot trigger an unsolicited viewport request');
            if (action==='search') search.listeners.get('submit')({preventDefault(){}});
            else selectors.get('[data-search-nearby]').listeners.get('click')();
            assert.equal(timers.size,0,'explicit action must discard older pending map work before its response');
            const pending=requests.at(-1);
            assert.match(pending.url,action==='search'?/places\/search/:/places\/nearby/);
            const results=action==='search'?[{id:1,record_type:'attraction',name:'Museum',latitude:27.7,longitude:85.3,url:'/places/1'}]:[];
            pending.resolve({ok:true,json:async()=>({data:results,meta:{total:results.length,current_page:1,last_page:1},truncated:false})});
            await new Promise((resolve)=>original.setTimeout(resolve,0));
            if(action==='search') {
                assert.equal(selectors.get('[data-place-list]').children.length,1);
                assert.equal(shownPlaces[0].name,'Museum');
                const resultCard=selectors.get('[data-place-list]').children[0];
                const nameButton=resultCard.children[1].children.find((child)=>child.children?.some((nested)=>nested.dataset?.selectPlace==='attraction:1')).children[0];
                assert.equal(nameButton.dataset.selectPlace,'attraction:1');
                let prevented=false;
                root.listeners.get('click')({preventDefault(){prevented=true;},target:{closest(selector){return selector==='[data-place-card] h2 a'?{closest:()=>({dataset:{placeCard:'attraction:1'}})}:null;}}});
                assert.equal(prevented,true);
                assert.equal(selectors.get('[data-selected-detail]').children[1].textContent,'Museum');
            }
            // Ignore the fit suppression period when arranging the next independent action.
            if(action==='search') await new Promise((resolve)=>original.setTimeout(resolve,1005));
        }
        assert.equal(requests.length,2);
    } finally {
        discovery?.destroy();
        for(const [key,value] of Object.entries(original)) { if(value===undefined) delete globalThis[key]; else globalThis[key]=value; }
    }
});
