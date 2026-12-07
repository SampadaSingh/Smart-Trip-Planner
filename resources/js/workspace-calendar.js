export const tripsOnDate = (trips, date) => trips.filter(trip => trip.start <= date && trip.end >= date);

export function initializeWorkspaceCalendar(root = document) {
    const calendar = root.querySelector('[data-workspace-calendar]');
    if (!calendar) return;
    const config = JSON.parse(calendar.querySelector('[data-calendar-config]').textContent);
    const grid = calendar.querySelector('[data-calendar-grid]');
    const agenda = calendar.querySelector('[data-calendar-agenda]');
    let selected = config.today;
    let month = new Date(`${selected.slice(0, 7)}-01T12:00:00Z`);
    const key = date => date.toISOString().slice(0, 10);
    const label = (date, options) => new Intl.DateTimeFormat('en-US', { ...options, timeZone: 'UTC' }).format(date);
    const renderAgenda = () => {
        calendar.querySelector('[data-calendar-date]').textContent = label(new Date(`${selected}T12:00:00Z`), { weekday: 'long', year: 'numeric', month: 'short', day: 'numeric' });
        agenda.replaceChildren();
        const trips = tripsOnDate(config.trips, selected);
        for (const trip of trips) {
            const link = document.createElement('a'); link.href = trip.url;
            const title = document.createElement('strong'); title.textContent = trip.title;
            const detail = document.createElement('span');
            const day = Math.round((new Date(`${selected}T12:00:00Z`) - new Date(`${trip.start}T12:00:00Z`)) / 86400000) + 1;
            detail.textContent = `Day ${day} · ${trip.start} – ${trip.end} · ${trip.status}`;
            link.append(title, detail); agenda.append(link);
        }
        if (!trips.length) {
            const empty = document.createElement('p'); empty.textContent = 'No trips planned for this day.'; agenda.append(empty);
        }
    };
    const render = () => {
        calendar.querySelector('[data-calendar-month]').textContent = label(month, { month: 'long', year: 'numeric' });
        grid.replaceChildren();
        const first = new Date(month); const offset = (first.getUTCDay() + 6) % 7;
        first.setUTCDate(1 - offset);
        const cells = Math.ceil((offset + new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth() + 1, 0)).getUTCDate()) / 7) * 7;
        for (let i = 0; i < cells; i++) {
            const date = new Date(first); date.setUTCDate(first.getUTCDate() + i);
            const value = key(date); const trips = tripsOnDate(config.trips, value);
            const button = document.createElement('button'); button.type = 'button'; button.textContent = String(date.getUTCDate());
            button.className = 'calendar-day';
            button.classList.toggle('is-outside', date.getUTCMonth() !== month.getUTCMonth());
            button.classList.toggle('has-trips', trips.length > 0);
            button.classList.toggle('is-today', value === config.today);
            button.setAttribute('aria-pressed', String(value === selected));
            button.setAttribute('aria-label', `${label(date, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' })}${trips.length ? `, ${trips.length} trips: ${trips.map(trip => trip.title).join(', ')}` : ''}`);
            if (value === config.today) button.setAttribute('aria-current', 'date');
            button.addEventListener('click', () => { selected = value; render(); });
            grid.append(button);
        }
        renderAgenda();
    };
    const move = delta => { month.setUTCMonth(month.getUTCMonth() + delta); render(); };
    calendar.querySelector('[data-calendar-prev]').addEventListener('click', () => move(-1));
    calendar.querySelector('[data-calendar-next]').addEventListener('click', () => move(1));
    calendar.querySelector('[data-calendar-today]').addEventListener('click', () => { selected = config.today; month = new Date(`${selected.slice(0, 7)}-01T12:00:00Z`); render(); });
    root.addEventListener('click', event => { if (!event.composedPath().includes(calendar)) calendar.open = false; });
    calendar.addEventListener('keydown', event => { if (event.key === 'Escape') { calendar.open = false; calendar.querySelector('summary').focus(); } });
    render();
}
