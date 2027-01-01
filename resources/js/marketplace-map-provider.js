import L from 'leaflet';
import {MarkerClusterGroup} from 'leaflet.markercluster';

const center = [34.85, -82.36];
const coords = ([lat, lng]) => ({lat, lng});
const position = p => [p.lat(), p.lng()];
const directoryPin = canvas => canvas.closest('[data-directory]')?.querySelector('[data-directory-pin]')?.content.firstElementChild.cloneNode(true);
const reduced = () => matchMedia('(prefers-reduced-motion: reduce)').matches;

function fallback(canvas, status, cluster) {
    const directory = canvas.matches('[data-directory] [data-canvas]');
    const map = L.map(canvas, {scrollWheelZoom:false, zoomSnap:directory ? 0.25 : 1,
        zoomControl:!canvas.hasAttribute('data-event-canvas'), minZoom:3, maxZoom:19,
        maxBounds:[[-85,-180],[85,180]], maxBoundsViscosity:1}).setView(center, 9);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom:19, referrerPolicy:'origin',
        attribution:'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map).on('tileerror', () => {
        if (status) status.textContent = canvas.hasAttribute('data-venue-map')
            ? 'Map unavailable. You can enter the address and coordinates directly.'
            : 'Some map tiles could not load. Event addresses are available in the list.';
    });
    const pointed = canvas.matches('html[data-basket-preview] [data-market-map], html[data-basket-preview] [data-event-canvas]');
    const locations = cluster ? new MarkerClusterGroup({
        maxClusterRadius:pointed ? 46 : 90, showCoverageOnHover:false, animate:false,
        iconCreateFunction: group => L.divIcon({className:'market-pin market-cluster',
            html:pointed ? String(group.getChildCount()) : group.getChildCount() + ' locations',
            iconSize:pointed ? [44,44] : [88,40], iconAnchor:pointed ? [22,22] : [44,20]}),
    }).addTo(map) : L.layerGroup().addTo(map);
    const stops = L.layerGroup().addTo(map);
    let highlighted, highlightedIcon;
    function refreshHighlight() {
        const icon = highlighted && locations.getVisibleParent(highlighted)?.getElement();
        if (icon === highlightedIcon) return;
        highlightedIcon?.classList.remove('market-pin-active');
        icon?.classList.add('market-pin-active');
        highlightedIcon = icon;
    }
    if (pointed && cluster) map.on('zoomend moveend', refreshHighlight);
    const icon = (label, stop=false) => {
        if (directory && !stop) return L.divIcon({className:'market-pin directory-point', html:directoryPin(canvas),
            iconSize:[36,38],iconAnchor:[18,33],popupAnchor:[0,-29]});
        if (pointed && !stop) return L.divIcon({className:'market-pin', html:'', iconSize:[44,44], iconAnchor:[22,43],popupAnchor:[0,-40]});
        const width = stop ? 36 : label.length > 9 ? 122 : 74;
        const text = document.createElement('span');
        text.textContent = label;
        return L.divIcon({className:stop ? 'market-stop-pin' : 'market-pin',
            html:text, iconSize:[width,stop?36:32], iconAnchor:[width/2,stop?18:32]});
    };
    return {
        canvas,
        clearPins() {
            map.closePopup();
            locations.clearLayers();
            highlighted = highlightedIcon = null;
        },
        step: delta => map.setZoom(map.getZoom()+delta, {animate:false}),
        zoom: () => map.getZoom(),
        onZoom: callback => map.on('zoomend',callback),
        fit(points,maxZoom=19) {
            map.closePopup();
            map.fitBounds(L.latLngBounds(points), {paddingTopLeft:directory ? [12,50] : [36,cluster ? 90 : 36],paddingBottomRight:directory ? [12,12] : [36,36],maxZoom,animate:false});
        },
        resize: () => map.invalidateSize(),
        bounds() {
            const bounds = map.getBounds();
            return [bounds.getSouth(),bounds.getNorth(),bounds.getWest(),bounds.getEast()];
        },
        pin(point,title,label,popup,select) {
            const marker = L.marker(point,{title,alt:title,icon:icon(label)}).addTo(locations);
            if (directory) marker.getElement()?.setAttribute('aria-label', title);
            if (popup) marker.bindPopup(popup,{maxHeight:280});
            marker.on('click',select);
            const reveal = () => {
                map.panTo(point,{animate:!reduced()});
                marker.openPopup();
                marker.getElement()?.focus({preventScroll:true});
            };
            return {
                highlight(active) {
                    if (pointed && cluster) {
                        highlighted = active ? marker : null;
                        refreshHighlight();
                    } else {
                        (cluster ? locations.getVisibleParent(marker) : marker)?.getElement()?.classList.toggle('market-pin-active',active);
                    }
                },
                open: () => cluster ? locations.zoomToShowLayer(marker,reveal) : reveal(),
            };
        },
        clearStops: () => stops.clearLayers(),
        stop(point,title,label,popup) {
            L.marker(point,{title,alt:title,zIndexOffset:1200,icon:icon(label,true)})
                .bindPopup(popup,{maxHeight:240}).addTo(stops);
        },
        edit(update) {
            let marker;
            map.on('click',e => update([e.latlng.lat,e.latlng.lng]));
            return point => {
                marker?.remove();
                if (!point) return;
                marker = L.marker(point,{draggable:true,title:'Market entrance',
                    icon:icon('Entrance')}).addTo(map);
                marker.on('dragend',() => {
                    const p = marker.getLatLng();
                    update([p.lat,p.lng]);
                });
                map.setView(point,16,{animate:false});
            };
        },
    };
}

