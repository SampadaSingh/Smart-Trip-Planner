/**
 * "45 min", "2 hr" or "6 hr 15 min". Estimates of an hour or more are rounded to 5 minutes; pass false to keep
 * the exact minutes. Keep in step with app/Support/Duration.php.
 */
export function durationText(minutes, rounded = true) {
    let total = Math.round(Number(minutes) || 0);
    if (total < 60) return `${total} min`;
    if (rounded) total = Math.round(total / 5) * 5;
    const rest = total % 60;
    return `${Math.floor(total / 60)} hr${rest ? ` ${rest} min` : ''}`;
}
