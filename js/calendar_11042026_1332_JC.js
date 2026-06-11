/**
 * AgendaPro — Calendar JavaScript
 * Full interactive calendar with 10+ years range, event management, day detail panel
 */

// ---- State ----
let currentDate = new Date();
let currentMonth = currentDate.getMonth();
let currentYear = currentDate.getFullYear();
let events = {}; // keyed by 'YYYY-MM-DD'
let selectedDate = null;
let isPastDateVar = false;

// Helpers para fechas pasadas
function isPastDate(dateStr) {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const [y, m, d] = dateStr.split('-');
    const checkDate = new Date(y, m - 1, d);
    return checkDate < today;
}

const COLORS = ['color-blue', 'color-green', 'color-purple', 'color-orange', 'color-red'];
const DOT_COLORS = ['blue', 'green', 'purple', 'orange', 'red'];
const MONTH_NAMES = [
    'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
    'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'
];
const MAX_VISIBLE_EVENTS = 3;
const YEAR_RANGE = 12; // Years ahead

document.addEventListener('DOMContentLoaded', () => {
    initCalendar();
});

/* ===========================================
   INIT CALENDAR
   =========================================== */
function initCalendar() {
    const prevBtn = document.getElementById('calPrevMonth');
    const nextBtn = document.getElementById('calNextMonth');
    const monthSelect = document.getElementById('calMonthSelect');
    const yearSelect = document.getElementById('calYearSelect');

    if (!prevBtn) return; // Not on calendar page

    // Populate month select
    MONTH_NAMES.forEach((name, i) => {
        const opt = document.createElement('option');
        opt.value = i;
        opt.textContent = name;
        monthSelect.appendChild(opt);
    });

    // Populate year select (current year - 1 to current year + YEAR_RANGE)
    const startYear = new Date().getFullYear() - 1;
    for (let y = startYear; y <= startYear + YEAR_RANGE + 1; y++) {
        const opt = document.createElement('option');
        opt.value = y;
        opt.textContent = y;
        yearSelect.appendChild(opt);
    }

    // Nav buttons
    prevBtn.addEventListener('click', () => {
        currentMonth--;
        if (currentMonth < 0) {
            currentMonth = 11;
            currentYear--;
        }
        renderCalendar();
    });

    nextBtn.addEventListener('click', () => {
        currentMonth++;
        if (currentMonth > 11) {
            currentMonth = 0;
            currentYear++;
        }
        renderCalendar();
    });

    // Select dropdowns
    monthSelect.addEventListener('change', () => {
        currentMonth = parseInt(monthSelect.value);
        renderCalendar();
    });

    yearSelect.addEventListener('change', () => {
        currentYear = parseInt(yearSelect.value);
        renderCalendar();
    });

    // Initial render
    renderCalendar();
    loadEvents(currentYear, currentMonth);
}

/* ===========================================
   RENDER CALENDAR
   =========================================== */
