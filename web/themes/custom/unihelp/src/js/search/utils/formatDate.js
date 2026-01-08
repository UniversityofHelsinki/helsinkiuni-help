/**
 * Formats a date from to DD.MM.YYYY format.
 *
 * @param {string|number} dateInput - Date in various formats (ISO string, Unix timestamp, etc.)
 * @return {string|null} The formatted date string, or null if the input is invalid or not provided.
 */
export default function formatDate(dateInput) {
  if (!dateInput && dateInput !== 0) return null;

  const date = new Date(dateInput);
  if (Number.isNaN(date.getTime())) return null;

  return date.toLocaleDateString('fi-FI', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  });
}
