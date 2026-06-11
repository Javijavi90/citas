/**
 * AgendlyApp — Calendar JavaScript
 * Full interactive calendar with 10+ years range, event management, day detail panel
 */

// ---- State ----
let currentDate = new Date();
let currentMonth = currentDate.getMonth();
let currentYear = currentDate.getFullYear();
let events = {}; // keyed by 'YYYY-MM-DD'
let selectedDate = null;
let isPastDateVar = false;
let activeCalendarUserId = null; // null = self, else = ID of target user
let currentEventIsPast = false; // Global flag for past event state
/** Vista administrador: todos los eventos de la empresa (API todos_usuarios=1). */
window.crossCalendarMode = false;

function eventCreatorDisplayName(evt) {
    if (!evt) return '';
    var n = (evt.creador_nombre || '').trim();
    var a = (evt.creador_apellido || '').trim();
    var full = (n + ' ' + a).trim();
    return full;
}

function eventChipLabel(evt) {
    var label = evt && evt.nombre_evento ? evt.nombre_evento : 'Evento';
    if (window.crossCalendarMode && eventCreatorDisplayName(evt)) {
        label = label + ' · ' + eventCreatorDisplayName(evt);
    }
    return label;
}

function eventoEsAjenoSoloLectura(evt) {
    if (!window.crossCalendarMode || !evt) return false;
    if (window.APP_DATA && APP_DATA.perfil === 'superadmin') return false;
    var c = evt.usuario_id != null ? parseInt(evt.usuario_id, 10) : null;
    var s = window.APP_DATA && APP_DATA.userId != null ? parseInt(APP_DATA.userId, 10) : null;
    return c != null && s != null && c !== s;
}

window.setCrossCalendarActive = function (on) {
    var adm = window.APP_DATA && APP_DATA.perfil === 'administrador';
    window.crossCalendarMode = !!(on && adm);
    var b = document.getElementById('calCrossBanner');
    if (b) {
        b.style.display = window.crossCalendarMode ? 'flex' : 'none';
    }
    if (!document.getElementById('calPrevMonth')) {
        return;
    }
    renderCalendar(false);
    loadEvents(currentYear, currentMonth, false);
};

/**
 * Al cambiar entre "Agenda" y "Calendario cruzados" en el menú (mismo bloque HTML).
 */
window.applyMainCalendarSection = function (targetSection) {
    if (!document.getElementById('calPrevMonth')) {
        return;
    }
    if (typeof window.switchCalendarUser === 'function') {
        window.switchCalendarUser(null);
    }
    var isCross = targetSection === 'crossAgenda';
    if (typeof window.setCrossCalendarActive === 'function') {
        window.setCrossCalendarActive(isCross);
    }
};

// Helpers para fechas pasadas
function isPastDate(dateStr) {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const [y, m, d] = dateStr.split('-');
    const checkDate = new Date(y, m - 1, d);
    return checkDate < today;
}

function isPastDateTime(dateStr, timeStr) {
    if (!dateStr || !timeStr) return false;
    const now = new Date();
    const [y, m, d] = dateStr.split('-');
    const [h, min] = timeStr.split(':');
    const checkDate = new Date(y, m - 1, d, h, min, 0, 0);
    return checkDate < now;
}

const COLORS = ['color-blue', 'color-green', 'color-purple', 'color-orange', 'color-red'];
const DOT_COLORS = ['blue', 'green', 'purple', 'orange', 'red'];
const MONTH_NAMES = [
    'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
    'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'
];
const MAX_VISIBLE_EVENTS = 3;
const YEAR_RANGE = 12; // Years ahead

let invitadoRowCounter = 0;
let notificacionRowCounter = 0;

/** Debe ir antes de addInvitadoRow (evita ReferenceError al abrir el modal). */
function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    const div = document.createElement('div');
    div.textContent = String(str);
    return div.innerHTML;
}

function isValidEmail(str) {
    if (!str || typeof str !== 'string') return false;
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(str.trim());
}

// ==========================================
// LOGICA DE INVITADOS
// ==========================================

function usuarioEquipoById(uid) {
    const id = parseInt(uid, 10);
    if (!id || !window.APP_DATA || !APP_DATA.usuariosEquipo) {
        return null;
    }
    for (let i = 0; i < APP_DATA.usuariosEquipo.length; i++) {
        if (parseInt(APP_DATA.usuariosEquipo[i].id, 10) === id) {
            return APP_DATA.usuariosEquipo[i];
        }
    }
    return null;
}

function buildUsuarioEquipoSelectOptions(selectedId) {
    const sel = parseInt(selectedId, 10) || 0;
    let opts = '<option value="">Sin vincular (invitado externo)</option>';
    if (!window.APP_DATA || !APP_DATA.usuariosEquipo || !APP_DATA.usuariosEquipo.length) {
        return opts;
    }
    for (let i = 0; i < APP_DATA.usuariosEquipo.length; i++) {
        const u = APP_DATA.usuariosEquipo[i];
        const id = parseInt(u.id, 10);
        let label = '';
        label = ((u.nombre || '') + ' ' + (u.apellido || '')).trim();
        const selAttr = id === sel ? ' selected' : '';
        opts += '<option value="' + id + '"' + selAttr + '>' + escapeHtml(label || ('Usuario #' + id)) + '</option>';
    }
    return opts;
}

function invColaboradorChange(selectEl) {
    const row = selectEl.closest('.invitado-row');
    if (!row) return;
    const uid = selectEl.value ? parseInt(selectEl.value, 10) : 0;
    const inpN = row.querySelector('.inv-nombre');
    const inpT = row.querySelector('.inv-telefono');
    const inpC = row.querySelector('.inv-correo');
    if (!uid) {
        return;
    }
    const u = usuarioEquipoById(uid);
    if (!u) return;
    if (inpN) inpN.value = ((u.nombre || '') + ' ' + (u.apellido || '')).trim();
    if (inpT) inpT.value = String(u.telefono || '').replace(/[^0-9]/g, '');
    if (inpC) inpC.value = String(u.correo || '').trim();
}

function addInvitadoRow(data, isModal = false, isPast = false) {
    const listId = isModal ? 'viewInvitadosList' : 'invitadosList';
    const list = document.getElementById(listId);
    if (!list) return;

    if (!isModal) {
        // Container siempre oculto en modal principal
    }

    const idx = ++invitadoRowCounter;
    const nombre = data && data.nombre ? data.nombre : '';
    const telefono = data && data.telefono ? String(data.telefono).replace(/[^0-9]/g, '') : '';
    const correo = data && data.correo ? data.correo : '';
    const uv = data && data.usuario_vinculado_id ? parseInt(data.usuario_vinculado_id, 10) : 0;

    const showTeam =
        window.APP_DATA &&
        APP_DATA.empresaMultiplesUsuarios &&
        APP_DATA.usuariosEquipo &&
        APP_DATA.usuariosEquipo.length > 0;

    let teamBlock = '';
    if (showTeam) {
        const dis = isPast ? 'disabled' : '';
        teamBlock =
            '<div class="form-group" style="margin:0 0 10px 0;">' +
            '<label style="font-size:0.75rem;">Invitar a usuario de la empresa</label>' +
            '<select class="inv-colaborador" ' +
            dis +
            ' onchange="invColaboradorChange(this)">' +
            buildUsuarioEquipoSelectOptions(uv) +
            '</select></div>';
    }

    const wrap = document.createElement('div');
    wrap.className = 'invitado-row';
    wrap.dataset.invitadoRow = String(idx);
    wrap.style.marginBottom = '10px';
    wrap.innerHTML = `
        <div class="invitado-row-head" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <span>Invitado</span>
            <button type="button" class="btn btn-sm btn-outline" onclick="removeInvitadoRow(${idx}, ${isModal})" title="Quitar" ${isPast ? 'disabled style="opacity:0.5; cursor:not-allowed;"' : ''}><i class="fas fa-times"></i></button>
        </div>
        ${teamBlock}
        <div class="form-row-2">
            <div class="form-group" style="margin:0;">
                <label style="font-size:0.75rem;">Nombre</label>
                <input type="text" class="inv-nombre" placeholder="Ej: Juan Pérez" value="${escapeHtml(nombre)}" ${isPast ? 'disabled' : ''}>
            </div>
            <div class="form-group" style="margin:0;">
                <label style="font-size:0.75rem;">WhatsApp</label>
                <input type="text" class="inv-telefono" placeholder="56912345678" value="${escapeHtml(telefono)}" ${isPast ? 'disabled' : ''}>
            </div>
        </div>
        <div class="form-group" style="margin:8px 0 0;">
            <label style="font-size:0.75rem;">Correo</label>
            <input type="text" class="inv-correo" placeholder="correo@ejemplo.com" value="${escapeHtml(correo)}" ${isPast ? 'disabled' : ''}>
        </div>
    `;
    const telInput = wrap.querySelector('.inv-telefono');
    if (telInput) {
        telInput.addEventListener('input', function () {
            this.value = this.value.replace(/[^0-9]/g, '');
        });
    }
    list.appendChild(wrap);

    const colSel = wrap.querySelector('.inv-colaborador');
    if (colSel && uv > 0) {
        invColaboradorChange(colSel);
    }
}