let loader;
function loadMaps(key) {
    if (loader) return loader;
    loader = new Promise((resolve,reject) => {
        const script = document.createElement('script');
        const timeout = setTimeout(reject,8000);
        window.marketDirectoryReady = () => { clearTimeout(timeout); resolve(window.google.maps); };
        script.onerror = () => { clearTimeout(timeout); reject(); };
        script.referrerPolicy = 'origin';
        script.async = true;
        script.src = 'https://maps.googleapis.com/maps/api/js?' + new URLSearchParams({
            key, v:'quarterly', loading:'async', auth_referrer_policy:'origin', libraries:'geocoding', callback:'marketDirectoryReady',
        });
        document.head.append(script);
    });
    return loader;
}

// Address lookup and autocomplete do not require constructing a billable map.
function googleSearch(getMaps) {
    return {
        async places() {
            const maps = await getMaps();
            const {PlaceAutocompleteElement} = await maps.importLibrary('places');
            return new PlaceAutocompleteElement({includedRegionCodes:['us']});
        },
        async geocode(address) {
            const maps = await getMaps();
            const {results} = await new maps.Geocoder().geocode({address,region:'US'});
            const result = results[0];
            if (!result) throw new Error();
            return {point:position(result.geometry.location),address:result.formatted_address};
        },
    };
}