function renderCalendar() {
    const grid = document.getElementById('calendarGrid');
    const monthYearDisplay = document.getElementById('calMonthYear');
    const monthSelect = document.getElementById('calMonthSelect');
    const yearSelect = document.getElementById('calYearSelect');

    // Update header
    monthYearDisplay.textContent = `${MONTH_NAMES[currentMonth]} ${currentYear}`;
    monthSelect.value = currentMonth;
    yearSelect.value = currentYear;

    // Clear grid
    grid.innerHTML = '';

    // First day of month (0=Sun, adjust for Monday start)
    const firstDay = new Date(currentYear, currentMonth, 1).getDay();
    const startDay = firstDay === 0 ? 6 : firstDay - 1; // Monday = 0

    // Days in month
    const daysInMonth = new Date(currentYear, currentMonth + 1, 0).getDate();
    const daysInPrevMonth = new Date(currentYear, currentMonth, 0).getDate();

    const today = new Date();
    const todayStr = formatDate(today);

    // Previous month fill
    for (let i = startDay - 1; i >= 0; i--) {
        const day = daysInPrevMonth - i;
        const prevM = currentMonth === 0 ? 11 : currentMonth - 1;
        const prevY = currentMonth === 0 ? currentYear - 1 : currentYear;
        const dateStr = `${prevY}-${String(prevM + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        const div = createDayCell(day, true, false, dateStr);
        grid.appendChild(div);
    }

    // Current month days
    for (let d = 1; d <= daysInMonth; d++) {
        const dateStr = `${currentYear}-${String(currentMonth + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
        const isToday = dateStr === todayStr;
        const dayEvents = events[dateStr] || [];

        const div = createDayCell(d, false, isToday, dateStr, dayEvents);
        grid.appendChild(div);
    }

    // Next month fill
    const totalCells = grid.children.length;
    const remaining = 42 - totalCells;
    for (let i = 1; i <= remaining; i++) {
        const nextM = currentMonth === 11 ? 0 : currentMonth + 1;
        const nextY = currentMonth === 11 ? currentYear + 1 : currentYear;
        const dateStr = `${nextY}-${String(nextM + 1).padStart(2, '0')}-${String(i).padStart(2, '0')}`;
        const div = createDayCell(i, true, false, dateStr);
        grid.appendChild(div);
    }

    // Load events for visible month
    loadEvents(currentYear, currentMonth);
}

function createDayCell(dayNum, isEmpty, isToday = false, dateStr = '', dayEvents = []) {
    const div = document.createElement('div');
    div.className = 'cal-day';
    
    // Set cell date attribute for selection tracking
    if (dateStr) {
        div.dataset.date = dateStr;
    }

    const isPast = dateStr ? isPastDate(dateStr) : false;

    if (isEmpty) {
        div.classList.add('empty', 'other-month');
        div.innerHTML = `<span class="cal-day-number">${dayNum}</span>`;
        
        // If it's empty but has a date, we allow clicking to navigate to that month!
        if (dateStr) {
            if (isPast) {
                div.classList.add('past-day');
                // Even past empty days navigate, but look past.
            }
            div.addEventListener('click', () => {
                const [y, m, d] = dateStr.split('-');
                currentYear = parseInt(y);
                currentMonth = parseInt(m) - 1;
                selectedDate = dateStr;
                renderCalendar(); // This will auto-select the day because selectedDate is set
            });
        }
        
        // Restore selected state if it matches
        if (selectedDate === dateStr) {
            div.classList.add('selected-day');
        }
        
        return div;
    }

    if (isToday) div.classList.add('today');
    if (dayEvents.length > 0) div.classList.add('has-events');
    
    if (isPast) div.classList.add('past-day');
    
    // Restore selected state
    if (selectedDate === dateStr) {
        div.classList.add('selected-day');
    }

    // Day number
    const numSpan = document.createElement('span');
    numSpan.className = 'cal-day-number';
    numSpan.textContent = dayNum;
    div.appendChild(numSpan);

    // Event chips
    const eventsContainer = document.createElement('div');
    eventsContainer.className = 'cal-day-events';

    const maxShow = Math.min(dayEvents.length, MAX_VISIBLE_EVENTS);
    for (let i = 0; i < maxShow; i++) {
        const chip = document.createElement('div');
        chip.className = `cal-event-chip ${COLORS[i % COLORS.length]}`;
        chip.textContent = dayEvents[i].nombre_evento || 'Evento';
        chip.title = dayEvents[i].nombre_evento;
        chip.addEventListener('click', (e) => {
            e.stopPropagation();
            openEventForEdit(dayEvents[i]);
            selectDayVisually(dateStr);
        });
        eventsContainer.appendChild(chip);
    }

    if (dayEvents.length > MAX_VISIBLE_EVENTS) {
        const more = document.createElement('div');
        more.className = 'cal-more-events';
        more.textContent = `+${dayEvents.length - MAX_VISIBLE_EVENTS} más`;
        more.addEventListener('click', (e) => {
            e.stopPropagation();
            selectDayVisually(dateStr);
            showDayEvents(dateStr, dayEvents);
        });
        eventsContainer.appendChild(more);
    }

    div.appendChild(eventsContainer);

    // Click on day
    div.addEventListener('click', () => {
        selectDayVisually(dateStr);
        showDayEvents(dateStr, dayEvents);
    });

    return div;
}

// Function to handle visual selection of a day
function selectDayVisually(dateStr) {
    selectedDate = dateStr;
    
    // Remove selected class from all
    document.querySelectorAll('.cal-day').forEach(el => {
        el.classList.remove('selected-day');
    });
    
    // Add to current
    const currentCell = document.querySelector(`.cal-day[data-date="${dateStr}"]`);
    if (currentCell) {
        currentCell.classList.add('selected-day');
    }
    
    // Handle FAB visibility
    const fab = document.getElementById('fabAddEvent');
    if (fab) {
        if (!isPastDate(dateStr)) {
            fab.classList.add('active');
            fab.onclick = () => openEventModal(dateStr);
        } else {
            fab.classList.remove('active');
        }
    }
}

/* ===========================================
   DAY EVENTS PANEL
   =========================================== */
function showDayEvents(dateStr, dayEvents) {
    const panel = document.getElementById('dayEventsPanel');
    const title = document.getElementById('depTitle');
    const list = document.getElementById('depList');

    // Parse date for display
    const [y, m, d] = dateStr.split('-');
    const dateObj = new Date(y, m - 1, d);
    const dName = dateObj.toLocaleDateString('es-ES', { weekday: 'long' });
    const formattedDate = `${dName.charAt(0).toUpperCase() + dName.slice(1)}, ${d} de ${MONTH_NAMES[parseInt(m) - 1]} ${y}`;

    title.textContent = `Eventos — ${formattedDate}`;
    list.innerHTML = '';

    // If no events, explicitly close the modal and don't open it.
    if (dayEvents.length === 0) {
        closeDayEvents();
        return;
    }

    // Populate events list
    dayEvents.forEach((evt, index) => {
        const colorClass = DOT_COLORS[index % DOT_COLORS.length];
        const item = document.createElement('div');
        item.className = 'dep-event-item';
        const isPast = isPastDate(dateStr);
        item.innerHTML = `
            <div class="dep-event-dot ${colorClass}"></div>
            <div class="dep-event-info" style="cursor: pointer; width: 100%;" onclick="openEventForEdit(getEventById(${evt.id}))" title="Ver / Editar evento">
                <strong>${escapeHtml(evt.nombre_evento)}</strong>
                <div class="dep-time"><i class="fas fa-clock"></i> ${evt.hora || '--:--'}</div>
                ${evt.descripcion ? `<div class="dep-desc">${escapeHtml(evt.descripcion)}</div>` : ''}
            </div>
            ${APP_DATA.perfil === 'administrador' && !isPast ? `
            <div class="dep-event-actions">
                <button class="btn-edit" title="Editar" onclick="openEventForEdit(getEventById(${evt.id}))"><i class="fas fa-pencil-alt"></i></button>
                <button class="btn-delete" title="Eliminar" onclick="confirmDeleteEvent(${evt.id})"><i class="fas fa-trash"></i></button>
            </div>` : ''}
        `;
        list.appendChild(item);
    });

    if (isPastDate(dateStr)) {
        const lockedMsg = document.createElement('div');
        lockedMsg.className = 'dep-locked-msg';
        lockedMsg.innerHTML = '<i class="fas fa-lock"></i> No se pueden crear eventos en días pasados';
        lockedMsg.style.textAlign = 'center';
        lockedMsg.style.color = '#8fa0bc';
        lockedMsg.style.padding = '15px';
        lockedMsg.style.fontSize = '14px';
        list.appendChild(lockedMsg);
    } else {
        const addBtn = document.createElement('button');
        addBtn.className = 'dep-add-event';
        addBtn.innerHTML = '<i class="fas fa-plus"></i> Agregar evento este día';
        addBtn.addEventListener('click', () => {
            closeDayEvents();
            openEventModal(dateStr);
        });
        list.appendChild(addBtn);
    }

    // Show modal overlay
    const modalOverlay = document.getElementById('dayEventsModalOverlay');
    if (modalOverlay) {
        modalOverlay.classList.add('active');
        document.body.style.overflow = 'hidden';
    }
}

function closeDayEvents() {
    const modalOverlay = document.getElementById('dayEventsModalOverlay');
    if (modalOverlay) {
        modalOverlay.classList.remove('active');
        document.body.style.overflow = '';
    }
}

/* ===========================================
   EVENT MODAL — Create / Edit
   =========================================== */
function openEventModal(dateStr = null) {
    const modal = document.getElementById('eventModal');
    const titleEl = document.getElementById('eventModalTitle');
    const form = document.getElementById('eventForm');
    const deleteBtn = document.getElementById('btnDeleteEvent');

    // Reset form
    form.reset();
    document.getElementById('eventId').value = '';
    clearMsg('eventMessage');
    deleteBtn.style.display = 'none';
    document.getElementById('btnSaveEvent').style.display = 'block';

    // Set date if provided
    if (dateStr) {
        document.getElementById('eventFecha').value = dateStr;
    }

    titleEl.innerHTML = '<i class="fas fa-calendar-plus"></i> Nuevo Evento';
    modal.classList.add('active');
    document.body.style.overflow = 'hidden';
}

function openEventForEdit(evt) {
    if (!evt) return;

    const modal = document.getElementById('eventModal');
    const titleEl = document.getElementById('eventModalTitle');
    const deleteBtn = document.getElementById('btnDeleteEvent');

    // Fill form
    document.getElementById('eventId').value = evt.id;
    document.getElementById('eventNombre').value = evt.nombre_evento || '';
    document.getElementById('eventFecha').value = evt.fecha || '';
    document.getElementById('eventHora').value = evt.hora || '';
    document.getElementById('eventDescripcion').value = evt.descripcion || '';
    document.getElementById('notifHoras').value = evt.notif_horas || '1';
    document.getElementById('notifMinutos').value = evt.notif_minutos || '0';
    document.getElementById('notifRepetir').value = evt.notif_repetir || '0';

    const isPast = isPastDate(evt.fecha);

    if (isPast) {
        titleEl.innerHTML = '<i class="fas fa-eye"></i> Ver Evento (Pasado)';
        document.getElementById('btnSaveEvent').style.display = 'none';
        deleteBtn.style.display = 'none';
    } else {
        titleEl.innerHTML = '<i class="fas fa-edit"></i> Editar Evento';
        document.getElementById('btnSaveEvent').style.display = 'block';
        // Only admin can delete
        if (APP_DATA.perfil === 'administrador') {
            deleteBtn.style.display = 'inline-flex';
        }
    }

    clearMsg('eventMessage');
    modal.classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeEventModal() {
    document.getElementById('eventModal').classList.remove('active');
    
    // Check if day events modal is active before restoring scroll
    const dayModal = document.getElementById('dayEventsModalOverlay');
    if (!dayModal || !dayModal.classList.contains('active')) {
        document.body.style.overflow = '';
    }
}

/* ===========================================
   SAVE EVENT
   =========================================== */
function handleSaveEvent(e) {
    e.preventDefault();
    clearMsg('eventMessage');

    const nombre = document.getElementById('eventNombre').value.trim();
    const fecha = document.getElementById('eventFecha').value;
    const hora = document.getElementById('eventHora').value;
    const descripcion = document.getElementById('eventDescripcion').value.trim();
    const eventId = document.getElementById('eventId').value;

    if (!nombre || !fecha || !hora) {
        showMsg('eventMessage', 'Nombre, fecha y hora son obligatorios.', 'error');
        return;
    }

    const formData = new FormData();
    formData.append('action', eventId ? 'update' : 'create');
    if (eventId) formData.append('event_id', eventId);
    formData.append('nombre_evento', nombre);
    formData.append('fecha', fecha);
    formData.append('hora', hora);
    formData.append('descripcion', descripcion);
    formData.append('notif_horas', document.getElementById('notifHoras').value);
    formData.append('notif_minutos', document.getElementById('notifMinutos').value);
    formData.append('notif_repetir', document.getElementById('notifRepetir').value);

    setLoading('btnSaveEvent', true);

    fetch('php/dashboard/agenda.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        setLoading('btnSaveEvent', false);
        if (data.success) {
            showMsg('eventMessage', eventId ? 'Evento actualizado.' : '¡Evento creado exitosamente!', 'success');
            setTimeout(() => {
                closeEventModal();
                loadEvents(currentYear, currentMonth);
            }, 800);
        } else {
            showMsg('eventMessage', data.message || 'Error al guardar evento.', 'error');
        }
    })
    .catch(err => {
        setLoading('btnSaveEvent', false);
        showMsg('eventMessage', 'Error de conexión.', 'error');
    });
}

/* ===========================================
   DELETE EVENT
   =========================================== */
function handleDeleteEvent() {
    const eventId = document.getElementById('eventId').value;
    if (!eventId) return;

    if (!confirm('¿Estás seguro de que deseas eliminar este evento?')) return;

    const formData = new FormData();
    formData.append('action', 'delete');
    formData.append('event_id', eventId);

    fetch('php/dashboard/agenda.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            closeEventModal();
            loadEvents(currentYear, currentMonth);
        } else {
            showMsg('eventMessage', data.message || 'Error al eliminar.', 'error');
        }
    })
    .catch(err => {
        showMsg('eventMessage', 'Error de conexión.', 'error');
    });
}