function removeInvitadoRow(rowId, isModal = false) {
    const listId = isModal ? 'viewInvitadosList' : 'invitadosList';
    const list = document.getElementById(listId);
    if (!list) return;
    const row = list.querySelector('[data-invitado-row="' + rowId + '"]');
    if (row) row.remove();
    
    // Si se eliminan todos en el formulario principal, ocultar el contenedor
    if (!isModal && list.children.length === 0) {
        document.getElementById('invitadosContainer').style.display = 'none';
    }
}

function clearInvitadosList(isModal = false) {
    const listId = isModal ? 'viewInvitadosList' : 'invitadosList';
    const list = document.getElementById(listId);
    if (!list) return;
    list.innerHTML = '';
    if (!isModal) {
        document.getElementById('invitadosContainer').style.display = 'none';
    }
}

function renderInvitadosList(invitas, isModal = false, isPast = false) {
    clearInvitadosList(isModal);
    if (invitas && invitas.length > 0) {
        invitas.forEach(function (inv) {
            addInvitadoRow(inv, isModal, isPast);
        });
    }
}

function getInvitadosFromForm(isModal = false) {
    const listId = isModal ? 'viewInvitadosList' : 'invitadosList';
    const list = document.getElementById(listId);
    if (!list) return [];
    const rows = list.querySelectorAll('.invitado-row');
    const out = [];
    rows.forEach(function (row) {
        const nombre = row.querySelector('.inv-nombre') ? row.querySelector('.inv-nombre').value.trim() : '';
        const telefono = row.querySelector('.inv-telefono') ? row.querySelector('.inv-telefono').value.replace(/[^0-9]/g, '') : '';
        const correo = row.querySelector('.inv-correo') ? row.querySelector('.inv-correo').value.trim() : '';
        const colSel = row.querySelector('.inv-colaborador');
        const usuarioVinc = colSel && colSel.value ? parseInt(colSel.value, 10) : 0;
        if (!nombre && !telefono && !correo && !usuarioVinc) return;
        const item = { nombre: nombre, telefono: telefono, correo: correo };
        if (usuarioVinc > 0) {
            item.usuario_vinculado_id = usuarioVinc;
        }
        out.push(item);
    });
    return out;
}

window.appendEmptyInvitadoRow = function (isModal = false) {
    addInvitadoRow(null, isModal, currentEventIsPast);
};

// ==========================================
// MODAL VER INVITADOS
// ==========================================
function openViewInvitadosModal(injectRow) {
    // Guardamos una copia de los datos actuales para poder restaurar si se cierra con X
    window._invitadosBackup = getInvitadosFromForm(false);
    var mainList = getInvitadosFromForm(false);
    renderInvitadosList(mainList, true, currentEventIsPast);

    // Habilitar/deshabilitar botón de agregar en el sub-modal
    const btnAddSub = document.getElementById('btnAddInvitadoSub');
    if (btnAddSub) {
        btnAddSub.disabled = currentEventIsPast;
    }

    if (injectRow && !currentEventIsPast) {
        appendEmptyInvitadoRow(true);
    }
    document.getElementById('viewInvitadosModalOverlay').classList.add('active');
}

function closeViewInvitadosModal() {
    // LISTO: Transfiere los datos del sub-modal al formulario principal
    var modalList = getInvitadosFromForm(true);
    renderInvitadosList(modalList, false);
    
    var btnView = document.getElementById('btnViewInvitados');
    if (btnView) {
        btnView.style.display = modalList.length > 0 ? 'inline-block' : 'none';
    }
    
    document.getElementById('viewInvitadosModalOverlay').classList.remove('active');
}

function discardViewInvitadosModal() {
    // X: Restaura los datos originales sin guardar cambios del sub-modal
    if (window._invitadosBackup) {
        renderInvitadosList(window._invitadosBackup, false);
    }
    document.getElementById('viewInvitadosModalOverlay').classList.remove('active');
}

// ==========================================
// LOGICA DE NOTIFICACIONES
// ==========================================
function addNotificacionRow(data, isModal = false, isPast = false) {
    const listId = isModal ? 'viewNotificacionesList' : 'notificacionesList';
    const list = document.getElementById(listId);
    if (!list) return;

    if (!isModal) {
        // Container siempre oculto en modal principal
    }

    const idx = ++notificacionRowCounter;
    const horas = data && data.horas_antes !== undefined ? data.horas_antes : 0;
    const minutos = data && data.minutos_antes !== undefined ? data.minutos_antes : 0;
    const canal = data && data.canal ? data.canal : 'whatsapp';

    const wrap = document.createElement('div');
    wrap.className = 'notificacion-row';
    wrap.dataset.notificacionRow = String(idx);
    wrap.style.marginBottom = '10px';
    wrap.innerHTML = `
        <div class="invitado-row-head" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
            <span>Notificación</span>
            <button type="button" class="btn btn-sm btn-outline" onclick="removeNotificacionRow(${idx}, ${isModal})" title="Quitar" ${isPast ? 'disabled style="opacity:0.5; cursor:not-allowed;"' : ''}><i class="fas fa-times"></i></button>
        </div>
        <div class="notif-row" style="display: flex; gap: 10px; margin-bottom: 10px;">
            <div class="form-group" style="flex: 1; margin: 0;">
                <label style="font-size:0.75rem;">Horas antes</label>
                <select class="notif-horas form-select" ${isPast ? 'disabled' : ''}>
                    <option value="0" ${horas == 0 ? 'selected' : ''}>0 horas</option>
                    <option value="1" ${horas == 1 ? 'selected' : ''}>1 hora</option>
                    <option value="2" ${horas == 2 ? 'selected' : ''}>2 horas</option>
                    <option value="3" ${horas == 3 ? 'selected' : ''}>3 horas</option>
                    <option value="4" ${horas == 4 ? 'selected' : ''}>4 horas</option>
                    <option value="6" ${horas == 6 ? 'selected' : ''}>6 horas</option>
                    <option value="12" ${horas == 12 ? 'selected' : ''}>12 horas</option>
                    <option value="24" ${horas == 24 ? 'selected' : ''}>24 horas</option>
                </select>
            </div>
            <div class="form-group" style="flex: 1; margin: 0;">
                <label style="font-size:0.75rem;">Minutos antes</label>
                <select class="notif-minutos form-select" ${isPast ? 'disabled' : ''}>
                    <option value="0" ${minutos == 0 ? 'selected' : ''}>0 minutos</option>
                    <option value="5" ${minutos == 5 ? 'selected' : ''}>5 minutos</option>
                    <option value="10" ${minutos == 10 ? 'selected' : ''}>10 minutos</option>
                    <option value="15" ${minutos == 15 ? 'selected' : ''}>15 minutos</option>
                    <option value="30" ${minutos == 30 ? 'selected' : ''}>30 minutos</option>
                    <option value="45" ${minutos == 45 ? 'selected' : ''}>45 minutos</option>
                </select>
            </div>
        </div>
        <div class="form-group" style="margin:0;">
            <label style="font-size:0.75rem;">Canal de recordatorio</label>
            <select class="notif-canal form-select" ${isPast ? 'disabled' : ''}>
                <option value="whatsapp" ${canal === 'whatsapp' ? 'selected' : ''}>WhatsApp</option>
                <option value="correo" ${canal === 'correo' ? 'selected' : ''}>Correo</option>
                <option value="ambos" ${canal === 'ambos' ? 'selected' : ''}>WhatsApp y Correo</option>
                <option value="ninguno" ${canal === 'ninguno' ? 'selected' : ''}>Ninguno</option>
            </select>
        </div>
    `;
    list.appendChild(wrap);
}

function removeNotificacionRow(rowId, isModal = false) {
    const listId = isModal ? 'viewNotificacionesList' : 'notificacionesList';
    const list = document.getElementById(listId);
    if (!list) return;
    const row = list.querySelector('[data-notificacion-row="' + rowId + '"]');
    if (row) row.remove();
    
    if (!isModal && list.children.length === 0) {
        document.getElementById('notificacionesContainer').style.display = 'none';
    }
}

