import L from 'leaflet';
import { Map as MapTilerMap } from '@maptiler/sdk';
import '@maptiler/sdk/style.css';

export { Language } from '@maptiler/sdk';

const attribution = '&copy; <a href="https://www.maptiler.com/copyright/">MapTiler</a> &copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>';

// Keep Leaflet's markers and routes while using public SDK APIs for the basemap.
export class MaptilerLayer extends L.Layer {
    constructor(options) {
        super();
        this.options = options;
    }

    onAdd(map) {
        this.container = L.DomUtil.create('div', 'leaflet-maptiler-layer');
        this.container.style.position = 'absolute';
        this.container.style.pointerEvents = 'none';
        map.getPane('tilePane').appendChild(this.container);
        this.update();
        const center = map.getCenter();
        this.renderer = new MapTilerMap({
            ...this.options,
            container: this.container,
            center: [center.lng, center.lat],
            zoom: map.getZoom() - 1,
            projection: 'mercator',
            interactive: false,
            attributionControl: false,
            navigationControl: false,
            geolocateControl: false,
            maptilerLogo: true,
        });
        this.renderer.once('load', () => this.fire('ready'));
        map.attributionControl?.addAttribution(attribution);
    }

    getEvents() {
        return { move: this.update, zoom: this.update, resize: this.update, viewreset: this.update };
    }

    update() {
        if (!this.container) return;
        const size = this._map.getSize();
        this.container.style.width = `${size.x}px`;
        this.container.style.height = `${size.y}px`;
        L.DomUtil.setPosition(this.container, this._map.containerPointToLayerPoint([0, 0]));
        if (!this.renderer) return;
        const center = this._map.getCenter();
        this.renderer.resize();
        this.renderer.jumpTo({ center: [center.lng, center.lat], zoom: this._map.getZoom() - 1 });
    }

    getMaptilerSDKMap() {
        return this.renderer;
    }

    onRemove(map) {
        this.renderer?.remove();
        this.renderer = null;
        this.container?.remove();
        map.attributionControl?.removeAttribution(attribution);
    }
}