function confirmDeleteEvent(eventId) {
    if (!confirm('¿Estás seguro de que deseas eliminar este evento?')) return;

    const formData = new FormData();
    formData.append('action', 'delete');
    formData.append('event_id', eventId);

    fetch('php/dashboard/agenda.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            loadEvents(currentYear, currentMonth);
        } else {
            alert(data.message || 'Error al eliminar evento.');
        }
    });
}

/* ===========================================
   LOAD EVENTS FROM SERVER
   =========================================== */
function loadEvents(year, month) {
    const monthStr = String(month + 1).padStart(2, '0');

    fetch(`php/dashboard/agenda.php?action=get&year=${year}&month=${monthStr}`)
        .then(res => res.json())
        .then(data => {
            if (data.success && data.events) {
                // Group events by date
                events = {};
                data.events.forEach(evt => {
                    if (!events[evt.fecha]) events[evt.fecha] = [];
                    events[evt.fecha].push(evt);
                });
                // Re-render calendar with events
                updateCalendarEvents();

                // If a day is selected, refresh its panel and visually select it
                if (selectedDate) {
                    selectDayVisually(selectedDate);
                    const dayEvents = events[selectedDate] || [];
                    showDayEvents(selectedDate, dayEvents);
                }
            }
        })
        .catch(err => {
            console.error('Error loading events:', err);
        });
}

