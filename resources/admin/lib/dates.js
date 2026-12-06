// The server sends dates in UTC (ISO 8601); the admin shows them in the browser's time zone.

export function formatDate(value, withTime = true) {
  if (!value) return '—';
  const options = withTime
    ? { dateStyle: 'medium', timeStyle: 'short' }
    : { dateStyle: 'medium' };
  return new Intl.DateTimeFormat(undefined, options).format(new Date(value));
}

/** ISO date from the server -> "YYYY-MM-DDTHH:mm" for <input type="datetime-local">. */
export function toLocalInput(value) {
  if (!value) return '';
  const date = new Date(value);
  const pad = (n) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** "YYYY-MM-DDTHH:mm" in local time -> ISO string in UTC for the server. */
export function fromLocalInput(value) {
  if (!value) return '';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '' : date.toISOString();
}