async function googleMap(canvas, maps, mapId, cluster) {
    const directory = canvas.matches('[data-directory] [data-canvas]');
    const pointed = canvas.matches('html[data-basket-preview] [data-market-map], html[data-basket-preview] [data-event-canvas]');
    const map = new maps.Map(canvas, {center:coords(center),zoom:9,minZoom:3,maxZoom:19,
        ...(canvas.hasAttribute('data-event-canvas') ? {zoomControl:false, cameraControl:false} : {}),
        gestureHandling:'cooperative',streetViewControl:false,mapTypeControl:false,fullscreenControl:false,
        ...(mapId ? {mapId} : {})});
    // A loaded script does not establish authorization to render the map.
    await new Promise((resolve,reject) => {
        const timeout = setTimeout(reject,6000);
        window.gm_authFailure = () => { clearTimeout(timeout); reject(); };
        maps.event.addListenerOnce(map,'tilesloaded',() => {clearTimeout(timeout);resolve();});
    });
    // Custom map IDs support the accessible draggable advanced marker.
    const AdvancedMarker = mapId && canvas.hasAttribute('data-venue-map')
        ? (await maps.importLibrary('marker')).AdvancedMarkerElement : null;
    const info = new maps.InfoWindow({maxWidth:285});
    const pins = [], stops = [];
    function fit(points,maxZoom=19) {
        info.close();
        if (points.length === 1) {
            map.setCenter(coords(points[0]));
            map.setZoom(maxZoom);
            return;
        }
        const bounds = new maps.LatLngBounds();
        points.forEach(p => bounds.extend(coords(p)));
        maps.event.addListenerOnce(map,'idle',() => {
            if (map.getZoom() > maxZoom) map.setZoom(maxZoom);
        });
        map.fitBounds(bounds,canvas.matches('[data-directory] [data-canvas]')
            ? {left:12,right:12,top:50,bottom:12} : {left:36,right:36,top:cluster?90:36,bottom:36});
    }
    function show(item) {
        item.select?.();
        if (!item.popup) return;
        info.setPosition(coords(item.point));
        info.setContent(item.popup);
        info.open({map,shouldFocus:true});
    }
    // Native buttons give each market and each cluster its own keyboard target.
    const layer = new class extends maps.OverlayView {
        onAdd() {
            this.node = document.createElement('div');
            this.getPanes().overlayMouseTarget.append(this.node);
        }
        draw() {
            if (!this.node || !this.getProjection()) return;
            const focus = document.activeElement?.dataset?.marketPin;
            const groups = [];
            const nearby = new Map();
            const width = pointed ? 46 : 85, height = pointed ? 46 : 50;
            const canCluster = cluster && map.getZoom() < 19;
            for (const item of [...pins,...stops]) {
                const pixel = this.getProjection().fromLatLngToDivPixel(new maps.LatLng(...item.point));
                if (!pixel) continue;
                if (!canCluster || item.stop) {
                    groups.push({pixel,items:[item]});
                    continue;
                }
                // Pins across a cell boundary can still cover one another's tap targets.
                const x = Math.floor(pixel.x / width), y = Math.floor(pixel.y / height);
                let group;
                for (let i = x-1; i <= x+1 && !group; i++) {
                    for (let j = y-1; j <= y+1 && !group; j++) {
                        const anchor = nearby.get(i+':'+j);
                        if (anchor && Math.abs(anchor.pixel.x-pixel.x) < width
                            && Math.abs(anchor.pixel.y-pixel.y) < height) group = anchor;
                    }
                }
                if (!group) {
                    group = {pixel,items:[]};
                    nearby.set(x+':'+y,group);
                    groups.push(group);
                }
                group.items.push(item);
            }
            this.node.replaceChildren();
            for (const {pixel,items} of groups) {
                const first = items[0], multi = items.length > 1;
                const button = document.createElement('button');
                button.type = 'button';
                button.dataset.marketPin = first.id;
                button.className = 'google-market-pin ' + (first.stop ? 'market-stop-pin' : multi ? 'market-pin market-cluster' : 'market-pin');
                if (items.some(item => item.highlighted)) button.classList.add('market-pin-active');
                button.style.left = pixel.x+'px';
                button.style.top = pixel.y+'px';
                if (directory) {
                    button.classList.add('directory-point');
                    button.append(directoryPin(canvas));
                    button.title = first.title;
                } else {
                    button.textContent = pointed && !first.stop ? (multi ? String(items.length) : '') : multi ? items.length+' locations' : first.label;
                }
                button.setAttribute('aria-label',multi ? 'Zoom into '+items.length+' market locations' : first.title);
                button.addEventListener('click',() => {
                    if (!multi) return show(first);
                    map.setCenter(coords(first.point));
                    map.setZoom(Math.min(19,map.getZoom()+2));
                });
                for (const item of items) item.button = button;
                maps.OverlayView.preventMapHitsAndGesturesFrom(button);
                this.node.append(button);
                if (focus === button.dataset.marketPin) button.focus({preventScroll:true});
            }
        }
        onRemove() { this.node?.remove(); }
    };
    layer.setMap(map);
    let redraw = 0;
    return {
        canvas,fit,
        zoom: () => map.getZoom(),
        onZoom: callback => map.addListener('zoom_changed', callback),
        clearPins() {
            info.close();
            pins.length = 0;
            layer.draw();
        },
        step: delta => map.setZoom(Math.max(3, Math.min(19, map.getZoom()+delta))),
        ...googleSearch(() => maps),
        resize: () => maps.event.trigger(map,'resize'),
        bounds() {
            const area = map.getBounds();
            if (!area) return null;
            const sw = area.getSouthWest(), ne = area.getNorthEast();
            return [sw.lat(),ne.lat(),sw.lng(),ne.lng()];
        },
        pin(point,title,label,popup,select) {
            const item = {point,title,label,popup,select,id:'date'+pins.length};
            pins.push(item);
            if (!directory) layer.draw();
            else if (!redraw) redraw = requestAnimationFrame(() => {redraw = 0; layer.draw();});
            return {
                open() { map.setCenter(coords(point));map.setZoom(Math.max(14,map.getZoom()));show(item); },
                highlight(active) {
                    item.highlighted = active;
                    item.button?.classList.toggle('market-pin-active', active);
                },
            };
        },
        clearStops() { stops.length=0;layer.draw(); },
        stop(point,title,label,popup) {
            stops.push({point,title,label,popup,stop:true,id:'stop'+stops.length});
            layer.draw();
        },
        edit(update) {
            let marker;
            map.addListener('click',e => { if (e.latLng) update(position(e.latLng)); });
            return point => {
                if (!point) {
                    if (marker && AdvancedMarker) marker.map = null;
                    else marker?.setMap(null);
                    marker = null;
                    return;
                }
                if (!marker) {
                    const options = {map,title:'Market entrance',position:coords(point)};
                    marker = AdvancedMarker ? new AdvancedMarker({...options,gmpDraggable:true})
                        : new maps.Marker({...options,draggable:true});
                    marker.addListener('dragend',e => update(position(e.latLng)));
                }
                if (AdvancedMarker) marker.position = coords(point);
                else marker.setPosition(coords(point));
                map.setCenter(coords(point));
                map.setZoom(Math.max(16,map.getZoom()));
            };
        },
    };
}