function clearNotificacionesList(isModal = false) {
    const listId = isModal ? 'viewNotificacionesList' : 'notificacionesList';
    const list = document.getElementById(listId);
    if (!list) return;
    list.innerHTML = '';
    if (!isModal) {
        document.getElementById('notificacionesContainer').style.display = 'none';
    }
}

function renderNotificacionesList(notifs, isModal = false, isPast = false) {
    clearNotificacionesList(isModal);
    if (notifs && notifs.length > 0) {
        notifs.forEach(function (n) {
            addNotificacionRow(n, isModal, isPast);
        });
    }
}

function getNotificacionesFromForm(isModal) {
    var isM = isModal ? true : false;
    var listId = isM ? 'viewNotificacionesList' : 'notificacionesList';
    var list = document.getElementById(listId);
    if (!list) return [];
    var rows = list.querySelectorAll('.notificacion-row');
    var out = [];
    rows.forEach(function (row) {
        var horas = parseInt(row.querySelector('.notif-horas').value) || 0;
        var minutos = parseInt(row.querySelector('.notif-minutos').value) || 0;
        var canal = row.querySelector('.notif-canal').value || 'ambos';
        // Si horas y minutos son 0, esta notificación no existe
        if (horas === 0 && minutos === 0) return;
        out.push({ horas_antes: horas, minutos_antes: minutos, canal: canal });
    });
    return out;
}

window.appendEmptyNotificacionRow = function (isModal = false) {
    addNotificacionRow(null, isModal, currentEventIsPast);
};

// ==========================================
// MODAL VER NOTIFICACIONES
// ==========================================
function openViewNotificacionesModal(injectRow) {
    // Guardamos una copia para restaurar si se cierra con X
    window._notificacionesBackup = getNotificacionesFromForm(false);
    var mainList = getNotificacionesFromForm(false);
    renderNotificacionesList(mainList, true, currentEventIsPast);

    // Habilitar/deshabilitar botón de agregar en el sub-modal
    const btnAddSub = document.getElementById('btnAddNotificacionSub');
    if (btnAddSub) {
        btnAddSub.disabled = currentEventIsPast;
    }

    if (injectRow && !currentEventIsPast) {
        appendEmptyNotificacionRow(true);
    }
    document.getElementById('viewNotificacionesModalOverlay').classList.add('active');
}

function closeViewNotificacionesModal() {
    // LISTO: Transfiere los datos del sub-modal al formulario principal
    var modalList = getNotificacionesFromForm(true);
    renderNotificacionesList(modalList, false);
    
    var btnView = document.getElementById('btnViewNotificaciones');
    if (btnView) {
        btnView.style.display = modalList.length > 0 ? 'inline-block' : 'none';
    }
    
    document.getElementById('viewNotificacionesModalOverlay').classList.remove('active');
}

function discardViewNotificacionesModal() {
    // X: Restaura los datos originales sin guardar cambios del sub-modal
    if (window._notificacionesBackup) {
        renderNotificacionesList(window._notificacionesBackup, false);
    }
    document.getElementById('viewNotificacionesModalOverlay').classList.remove('active');
}

/**
 * Si el sub-modal de recordatorios sigue abierto, "Actualizar evento" leia solo
 * la lista oculta del formulario (notificacionesList), no viewNotificacionesList.
 * Sincroniza modal -> principal igual que "Listo", sin cerrar el sub-modal.
 */
function syncViewNotificacionesToMainBeforeSave() {
    var overlay = document.getElementById('viewNotificacionesModalOverlay');
    if (!overlay || !overlay.classList.contains('active')) {
        return;
    }
    var modalList = getNotificacionesFromForm(true);
    renderNotificacionesList(modalList, false);
    var btnView = document.getElementById('btnViewNotificaciones');
    if (btnView) {
        btnView.style.display = modalList.length > 0 ? 'inline-block' : 'none';
    }
}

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
    const grid = document.getElementById('calendarGrid');

    if (!grid) {
        return;
    }

    // Meses / años (solo si los selects existen y siguen vacíos — evita duplicar si init corre dos veces)
    if (monthSelect && monthSelect.options.length === 0) {
        MONTH_NAMES.forEach((name, i) => {
            const opt = document.createElement('option');
            opt.value = i;
            opt.textContent = name;
            monthSelect.appendChild(opt);
        });
    }

    if (yearSelect && yearSelect.options.length === 0) {
        const startYear = new Date().getFullYear() - 1;
        for (let y = startYear; y <= startYear + YEAR_RANGE + 1; y++) {
            const opt = document.createElement('option');
            opt.value = y;
            opt.textContent = y;
            yearSelect.appendChild(opt);
        }
    }

    // Nav buttons (si falta un botón, no bloqueamos el pintado del grid)
    if (prevBtn) {
    prevBtn.addEventListener('click', () => {
        currentMonth--;
        if (currentMonth < 0) {
            currentMonth = 11;
            currentYear--;
        }
        renderCalendar();
        loadEvents(currentYear, currentMonth);
    });
    }

    if (nextBtn) {
    nextBtn.addEventListener('click', () => {
        currentMonth++;
        if (currentMonth > 11) {
            currentMonth = 0;
            currentYear++;
        }
        renderCalendar();
        loadEvents(currentYear, currentMonth);
    });
    }

    // Select dropdowns
    if (monthSelect) {
    monthSelect.addEventListener('change', () => {
        currentMonth = parseInt(monthSelect.value);
        renderCalendar();
        loadEvents(currentYear, currentMonth);
    });
    }

    if (yearSelect) {
    yearSelect.addEventListener('change', () => {
        currentYear = parseInt(yearSelect.value);
        renderCalendar();
        loadEvents(currentYear, currentMonth);
    });
    }

    const userFilter = document.getElementById('calUserFilter');
    if (userFilter) {
        userFilter.addEventListener('change', () => {
            loadEvents(currentYear, currentMonth);
        });
    }

    // Initial render
    renderCalendar();
    loadEvents(currentYear, currentMonth);
}

/* ===========================================
   RENDER CALENDAR
   =========================================== */
