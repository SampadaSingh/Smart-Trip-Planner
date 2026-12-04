export async function addBasemap(L, map, tiles, notice, signal, loadMaptiler = () => import('./maptiler-layer.js')) {
    const notify = (message) => { if (!signal.aborted) notice.textContent = message; };
    const ready = () => {
        if (notice.textContent.startsWith('Loading')) notify('Select a place on the map or in the list.');
    };
    const raster = (message) => {
        if (signal.aborted) return null;
        if (message) notify(message);
        const layer = L.tileLayer(tiles.url || 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: tiles.attribution || '&copy; OpenStreetMap contributors',
            maxZoom: tiles.max_zoom || 19,
        });
        layer.on('tileerror', () => notify('Some map tiles are unavailable. The place list remains usable.'));
        layer.once('load', ready);
        return layer.addTo(map);
    };

    if (tiles.provider === 'raster') return raster();
    if (!tiles.api_key?.trim() && tiles.provider !== 'maplibre') {
        return raster('English map labels are not configured. Showing the standard map.');
    }

    let layer;
    try {
        const { MaptilerLayer, Language } = await loadMaptiler();
        if (signal.aborted) return null;
        const options = {
            style: tiles.style_url || 'https://api.maptiler.com/maps/streets-v4/style.json',
            language: Language.ENGLISH,
            space: false,
            halo: false,
        };
        if (tiles.api_key?.trim()) {
            options.apiKey = tiles.api_key.trim();
        }
        layer = new MaptilerLayer(options);
        layer.once('ready', ready);
        layer.addTo(map);
        layer.getMaptilerSDKMap().on('error', () => notify('The English map could not be loaded. The place list remains usable.'));
        return layer;
    } catch (error) {
        console.warn('Vector basemap initialization failed:', String(error).replaceAll(tiles.api_key || '', '[redacted]'));
        // WebGL initialization can fail on browsers without graphics support.
        try { layer?.remove(); } catch { /* The layer may only be partially initialized. */ }
        return raster('The English map is unavailable. Showing the standard map.');
    }
}