// A visitor can return to List while Google is loading. Never construct a
// directory map below the viewport or while it has no rendered dimensions.
function waitForDirectory(canvas) {
    if (!('IntersectionObserver' in window)) return;
    return new Promise(resolve => {
        const observer = new IntersectionObserver(entries => {
            if (!entries.some(entry => entry.isIntersecting)) return;
            observer.disconnect();
            resolve();
        });
        observer.observe(canvas);
    });
}

export async function createMarketMap(root, canvas, status=null, cluster=false) {
    canvas.tabIndex = 0;
    if (root.dataset.googleMaps) {
        try {
            const maps = await loadMaps(root.dataset.googleMaps);
            if (cluster || root.hasAttribute('data-directory')) await waitForDirectory(canvas);
            const provider = await googleMap(canvas,maps,root.dataset.mapId,cluster);
            canvas.dataset.provider = 'google';
            return provider;
        } catch {
            // A failed third-party instance may keep manipulating its own node.
            const next = canvas.cloneNode(false);
            next.removeAttribute('style');
            canvas.replaceWith(next);
            canvas = next;
        }
    }
    canvas.dataset.provider = 'osm';
    return fallback(canvas,status,cluster);
}

export function searchArea(bounds, distance=null, preserveQuery=false) {
    const url = new URL(location.href);
    for (const key of ['page','market','area','near','distance']) url.searchParams.delete(key);
    if (distance) {
        if (!preserveQuery) url.searchParams.delete('q');
        url.searchParams.set('near','1');
        const day = document.querySelector('#market-day')?.value;
        if (day) url.searchParams.set('day',day);
        else url.searchParams.delete('day');
    }
    if (bounds[2] >= bounds[3]) { bounds[2]=-180;bounds[3]=180; }
    ['south','north','west','east'].forEach((key,i) => {
        const limit = i<2?90:180;
        url.searchParams.set(key,Math.min(limit,Math.max(-limit,bounds[i])).toFixed(6));
    });
    if (distance) url.searchParams.set('distance',String(distance));
    location.assign(url.href);
}