function renderCalendar(isSecondary = false) {
    const gridId = isSecondary ? 'secCalendarGrid' : 'calendarGrid';
    const monthYearId = isSecondary ? 'secCalMonthYear' : 'calMonthYear';
    const monthSelectId = isSecondary ? 'secCalMonthSelect' : 'calMonthSelect';
    const yearSelectId = isSecondary ? 'secCalYearSelect' : 'calYearSelect';

    const grid = document.getElementById(gridId);
    if (!grid) return;

    const monthYearDisplay = document.getElementById(monthYearId);
    const monthSelect = document.getElementById(monthSelectId);
    const yearSelect = document.getElementById(yearSelectId);

    if (monthSelect) monthSelect.value = currentMonth;
    if (yearSelect) yearSelect.value = currentYear;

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
        const div = createDayCell(day, true, false, dateStr, [], isSecondary);
        grid.appendChild(div);
    }

    // Current month days
    for (let d = 1; d <= daysInMonth; d++) {
        const dateStr = `${currentYear}-${String(currentMonth + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
        const isToday = dateStr === todayStr;
        const dayEvents = events[dateStr] || [];

        const div = createDayCell(d, false, isToday, dateStr, dayEvents, isSecondary);
        grid.appendChild(div);
    }

    // Next month fill
    const totalCells = grid.children.length;
    const remaining = 42 - totalCells;
    for (let i = 1; i <= remaining; i++) {
        const nextM = currentMonth === 11 ? 0 : currentMonth + 1;
        const nextY = currentMonth === 11 ? currentYear + 1 : currentYear;
        const dateStr = `${nextY}-${String(nextM + 1).padStart(2, '0')}-${String(i).padStart(2, '0')}`;
        const div = createDayCell(i, true, false, dateStr, [], isSecondary);
        grid.appendChild(div);
    }
}

function createDayCell(dayNum, isEmpty, isToday = false, dateStr = '', dayEvents = [], isSecondaryCal = false) {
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
            div.onclick = () => {
                const [y, m, d] = dateStr.split('-');
                currentYear = parseInt(y);
                currentMonth = parseInt(m) - 1;
                selectedDate = dateStr;
                renderCalendar(isSecondaryCal);
            };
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
        chip.textContent = eventChipLabel(dayEvents[i]);
        chip.title = eventChipLabel(dayEvents[i]);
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
    div.onclick = () => {
        onDayClick(dateStr);
    };

    return div;
}

/**
 * Combined click handler for day cells
 * Decides whether to show the detail list or the creation modal
 */
function onDayClick(dateStr) {
    selectDayVisually(dateStr);
    
    // We fetch current events from the global state
    const dayEvents = events[dateStr] || [];
    
    // Si hay eventos O es un día pasado, mostramos el panel de detalles
    if (dayEvents.length > 0 || isPastDate(dateStr)) {
        showDayEvents(dateStr, dayEvents);
    } else {
        // Si no hay eventos y es hoy o futuro, abrimos creación directamente
        openEventModal(dateStr);
    }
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
        fab.classList.add('active'); // Always active
        if (!isPastDate(dateStr)) {
            fab.onclick = () => openEventModal(dateStr);
            fab.style.opacity = '1';
            fab.style.pointerEvents = 'auto';
        } else {
            fab.onclick = null;
            fab.style.opacity = '0.5';
            fab.style.pointerEvents = 'none';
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

    // Si no hay eventos y NO es un día pasado, cerramos (pero el click handler ya previene esto)
    if (dayEvents.length === 0 && !isPastDate(dateStr)) {
        closeDayEvents();
        return;
    }

    // Populate events list
    dayEvents.forEach((evt, index) => {
        const colorClass = DOT_COLORS[index % DOT_COLORS.length];
        const item = document.createElement('div');
        item.className = 'dep-event-item';
        const isPast = isPastDate(dateStr);
        const creatorLine =
            window.crossCalendarMode && eventCreatorDisplayName(evt)
                ? '<div class="dep-creator" style="font-size:0.8rem;color:#64748b;margin-top:4px;">Creador: ' +
                  escapeHtml(eventCreatorDisplayName(evt)) +
                  '</div>'
                : '';
        const showEvtActions = !isPast && !eventoEsAjenoSoloLectura(evt);
        item.innerHTML = `
            <div class="dep-event-dot ${colorClass}"></div>
            <div class="dep-event-info" style="cursor: pointer; width: 100%;" onclick="openEventForEdit(getEventById(${evt.id}))" title="Ver / Editar evento">
                <strong>${escapeHtml(evt.nombre_evento)}</strong>
                <div class="dep-time"><i class="fas fa-clock"></i> ${evt.hora || '--:--'}</div>
                ${creatorLine}
                ${evt.descripcion ? `<div class="dep-desc">${escapeHtml(evt.descripcion)}</div>` : ''}
                ${evt.meeting_link ? (function() {
                    var mt = evt.meeting_type || '';
                    var label = 'Link de reunión';
                    var bg = '#eff6ff';
                    var border = '#dbeafe';
                    var color = '#2563eb';
                    if (mt === 'google_meet') {
                        label = 'Link de Google Meet';
                        bg = '#e8f5e9';
                        border = '#a5d6a7';
                        color = '#0f9d58';
                    } else if (mt === 'zoom') {
                        label = 'Link de Zoom';
                    }
                    return '<div class="dep-zoom-link" style="margin-top:10px; padding:10px; background:' + bg + '; border-radius:8px; border:1px solid ' + border + ';">' +
                        '<a href="' + evt.meeting_link + '" target="_blank" rel="noopener" style="color:' + color + '; text-decoration:none; font-weight:600; font-size:0.9rem; display:flex; align-items:center; gap:8px;">' +
                        '<i class="fas fa-video"></i> ' + label + '</a></div>';
                })() : ''}
            </div>
            ${showEvtActions ? `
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
    // --- Restriccion de Plan (Fase 3) ---
    if (window.APP_DATA && window.APP_DATA.planExpirado) {
        var msgRestriccion = window.APP_DATA.plan === 'inicio_gratis' 
            ? 'Tu plan de prueba ha finalizado. Para seguir agendando, contacta a ventas@bddcomando.net para adquirir un plan definitivo.'
            : 'Tu suscripción ha vencido. Para seguir agendando, contacta a ventas@bddcomando.net para renovar tu plan.';
        
        alertify.alert('Plan Expirado', msgRestriccion, function () {});
        return;
    }

    const modal = document.getElementById('eventModal');
    const titleEl = document.getElementById('eventModalTitle');
    const form = document.getElementById('eventForm');
    const deleteBtn = document.getElementById('btnDeleteEvent');

    if (!modal || !titleEl || !form) return;

    // Reset form
    form.reset();
    document.getElementById('eventId').value = '';
    clearMsg('eventMessage');
    deleteBtn.style.display = 'none';
    document.getElementById('btnSaveEvent').style.display = 'block';
    const btnSpan = document.querySelector('#btnSaveEvent span');
    if (btnSpan) btnSpan.textContent = 'Guardar Evento';

    currentEventIsPast = false; // Reset global flag
    
    // Reset "Agregar" buttons in main modal
    const btnAddInv = document.getElementById('btnMainAddInvitado');
    const btnAddNot = document.getElementById('btnMainAddNotificacion');
    if (btnAddInv) {
        btnAddInv.style.display = 'inline-block';
        btnAddInv.disabled = false;
    }
    if (btnAddNot) {
        btnAddNot.style.display = 'inline-block';
        btnAddNot.disabled = false;
    }

    // Asegurar que los campos estén habilitados
    document.querySelectorAll('#eventForm input, #eventForm select, #eventForm textarea').forEach(el => el.disabled = false);

    // Reset nuevos campos
    const meetingType = document.getElementById('meetingType');
    if (meetingType) meetingType.value = 'presencial';

    document.getElementById('btnViewInvitados').style.display = 'none';
    document.getElementById('btnViewNotificaciones').style.display = 'none';

    renderInvitadosList([]);
    renderNotificacionesList([]);

    if (window.toggleZoomPrompt) window.toggleZoomPrompt();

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

    // --- Restriccion de Plan (Fase 3) ---
    if (window.APP_DATA && window.APP_DATA.planExpirado) {
        var msgRestriccion = window.APP_DATA.plan === 'inicio_gratis' 
            ? 'Tu plan de prueba ha finalizado. Para seguir agendando, contacta a ventas@bddcomando.net para adquirir un plan definitivo.'
            : 'Tu suscripción ha vencido. Para seguir agendando, contacta a ventas@bddcomando.net para renovar tu plan.';
        
        alertify.alert('Plan Expirado', msgRestriccion, function () {});
        return;
    }

    const modal = document.getElementById('eventModal');
    const titleEl = document.getElementById('eventModalTitle');
    const deleteBtn = document.getElementById('btnDeleteEvent');

    if (!modal || !titleEl) return;

    clearMsg('eventMessage');

    // Fill form
    document.getElementById('eventId').value = evt.id;
    document.getElementById('eventNombre').value = evt.nombre_evento || '';
    document.getElementById('eventFecha').value = evt.fecha || '';
    document.getElementById('eventHora').value = evt.hora || '';
    document.getElementById('eventDescripcion').value = evt.descripcion || '';

    // Rellenar nuevos campos
    if (document.getElementById('meetingType')) {
        document.getElementById('meetingType').value = evt.meeting_type || 'presencial';
    }
    
    // Ocultar botones de "Ver" por defecto hasta saber si hay items
    document.getElementById('btnViewInvitados').style.display = 'none';
    document.getElementById('btnViewNotificaciones').style.display = 'none';

    const isPast = isPastDateTime(evt.fecha, evt.hora);
    const readOnlyAjeno = eventoEsAjenoSoloLectura(evt);
    const bloquearEdicion = isPast || readOnlyAjeno;
    currentEventIsPast = isPast;

    if (evt.invitados && evt.invitados.length > 0) {
        renderInvitadosList(evt.invitados, false, isPast);
        document.getElementById('invitadosContainer').style.display = 'none'; // Se oculta en el modal principal, solo se usa para mantener los datos
        document.getElementById('btnViewInvitados').style.display = 'inline-block';
    } else {
        var legacy = [];
        var ln = evt.invitado_nombre || '';
        var lt = evt.invitado_telefono || '';
        var lc = evt.invitado_correo || evt.cliente_correo || '';
        if (ln || lt || lc) {
            legacy.push({ nombre: ln, telefono: lt, correo: lc });
        }
        renderInvitadosList(legacy, false, isPast);
        document.getElementById('invitadosContainer').style.display = 'none';
    }
    
    if (evt.notificaciones_config && evt.notificaciones_config.length > 0) {
        renderNotificacionesList(evt.notificaciones_config, false, isPast);
        document.getElementById('notificacionesContainer').style.display = 'none';
        document.getElementById('btnViewNotificaciones').style.display = 'inline-block';
    } else {
        var legacyNotif = [];
        var nh_val = evt.notif_horas !== null && evt.notif_horas !== undefined ? parseInt(evt.notif_horas, 10) : 0;
        var nm_val = evt.notif_minutos !== null && evt.notif_minutos !== undefined ? parseInt(evt.notif_minutos, 10) : 0;
        var nc_val = evt.notif_canal || 'ambos';
        // BD legacy: horas>0 con canal 'ninguno' no generaba filas al guardar; tratamos como ambos.
        if ((nh_val > 0 || nm_val > 0) && (!nc_val || nc_val === 'ninguno')) {
            nc_val = 'ambos';
        }
        if (nh_val > 0 || nm_val > 0) {
            legacyNotif.push({ horas_antes: nh_val, minutos_antes: nm_val, canal: nc_val });
        }
        
        renderNotificacionesList(legacyNotif, false, isPast);
        document.getElementById('notificacionesContainer').style.display = 'none';
        document.getElementById('btnViewNotificaciones').style.display = legacyNotif.length > 0 ? 'inline-block' : 'none';
    }
    if (window.toggleZoomPrompt) window.toggleZoomPrompt();

    const formInputs = document.querySelectorAll('#eventForm input, #eventForm select, #eventForm textarea');

    if (bloquearEdicion) {
        titleEl.innerHTML = isPast
            ? '<i class="fas fa-eye"></i> Ver Evento'
            : '<i class="fas fa-eye"></i> Ver evento';
        document.getElementById('btnSaveEvent').style.display = 'none';
        deleteBtn.style.display = 'none';
        formInputs.forEach(function (el) {
            el.disabled = true;
        });

        // Disable "Agregar" buttons in main modal instead of hiding
        const btnAddInv = document.getElementById('btnMainAddInvitado');
        const btnAddNot = document.getElementById('btnMainAddNotificacion');
        if (btnAddInv) {
            btnAddInv.style.display = 'inline-block';
            btnAddInv.disabled = true;
        }
        if (btnAddNot) {
            btnAddNot.style.display = 'inline-block';
            btnAddNot.disabled = true;
        }
        if (readOnlyAjeno && !isPast) {
            var nomC = eventCreatorDisplayName(evt);
            showMsg(
                'eventMessage',
                nomC
                    ? 'Solo lectura: este evento fue creado por ' + nomC + '.'
                    : 'Solo lectura: evento de otro usuario.',
                'success'
            );
        }
    } else {
        titleEl.innerHTML = '<i class="fas fa-edit"></i> Editar Evento';
        document.getElementById('btnSaveEvent').style.display = 'block';
        const btnSpan = document.querySelector('#btnSaveEvent span');
        if (btnSpan) btnSpan.textContent = 'Actualizar Evento';
        deleteBtn.style.display = 'inline-flex';
        formInputs.forEach(function (el) {
            el.disabled = false;
        });

        // Enable "Agregar" buttons in main modal
        const btnAddInv = document.getElementById('btnMainAddInvitado');
        const btnAddNot = document.getElementById('btnMainAddNotificacion');
        if (btnAddInv) {
            btnAddInv.style.display = 'inline-block';
            btnAddInv.disabled = false;
        }
        if (btnAddNot) {
            btnAddNot.style.display = 'inline-block';
            btnAddNot.disabled = false;
        }
    }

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

document.addEventListener('DOMContentLoaded', () => {
    // Modal de evento (crear/editar): no cerrar al clic fuera; solo con X o botones.
    // Lista "eventos del día": se puede seguir cerrando haciendo clic en el fondo.
    window.addEventListener('click', function(e) {
        if (e.target.id === 'dayEventsModalOverlay') {
            closeDayEvents();
        }
    });
});


/* ===========================================
   MODAL: resumen al guardar (solo acciones completadas: correo / WA)
   =========================================== */
function saveNotifyEscapeHtml(s) {
    if (s === undefined || s === null) {
        return '';
    }
    return String(s)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function setSaveEventNotifyTitle(fullInnerHtml) {
    var h = document.getElementById('saveEventNotifyTitle');
    if (h) {
        h.innerHTML =
            fullInnerHtml != null && fullInnerHtml !== ''
                ? fullInnerHtml
                : '<i class="fas fa-calendar-check" style="color: #4F6DF5;"></i> Agendamiento guardado';
    }
}

function openSaveEventNotifyLoading(loadingText, titleHtml) {
    var el = document.getElementById('saveEventNotifyModal');
    var body = document.getElementById('saveEventNotifyBody');
    var btn = document.getElementById('saveEventNotifyBtn');
    if (!el || !body) {
        return false;
    }
    if (btn) {
        btn.style.display = 'none';
        btn.onclick = null;
    }
    setSaveEventNotifyTitle(titleHtml != null && titleHtml !== '' ? titleHtml : '');
    el.setAttribute('aria-hidden', 'false');
    var msg = loadingText || 'Guardando agendamiento…';
    body.innerHTML =
        '<div class="save-notify-loading"><i class="fas fa-circle-notch fa-spin"></i> <span>' +
        saveNotifyEscapeHtml(msg) +
        '</span></div>';
    el.classList.add('active');
    return true;
}

function closeSaveEventNotifyModal() {
    var el = document.getElementById('saveEventNotifyModal');
    if (el) {
        el.classList.remove('active');
        el.setAttribute('aria-hidden', 'true');
    }
    setSaveEventNotifyTitle('');
    window._afterSaveEventNotify = null;
}

function saveNotifyEmailLine(data, isUpdate) {
    var sent = data && data.email_sent;
    var skipped = isUpdate && data && data.instant_notify_skipped;
    if (skipped && !sent) {
        return '';
    }
    if (sent) {
        return (
            '<div class="save-notify-line --ok"><i class="fas fa-check-circle"></i> <span><strong>Correo</strong> enviado.</span></div>'
        );
    }
    return '';
}

function saveNotifyWhatsappLine(data, isUpdate) {
    var sent = data && data.whatsapp_sent;
    var skipped = isUpdate && data && data.instant_notify_skipped;
    if (skipped && !sent) {
        return '';
    }
    if (sent) {
        return (
            '<div class="save-notify-line --ok --wa"><i class="fab fa-whatsapp"></i> <span><strong>WhatsApp</strong> enviado.</span></div>'
        );
    }
    return '';
}

/** Avisos cuando el guardado fue OK pero correo/WhatsApp instantaneo fallo (el modal antes los ocultaba). */
function saveNotifyProblemLine_email(data, isUpdate) {
    var skipped = isUpdate && data && data.instant_notify_skipped;
    if (skipped) {
        return '';
    }
    if (data && data.email_sent) {
        return '';
    }
    var err = data && data.email_error ? String(data.email_error).trim() : '';
    if (err === '') {
        return '';
    }
    return (
        '<div class="save-notify-line save-notify-problem" style="margin-top:10px;padding:10px 12px;background:#fffbeb;border:1px solid #fcd34d;border-radius:10px;font-size:0.88rem;color:#78350f;">' +
            '<i class="fas fa-exclamation-triangle" style="margin-right:6px;"></i>' +
            '<strong>Correo</strong> no enviado: <span>' +
            saveNotifyEscapeHtml(err) +
            '</span></div>'
    );
}

function saveNotifyProblemLine_whatsapp(data, isUpdate) {
    var skipped = isUpdate && data && data.instant_notify_skipped;
    if (skipped) {
        return '';
    }
    if (data && data.whatsapp_sent) {
        return '';
    }
    var err = data && data.whatsapp_error ? String(data.whatsapp_error).trim() : '';
    if (err === '') {
        return '';
    }
    return (
        '<div class="save-notify-line save-notify-problem" style="margin-top:10px;padding:10px 12px;background:#fffbeb;border:1px solid #fcd34d;border-radius:10px;font-size:0.88rem;color:#78350f;">' +
            '<i class="fab fa-whatsapp" style="margin-right:6px;color:#78350f;"></i>' +
            '<strong>WhatsApp</strong> no enviado: <span>' +
            saveNotifyEscapeHtml(err) +
            '</span></div>'
    );
}

function saveNotifySoloExitoLineasHtml(strongText) {
    var t = strongText && String(strongText).trim() !== '' ? String(strongText) : 'Guardado correctamente';
    return (
        '<p class="save-notify-line --ok" style="margin:0; padding:12px; background:#ecfdf5; border-radius:10px; border:1px solid #a7f3d0; font-size:0.9rem;">' +
        '<i class="fas fa-check-circle" style="color:#059669"></i> <strong>' +
        saveNotifyEscapeHtml(t) +
        '</strong></p>'
    );
}

function saveNotifyGuardadoFinalLine(isUpdate) {
    var txt = isUpdate ? 'Agendamiento actualizado correctamente' : 'Agendamiento guardado exitosamente';
    return (
        '<div class="save-notify-line --ok" style="margin-top:12px;padding:10px 12px;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;font-size:0.95rem;">' +
        '<i class="fas fa-check-circle" style="color:#059669;margin-right:8px;"></i><strong>' +
        saveNotifyEscapeHtml(txt) +
        '</strong></div>'
    );
}

function showSaveEventNotifyResult(data, isUpdate, onDone) {
    var el = document.getElementById('saveEventNotifyModal');
    var body = document.getElementById('saveEventNotifyBody');
    var btn = document.getElementById('saveEventNotifyBtn');
    if (!el || !body) {
        if (typeof onDone === 'function') {
            onDone();
        }
        return;
    }
    window._afterSaveEventNotify = onDone;
    setSaveEventNotifyTitle(
        isUpdate
            ? '<i class="fas fa-pen-to-square" style="color: #4F6DF5;"></i> Agendamiento actualizado'
            : '<i class="fas fa-calendar-check" style="color: #4F6DF5;"></i> Agendamiento guardado'
    );

    if (data && data.background_notify) {
        body.innerHTML = isUpdate
            ? saveNotifySoloExitoLineasHtml('Cambios guardados')
            : saveNotifySoloExitoLineasHtml();
        if (btn) {
            btn.style.display = 'inline-block';
            btn.onclick = function () {
                closeSaveEventNotifyModal();
                if (typeof window._afterSaveEventNotify === 'function') {
                    var fnBg = window._afterSaveEventNotify;
                    window._afterSaveEventNotify = null;
                    fnBg();
                }
            };
        }
        return;
    }

    if (btn) {
        btn.style.display = 'none';
    }

    function finishSaveNotifyBtn() {
        if (btn) {
            btn.style.display = 'inline-block';
            btn.onclick = function () {
                closeSaveEventNotifyModal();
                if (typeof window._afterSaveEventNotify === 'function') {
                    var fn2 = window._afterSaveEventNotify;
                    window._afterSaveEventNotify = null;
                    fn2();
                }
            };
        }
    }

    if (isUpdate && data && data.instant_notify_skipped) {
        body.innerHTML = saveNotifySoloExitoLineasHtml('Cambios guardados (sin reenviar notificaciones)');
        if (btn) {
            btn.style.display = 'inline-block';
            btn.onclick = function () {
                closeSaveEventNotifyModal();
                if (typeof window._afterSaveEventNotify === 'function') {
                    var fn = window._afterSaveEventNotify;
                    window._afterSaveEventNotify = null;
                    fn();
                }
            };
        }
        return;
    }

    var waBlock = (saveNotifyWhatsappLine(data, isUpdate) || '') + saveNotifyProblemLine_whatsapp(data, isUpdate);
    var emBlock = (saveNotifyEmailLine(data, isUpdate) || '') + saveNotifyProblemLine_email(data, isUpdate);
    if (waBlock === '' && data && data.whatsapp_sent === false) {
        waBlock =
            '<div class="save-notify-line" style="margin:0;padding:8px 12px;background:#f3f4f6;border:1px solid #e5e7eb;border-radius:10px;font-size:0.88rem;color:#374151;">' +
            '<i class="fab fa-whatsapp" style="margin-right:6px;color:#6b7280;"></i><strong>WhatsApp</strong> no se envió.</div>';
    }
    if (emBlock === '' && data && data.email_sent === false) {
        emBlock =
            '<div class="save-notify-line" style="margin:8px 0 0;padding:8px 12px;background:#f3f4f6;border:1px solid #e5e7eb;border-radius:10px;font-size:0.88rem;color:#374151;">' +
            '<i class="fas fa-envelope" style="margin-right:6px;color:#6b7280;"></i><strong>Correo</strong> no se envió.</div>';
    }
    var finalOk = saveNotifyGuardadoFinalLine(isUpdate);

    body.innerHTML = '<div id="saveNotifyStagger" style="margin-top:6px"></div>';
    var holder = document.getElementById('saveNotifyStagger');
    if (!holder) {
        body.innerHTML = waBlock + emBlock + finalOk;
        finishSaveNotifyBtn();
        return;
    }

    var spinWa =
        '<p class="save-notify-line" style="color:#25D366;margin:0 0 6px"><i class="fab fa-whatsapp fa-spin" style="color:#25D366"></i> <span>Enviando <strong>WhatsApp</strong>…</span></p>';
    var spinEm =
        '<p class="save-notify-line" style="color:#4F6DF5;margin:8px 0 6px"><i class="fas fa-cog fa-spin" style="color:#4F6DF5"></i> <span>Enviando <strong>correo</strong>…</span></p>';

    holder.innerHTML = spinWa;
    setTimeout(function () {
        holder.innerHTML = waBlock + spinEm;
        setTimeout(function () {
            holder.innerHTML = waBlock + emBlock;
            setTimeout(function () {
                holder.innerHTML = waBlock + emBlock + finalOk;
                finishSaveNotifyBtn();
            }, 280);
        }, 280);
    }, 240);
}

/**
 * Modal al eliminar: solo indica acciones reales (p. ej. WhatsApp enviado).
 */
function showDeleteEventNotifyResult(data, onDone) {
    var el = document.getElementById('saveEventNotifyModal');
    var body = document.getElementById('saveEventNotifyBody');
    var btn = document.getElementById('saveEventNotifyBtn');
    if (!el || !body) {
        if (typeof onDone === 'function') {
            onDone();
        }
        return;
    }
    window._afterSaveEventNotify = onDone;
    setSaveEventNotifyTitle(
        '<i class="fas fa-trash-alt" style="color: #E11D48;"></i> Agendamiento eliminado'
    );

    var lineWa = saveNotifyWhatsappLine(
        { whatsapp_sent: data.whatsapp_sent, whatsapp_error: data.whatsapp_error || '' },
        false
    );
    var waProblemDel = saveNotifyProblemLine_whatsapp(
        { whatsapp_sent: data.whatsapp_sent, whatsapp_error: data.whatsapp_error || '' },
        false
    );

    if (btn) {
        btn.style.display = 'none';
    }

    function finishDelBtn() {
        if (btn) {
            btn.style.display = 'inline-block';
            btn.onclick = function () {
                closeSaveEventNotifyModal();
                if (typeof window._afterSaveEventNotify === 'function') {
                    var f = window._afterSaveEventNotify;
                    window._afterSaveEventNotify = null;
                    f();
                }
            };
        }
    }

    if (!lineWa || String(lineWa).length === 0) {
        body.innerHTML = saveNotifySoloExitoLineasHtml('Evento eliminado') + waProblemDel;
        finishDelBtn();
        return;
    }

    body.innerHTML = '<div id="saveNotifyStagger" style="margin-top:4px"></div>';
    var holder = document.getElementById('saveNotifyStagger');
    if (!holder) {
        body.innerHTML = lineWa;
        finishDelBtn();
        return;
    }
    holder.innerHTML =
        '<p class="save-notify-line" style="color:#25D366;margin:0 0 4px"><i class="fab fa-whatsapp"></i> <span>Enviando <strong>WhatsApp</strong>…</span></p>';
    setTimeout(function () {
        if (holder) {
            holder.innerHTML = lineWa;
        }
        finishDelBtn();
    }, 400);
}

function syncAgendamientosCounter(count) {
    if (count === undefined || count === null) return;
    if (window.APP_DATA) window.APP_DATA.agendamientosMes = count;
    
    const usageLbl = document.getElementById('usageAgendamientos');
    const trialLbl = document.getElementById('agendamientosTrialCount');
    const max = (window.APP_DATA && window.APP_DATA.planRestrictions) ? parseInt(window.APP_DATA.planRestrictions.max_agendamientos) || 0 : 0;
    
    if (usageLbl) usageLbl.innerText = max > 0 ? (count + ' / ' + max) : (count + ' / ∞');
    if (trialLbl) trialLbl.innerText = count;
}

/* ===========================================
   SAVE EVENT
   =========================================== */
function handleSaveEvent(e) {
    e.preventDefault();
    runEventSaveSubmission(false);
}

function runEventSaveSubmission(confirmarSolapeProximo) {
    // --- Restriccion de Plan (Fase 3) ---
    if (window.APP_DATA && window.APP_DATA.plan === 'inicio_gratis') {
        const eventIdCk = document.getElementById('eventId').value;
        // Solo bloqueamos al CREAR, no al editar
        if (!eventIdCk && window.APP_DATA.agendamientosMes >= 30) {
            alertify.alert(
                'Límite alcanzado',
                'Has alcanzado el límite de 30 agendamientos mensuales. No puedes crear nuevos agendamientos hasta el próximo mes.',
                function () {}
            );
            return;
        }
    } else if (window.APP_DATA && window.APP_DATA.planExpirado) {
        var planName = "Tu plan";
        if (APP_DATA.plan === 'inicio_gratis') planName = "Tu periodo de prueba";
        else if (APP_DATA.plan === 'emprendedor') planName = "Tu plan Emprendedor";
        else if (APP_DATA.plan === 'profesional') planName = "Tu plan Profesional";
        else if (APP_DATA.plan === 'empresarial') planName = "Tu plan Empresarial";

        alertify.alert(
            'Plan Vencido',
            planName + ' ha finalizado. No puedes crear ni modificar agendamientos.',
            function () {}
        );
        return;
    }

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

    if (isPastDateTime(fecha, hora)) {
        showMsg('eventMessage', 'No se puede agendar para una fecha u hora que ya ha pasado.', 'error');
        return;
    }

    const meetingTypeElem = document.getElementById('meetingType');
    const meetingType = meetingTypeElem ? meetingTypeElem.value : 'presencial';
    const invitadosPayload = getInvitadosFromForm();
    var tieneCorreoInvitado = false;
    for (var zi = 0; zi < invitadosPayload.length; zi++) {
        if (isValidEmail(invitadosPayload[zi].correo)) {
            tieneCorreoInvitado = true;
            break;
        }
    }

    if (meetingType === 'zoom' && !tieneCorreoInvitado) {
        showMsg('eventMessage', 'Para Zoom indica al menos un correo válido en los invitados.', 'error');
        return;
    }
    if (meetingType === 'google_meet' && !tieneCorreoInvitado) {
        showMsg('eventMessage', 'Para Google Meet indica al menos un correo válido en los invitados.', 'error');
        return;
    }

    const formData = new FormData();
    formData.append('action', eventId ? 'update' : 'create');
    if (eventId) formData.append('event_id', eventId);
    formData.append('nombre_evento', nombre);
    formData.append('fecha', fecha);
    formData.append('hora', hora);
    formData.append('descripcion', descripcion);
    formData.append('confirmar_solape_hora_proximo', confirmarSolapeProximo ? '1' : '0');

    // Nuevos campos
    if (document.getElementById('meetingType')) {
        formData.append('meeting_type', document.getElementById('meetingType').value);
    }

    formData.append('invitados_json', JSON.stringify(invitadosPayload));

    syncViewNotificacionesToMainBeforeSave();
    const notificacionesPayload = getNotificacionesFromForm(false);
    formData.append('notificaciones_json', JSON.stringify(notificacionesPayload));

    setLoading('btnSaveEvent', true);
    var saveNotifyModalAbierta = openSaveEventNotifyLoading();

    fetch('php/dashboard/agenda.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
        .then((res) => {
            if (res.status === 401) {
                setLoading('btnSaveEvent', false);
                closeSaveEventNotifyModal();
                if (window.handleSessionExpired) {
                    window.handleSessionExpired();
                }
                return;
            }
            return res.text().then((text) => {
                try {
                    return JSON.parse(text);
                } catch (errParse) {
                    throw new Error('Respuesta inválida del servidor: ' + text.substring(0, 180));
                }
            });
        })
        .then((data) => {
            if (!data) {
                return;
            }
            setLoading('btnSaveEvent', false);

            if (data.success && data.agendamientos_mes !== undefined) {
                syncAgendamientosCounter(data.agendamientos_mes);
            }
            if (data.success) {
                var okMsg = eventId ? 'Evento actualizado.' : '¡Evento creado exitosamente!';
                var esNuevoAgendamiento = !eventId;
                var idEventoCreado = data.event_id;

                function mostrarAvisoWhatsappRecordatorio() {
                    if (!data.recordatorio_whatsapp_aviso) {
                        return;
                    }
                    var txt = data.recordatorio_whatsapp_aviso;
                    setTimeout(function () {
                        if (window.alertify) {
                            if (typeof alertify.warning === 'function') {
                                alertify.warning(txt);
                            } else {
                                alertify.alert('Recordatorios WhatsApp', txt);
                            }
                        } else {
                            console.warn(txt);
                        }
                    }, 500);
                }

                function transicionAEdicionTrasCrear() {
                    closeEventModal();
                    var p = loadEventsForCurrentAgenda();
                    var continuarApertura = function () {
                        var ev = getEventById(idEventoCreado);
                        if (ev) {
                            openEventForEdit(ev);
                        }
                        showMsg('eventMessage', okMsg, 'success');
                        mostrarAvisoWhatsappRecordatorio();
                    };
                    if (p && typeof p.then === 'function') {
                        p.then(continuarApertura).catch(continuarApertura);
                    } else {
                        setTimeout(continuarApertura, 200);
                    }
                }

                function despuesDeGuardarExito() {
                    if (esNuevoAgendamiento && idEventoCreado) {
                        transicionAEdicionTrasCrear();
                    } else if (esNuevoAgendamiento) {
                        closeEventModal();
                        showMsg('eventMessage', okMsg, 'success');
                        loadEventsForCurrentAgenda();
                        mostrarAvisoWhatsappRecordatorio();
                    } else {
                        showMsg('eventMessage', okMsg, 'success');
                        loadEventsForCurrentAgenda();
                        mostrarAvisoWhatsappRecordatorio();
                    }
                }

                if (saveNotifyModalAbierta) {
                    if (esNuevoAgendamiento && idEventoCreado) {
                        transicionAEdicionTrasCrear();
                        showSaveEventNotifyResult(data, !!eventId, function () {});
                    } else {
                        showSaveEventNotifyResult(data, !!eventId, despuesDeGuardarExito);
                    }
                } else {
                    despuesDeGuardarExito();
                }
            } else {
                closeSaveEventNotifyModal();
                if (
                    data.overlap_kind === 'cercano' &&
                    data.requiere_confirmacion &&
                    !confirmarSolapeProximo
                ) {
                    var detalle =
                        data.message ||
                        'El colaborador tiene otro agendamiento a menos de una hora de diferencia.';
                    alertify.confirm(
                        'Coincidencia de horario cercana',
                        detalle + ' ¿Deseas agendar de todos modos?',
                        function () {
                            runEventSaveSubmission(true);
                        },
                        function () {}
                    );
                    return;
                }
                showMsg('eventMessage', data.message || 'Error al guardar evento.', 'error');
            }
        })
        .catch(function (err) {
            setLoading('btnSaveEvent', false);
            closeSaveEventNotifyModal();
            var msg = 'No se pudo contactar al servidor. Comprueba tu conexión, recarga la página o intenta de nuevo.';
            if (err && err.message) {
                if (err.message === 'Failed to fetch' || err.name === 'TypeError') {
                    msg =
                        'No hubo respuesta del servidor al guardar (a veces por proxy, firewall o sesión). ' +
                        'Recarga la página, vuelve a iniciar sesión si hace falta y revisa en F12 → Red la petición a agenda.php.';
                } else {
                    msg = err.message;
                }
            }
            showMsg('eventMessage', msg, 'error');
        });
}

/* ===========================================
   DELETE EVENT
   =========================================== */
function handleDeleteEvent() {
    const eventId = document.getElementById('eventId').value;
    if (!eventId) return;

    // --- Restriccion de Plan (Fase 3) ---
    if (window.APP_DATA && window.APP_DATA.planExpirado) {
        var msgRestriccion = window.APP_DATA.plan === 'inicio_gratis' 
            ? 'Tu plan de prueba ha finalizado. No puedes eliminar agendamientos.'
            : 'Tu suscripción ha vencido. No puedes eliminar agendamientos.';
        
        alertify.alert('Plan Expirado', msgRestriccion, function () {});
        return;
    }

    alertify.confirm(
        '¿Estás seguro de que deseas eliminar este evento?',
        function () {
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('event_id', eventId);

            var notifMod = openSaveEventNotifyLoading(
                'Eliminando agendamiento…',
                '<i class="fas fa-trash-alt" style="color: #E11D48;"></i> Procesando'
            );

            fetch('php/dashboard/agenda.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then(res => {
                if (res.status === 401) {
                    closeSaveEventNotifyModal();
                    if (window.handleSessionExpired) window.handleSessionExpired();
                    return;
                }
                return res.json();
            })
            .then(data => {
                if (!data) {
                    return;
                }
                
                if (data.success && data.agendamientos_mes !== undefined) {
                    syncAgendamientosCounter(data.agendamientos_mes);
                }
                
                if (data.success) {
                    closeEventModal();
                    var pr = loadEventsForCurrentAgenda();
                    if (notifMod) {
                        if (pr && typeof pr.then === 'function') {
                            pr.then(function () {
                                showDeleteEventNotifyResult(data, function () {});
                            }).catch(function () {
                                showDeleteEventNotifyResult(data, function () {});
                            });
                        } else {
                            setTimeout(function () {
                                showDeleteEventNotifyResult(data, function () {});
                            }, 0);
                        }
                    }
                } else {
                    closeSaveEventNotifyModal();
                    showMsg('eventMessage', data.message || 'Error al eliminar.', 'error');
                }
            })
            .catch(function () {
                closeSaveEventNotifyModal();
                showMsg('eventMessage', 'Error de conexión.', 'error');
            });
        },
        function () {}
    );
}

function confirmDeleteEvent(eventId) {
    alertify.confirm(
        '¿Estás seguro de que deseas eliminar este evento?',
        function () {
            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('event_id', eventId);

            var notifMod = openSaveEventNotifyLoading(
                'Eliminando agendamiento…',
                '<i class="fas fa-trash-alt" style="color: #E11D48;"></i> Procesando'
            );

            fetch('php/dashboard/agenda.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then(res => {
                if (res.status === 401) {
                    closeSaveEventNotifyModal();
                    if (window.handleSessionExpired) window.handleSessionExpired();
                    return;
                }
                return res.json();
            })
            .then(data => {
                if (!data) {
                    return;
                }
                
                if (data.success && data.agendamientos_mes !== undefined) {
                    syncAgendamientosCounter(data.agendamientos_mes);
                }
                
                if (data.success) {
                    var prc = loadEventsForCurrentAgenda();
                    if (notifMod) {
                        if (prc && typeof prc.then === 'function') {
                            prc.then(function () {
                                showDeleteEventNotifyResult(data, function () {});
                            }).catch(function () {
                                showDeleteEventNotifyResult(data, function () {});
                            });
                        } else {
                            setTimeout(function () {
                                showDeleteEventNotifyResult(data, function () {});
                            }, 0);
                        }
                    }
                } else {
                    closeSaveEventNotifyModal();
                    alertify.error(data.message || 'Error al eliminar evento.');
                }
            })
            .catch(function () {
                closeSaveEventNotifyModal();
                alertify.error('Error de conexión.');
            });
        },
        function () {}
    );
}

/**
 * Misma lógica de vista que al navegar: calendario principal o agenda de otro usuario.
 */
function loadEventsForCurrentAgenda() {
    var sec = typeof activeCalendarUserId !== 'undefined' && activeCalendarUserId != null;
    return loadEvents(currentYear, currentMonth, sec);
}

/* ===========================================
   LOAD EVENTS FROM SERVER
   =========================================== */
function loadEvents(year, month, isSecondary = false) {
    const monthStr = String(month + 1).padStart(2, '0');
    
    let url = `php/dashboard/agenda.php?action=get&year=${year}&month=${monthStr}`;
    
    // Si estamos en la sección secundaria o tenemos un usuario activo
    if (isSecondary && activeCalendarUserId) {
        url += `&user_id=${activeCalendarUserId}`;
    } else if (!isSecondary && window.crossCalendarMode && window.APP_DATA && APP_DATA.perfil === 'administrador') {
        url += '&todos_usuarios=1';
    }

    return fetch(url, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
        .then(res => {
            if (res.status === 401) {
                if (window.handleSessionExpired) window.handleSessionExpired();
                return null;
            }
            return res.text().then(function (text) {
                if (!text || String(text).trim() === '') {
                    console.error('Agenda: respuesta vacia');
                    return { success: false, events: [] };
                }
                try {
                    return JSON.parse(text);
                } catch (e) {
                    console.error('Agenda: no es JSON valido', String(text).substring(0, 500));
                    return { success: false, events: [], _parseError: true };
                }
            });
        })
        .then(data => {
            if (!data) return;
            events = {};
            if (data.success && data.events && Array.isArray(data.events)) {
                data.events.forEach(function (evt) {
                    if (!events[evt.fecha]) events[evt.fecha] = [];
                    events[evt.fecha].push(evt);
                });
            }
            renderCalendar(isSecondary);

            const monthYearId = isSecondary ? 'secCalMonthYear' : 'calMonthYear';
            const monthYearDisplay = document.getElementById(monthYearId);
            if (monthYearDisplay) {
                monthYearDisplay.textContent = `${MONTH_NAMES[currentMonth]} ${currentYear}`;
            }

            if (selectedDate) {
                selectDayVisually(selectedDate);
            }

            const dayModal = document.getElementById('dayEventsModalOverlay');
            if (dayModal && dayModal.classList.contains('active') && selectedDate) {
                showDayEvents(selectedDate, events[selectedDate] || []);
            }
        })
        .catch(function (err) {
            console.error('Error loading events:', err);
            try {
                renderCalendar(isSecondary);
            } catch (e2) {}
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
            chip.textContent = eventChipLabel(dayEvents[i]);
            chip.title = eventChipLabel(dayEvents[i]);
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

        // Update click handler (ahora usa onDayClick centralizado)
        cell.onclick = function () {
            onDayClick(dateStr);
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

/**
 * Resaltar visualmente un día seleccionado
 */
function selectDayVisually(dateStr) {
    if (!dateStr) return;
    selectedDate = dateStr;
    
    // Quitar clase de todos los días (del mes actual o adyacentes)
    const allDays = document.querySelectorAll('.cal-day');
    allDays.forEach(day => day.classList.remove('selected-day'));
    
    // Agregar a fecha seleccionada
    const target = document.querySelector(`.cal-day[data-date="${dateStr}"]`);
    if (target) {
        target.classList.add('selected-day');
    }
}

/**
 * Listeners para el calendario secundario (Ver Otros Agendamientos)
 */
function initSecondaryCalendar() {
    const prevBtn = document.getElementById('secCalPrevMonth');
    const nextBtn = document.getElementById('secCalNextMonth');
    const monthSelect = document.getElementById('secCalMonthSelect');
    const yearSelect = document.getElementById('secCalYearSelect');

    if (!prevBtn) return;

    // Populate month select
    MONTH_NAMES.forEach((name, i) => {
        const opt = document.createElement('option');
        opt.value = i;
        opt.textContent = name;
        if (monthSelect) monthSelect.appendChild(opt);
    });

    // Populate year select
    const startYear = new Date().getFullYear() - 1;
    for (let y = startYear; y <= startYear + YEAR_RANGE + 1; y++) {
        const opt = document.createElement('option');
        opt.value = y;
        opt.textContent = y;
        if (yearSelect) yearSelect.appendChild(opt);
    }

    prevBtn.addEventListener('click', () => {
        currentMonth--;
        if (currentMonth < 0) { currentMonth = 11; currentYear--; }
        renderCalendar(true);
        loadEvents(currentYear, currentMonth, true);
    });

    nextBtn.addEventListener('click', () => {
        currentMonth++;
        if (currentMonth > 11) { currentMonth = 0; currentYear++; }
        renderCalendar(true);
        loadEvents(currentYear, currentMonth, true);
    });

    if (monthSelect) {
        monthSelect.addEventListener('change', () => {
            currentMonth = parseInt(monthSelect.value);
            renderCalendar(true);
            loadEvents(currentYear, currentMonth, true);
        });
    }

    if (yearSelect) {
        yearSelect.addEventListener('change', () => {
            currentYear = parseInt(yearSelect.value);
            renderCalendar(true);
            loadEvents(currentYear, currentMonth, true);
        });
    }
}

window.goOtherToToday = function() {
    const today = new Date();
    currentMonth = today.getMonth();
    currentYear = today.getFullYear();
    selectedDate = formatDate(today);
    renderCalendar(true);
    loadEvents(currentYear, currentMonth, true);
};

// ... existing code ...

/**
 * Cambiar el usuario cuya agenda estamos viendo
 * @param {string|number|null} userId - ID del usuario, o null para volver a uno mismo
 * @param {string} userName - Nombre a mostrar en el informativo
 * @param {boolean} isSecondary - Si estamos en el calendario secundario
 */
window.switchCalendarUser = function(userId, userName, isSecondary = false) {
    activeCalendarUserId = userId;
    
    const banner = document.getElementById('calOtherUserBanner');
    const nameSpan = document.getElementById('calOtherUserName');
    
    if (userId && userId != APP_DATA.userId) {
        activeCalendarUserId = userId;
        if (banner) banner.style.display = 'flex';
        if (nameSpan) nameSpan.textContent = userName || 'Usuario';
    } else {
        activeCalendarUserId = null;
        if (banner) banner.style.display = 'none';
    }

    // Cargar eventos del nuevo mes/usuario
    loadEvents(currentYear, currentMonth, isSecondary);
};
