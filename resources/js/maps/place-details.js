import { durationText } from '../duration.js';
import { textElement } from './location-search.js';
import { placeKey } from './place-record.js';

const PREVIEW_LENGTH = 320;
const present = (value) => value !== null && value !== undefined && value !== '';
const words = (value) => String(value).replaceAll('_', ' ');
const known = (value) => present(value) && value !== 'unknown';
const description = (place) => place.description || place.short_description || place.fact_summary || '';

function hours(place) {
    if (!place.opening_hours) return '';
    return `${place.opening_hours}${place.hours_status === 'reviewed' ? '' : ' (check before you go)'}`;
}

function fee(place) {
    if (!present(place.entrance_fee)) return '';
    if (Number(place.entrance_fee) === 0) return 'Free';
    const basis = place.fee_basis ? ` ${words(place.fee_basis)}` : '';
    return `${place.entrance_fee} ${place.fee_currency || 'NPR'}${basis}`;
}

function facts(rows) {
    const shown = rows.filter(([, value]) => present(value));
    if (!shown.length) return null;
    const list = textElement('dl', '', 'planner-detail-facts');
    for (const [label, value] of shown) list.append(textElement('dt', label), textElement('dd', String(value)));
    return list;
}

function section(title, ...content) {
    const rows = content.filter(Boolean);
    if (!rows.length) return null;
    const block = textElement('section', '', 'planner-detail-section');
    block.append(textElement('h3', title), ...rows);
    return block;
}

export function summaryNodes(place) {
    const nodes = [];
    let text = description(place);
    if (text.length > PREVIEW_LENGTH) text = `${text.slice(0, PREVIEW_LENGTH).replace(/\s+\S*$/, '')}…`;
    if (text) nodes.push(textElement('p', text, 'planner-detail-description'));
    const key = facts([
        ['Opening hours', hours(place)],
        ['Entry fee', fee(place)],
        ['Distance', present(place.distance_meters) ? `${(place.distance_meters / 1000).toFixed(2)} km straight line` : ''],
    ]);
    if (key) nodes.push(key);
    return nodes;
}

// Straight-line neighbours from the places already on screen, so no extra request is needed.
function neighbours(place, others) {
    const radians = (degrees) => Number(degrees) * Math.PI / 180;
    const metres = (other) => {
        const x = radians(other.longitude - place.longitude) * Math.cos(radians((Number(other.latitude) + Number(place.latitude)) / 2));
        const y = radians(other.latitude - place.latitude);
        return Math.hypot(x, y) * 6371000;
    };
    const located = (row) => present(row.latitude) && present(row.longitude);
    if (!located(place)) return [];
    return others.filter((other) => located(other) && placeKey(other) !== placeKey(place))
        .map((other) => ({ other, distance: metres(other) }))
        .filter((row) => row.distance <= 1500)
        .sort((a, b) => a.distance - b.distance).slice(0, 4);
}

export function fullNodes(place, others = [], season = null) {
    const text = description(place);
    const list = (items) => {
        if (!items.length) return null;
        const element = textElement('ul', '', 'planner-detail-list');
        element.append(...items.map((item) => textElement('li', item)));
        return element;
    };
    let website = null;
    if (/^https?:\/\//i.test(place.website || '')) {
        website = textElement('a', 'Visit website ↗', 'text-link');
        website.href = place.website; website.target = '_blank'; website.rel = 'noopener noreferrer';
    }
    const suitability = [['Children', place.child_suitability], ['Older visitors', place.elderly_suitability], ['Limited mobility', place.mobility_suitability]]
        .map(([label, value]) => [label, known(value) ? words(value) : '']);
    const coordinates = present(place.latitude) && present(place.longitude) ? `${Number(place.latitude).toFixed(5)}, ${Number(place.longitude).toFixed(5)}` : '';

    return [
        section('About', text && textElement('p', text, 'planner-detail-description'), facts([['Local name', place.local_name !== place.name ? place.local_name : '']])),
        section('Visiting', facts([
            ['Opening hours', hours(place)],
            ['Entry fee', fee(place)],
            ['Visit time', place.estimated_visit_minutes ? `${durationText(place.estimated_visit_minutes)}${place.duration_is_estimated ? ' (estimated)' : ''}` : ''],
            ['Setting', known(place.indoor_outdoor) ? words(place.indoor_outdoor) : ''],
            ...suitability,
        ]), season),
        section('Facilities', list(place.features || [])),
        section('Location', facts([
            ['Area', place.destination],
            ['Address', place.address],
            ['Coordinates', coordinates],
            ['Distance', present(place.distance_meters) ? `${(place.distance_meters / 1000).toFixed(2)} km straight line` : ''],
        ])),
        section('Close by', list(neighbours(place, others).map(({ other, distance }) => `${other.name} · ${Math.round(distance / 10) * 10} m`))),
        section('Contact', facts([['Phone', place.phone]]), website),
        section('Source', textElement('p', place.record_type === 'source_place' ? '© OpenStreetMap contributors' : 'Trip Planner attraction list'),
            place.image_attribution && textElement('p', `Photo: ${place.image_attribution}`)),
    ].filter(Boolean);
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

// When the place is at its best, with a warning if the month of the visit is unsuitable.
export function seasonNodes(season, visitMonth) {
    if (!season?.best && !season?.poor) return [];
    const reason = season.poor?.[visitMonth];
    const nodes = reason ? [textElement('p', `Not suitable in ${MONTHS[visitMonth - 1]}: ${reason.toLowerCase()}.`, 'season-warning')] : [];
    if (season.best === 'All year') nodes.push(textElement('p', 'Good to visit any time of year', 'season-best'));
    else if (season.best) nodes.push(textElement('p', `Best months to visit: ${season.best}, ${season.note}`, 'season-best'));
    return nodes;
}