function onLocate(button, status, success) {
    if (!navigator.geolocation) return;
    button.hidden = false;
    button.addEventListener('click',() => {
        status.textContent = 'Finding your location…';
        navigator.geolocation.getCurrentPosition(p => success([p.coords.latitude,p.coords.longitude]),
            () => {status.textContent = 'Location unavailable. Search by town or choose a spot on the map.';},
            {timeout:8000,maximumAge:60000});
    });
}

// Keep regular search and manual venue text local. Only a separate, explicitly
// opened Places field requests predictions, and only a selection fetches details.
function placePicker(root,map,status,onSelect,revision = () => 0) {
    const start = root.querySelector('[data-start-places]');
    const panel = root.querySelector('[data-place-search]');
    if (!start || !panel || !map.places || !root.hasAttribute('data-places-enabled')) return;
    const geocode = root.querySelector('[data-near-place]');
    const fallback = () => {
        panel.hidden = true;
        panel.replaceChildren();
        start.hidden = true;
        if (geocode) geocode.hidden = false;
        status.textContent = 'Suggestions unavailable. Enter an address manually.';
    };
    if (geocode) geocode.hidden = true;
    start.hidden = false;
    start.setAttribute('aria-expanded','false');
    let selection = 0;
    function close() {
        selection++;
        panel.hidden = true;
        start.setAttribute('aria-expanded','false');
        start.textContent = 'Find a place';
    }
    start.addEventListener('click',async () => {
        if (!panel.hidden) { close(); return; }
        panel.hidden = false;
        start.setAttribute('aria-expanded','true');
        start.textContent = 'Close search';
        status.textContent = '';
        if (!panel.firstElementChild) {
            start.disabled = true;
            try {
                const widget = await map.places();
                widget.placeholder = 'Venue, address or town';
                widget.setAttribute('aria-label','Venue, address or town');
                widget.addEventListener('gmp-error',fallback);
                widget.addEventListener('gmp-select',async event => {
                    const id = ++selection, version = revision();
                    try {
                        const place = event.placePrediction.toPlace();
                        await place.fetchFields({fields:['location','formattedAddress']});
                        if (id !== selection || version !== revision() || panel.hidden) return;
                        if (!place.location || !place.formattedAddress) throw new Error();
                        close();
                        onSelect(position(place.location),place.formattedAddress);
                    } catch {
                        if (id === selection) fallback();
                    }
                });
                panel.append(widget);
            } catch {
                fallback();
            } finally {
                start.disabled = false;
            }
        }
        panel.firstElementChild?.focus();
    });
}

