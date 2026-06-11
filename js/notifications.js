/**
 * AgendlyApp — Notifications JavaScript
 * Handles notification configuration display and GoHighLevel integration prep
 */

/**
 * Format notification summary for display
 * @param {number} horas - Hours before event
 * @param {number} minutos - Minutes before event
 * @param {number} repetir - Repeat interval in minutes (0 = no repeat)
 * @returns {string} Human-readable notification description
 */
function formatNotificationSummary(horas, minutos, repetir) {
    let parts = [];

    if (horas > 0) {
        parts.push(`${horas} hora${horas > 1 ? 's' : ''}`);
    }
    if (minutos > 0) {
        parts.push(`${minutos} minuto${minutos > 1 ? 's' : ''}`);
    }

    let summary = '';
    if (parts.length > 0) {
        summary = `Notificación ${parts.join(' y ')} antes del evento`;
    } else {
        summary = 'Sin notificación programada';
    }

    if (repetir > 0) {
        summary += ` | Repetir cada ${repetir} min`;
    }

    return summary;
}

/**
 * Calculate the notification datetime based on event datetime and offset
 * @param {string} fecha - Event date (YYYY-MM-DD)
 * @param {string} hora - Event time (HH:MM)
 * @param {number} horasAntes - Hours before
 * @param {number} minutosAntes - Minutes before
 * @returns {Date} Notification datetime
 */
function calcNotificationTime(fecha, hora, horasAntes, minutosAntes) {
    const [year, month, day] = fecha.split('-').map(Number);
    const [h, m] = hora.split(':').map(Number);

    const eventDate = new Date(year, month - 1, day, h, m);
    const totalMinutesBefore = (horasAntes * 60) + minutosAntes;

    return new Date(eventDate.getTime() - totalMinutesBefore * 60 * 1000);
}

/**
 * GoHighLevel Integration Notes
 * ================================
 * To connect with GoHighLevel for WhatsApp notifications:
 *
 * 1. Get your GHL API Key from Settings > API Keys in your GHL account
 * 2. Create a Workflow in GHL with a Webhook trigger
 * 3. The webhook URL will be your GHL_WEBHOOK_URL in config.php
 * 4. When sending a notification, POST to the webhook with:
 *    {
 *      "contact_phone": "+1234567890",
 *      "event_name": "Reunión de equipo",
 *      "event_date": "2026-04-15",
 *      "event_time": "10:00",
 *      "message": "Recordatorio: Reunión de equipo en 1 hora"
 *    }
 * 5. In GHL, set up the workflow to send a WhatsApp message using the data above
 *
 * The PHP backend (php/integrations/gohighlevel.php) handles the actual API call.
 * This JS file only manages the frontend notification configuration.
 */

// Notification permission request (for browser notifications if needed in future)
function requestBrowserNotificationPermission() {
    if ('Notification' in window && Notification.permission === 'default') {
        Notification.requestPermission();
    }
}

// Show browser notification (future enhancement)
function showBrowserNotification(title, body) {
    if ('Notification' in window && Notification.permission === 'granted') {
        new Notification(title, {
            body: body,
            icon: 'img/icon-notification.png'
        });
    }
}
