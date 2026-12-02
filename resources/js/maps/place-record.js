export function placeKey(place) {
    return place.selection_key || `${place.record_type || 'attraction'}:${place.id}`;
}

export function displayPlace(place) {
    return {
        ...place,
        name: place.label || place.name,
        category: typeof place.category === 'object' ? place.category?.name : place.category,
        category_slug: place.category_slug || place.category?.slug,
        destination: place.destination || place.city || place.country_code,
    };
}

export function routePoint(place) {
    return {
        id: place.id === undefined ? undefined : place.record_type ? placeKey(place) : `location:${place.id}`,
        record_type: place.record_type || 'location',
        name: place.label || place.name,
        latitude: place.latitude == null ? null : Number(place.latitude), longitude: place.longitude == null ? null : Number(place.longitude),
    };
}