export function nearby(root) {
    const map = root.dataset.googleMaps ? googleSearch(() => loadMaps(root.dataset.googleMaps)) : {};
    const tools = root.querySelector('[data-nearby]');
    const status = tools.querySelector('[data-near-status]');
    const params = new URLSearchParams(location.search);
    const radius = tools.querySelector('[data-radius]');
    const around = ([lat,lng],preserveQuery=false) => {
        // Only a coarse search area goes into the directory URL.
        const y = Math.round(lat*100)/100, x = Math.round(lng*100)/100;
        const miles = Number(radius.value);
        // Slightly overestimate the box. The server applies the true radius.
        const height = miles/69;
        const width = height/Math.max(.01,Math.cos((Math.abs(y)+height)*Math.PI/180));
        searchArea([y-height,y+height,x-width,x+width],miles,preserveQuery);
    };
    tools.hidden = false;
    onLocate(tools.querySelector('[data-near-me]'),status,around);
    if (map.geocode) {
        const button = tools.querySelector('[data-near-place]');
        button.hidden = false;
        button.addEventListener('click',async () => {
            const query = root.querySelector('[name=q]').value.trim();
            if (!query) { status.textContent = 'Enter a place or ZIP code above.';return; }
            try { around((await map.geocode(query)).point); }
            catch { status.textContent = 'No location found. Try a town and state.'; }
        });
    }
    const centered = params.get('near') === '1' && params.has('south');
    radius.hidden = !(centered || navigator.geolocation || map.geocode);
    placePicker(root,map,status,point => around(point));
    if (!centered) return;
    const y = (+params.get('north') + +params.get('south'))/2;
    const x = (+params.get('east') + +params.get('west'))/2;
    radius.addEventListener('change',() => around([y,x],true));
    const rad = Math.PI/180;
    for (const el of root.querySelectorAll('[data-market-card][data-lat]')) {
        const dy = (el.dataset.lat-y)*rad, dx = (el.dataset.lng-x)*rad;
        const a = Math.sin(dy/2)**2 + Math.cos(y*rad)*Math.cos(el.dataset.lat*rad)*Math.sin(dx/2)**2;
        const miles = 7918*Math.asin(Math.sqrt(Math.min(1,a)));
        el.querySelector('[data-event-address]').append(' · About '+Math.round(miles)+' mi from search center');
    }
}

export function lookupMarketTown(root, text) {
    return googleSearch(() => loadMaps(root.dataset.googleMaps)).geocode(text);
}

export async function venueEditor(root) {
    const canvas = root.querySelector('[data-venue-map]');
    const address = root.querySelector('input[name=address]');
    const lat = root.querySelector('[name=latitude]'), lng = root.querySelector('[name=longitude]');
    const status = root.querySelector('[data-pin-status]');
    let revision = 0, marker;
    // Do not save the old pin when the address changes while Maps is loading.
    address.addEventListener('input',() => set(null));
    for (const field of [lat,lng]) {
        field.addEventListener('invalid',() => { field.closest('details')?.setAttribute('open',''); });
        field.addEventListener('input',() => { revision++; });
    }
    // Keep address edits local until an organizer opens the optional entrance map.
    const pinDetails = canvas.closest('details[data-optional-pin]');
    if (pinDetails && !pinDetails.open) {
        await new Promise(resolve => {
            function opened() {
                if (!pinDetails.open) return;
                pinDetails.removeEventListener('toggle', opened);
                resolve();
            }
            pinDetails.addEventListener('toggle', opened);
        });
    }
    canvas.hidden = false;
    const map = await createMarketMap(root,canvas,status);
    pinDetails?.addEventListener('toggle', () => { if (pinDetails.open) map.resize(); });
    function set(point) {
        revision++;
        lat.value = point ? point[0].toFixed(6) : '';
        lng.value = point ? point[1].toFixed(6) : '';
        marker?.(point);
        status.textContent = point ? 'Drag the pin to the public entrance or tap another spot.' : 'Tap the map to place a pin at the public entrance.';
    }
    marker = map.edit(set);
    const refresh = () => marker(lat.value && lng.value && lat.validity.valid && lng.validity.valid ? [+lat.value,+lng.value] : null);
    refresh();
    for (const input of [lat,lng]) input.addEventListener('change',refresh);
    status.textContent = 'Tap the map or drag the pin to mark the public entrance.';
    onLocate(root.querySelector('[data-find-position]'),status,set);
    placePicker(root,map,status,(point,label) => {
        address.value = label;
        set(point);
        address.focus();
    },() => revision);
    const find = root.querySelector('[data-find-address]');
    if (map.geocode) {
        find.hidden = false;
        find.addEventListener('click',async () => {
            const request = ++revision;
            if (!address.value.trim()) { address.focus();return; }
            try {
                const result = await map.geocode(address.value);
                if (request !== revision) return;
                set(result.point);
                status.textContent = 'Check this match: '+result.address+'. Drag the pin to the entrance.';
            } catch {
                if (request === revision) status.textContent = 'No match. Check the street and town or tap the map.';
            }
        });
    }
}