function updateCalendarEvents() {
    // Re-render the whole grid with current events
    const grid = document.getElementById('calendarGrid');
    if (!grid) return;

    // Instead of full re-render, just update existing cells
    const cells = grid.querySelectorAll('.cal-day:not(.empty)');
    cells.forEach(cell => {
        const numEl = cell.querySelector('.cal-day-number');
        if (!numEl) return;

        const dayNum = parseInt(numEl.textContent);
        const dateStr = `${currentYear}-${String(currentMonth + 1).padStart(2, '0')}-${String(dayNum).padStart(2, '0')}`;
        const dayEvents = events[dateStr] || [];

        // Update has-events class
        if (dayEvents.length > 0) {
            cell.classList.add('has-events');
        } else {
            cell.classList.remove('has-events');
        }

        // Update event chips
        let eventsContainer = cell.querySelector('.cal-day-events');
        if (!eventsContainer) {
            eventsContainer = document.createElement('div');
            eventsContainer.className = 'cal-day-events';
            cell.appendChild(eventsContainer);
        }
        eventsContainer.innerHTML = '';

        const maxShow = Math.min(dayEvents.length, MAX_VISIBLE_EVENTS);
        for (let i = 0; i < maxShow; i++) {
            const chip = document.createElement('div');
            chip.className = `cal-event-chip ${COLORS[i % COLORS.length]}`;
            chip.textContent = dayEvents[i].nombre_evento || 'Evento';
            chip.title = dayEvents[i].nombre_evento;
            chip.addEventListener('click', (e) => {
                e.stopPropagation();
                openEventForEdit(dayEvents[i]);
            });
            eventsContainer.appendChild(chip);
        }

        if (dayEvents.length > MAX_VISIBLE_EVENTS) {
            const more = document.createElement('div');
            more.className = 'cal-more-events';
            more.textContent = `+${dayEvents.length - MAX_VISIBLE_EVENTS} más`;
            more.addEventListener('click', (e) => {
                e.stopPropagation();
                showDayEvents(dateStr, dayEvents);
            });
            eventsContainer.appendChild(more);
        }

        // Update click handler
        cell.onclick = () => {
            selectedDate = dateStr;
            showDayEvents(dateStr, dayEvents);
        };
    });
}

/* ===========================================
   HELPERS
   =========================================== */
function goToToday() {
    const today = new Date();
    currentMonth = today.getMonth();
    currentYear = today.getFullYear();
    renderCalendar();
}

function formatDate(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function getEventById(id) {
    for (const dateStr in events) {
        const found = events[dateStr].find(e => e.id == id);
        if (found) return found;
    }
    return null;
}

function escapeHtml(str) {
    if (!str) return '';
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

function showMsg(id, msg, type) {
    const el = document.getElementById(id);
    if (el) {
        el.textContent = msg;
        el.className = 'form-message ' + type;
    }
}

function clearMsg(id) {
    const el = document.getElementById(id);
    if (el) {
        el.textContent = '';
        el.className = 'form-message';
    }
}

function setLoading(btnId, loading) {
    const btn = document.getElementById(btnId);
    if (!btn) return;
    if (loading) {
        btn.classList.add('loading');
        btn.disabled = true;
    } else {
        btn.classList.remove('loading');
        btn.disabled = false;
    }
}
