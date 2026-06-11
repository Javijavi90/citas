/**
 * AgendlyApp — Dashboard JavaScript
 * Handles: sidebar navigation, section switching, client info, admin functions
 */
console.log('Dashboard JS Cargado Correctamente');
console.log('--- V4 --- Vigilante de Sesión');

// ==========================================
// CONTROL DE INACTIVIDAD (Proactivo)
// ==========================================
window.handleSessionExpired = function() {
    console.warn("🚨 MOSTRANDO MODAL DE SESIÓN EXPIRADA");
    var modal = document.getElementById('sessionExpiredModal');
    if (modal) {
        modal.classList.add('active'); 
        modal.style.setProperty('display', 'flex', 'important'); 
        document.body.style.overflow = 'hidden';
    } else {
        window.location.href = 'php/auth/login.php?error=session';
    }
};

setTimeout(function() {
    var sessionLimit = 3600;
    if (window.APP_DATA && window.APP_DATA.sessionLifetime) {
        sessionLimit = parseInt(APP_DATA.sessionLifetime);
    }
    var limit = sessionLimit - 2;
    var idleTime = 0;
    function resetTimer() { idleTime = 0; }
    var eventNames = ['mousedown', 'mousemove', 'keypress', 'scroll', 'touchstart', 'click'];
    for(var i=0; i < eventNames.length; i++) {
        document.addEventListener(eventNames[i], resetTimer, true);
    }
    var idleInterval = setInterval(function() {
        idleTime++;
        if (idleTime >= limit) {
            clearInterval(idleInterval);
            window.handleSessionExpired();
        }
    }, 1000);
}, 500);

document.addEventListener('DOMContentLoaded', function() {
    try {
        initSidebar();
        initSectionSwitching();
        var activeLink = document.querySelector('.sidebar-link.active[data-section]');
        if (activeLink) {
            var section = activeLink.getAttribute('data-section');
            if (section === 'master') loadMasterCompanies();
        }
        loadClientInfo();
        if (typeof initIntegrationListeners === 'function') initIntegrationListeners();
        if (window.APP_DATA) {
            if (typeof APP_DATA.googleMeetConnected === 'undefined') { APP_DATA.googleMeetConnected = false; }
            if (typeof APP_DATA.googleMeetEmail === 'undefined') { APP_DATA.googleMeetEmail = ''; }
            if (typeof updateZoomUI === 'function') { updateZoomUI(!!APP_DATA.zoomConnected); }
            if (typeof updateGoogleMeetUI === 'function') { updateGoogleMeetUI(!!APP_DATA.googleMeetConnected); }
        }
        initMasterConsoleListeners();
        initOtherAgendasListeners();
    } catch (err) {
        console.error('Error al cargar otras agendas:', err);
    }
});

/* ===========================================
   MODAL MANAGEMENT HELPERS
   =========================================== */
function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
    }
}

function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.remove('active');
        document.body.style.overflow = '';
        clearFormMessages();
    }
}

function showMessage(elementId, message, type = 'error') {
    const el = document.getElementById(elementId);
    if (el) {
        el.textContent = message;
        el.className = 'form-message ' + type;
        // Basic styling for feedback types
        if (type === 'success') {
            el.style.color = '#059669';
            el.style.background = '#f0fdf4';
            el.style.padding = '10px';
            el.style.borderRadius = '8px';
            el.style.border = '1px solid #bbf7d0';
        } else {
            el.style.color = '#dc2626';
            el.style.background = '#fef2f2';
            el.style.padding = '10px';
            el.style.borderRadius = '8px';
            el.style.border = '1px solid #fecaca';
        }
    }
}

function clearFormMessages() {
    document.querySelectorAll('.form-message').forEach(el => {
        el.textContent = '';
        el.className = 'form-message';
        el.style.cssText = '';
    });
}

function setLoading(btnId, loading) {
    const btn = document.getElementById(btnId);
    if (btn) {
        if (loading) {
            btn.style.opacity = '0.7';
            btn.disabled = true;
            const originalText = btn.querySelector('span') ? btn.querySelector('span').innerText : btn.innerText;
            btn.setAttribute('data-original-text', originalText);
            if (btn.querySelector('span')) btn.querySelector('span').innerText = 'Enviando...';
        } else {
            btn.style.opacity = '1';
            btn.disabled = false;
            const originalText = btn.getAttribute('data-original-text');
            if (originalText) {
                if (btn.querySelector('span')) btn.querySelector('span').innerText = originalText;
            }
        }
    }
}

/* ===========================================
   PLAN CONSULTATION LOGIC
   =========================================== */
function openPlanConsultation(fromBanner = false) {
    const container = document.getElementById('contactSubjectContainer');
    if (!container) return;

    if (fromBanner) {
        // Create a select dropdown for the 3 paid plans
        container.innerHTML = `
            <select id="contactSubject" name="asunto" class="form-control" style="width:100%; padding:10px; border:1.5px solid #e2e5f0; border-radius:8px; font-family: 'Inter', sans-serif;">
                <option value="" disabled selected>Selecciona un plan de interés</option>
                <option value="Interés en Plan Emprendedor">Plan Emprendedor</option>
                <option value="Interés en Plan Profesional">Plan Profesional</option>
                <option value="Interés en Plan Empresarial">Plan Empresarial</option>
            </select>
        `;
    } else {
        // Revert to readonly input if needed (though dashboard currently only uses banner access)
        container.innerHTML = `
            <input type="text" id="contactSubject" name="asunto" readonly class="form-control" style="width:100%; padding:10px; border:1.5px solid #e2e5f0; border-radius:8px; background: #f8fafc;">
        `;
    }

    openModal('contactModal');
}

function handleContactSubmit(e) {
    e.preventDefault();
    const form = e.target;
    const btn = document.getElementById('contactSubmitBtn');
    
    clearFormMessages();
    setLoading('contactSubmitBtn', true);
    
    // Check if plan is selected if it's a select
    const subjectEl = document.getElementById('contactSubject');
    if (subjectEl && subjectEl.tagName === 'SELECT' && !subjectEl.value) {
        setLoading('contactSubmitBtn', false);
        showMessage('contactMessage', 'Por favor selecciona un plan de interés.', 'error');
        return;
    }

    const xhr = new XMLHttpRequest();
    xhr.open('POST', './php/soporte/enviar_contacto.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    
    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4) {
            setLoading('contactSubmitBtn', false);
            
            try {
                const resp = JSON.parse(xhr.responseText);
                if (resp.success) {
                    showMessage('contactMessage', resp.message || '¡Consulta enviada con éxito! Nos contactaremos pronto.', 'success');
                    setTimeout(function() {
                        closeModal('contactModal');
                        form.reset();
                    }, 3000);
                } else {
                    showMessage('contactMessage', resp.message || 'Error al enviar el mensaje.', 'error');
                }
            } catch (ex) {
                console.error('Respuesta no válida:', xhr.responseText);
                showMessage('contactMessage', 'Error de conexión. Por favor intenta más tarde.', 'error');
            }
        }
    };
    
    const formData = new FormData(form);
    const params = [];
    formData.forEach((value, key) => {
        params.push(encodeURIComponent(key) + '=' + encodeURIComponent(value));
    });
    
    xhr.send(params.join('&'));
}

// Ensure clicking outside closes modals (except critical ones)
document.addEventListener('click', (e) => {
    if (e.target.classList.contains('modal-overlay') && e.target.classList.contains('active')) {
        const id = e.target.id;
        // No cerrar modales con informacion en edicion al hacer clic fuera.
        if (id !== 'sessionExpiredModal' && id !== 'eventModal') {
            closeModal(id);
        }
    }
});

// ESC key to close modals
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        const activeModal = document.querySelector('.modal-overlay.active');
        if (activeModal && activeModal.id !== 'sessionExpiredModal' && activeModal.id !== 'eventModal') {
            closeModal(activeModal.id);
        }
    }
});

function initSidebar() {
    var sidebar = document.getElementById('sidebar');
    var sidebarToggle = document.getElementById('sidebarToggle');
    var sidebarClose = document.getElementById('sidebarClose');
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function() {
            sidebar.classList.add('open');
        });
    }
    if (sidebarClose) {
        sidebarClose.addEventListener('click', function() {
            sidebar.classList.remove('open');
        });
    }
    document.addEventListener('click', function(e) {
        if (window.innerWidth <= 768 && sidebar) {
            if (!sidebar.contains(e.target) && sidebarToggle && !sidebarToggle.contains(e.target)) {
                sidebar.classList.remove('open');
            }
        }
    });
}

/* ===========================================
   SECTION SWITCHING (SPA-like)
   =========================================== */
function initSectionSwitching() {
    var links = document.querySelectorAll('.sidebar-link[data-section]');
    var sections = document.querySelectorAll('.content-section');
    var pageTitle = document.getElementById('pageTitle');
    var titles = {
        'info': 'Información del Usuario',
        'agenda': 'Agenda',
        'crossAgenda': 'Calendario cruzados',
        'admin': 'Administrar',
        'integrations': 'Integraciones',
        'enviosStats': 'Correo y WhatsApp',
        'master': 'Consola Maestra',
        'otherAgendas': 'Ver otros Agendamientos'
    };

    function switchSection(targetSection) {
        try {
            for(var i=0; i < links.length; i++) {
                if (links[i].getAttribute('data-section') === targetSection) {
                    links[i].classList.add('active');
                } else {
                    links[i].classList.remove('active');
                }
            }
            for(var j=0; j < sections.length; j++) {
                sections[j].classList.remove('active');
            }
            var domSection = targetSection;
            if (targetSection === 'crossAgenda') {
                domSection = 'agenda';
            }
            var target = document.getElementById('section' + capitalize(domSection));
            if (target) {
                target.classList.add('active');
                if (targetSection === 'admin') hideAdminSubSection();
                if (targetSection === 'master') loadMasterCompanies();
                if (targetSection === 'enviosStats' && typeof window.initMasterEnviosDates === 'function') {
                    window.initMasterEnviosDates();
                }
                if (targetSection === 'info') loadClientInfo();
                if (targetSection === 'otherAgendas' && typeof backToOtherAgendasList === 'function') {
                    backToOtherAgendasList();
                }
                if ((targetSection === 'agenda' || targetSection === 'crossAgenda') && typeof window.applyMainCalendarSection === 'function') {
                    window.applyMainCalendarSection(targetSection);
                }
            }
            if (pageTitle && titles[targetSection]) {
                pageTitle.textContent = titles[targetSection];
            }
        } catch (e) { console.error(e); }
    }

    for(var k=0; k < links.length; k++) {
        links[k].addEventListener('click', function(e) {
            e.preventDefault();
            var target = this.getAttribute('data-section');

            switchSection(target);
            var sidebar = document.getElementById('sidebar');
            if (sidebar) sidebar.classList.remove('open');
        });
    }

    var activeLink = document.querySelector('.sidebar-link.active[data-section]');
    if (activeLink) {
        switchSection(activeLink.getAttribute('data-section'));
    }
}

function capitalize(str) {
    if (str === 'info') return 'Info';
    if (str === 'agenda') return 'Agenda';
    if (str === 'admin') return 'Admin';
    if (str === 'master') return 'Master';
    if (str === 'enviosStats') return 'EnviosStats';
    if (str === 'integrations') return 'Integrations';
    return str.charAt(0).toUpperCase() + str.slice(1);
}

/* ===========================================
   CLIENT INFO — Load, Edit, Save
   =========================================== */
function loadClientInfo() {
    if (!document.getElementById('sectionInfo')) return;

    fetch('php/dashboard/client_info.php?action=get')
        .then(function(res) { return res.json(); })
        .then(function(data) {
            if (data.success && data.user) {
                document.getElementById('infoNombre').value = data.user.nombre || '';
                document.getElementById('infoApellido').value = data.user.apellido || '';
                document.getElementById('infoCorreo').value = data.user.correo || '';
                document.getElementById('infoTelefono').value = data.user.telefono || '';
            }
        })
        .catch(function(err) {
            console.error('Error loading user info:', err);
        });
}

function loadCompanyInfo() {
    if (!document.getElementById('subSectionCompanyInfo')) return;

    fetch('php/dashboard/client_info.php?action=get')
        .then(function(res) { return res.json(); })
        .then(function(data) {
            if (data.success && data.empresa) {
                document.getElementById('companyNombreEmpresa').value = data.empresa.nombre_empresa || '';
                document.getElementById('companyRif').value = data.empresa.rif || '';
                document.getElementById('companyDireccion').value = data.empresa.direccion || '';
                document.getElementById('companyCorreo').value = data.empresa.correo || '';
            }
        })
        .catch(function(err) {
            console.error('Error loading company info:', err);
        });
}

function toggleEditCompanyInfo() {
    var fields = document.querySelectorAll('#companyInfoForm input');
    var actions = document.getElementById('companyInfoActions');
    var isEditing = !fields[0].disabled;

    if (isEditing) {
        cancelEditCompanyInfo();
    } else {
        fields.forEach(function(f) { f.disabled = false; });
        actions.style.display = 'flex';
        if (document.getElementById('companyInfoMessage')) clearMsg('companyInfoMessage');
    }
}

function cancelEditCompanyInfo() {
    var fields = document.querySelectorAll('#companyInfoForm input');
    var actions = document.getElementById('companyInfoActions');

    fields.forEach(function(f) { f.disabled = true; });
    if (actions) actions.style.display = 'none';
    clearMsg('companyInfoMessage');
    loadCompanyInfo();
}

function saveCompanyInfo(e) {
    e.preventDefault();
    clearMsg('companyInfoMessage');

    var form = document.getElementById('companyInfoForm');
    var formData = new FormData(form);
    formData.append('action', 'update');

    setLoading('btnSaveCompanyInfo', true);

    fetch('php/dashboard/client_info.php', {
        method: 'POST',
        body: formData
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        setLoading('btnSaveCompanyInfo', false);
        if (data.success) {
            showMsg('companyInfoMessage', 'Información de la empresa actualizada correctamente.', 'success');
            loadCompanyInfo();
        } else {
            showMsg('companyInfoMessage', data.message || 'Error al actualizar.', 'error');
        }
    })
    .catch(function(err) {
        setLoading('btnSaveCompanyInfo', false);
        showMsg('companyInfoMessage', 'Error de conexión.', 'error');
    });
}

function cancelEditInfo() {
    const fields = document.querySelectorAll('#infoForm input');
    const actions = document.getElementById('infoActions');
    const btnEdit = document.getElementById('btnEditInfo');

    fields.forEach(f => f.disabled = true);
    actions.style.display = 'none';
    btnEdit.innerHTML = '<i class="fas fa-edit"></i> Editar';
    btnEdit.classList.remove('btn-danger');
    btnEdit.classList.add('btn-outline');

    // Reload original data
    loadClientInfo();
    clearMsg('infoMessage');
}

function saveClientInfo(e) {
    e.preventDefault();
    clearMsg('infoMessage');

    const form = document.getElementById('infoForm');
    const formData = new FormData(form);
    formData.append('action', 'update');

    setLoading('btnSaveInfo', true);

    fetch('php/dashboard/client_info.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        setLoading('btnSaveInfo', false);
        if (data.success) {
            showMsg('infoMessage', 'Información actualizada correctamente.', 'success');
            // Update sidebar company name
            const sidebarEmpresa = document.getElementById('sidebarEmpresa');
            if (sidebarEmpresa) {
                sidebarEmpresa.textContent = document.getElementById('infoEmpresa').value;
            }
            cancelEditInfo();
        } else {
            showMsg('infoMessage', data.message || 'Error al actualizar.', 'error');
        }
    })
    .catch(err => {
        setLoading('btnSaveInfo', false);
        showMsg('infoMessage', 'Error de conexión.', 'error');
    });
}

/* ===========================================
   CHANGE PASSWORD
   =========================================== */
function handleChangePassword(e) {
    e.preventDefault();
    clearMsg('passMessage');

    const actual = document.getElementById('passActual').value;
    const nueva = document.getElementById('passNueva').value;
    const confirm = document.getElementById('passConfirm').value;

    if (nueva.length < 8) {
        showMsg('passMessage', 'La nueva contraseña debe tener al menos 8 caracteres.', 'error');
        return;
    }

    if (nueva !== confirm) {
        showMsg('passMessage', 'Las contraseñas no coinciden.', 'error');
        return;
    }

    setLoading('btnChangePass', true);

    const formData = new FormData();
    formData.append('action', 'change_password');
    formData.append('pass_actual', actual);
    formData.append('pass_nueva', nueva);

    fetch('php/dashboard/admin.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        setLoading('btnChangePass', false);
        if (data.success) {
            showMsg('passMessage', 'Contraseña actualizada correctamente.', 'success');
            document.getElementById('changePassForm').reset();
        } else {
            showMsg('passMessage', data.message || 'Error al cambiar contraseña.', 'error');
        }
    })
    .catch(err => {
        setLoading('btnChangePass', false);
        showMsg('passMessage', 'Error de conexión.', 'error');
    });
}

window.togglePassword = function(inputId, icon) {
    const input = document.getElementById(inputId);
    if (!input) return;
    
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}

/* ===========================================
   ADD USER
   =========================================== */
function handleAddUser(e) {
    e.preventDefault();
    clearMsg('userMessage');

    const nombre = document.getElementById('newNombre') ? document.getElementById('newNombre').value.trim() : '';
    const apellido = document.getElementById('newApellido') ? document.getElementById('newApellido').value.trim() : '';
    const pais = document.getElementById('newPais') ? document.getElementById('newPais').value : '+56';
    const numero = document.getElementById('newTelefono') ? document.getElementById('newTelefono').value.trim() : '';
    const telefono = pais + numero;
    const username = document.getElementById('newUsername') ? document.getElementById('newUsername').value.trim() : '';
    const password = document.getElementById('newPassword') ? document.getElementById('newPassword').value : '';
    const confirm = document.getElementById('confirmPassword') ? document.getElementById('confirmPassword').value : '';
    const correo = document.getElementById('newCorreo') ? document.getElementById('newCorreo').value.trim() : '';
    const perfil = document.getElementById('newPerfil') ? document.getElementById('newPerfil').value : '';

    if (!nombre || !apellido || !correo || !telefono || !username || !password || !confirm || !perfil) {
        showMsg('userMessage', 'Faltan campos por completar. Todos son obligatorios.', 'error');
        return;
    }

    if (password.length < 8) {
        showMsg('userMessage', 'La contraseña debe tener al menos 8 caracteres.', 'error');
        return;
    }

    if (password !== confirm) {
        showMsg('userMessage', 'Las contraseñas no coinciden.', 'error');
        return;
    }

    setLoading('btnAddUser', true);

    const formData = new FormData();
    formData.append('action', 'add_user');
    formData.append('nombre', nombre);
    formData.append('apellido', apellido);
    formData.append('telefono', telefono);
    formData.append('correo', correo);
    formData.append('nombre_usuario', username);
    formData.append('clave', password);
    formData.append('perfil', perfil);
    formData.append('sucursales', pickerSelectedIds.join(',')); // Enviar IDs

    fetch('php/dashboard/admin.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        setLoading('btnAddUser', false);
        if (data.success) {
            showMsg('userMessage', `Usuario "${username}" creado exitosamente como ${perfil}.`, 'success');
            document.getElementById('addUserForm').reset();
        } else {
            showMsg('userMessage', data.message || 'Error al crear usuario.', 'error');
        }
    })
    .catch(err => {
        setLoading('btnAddUser', false);
        showMsg('userMessage', 'Error de conexión.', 'error');
    });
}

function handleAddBranch(e) {
    e.preventDefault();
    clearMsg('branchMessage');

    const nombre = document.getElementById('branchNombre').value.trim();
    const direccion = document.getElementById('branchDireccion').value.trim();
    const responsable = document.getElementById('branchResponsable').value.trim();
    const pais = document.getElementById('branchPais') ? document.getElementById('branchPais').value : '+56';
    const numero = document.getElementById('branchNumero') ? document.getElementById('branchNumero').value.trim() : '';
    const contacto = pais + numero;

    if (!nombre || !direccion || !responsable || !contacto) {
        showMsg('branchMessage', 'Todos los campos son obligatorios.', 'error');
        return;
    }

    setLoading('btnAddBranch', true);

    const formData = new FormData();
    formData.append('action', 'add_branch');
    formData.append('nombre', nombre);
    formData.append('direccion', direccion);
    formData.append('responsable', responsable);
    formData.append('contacto', contacto);
    formData.append('usuarios', pickerSelectedIds.join(',')); // Enviar usuarios seleccionados

    fetch('php/dashboard/admin.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        setLoading('btnAddBranch', false);
        if (data.success) {
            showMsg('branchMessage', `Sucursal "${nombre}" registrada correctamente.`, 'success');
            document.getElementById('addBranchForm').reset();
            pickerSelectedIds = [];
            if(document.getElementById('newBranchUserCount')) document.getElementById('newBranchUserCount').textContent = "0";
        } else {
            showMsg('branchMessage', data.message || 'Error al registrar sucursal.', 'error');
        }
    })
    .catch(err => {
        setLoading('btnAddBranch', false);
        showMsg('branchMessage', 'Error de conexión.', 'error');
    });
}

/* ===========================================
   USER MANAGEMENT (List, Search, Edit)
   =========================================== */
var allUsersArray = [];

function loadUserList() {
    closeEditUser();
    var body = document.getElementById('userListBody');
    var colspan = APP_DATA.perfil === 'superadmin' ? 6 : 5;
    body.innerHTML = '<tr><td colspan="' + colspan + '" style="text-align:center; padding:20px;">Cargando usuarios...</td></tr>';

    var formData = new FormData();
    formData.append('action', 'list_users');

    fetch('php/dashboard/admin.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data.success) {
            allUsersArray = data.data;
            renderUserList(allUsersArray);
        } else {
            body.innerHTML = '<tr><td colspan="5" style="text-align:center; color:red; padding:20px;">' + (data.message || 'Error.') + '</td></tr>';
        }
    });
}

function renderUserList(users) {
    var body = document.getElementById('userListBody');
    body.innerHTML = '';

    if (users.length === 0) {
        var colspan = APP_DATA.perfil === 'superadmin' ? 6 : 5;
        body.innerHTML = '<tr><td colspan="' + colspan + '" style="text-align:center; padding:20px;">No se encontraron usuarios.</td></tr>';
        return;
    }
    users.forEach(function(u) {
        var estaDesactivado = u.esta_desactivado == 1;
        var tr = document.createElement('tr');
        tr.style.cursor = 'pointer';
        tr.style.borderBottom = '1px solid #eee';
        if (estaDesactivado) tr.style.opacity = '0.7';
        tr.ondblclick = function() { openEditUser(u); };
        
        var badgeClass = u.perfil === 'administrador' ? 'badge-primary' : 'badge-secondary';
        var statusBadge = estaDesactivado ? '<span class="badge" style="background:#fee2e2; color:#ef4444;">Desactivado</span>' : '<span class="badge" style="background:#ecfdf5; color:#10b981;">Activo</span>';
        
        var empresaTd = APP_DATA.perfil === 'superadmin' ? '<td style="padding: 12px; color: #64748b; font-size: 0.85rem;">' + (u.nombre_empresa || 'N/A') + '</td>' : '';

        tr.innerHTML = '<td style="padding: 12px;"><strong>' + u.nombre + ' ' + u.apellido + '</strong></td>' +
            empresaTd +
            '<td style="padding: 12px;">' + u.nombre_usuario + '</td>' +
            '<td style="padding: 12px;"><span class="badge ' + badgeClass + '">' + u.perfil + '</span></td>' +
            '<td style="padding: 12px;">' + statusBadge + '</td>' +
            '<td style="padding: 12px;"><button class="btn btn-primary btn-sm" onclick=\'openEditUser(' + JSON.stringify(u) + ')\'><i class="fas fa-edit"></i> Editar</button></td>';
        body.appendChild(tr);
    });
}

function handleUserSearch() {
    var query = document.getElementById('userSearchInput').value.toLowerCase().trim();
    if (!query) {
        renderUserList(allUsersArray);
        return;
    }

    var filtered = allUsersArray.filter(function(u) {
        return (u.nombre.toLowerCase().indexOf(query) !== -1) || 
               (u.apellido.toLowerCase().indexOf(query) !== -1) || 
               (u.correo && u.correo.toLowerCase().indexOf(query) !== -1) || 
               (u.nombre_usuario.toLowerCase().indexOf(query) !== -1) || 
               (u.perfil.toLowerCase().indexOf(query) !== -1);
    });
    renderUserList(filtered);
}

function openEditUser(user) {
    document.getElementById('userListView').style.display = 'none';
    document.getElementById('userEditView').style.display = 'block';

    document.getElementById('editUserId').value = user.id;
    document.getElementById('editNombre').value = user.nombre;
    document.getElementById('editApellido').value = user.apellido;
    document.getElementById('editCorreo').value = user.correo || '';
    
    // Lógica para separar país y número
    const telFull = user.telefono || '';
    let codPais = '+56';
    let telNum = telFull;
    if (telFull.indexOf('+56') === 0) {
        codPais = '+56';
        telNum = telFull.replace('+56', '');
    } else if (telFull.indexOf('+58') === 0) {
        codPais = '+58';
        telNum = telFull.replace('+58', '');
    }
    if (document.getElementById('editPais')) document.getElementById('editPais').value = codPais;
    if (document.getElementById('editTelefono')) document.getElementById('editTelefono').value = telNum;
    document.getElementById('editUsername').value = user.nombre_usuario;
    document.getElementById('editPerfil').value = user.perfil;
    document.getElementById('editPerfil').disabled = (user.perfil === 'superadmin');
    
    // Guardar los IDs de sucursales actuales en un campo temporal para el picker
    const hidden = document.getElementById('editBranchIdsRaw') || document.createElement('input');
    hidden.type = 'hidden';
    hidden.id = 'editBranchIdsRaw';
    hidden.value = user.sucursales || '';
    if (!hidden.parentElement) document.getElementById('editUserForm').appendChild(hidden);

    const idsArr = (user.sucursales || "").split(',').filter(x => x !== "");
    document.getElementById('editBranchCount').textContent = idsArr.length;
    pickerSelectedIds = idsArr.map(s => parseInt(s));

    // Mostrar/Ocultar botones de activación
    const btnDeactivate = document.getElementById('btnDeactivateUser');
    const btnActivate = document.getElementById('btnActivateUser');
    const estaDesactivado = user.esta_desactivado == 1;

    if (btnDeactivate && btnActivate) {
        btnDeactivate.style.display = estaDesactivado ? 'none' : 'block';
        btnActivate.style.display = estaDesactivado ? 'block' : 'none';
        
        // No se puede desactivar a sí mismo
        if (user.id == APP_DATA.userId) {
            btnDeactivate.style.display = 'none';
        }
    }

    // Bloquear campos para plan gratuito (solo se puede editar nombre, apellido, teléfono y contraseña)
    if (APP_DATA.plan === 'inicio_gratis') {
        const disableIds = ['editCorreo', 'editUsername', 'editPerfil'];
        disableIds.forEach(id => { if (document.getElementById(id)) document.getElementById(id).disabled = true; });
        // Deshabilitar botón de sucursales si existe
        const btnSucursales = document.querySelector('#editUserForm button[onclick="openBranchPicker(\'edit\')"]');
        if (btnSucursales) btnSucursales.disabled = true;
        // Ocultar sección de desactivar
        if (document.getElementById('deactivateUserSection')) {
            document.getElementById('deactivateUserSection').style.display = 'none';
        }
    }

    // Clear passwords
    document.getElementById('editPassword').value = '';
    document.getElementById('editConfirmPassword').value = '';
    clearMsg('editUserMessage');
}

window.handleDeactivateUser = function() {
    const id = document.getElementById('editUserId').value;
    const nombre = document.getElementById('editNombre').value;

    alertify.confirm(
        '¿Estás seguro de que deseas DESACTIVAR al usuario "' + nombre + '"? No podrá iniciar sesión.',
        function () {
            const formData = new FormData();
            formData.append('action', 'deactivate_user');
            formData.append('id', id);

            setLoading('btnDeactivateUser', true);

            fetch('php/dashboard/admin.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                setLoading('btnDeactivateUser', false);
                if (data.success) {
                    alertify.success('Usuario desactivado correctamente.');
                    loadUserList();
                } else {
                    alertify.error(data.message || 'Error al desactivar.');
                }
            })
            .catch(function () {
                setLoading('btnDeactivateUser', false);
                alertify.error('Error de conexión.');
            });
        },
        function () {}
    );
};

window.handleActivateUser = function() {
    const id = document.getElementById('editUserId').value;
    
    const formData = new FormData();
    formData.append('action', 'activate_user');
    formData.append('id', id);

    setLoading('btnActivateUser', true);

    fetch('php/dashboard/admin.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        setLoading('btnActivateUser', false);
        if (data.success) {
            alertify.success('Usuario activado correctamente.');
            loadUserList();
        } else {
            alertify.error(data.message || 'Error al activar.');
        }
    })
    .catch(err => {
        setLoading('btnActivateUser', false);
        alertify.error('Error de conexión.');
    });
};

function closeEditUser() {
    document.getElementById('userListView').style.display = 'block';
    document.getElementById('userEditView').style.display = 'none';
}

function handleUpdateUser(e) {
    e.preventDefault();
    clearMsg('editUserMessage');

    const id = document.getElementById('editUserId').value;
    const nombre = document.getElementById('editNombre').value.trim();
    const apellido = document.getElementById('editApellido').value.trim();
    const correo = document.getElementById('editCorreo').value.trim();
    const pais = document.getElementById('editPais') ? document.getElementById('editPais').value : '+56';
    const numero = document.getElementById('editTelefono') ? document.getElementById('editTelefono').value.trim() : '';
    const telefono = pais + numero;
    const username = document.getElementById('editUsername').value.trim();
    const password = document.getElementById('editPassword').value;
    const confirm = document.getElementById('editConfirmPassword').value;
    const perfil = document.getElementById('editPerfil').value;

    if (!nombre || !apellido || !correo || !telefono || !username || !perfil) {
        showMsg('editUserMessage', 'Los campos básicos son obligatorios.', 'error');
        return;
    }

    if (password || confirm) {
        if (password.length < 8) {
            showMsg('editUserMessage', 'La clave debe tener al menos 8 caracteres.', 'error');
            return;
        }
        if (password !== confirm) {
            showMsg('editUserMessage', 'Las claves no coinciden.', 'error');
            return;
        }
    }

    setLoading('btnUpdateUser', true);

    const formData = new FormData();
    formData.append('action', 'update_user');
    formData.append('id', id);
    formData.append('nombre', nombre);
    formData.append('apellido', apellido);
    formData.append('telefono', telefono);
    formData.append('correo', correo);
    formData.append('nombre_usuario', username);
    formData.append('perfil', perfil);
    formData.append('clave', password);
    formData.append('sucursales', pickerSelectedIds.join(',')); // Enviar IDs

    fetch('php/dashboard/admin.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        setLoading('btnUpdateUser', false);
        if (data.success) {
            showMsg('editUserMessage', 'Usuario actualizado correctamente!', 'success');
            setTimeout(() => {
                loadUserList();
            }, 1000);
        } else {
            showMsg('editUserMessage', data.message || 'Error al actualizar.', 'error');
        }
    })
    .catch(err => {
        setLoading('btnUpdateUser', false);
        showMsg('editUserMessage', 'Error de conexión.', 'error');
    });
}

/* ===========================================
   BRANCH MANAGEMENT (List, Search, Edit)
   =========================================== */
let allBranchesArray = [];

function loadBranchList() {
    closeEditBranch();
    var body = document.getElementById('branchListBody');
    var colspan = APP_DATA.perfil === 'superadmin' ? 4 : 3;
    body.innerHTML = '<tr><td colspan="' + colspan + '" style="text-align:center; padding:20px;">Cargando sucursales...</td></tr>';

    var formData = new FormData();
    formData.append('action', 'list_branches');

    fetch('php/dashboard/admin.php', {
        method: 'POST',
        body: formData
    })
    .then(function(res) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
    })
    .then(function(data) {
        if (data.success) {
            allBranchesArray = data.data;
            renderBranchList(allBranchesArray);
        } else {
            body.innerHTML = '<tr><td colspan="3" style="text-align:center; color:red; padding:20px;">' + (data.message || 'Error.') + '</td></tr>';
        }
    })
    .catch(function(err) {
        console.error("Load branches error:", err);
        body.innerHTML = '<tr><td colspan="3" style="text-align:center; color:red; padding:20px;">Error de red: ' + err.message + '</td></tr>';
    });
}

function renderBranchList(branches) {
    var body = document.getElementById('branchListBody');
    body.innerHTML = '';
    if (branches.length === 0) {
        var colspan = APP_DATA.perfil === 'superadmin' ? 4 : 3;
        body.innerHTML = '<tr><td colspan="' + colspan + '" style="text-align:center; padding:20px;">No hay sucursales registradas.</td></tr>';
        return;
    }
    branches.forEach(function(b) {
        var tr = document.createElement('tr');
        tr.style.cursor = 'pointer';
        tr.style.borderBottom = '1px solid #eee';
        tr.ondblclick = function() { openEditBranch(b); };
        
        var empresaTd = APP_DATA.perfil === 'superadmin' ? '<td style="padding: 12px; color: #64748b; font-size: 0.85rem;">' + (b.nombre_empresa || 'N/A') + '</td>' : '';
        
        tr.innerHTML = '<td style="padding: 12px;"><strong>' + b.nombre + '</strong><br><small style="color: #666;">' + b.direccion + '</small></td>' +
            empresaTd +
            '<td style="padding: 12px;">' + b.responsable + '</td>' +
            '<td style="padding: 12px;"><button class="btn btn-primary btn-sm" onclick=\'openEditBranch(' + JSON.stringify(b) + ')\'><i class="fas fa-edit"></i> Editar</button></td>';
        body.appendChild(tr);
    });
}

function handleBranchSearch() {
    var query = document.getElementById('branchSearchInput').value.toLowerCase().trim();
    if (!query) {
        renderBranchList(allBranchesArray);
        return;
    }
    var filtered = allBranchesArray.filter(function(b) {
        return (b.nombre.toLowerCase().indexOf(query) !== -1) || 
               (b.direccion.toLowerCase().indexOf(query) !== -1) || 
               (b.responsable.toLowerCase().indexOf(query) !== -1) ||
               (b.nombre_empresa && b.nombre_empresa.toLowerCase().indexOf(query) !== -1);
    });
    renderBranchList(filtered);
}

function openEditBranch(branch) {
    document.getElementById('branchListView').style.display = 'none';
    document.getElementById('branchEditView').style.display = 'block';

    document.getElementById('editBranchId').value = branch.id;
    document.getElementById('editBranchNombre').value = branch.nombre;
    document.getElementById('editBranchDireccion').value = branch.direccion;
    document.getElementById('editBranchResponsable').value = branch.responsable;
    
    // Separar país y número para sucursal
    const telFull = branch.contacto || '';
    let codPais = '+56';
    let telNum = telFull;
    if (telFull.indexOf('+56') === 0) {
        codPais = '+56';
        telNum = telFull.replace('+56', '');
    } else if (telFull.indexOf('+58') === 0) {
        codPais = '+58';
        telNum = telFull.replace('+58', '');
    }
    if (document.getElementById('editBranchPais')) document.getElementById('editBranchPais').value = codPais;
    if (document.getElementById('editBranchNumero')) document.getElementById('editBranchNumero').value = telNum;
    
    // Precargar usuarios de la sucursal para el picker
    const hidden = document.getElementById('editBranchUserIdsRaw') || document.createElement('input');
    hidden.type = 'hidden';
    hidden.id = 'editBranchUserIdsRaw';
    hidden.value = branch.usuarios || ''; // Recuperado vía GROUP_CONCAT en admin.php
    if (!hidden.parentElement) document.getElementById('editBranchForm').appendChild(hidden);

    const idsArr = (branch.usuarios || "").split(',').filter(x => x !== "");
    if(document.getElementById('editBranchUserCount')) document.getElementById('editBranchUserCount').textContent = idsArr.length;
    pickerSelectedIds = idsArr.map(u => parseInt(u));

    clearMsg('editBranchMessage');
}

function closeEditBranch() {
    document.getElementById('branchListView').style.display = 'block';
    document.getElementById('branchEditView').style.display = 'none';
}

function handleUpdateBranch(e) {
    e.preventDefault();
    clearMsg('editBranchMessage');
    var id = document.getElementById('editBranchId').value;
    var nombre = document.getElementById('editBranchNombre').value.trim();
    var direccion = document.getElementById('editBranchDireccion').value.trim();
    var responsable = document.getElementById('editBranchResponsable').value.trim();
    var pais = document.getElementById('editBranchPais') ? document.getElementById('editBranchPais').value : '+56';
    var numero = document.getElementById('editBranchNumero') ? document.getElementById('editBranchNumero').value.trim() : '';
    var contacto = pais + numero;
    if (!nombre || !direccion || !responsable || !contacto) {
        showMsg('editBranchMessage', 'Todos los campos son obligatorios.', 'error');
        return;
    }
    setLoading('btnUpdateBranch', true);
    var formData = new FormData();
    formData.append('action', 'update_branch');
    formData.append('id', id);
    formData.append('nombre', nombre);
    formData.append('direccion', direccion);
    formData.append('responsable', responsable);
    formData.append('contacto', contacto);
    formData.append('usuarios', pickerSelectedIds.join(','));
    fetch('php/dashboard/admin.php', { method: 'POST', body: formData })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        setLoading('btnUpdateBranch', false);
        if (data.success) {
            showMsg('editBranchMessage', 'Sucursal actualizada!', 'success');
            setTimeout(function() { loadBranchList(); }, 1000);
        } else {
            showMsg('editBranchMessage', data.message || 'Error al actualizar.', 'error');
        }
    })
    .catch(function(err) {
        setLoading('btnUpdateBranch', false);
        showMsg('editBranchMessage', 'Error de conexión de red.', 'error');
    });
}

/* ===========================================
   HELPERS
   =========================================== */
function showMsg(elementId, message, type) {
    if (!type) type = 'error';
    var el = document.getElementById(elementId);
    if (el) {
        el.textContent = message;
        el.className = 'form-message ' + type;
    }
}

function clearMsg(elementId) {
    var el = document.getElementById(elementId);
    if (el) {
        el.textContent = '';
        el.className = 'form-message';
    }
}

function setLoading(btnId, loading) {
    var btn = document.getElementById(btnId);
    if (!btn) return;
    if (loading) {
        btn.classList.add('loading');
        btn.disabled = true;
    } else {
        btn.classList.remove('loading');
        btn.disabled = false;
    }
}

/* ===========================================
   ADMIN NAVIGATION (Sub-sections)
   =========================================== */
window.showAdminSubSection = function(viewId) {
    console.log('Ejecutando showAdminSubSection:', viewId);
    
    if (window.APP_DATA) {
        // Bloqueo para Plan Inicio Gratis (Trial) - REMOVIDO: Ahora es copia de Profesional
        
        // Bloqueo para Plan Emprendedor
        if (APP_DATA.plan === 'emprendedor') {
            if (viewId === 'createBranch' || viewId === 'modifyBranch') {
                alertify.alert(
                    'Plan Emprendedor',
                    'Tu plan actual no permite crear ni modificar sucursales. Para habilitar esta función, contacta a ventas@bddcomando.net para subir a un plan Profesional o Empresarial.',
                    function () {}
                );
                return;
            }
        }
    }

    var mainMenu = document.getElementById('adminMainMenu');
    var subContainer = document.getElementById('adminSubSections');
    var subViews = document.querySelectorAll('.admin-sub-view');

    if (viewId === 'createUser') {
        pickerSelectedIds = [];
        if(document.getElementById('newBranchCount')) document.getElementById('newBranchCount').textContent = "0";
    }
    if (viewId === 'createBranch') {
        pickerSelectedIds = [];
        if(document.getElementById('newBranchUserCount')) document.getElementById('newBranchUserCount').textContent = "0";
    }

    var views = {
        'createUser':       'subSectionCreateUser',
        'modifyUser':       'subSectionModifyUser',
        'createBranch':     'subSectionCreateBranch',
        'modifyBranch':     'subSectionModifyBranch',
        'companyInfo':      'subSectionCompanyInfo',
        'registerCompany':  'subSectionRegisterCompany'
    };

    var targetId = views[viewId] || viewId;
    var targetView = document.getElementById(targetId);

    if (mainMenu && subContainer && targetView) {
        mainMenu.style.display = 'none';
        subContainer.style.display = 'block';
        for(var i=0; i < subViews.length; i++) {
            subViews[i].style.display = 'none';
        }
        targetView.style.display = 'block';

        if (viewId === 'modifyUser') loadUserList();
        else if (viewId === 'modifyBranch') loadBranchList();
        else if (viewId === 'companyInfo') loadCompanyInfo();
    } else {
        console.warn('No se encontraron todos los elementos necesarios:', {mainMenu: !!mainMenu, subContainer: !!subContainer, targetView: !!targetView});
    }
};

window.hideAdminSubSection = function() {
    console.log('Ejecutando hideAdminSubSection');
    var mainMenu = document.getElementById('adminMainMenu');
    var subContainer = document.getElementById('adminSubSections');
    var subViews = document.querySelectorAll('.admin-sub-view');

    if (mainMenu && subContainer) {
        mainMenu.style.display = 'grid'; // Usar grid para mantener el diseño
        subContainer.style.display = 'none';
        for(var i=0; i < subViews.length; i++) {
            subViews[i].style.display = 'none';
        }
    } else {
        console.warn('No se pudieron encontrar los contenedores adminMainMenu o adminSubSections');
    }
};

window.handleRegisterCompany = function(e) {
    e.preventDefault();
    var msg = document.getElementById('registerCompanyMessage');
    var btn = document.getElementById('btnRegisterCompany');

    var clave        = document.getElementById('rcClave').value;
    var claveConfirm = document.getElementById('rcClaveConfirm').value;

    if (msg) msg.innerHTML = '';

    if (clave !== claveConfirm) {
        alertify.error('Las contraseñas no coinciden.');
        return;
    }

    var formData = new FormData();
    formData.append('action',           'register_company');
    formData.append('nombre_empresa',   document.getElementById('rcNombreEmpresa').value);
    formData.append('nombre',           document.getElementById('rcNombre').value);
    formData.append('apellido',         document.getElementById('rcApellido').value);
    formData.append('rif',              document.getElementById('rcRif').value);
    formData.append('telefono_prefijo', document.getElementById('rcTelefonoPrefijo').value);
    formData.append('telefono',         document.getElementById('rcTelefono').value);
    formData.append('direccion',        document.getElementById('rcDireccion').value);
    formData.append('correo',           document.getElementById('rcCorreo').value);
    formData.append('plan',             document.getElementById('rcPlan').value);
    formData.append('clave',            clave);
    formData.append('clave_confirm',    claveConfirm);

    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Registrando...';
    }

    fetch('php/dashboard/admin.php', {
        method: 'POST',
        body: formData,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function(res) {
        return res.text(); // Leer como texto primero para detectar errores PHP
    })
    .then(function(text) {
        var data;
        try {
            data = JSON.parse(text);
        } catch(parseErr) {
            console.error('Respuesta no-JSON del servidor:', text);
            alertify.error('Error del servidor. Revisa la consola para más detalles.');
            return;
        }

        if (data.success) {
            // data.username está en el nivel raíz (jsonResponse hace merge plano)
            var username = data.username || '';
            alertify.success('¡Empresa registrada exitosamente!');
            document.getElementById('registerCompanyForm').reset();
            if (typeof loadMasterCompanies === 'function') loadMasterCompanies();
            if (msg) {
                msg.innerHTML = '<div style="color:#15803d; font-size:0.9rem; padding:12px 16px; background:#f0fdf4; border-radius:10px; border:1px solid #bbf7d0; margin-top:10px;">'
                    + '<i class="fas fa-check-circle" style="margin-right:6px;"></i>'
                    + '<strong>Empresa registrada exitosamente.</strong><br>'
                    + (username ? 'Usuario administrador generado: <code style="background:#dcfce7; padding:2px 8px; border-radius:4px; font-weight:700;">' + username + '</code>' : '')
                    + '</div>';
            }
        } else {
            var errMsg = data.message || 'Error desconocido.';
            alertify.error(errMsg);
            if (msg) {
                msg.innerHTML = '<div style="color:#dc2626; font-size:0.9rem; padding:10px 14px; background:#fef2f2; border-radius:8px; border:1px solid #fecaca; margin-top:10px;">'
                    + '<i class="fas fa-exclamation-circle" style="margin-right:6px;"></i>' + errMsg + '</div>';
            }
        }
    })
    .catch(function(err) {
        console.error('Register company fetch error:', err);
        alertify.error('Error de conexión. Intenta de nuevo.');
    })
    .finally(function() {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-city"></i> Registrar Empresa';
        }
    });
};

function openBranchPicker(mode) {
    pickerMode = mode;
    const overlay = document.getElementById('branchPickerModalOverlay');
    if (!overlay) return;

    // Resetear buscador
    const searchInput = document.getElementById('pickerSearchInput');
    if (searchInput) searchInput.value = '';
    
    overlay.style.display = 'flex';
    
    const titleEl = document.getElementById('pickerTitle');
    const availEl = document.getElementById('availableLabel');
    const assigEl = document.getElementById('assignedLabel');

    // Cambiar a una detección más robusta
    const asignandoUsuarios = (mode.indexOf('branch_users') !== -1);

    if (asignandoUsuarios) {
        titleEl.textContent = "Asignar Usuarios a Sucursal";
        availEl.textContent = "Usuarios Disponibles";
        assigEl.textContent = "Usuarios Asignados";
        
        if (mode === 'edit_branch_users') {
            const inputRaw = document.getElementById('editBranchUserIdsRaw');
            pickerSelectedIds = (inputRaw && inputRaw.value) ? inputRaw.value.split(',').filter(function(x){return x!==""}).map(function(s){return parseInt(s)}) : [];
        }
        // Si es 'new_branch_users', pickerSelectedIds mantiene lo que se haya movido
    } else {
        titleEl.textContent = "Asignar Sucursales a Usuario";
        availEl.textContent = "Sucursales Disponibles";
        assigEl.textContent = "Sucursales Asignadas";
        
        if (mode === 'edit') {
            const inputRaw = document.getElementById('editBranchIdsRaw');
            pickerSelectedIds = (inputRaw && inputRaw.value) ? inputRaw.value.split(',').filter(function(x){return x!==""}).map(function(s){return parseInt(s)}) : [];
        } else if (mode === 'new') {
            // Se mantiene pickerSelectedIds
        }
    }
    
    loadPickerData();
}

function loadPickerData() {
    const asignandoUsuarios = (pickerMode.indexOf('branch_users') !== -1);
    const action = asignandoUsuarios ? 'list_users' : 'list_branches';
    
    console.log("Cargando datos para el picker. Acción:", action);
    const formData = new FormData();
    formData.append('action', action);

    fetch('php/dashboard/admin.php', { method: 'POST', body: formData })
    .then(function(res){ return res.json(); })
    .then(function(data){
        if (data.success) {
            pickerAllItems = data.data; // Guardar copia
            renderPickerLists(pickerAllItems);
        }
    });
}

function handlePickerSearch() {
    const q = document.getElementById('pickerSearchInput').value.toLowerCase().trim();
    if (!q) {
        renderPickerLists(pickerAllItems);
        return;
    }

    const isUserPicker = (pickerMode.indexOf('branch_users') !== -1);
    const filtered = pickerAllItems.filter(function(item) {
        if (isUserPicker) {
            const full = (item.nombre + ' ' + item.apellido + ' ' + item.nombre_usuario).toLowerCase();
            return full.indexOf(q) !== -1;
        } else {
            return item.nombre.toLowerCase().indexOf(q) !== -1;
        }
    });
    
    renderPickerLists(filtered);
}

function renderPickerLists(items) {
    const availableList = document.getElementById('availableBranchesList');
    const assignedList = document.getElementById('assignedBranchesList');
    availableList.innerHTML = '';
    assignedList.innerHTML = '';

    const isUserPicker = (pickerMode.indexOf('branch_users') !== -1);

    items.forEach(function(item) {
        const div = document.createElement('div');
        div.className = 'picker-item';
        
        // Determinar nombre a mostrar
        if (isUserPicker) {
            div.textContent = item.nombre + " " + item.apellido + " (" + item.nombre_usuario + ")";
        } else {
            div.textContent = item.nombre;
        }

        div.onclick = function() { toggleInPicker(item.id); };
        
        if (pickerSelectedIds.includes(parseInt(item.id))) {
            div.classList.add('selected');
            assignedList.appendChild(div);
        } else {
            availableList.appendChild(div);
        }
    });
}

function toggleInPicker(id) {
    const val = parseInt(id);
    const idx = pickerSelectedIds.indexOf(val);
    if (idx === -1) {
        pickerSelectedIds.push(val);
    } else {
        pickerSelectedIds.splice(idx, 1);
    }
    // En lugar de recargar del servidor, solo re-renderizamos con el filtro actual
    handlePickerSearch();
}

function moveAllBranches(dir) {
    if (dir === 'add') {
        pickerSelectedIds = pickerAllItems.map(function(item) { return parseInt(item.id); });
    } else {
        pickerSelectedIds = [];
    }
    handlePickerSearch(); 
}

function confirmBranchSelection() {
    let targetSpanId = "";
    if (pickerMode === 'new') targetSpanId = 'newBranchCount';
    else if (pickerMode === 'edit') targetSpanId = 'editBranchCount';
    else if (pickerMode === 'new_branch_users') targetSpanId = 'newBranchUserCount';
    else if (pickerMode === 'edit_branch_users') targetSpanId = 'editBranchUserCount';

    const countSpan = document.getElementById(targetSpanId);
    if (countSpan) countSpan.textContent = pickerSelectedIds.length;
    
    // Si queremos guardar los IDs temporalmente en un input oculto o variable global
    // Ya lo manejamos con pickerSelectedIds, pero podemos ponerlo en un campo invisible 
    // en el formulario para que handleAdd/handleUpdate lo lean.
    
    closeBranchPicker();
}

function closeBranchPicker() {
    document.getElementById('branchPickerModalOverlay').style.display = 'none';
}
/* ===========================================
   ZOOM INTEGRATION HANDLERS
   =========================================== */
function initIntegrationListeners() {
    window.addEventListener('message', function(event) {
        var d = event.data;
        if (d === 'zoom_connected' || (d && d.agendly_zoom === 'connected')) {
            APP_DATA.zoomConnected = true;
            if (d && d.zoom_email) {
                APP_DATA.zoomEmail = d.zoom_email;
            }
            updateZoomUI(true);
        }
        if (d && d.agendly_meet === 'connected') {
            APP_DATA.googleMeetConnected = true;
            if (d.google_email) {
                APP_DATA.googleMeetEmail = d.google_email;
            }
            updateGoogleMeetUI(true);
        }
    });
}

function updateZoomUI(connected) {
    var badge = document.getElementById('zoomStatusBadge');
    var prompt = document.getElementById('zoomConnectPrompt');
    var meetingTypeEl = document.getElementById('meetingType');
    var meetingType = meetingTypeEl ? meetingTypeEl.value : 'presencial';
    if (badge) {
        if (connected) {
            badge.classList.add('connected');
            badge.querySelector('span').innerText = 'Zoom Activo';
            badge.title = 'Zoom Activo: ' + (APP_DATA.zoomEmail || 'Tu cuenta') + ' - Haz clic para desconectar';
            badge.onclick = function() { handleZoomDisconnect(); };
        } else {
            badge.classList.remove('connected');
            badge.querySelector('span').innerText = 'Conectar Zoom';
            badge.title = 'Zoom Desconectado - Haz clic para conectar';
            badge.onclick = function() { handleZoomConnect(); };
        }
    }
    if (prompt) {
        prompt.style.display = (connected || meetingType !== 'zoom') ? 'none' : 'block';
    }
}

function updateGoogleMeetUI(connected) {
    var badge = document.getElementById('googleMeetStatusBadge');
    var prompt = document.getElementById('googleMeetConnectPrompt');
    var meetingTypeEl = document.getElementById('meetingType');
    var meetingType = meetingTypeEl ? meetingTypeEl.value : 'presencial';
    if (badge) {
        if (connected) {
            badge.classList.add('connected');
            badge.querySelector('span').innerText = 'Meet activo';
            badge.title = 'Google Meet: ' + (APP_DATA.googleMeetEmail || 'tu cuenta') + ' - Haz clic para desconectar';
            badge.onclick = function() { handleGoogleMeetDisconnect(); };
        } else {
            badge.classList.remove('connected');
            badge.querySelector('span').innerText = 'Conectar Meet';
            badge.title = 'Conectar Google Meet - se abre la ventana de Google';
            badge.onclick = function() { handleGoogleMeetConnect(); };
        }
    }
    if (prompt) {
        prompt.style.display = (connected || meetingType !== 'google_meet') ? 'none' : 'block';
    }
}

window.toggleZoomPrompt = function() {
    var meetingType = document.getElementById('meetingType') ? document.getElementById('meetingType').value : 'presencial';
    var promptZ = document.getElementById('zoomConnectPrompt');
    if (promptZ) {
        if (meetingType === 'zoom' && !APP_DATA.zoomConnected) {
            promptZ.style.display = 'block';
        } else {
            promptZ.style.display = 'none';
        }
    }
    var promptG = document.getElementById('googleMeetConnectPrompt');
    if (promptG) {
        if (meetingType === 'google_meet' && !APP_DATA.googleMeetConnected) {
            promptG.style.display = 'block';
        } else {
            promptG.style.display = 'none';
        }
    }
};

window.handleZoomConnect = function() {
    var width = 600, height = 700;
    var left = (window.innerWidth / 2) - (width / 2);
    var top = (window.innerHeight / 2) - (height / 2);
    window.open('php/integrations/zoom_auth.php', 'ZoomAuth', 'width=' + width + ',height=' + height + ',top=' + top + ',left=' + left);
};

window.handleZoomDisconnect = function() {
    alertify.confirm(
        '¿Estás seguro de que deseas desconectar tu cuenta de Zoom?',
        function () {
            fetch('php/dashboard/admin.php?action=disconnect_zoom', {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.success) {
                    APP_DATA.zoomConnected = false;
                    updateZoomUI(false);
                    if (typeof toggleZoomPrompt === 'function') toggleZoomPrompt();
                    alertify.success('Zoom desconectado correctamente.');
                } else {
                    alertify.error('Error: ' + data.message);
                }
            })
            .catch(function (err) {
                console.error('Error disconnecting Zoom:', err);
                alertify.error('Error de conexión.');
            });
        },
        function () {}
    );
};

window.handleGoogleMeetConnect = function() {
    var width = 520;
    var height = 720;
    var left = (window.innerWidth / 2) - (width / 2);
    var top = (window.innerHeight / 2) - (height / 2);
    window.open('php/integrations/google_meet_auth.php', 'GoogleMeetAuth', 'width=' + width + ',height=' + height + ',top=' + top + ',left=' + left);
};

window.handleGoogleMeetDisconnect = function() {
    alertify.confirm(
        '¿Desconectar Google Meet? Se eliminaran los permisos guardados; podras volver a conectar cuando quieras.',
        function () {
            fetch('php/dashboard/admin.php?action=disconnect_google_meet', {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.success) {
                    APP_DATA.googleMeetConnected = false;
                    APP_DATA.googleMeetEmail = '';
                    updateGoogleMeetUI(false);
                    if (typeof toggleZoomPrompt === 'function') toggleZoomPrompt();
                    alertify.success('Google desconectado correctamente.');
                } else {
                    alertify.error('Error: ' + data.message);
                }
            })
            .catch(function (err) {
                console.error('Error disconnecting Google:', err);
                alertify.error('Error de conexion.');
            });
        },
        function () {}
    );
};
/* ===========================================
   CONSOLA MAESTRA (SuperAdmin)
   =========================================== */
var allMasterCompaniesArray = [];
var masterCurrentPage = 1;
var masterPageSize = 10;

function loadMasterCompanies() {
    console.log('--- Cargando Empresas (SuperAdmin) ---');
    var body = document.getElementById('masterCompanyListBody');
    if (body) body.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:20px;"><i class="fas fa-spinner fa-spin"></i> Cargando...</td></tr>';

    fetch('php/dashboard/admin.php?action=list_all_companies', {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data.success) {
            allMasterCompaniesArray = data.data;
            masterFilteredCompanies = data.data; // Inicializar filtrados
            renderMasterCompanyPage(1);
        } else {
            if (body) body.innerHTML = '<tr><td colspan="8" style="text-align:center; color:red; padding:20px;">' + (data.message || 'Error') + '</td></tr>';
        }
    })
    .catch(function(err) {
        console.error('Error:', err);
        if (body) body.innerHTML = '<tr><td colspan="8" style="text-align:center; color:red; padding:20px;">Error de servidor.</td></tr>';
    });
}

function pad2MasterEnvios(n) {
    n = parseInt(n, 10);
    if (isNaN(n)) {
        return '00';
    }
    return (n < 10 ? '0' : '') + n;
}

function formatYmdMasterEnvios(d) {
    return d.getFullYear() + '-' + pad2MasterEnvios(d.getMonth() + 1) + '-' + pad2MasterEnvios(d.getDate());
}

window.initMasterEnviosDates = function() {
    var finEl = document.getElementById('masterEnviosFechaFin');
    var iniEl = document.getElementById('masterEnviosFechaIni');
    if (!finEl || !iniEl) {
        return;
    }
    var d = new Date();
    finEl.value = formatYmdMasterEnvios(d);
    var d0 = new Date(d.getTime());
    d0.setDate(d0.getDate() - 29);
    iniEl.value = formatYmdMasterEnvios(d0);
};

window.runMasterEnviosAnalisis = function() {
    var iniEl = document.getElementById('masterEnviosFechaIni');
    var finEl = document.getElementById('masterEnviosFechaFin');
    var msg = document.getElementById('masterEnviosMsg');
    var tbody = document.getElementById('masterEnviosTableBody');
    var tc = document.getElementById('masterEnviosTotCorreo');
    var tw = document.getElementById('masterEnviosTotWa');
    if (!iniEl || !finEl || !tbody) {
        return;
    }
    var d1 = iniEl.value;
    var d2 = finEl.value;
    if (!d1 || !d2) {
        if (msg) {
            msg.style.color = '#b91c1c';
            msg.textContent = 'Seleccione ambas fechas.';
        }
        return;
    }
    if (msg) {
        msg.style.color = '#475569';
        msg.textContent = 'Cargando...';
    }
    var fd = new FormData();
    fd.append('fecha_inicio', d1);
    fd.append('fecha_fin', d2);
    fetch('php/dashboard/admin.php?action=superadmin_mensajes_envio_stats', {
        method: 'POST',
        body: fd,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (!data.success) {
            if (msg) {
                msg.style.color = '#b91c1c';
                msg.textContent = data.message || 'Error';
            }
            return;
        }
        if (msg) {
            msg.style.color = '#15803d';
            msg.textContent = 'Periodo: ' + d1 + ' — ' + d2;
        }
        var rows = data.by_day || [];
        tbody.innerHTML = '';
        for (var i = 0; i < rows.length; i++) {
            var r = rows[i];
            var tr = document.createElement('tr');
            tr.style.borderBottom = '1px solid #f1f5f9';
            var f = r.fecha ? r.fecha : '';
            var c0 = parseInt(r.correos, 10);
            var w0 = parseInt(r.whatsapp, 10);
            if (isNaN(c0)) {
                c0 = 0;
            }
            if (isNaN(w0)) {
                w0 = 0;
            }
            tr.innerHTML = '<td style="padding:10px 12px; font-size:0.88rem;">' + escapeHtml(f) + '</td>' +
                '<td style="padding:10px 12px; text-align:right; font-size:0.88rem;">' + c0 + '</td>' +
                '<td style="padding:10px 12px; text-align:right; font-size:0.88rem;">' + w0 + '</td>';
            tbody.appendChild(tr);
        }
        var tot = data.totales || {};
        var tcv = parseInt(tot.correos, 10);
        var twv = parseInt(tot.whatsapp, 10);
        if (isNaN(tcv)) {
            tcv = 0;
        }
        if (isNaN(twv)) {
            twv = 0;
        }
        if (tc) {
            tc.textContent = tcv;
        }
        if (tw) {
            tw.textContent = twv;
        }
    })
    .catch(function(err) {
        console.error(err);
        if (msg) {
            msg.style.color = '#b91c1c';
            msg.textContent = 'Error de conexión.';
        }
    });
};

window.handleMasterSearch = function() {
    var query = document.getElementById('masterSearchInput').value.toLowerCase().trim();
    if (!query) {
        masterFilteredCompanies = allMasterCompaniesArray;
    } else {
        var ahora = new Date();
        ahora.setHours(0, 0, 0, 0);

        masterFilteredCompanies = allMasterCompaniesArray.filter(function(c) {
            var plan = c.plan || 'inicio_gratis';
            var planLabel = plan.replace(/_/g, ' ').toLowerCase();
            var creador = ((c.creador_nombre || '') + ' ' + (c.creador_apellido || '')).toLowerCase();
            
            // Calcular estatus simplificado para búsqueda
            var estatus = 'activo';
            var fechaVenc = (plan !== 'inicio_gratis') ? c.fecha_fin_plan : c.expiracion_prueba;
            if (fechaVenc) {
                var vencDate = new Date(fechaVenc.replace(' ', 'T'));
                vencDate.setHours(23, 59, 59, 0);
                var diffMs = vencDate - ahora;
                var diffDias = Math.ceil(diffMs / (1000 * 60 * 60 * 24));
                
                if (diffDias < 0) {
                    var diasGracia = (plan === 'empresarial') ? 7 : 3;
                    if (Math.abs(diffDias) <= diasGracia) estatus = 'gracia';
                    else estatus = 'vencido';
                }
            }

            return (c.nombre_empresa || '').toLowerCase().includes(query) ||
                   (c.correo || '').toLowerCase().includes(query) ||
                   (c.telefono || '').toLowerCase().includes(query) ||
                   planLabel.includes(query) ||
                   creador.includes(query) ||
                   estatus.includes(query);
        });
    }
    renderMasterCompanyPage(1);
};

var masterSortState = { column: '', order: 'asc' };

window.sortMasterCompanies = function(col) {
    if (masterSortState.column === col) {
        masterSortState.order = (masterSortState.order === 'asc' ? 'desc' : 'asc');
    } else {
        masterSortState.column = col;
        masterSortState.order = 'asc';
    }

    masterFilteredCompanies.sort(function(a, b) {
        var valA, valB;

        switch(col) {
            case 'empresa': valA = (a.nombre_empresa || '').toLowerCase(); valB = (b.nombre_empresa || '').toLowerCase(); break;
            case 'correo':  valA = (a.correo || '').toLowerCase(); valB = (b.correo || '').toLowerCase(); break;
            case 'plan':    valA = (a.plan || '').toLowerCase(); valB = (b.plan || '').toLowerCase(); break;
            case 'inicio':  valA = a.fecha_inicio_plan || a.created_at || ''; valB = b.fecha_inicio_plan || b.created_at || ''; break;
            case 'venc':    
                var planA = a.plan || 'inicio_gratis';
                var planB = b.plan || 'inicio_gratis';
                valA = (planA !== 'inicio_gratis' ? a.fecha_fin_plan : a.expiracion_prueba) || '';
                valB = (planB !== 'inicio_gratis' ? b.fecha_fin_plan : b.expiracion_prueba) || '';
                break;
            case 'creador': valA = ((a.creador_nombre || '') + ' ' + (a.creador_apellido || '')).toLowerCase(); valB = ((b.creador_nombre || '') + ' ' + (b.creador_apellido || '')).toLowerCase(); break;
            case 'estatus': valA = (a.estado_plan || '').toLowerCase(); valB = (b.estado_plan || '').toLowerCase(); break;
            default: return 0;
        }

        if (valA < valB) return masterSortState.order === 'asc' ? -1 : 1;
        if (valA > valB) return masterSortState.order === 'asc' ? 1 : -1;
        return 0;
    });

    renderMasterCompanyPage(1);
};

function renderMasterCompanyPage(page) {
    masterCurrentPage = page;
    var dataToRender = masterFilteredCompanies;
    
    var start = (page - 1) * masterPageSize;
    var end = start + masterPageSize;
    var pageData = dataToRender.slice(start, end);
    
    renderMasterCompanyList(pageData);
    renderMasterPagination(dataToRender.length);
}

function renderMasterPagination(totalItems) {
    var container = document.getElementById('masterPagination');
    if (!container) return;
    
    var totalPages = Math.ceil(totalItems / masterPageSize);
    if (totalPages < 1) totalPages = 1;
    
    container.innerHTML = '';
    
    if (totalPages <= 1) return; // No mostrar paginación si hay una sola página
    
    for (var i = 1; i <= totalPages; i++) {
        var btn = document.createElement('button');
        btn.className = 'pagination-btn' + (i === masterCurrentPage ? ' active' : '');
        btn.textContent = i;
        btn.onclick = (function(p) {
            return function() { renderMasterCompanyPage(p); };
        })(i);
        container.appendChild(btn);
    }
}

function renderMasterCompanyList(companies) {
    var body = document.getElementById('masterCompanyListBody');
    if (!body) return;

    if (!companies || companies.length === 0) {
        body.innerHTML = '<tr><td colspan="8" style="text-align:center; padding:20px; color: #64748b;">No se encontraron empresas con los criterios de búsqueda.</td></tr>';
        return;
    }

    body.innerHTML = '';
    companies.forEach(function(c) {
        var row = document.createElement('tr');
        row.style.borderBottom = '1px solid #f1f5f9';
        if (c.estado_plan === 'desactivado') {
            row.style.opacity = '0.65';
            row.style.background = '#fcfcfc';
        }

        var plan = c.plan || 'inicio_gratis';
        var planLabel = plan.replace(/_/g, ' ').toUpperCase();
        var planClass = 'plan-badge-' + plan;
        var esPago = (plan !== 'inicio_gratis');

        // Fechas: Usamos created_at como inicio si no hay fecha_inicio_plan
        var fechaInicio = c.fecha_inicio_plan || c.created_at || null;
        var fechaVenc = esPago ? (c.fecha_fin_plan || null) : (c.expiracion_prueba || null);

        var inicioDisplay = fechaInicio ? formatStringDate(fechaInicio) : '<span style="color:#94a3b8;">Sin fecha</span>';
        var vencDisplay   = fechaVenc   ? formatStringDate(fechaVenc)   : '<span style="color:#94a3b8;">Sin fecha</span>';

        // Calcular estatus
        var estatusHtml = '';
        if (c.estado_plan === 'desactivado') {
            estatusHtml = '<span style="background:#f1f5f9; color:#475569; padding:4px 12px; border-radius:20px; font-size:0.75rem; font-weight:800; border: 1px solid #cbd5e1; display: inline-flex; align-items: center; gap: 4px;"><i class="fas fa-ban" style="font-size:0.7rem;"></i> DESACTIVADO</span>';
        } else if (!fechaVenc) {
            if (!esPago) {
                estatusHtml = '<span style="background:#f1f5f9; color:#64748b; padding:4px 10px; border-radius:20px; font-size:0.75rem; font-weight:700;">PROCESANDO</span>';
            } else {
                estatusHtml = '<span style="background:#dcfce7; color:#15803d; padding:4px 10px; border-radius:20px; font-size:0.75rem; font-weight:700;">ACTIVO</span>';
            }
        } else {
            var ahora = new Date();
            ahora.setHours(0, 0, 0, 0);
            var vencDate = new Date(fechaVenc.replace(' ', 'T'));
            vencDate.setHours(23, 59, 59, 0);
            var diffMs = vencDate - ahora;
            var diffDias = Math.ceil(diffMs / (1000 * 60 * 60 * 24));

            if (diffDias < 0) {
                var diasGracia = 0;
                if (plan === 'emprendedor' || plan === 'profesional') diasGracia = 3;
                else if (plan === 'empresarial') diasGracia = 7;

                if (Math.abs(diffDias) <= diasGracia) {
                    estatusHtml = '<span style="background:#e0f2fe; color:#0369a1; padding:4px 12px; border-radius:20px; font-size:0.72rem; font-weight:800; white-space: nowrap; display: inline-flex; align-items: center; gap: 4px; border: 1px solid #bae6fd;"><i class="fas fa-clock"></i> PERIODO DE GRACIA</span>';
                } else {
                    estatusHtml = '<span style="background:#fee2e2; color:#dc2626; padding:4px 12px; border-radius:20px; font-size:0.75rem; font-weight:800; border: 1px solid #fecaca;">VENCIDO</span>';
                }
            } else if (diffDias <= 7) {
                estatusHtml = '<span style="background:#fef3c7; color:#b45309; padding:4px 12px; border-radius:20px; font-size:0.75rem; font-weight:800; border: 1px solid #fde68a;">' + diffDias + ' DÍAS</span>';
            } else {
                estatusHtml = '<span style="background:#dcfce7; color:#15803d; padding:4px 12px; border-radius:20px; font-size:0.75rem; font-weight:800; border: 1px solid #bbf7d0;">ACTIVO</span>';
            }
        }

        // ÚLTIMA ACTUALIZACIÓN: 30 de Abril - 5:35 PM (Marca para confirmar carga de archivo)
        var creador = (c.creador_nombre) ? (c.creador_nombre + ' ' + (c.creador_apellido || '')) : '<span style="color:#94a3b8; font-style:italic;">Sistema</span>';

        row.innerHTML =
            '<td style="padding: 12px; background: #ffffff;">' +
                '<div style="font-weight: 700; color: #1e293b; font-size: 0.9rem;">' + escapeHtml(c.nombre_empresa) + '</div>' +
            '</td>' +
            '<td style="padding: 12px; color: #1e293b; font-size: 0.85rem; text-align: center; background: #ffffff;">' + escapeHtml(c.correo) + '</td>' +
            '<td style="padding: 12px; color: #1e293b; font-size: 0.85rem; text-align: center; background: #ffffff;">' + (c.telefono ? escapeHtml(c.telefono) : '<span style="color:#cbd5e1;">-</span>') + '</td>' +
            '<td style="padding: 12px; text-align: center; background: #ffffff;">' +
                '<span class="plan-badge ' + planClass + '" style="font-size: 0.7rem; letter-spacing: 0.05em; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; min-width: 100px;">' +
                    '<i class="fas fa-crown" style="margin-right:4px; font-size: 0.65rem;"></i>' + planLabel +
                '</span>' +
            '</td>' +
            '<td style="padding: 12px; font-size: 0.85rem; color: #1e293b; text-align: center; background: #ffffff;">' + inicioDisplay + '</td>' +
            '<td style="padding: 12px; font-size: 0.85rem; font-weight: 600; color: #1e293b; text-align: center; background: #ffffff;">' + vencDisplay + '</td>' +
            '<td style="padding: 12px; text-align: center; background: #ffffff;">' +
                '<div style="display: flex; justify-content: center;">' + estatusHtml + '</div>' +
            '</td>' +
            '<td style="padding: 12px; color: #64748b; font-size: 0.8rem; background: #ffffff; text-align: center;">' + creador + '</td>' +
            '<td style="padding: 12px; text-align: center; background: #ffffff;">' +
                '<button class="btn btn-primary btn-sm" onclick="window.openMasterEditModal(' + c.id + ')" title="Gestionar empresa" style="padding: 6px 12px; font-size: 0.8rem; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 4px rgba(79, 70, 245, 0.2);">' +
                    '<i class="fas fa-edit"></i> <span>Gestionar</span>' +
                '</button>' +
            '</td>';

        body.appendChild(row);
    });
}

function formatStringDate(dateString) {
    if (!dateString) return 'N/A';
    var date = new Date(dateString);
    if (isNaN(date.getTime())) return dateString;
    
    // Formato: DD/MM/YYYY
    var day = String(date.getDate());
    if (day.length < 2) day = '0' + day;
    var month = String(date.getMonth() + 1);
    if (month.length < 2) month = '0' + month;
    var year = date.getFullYear();
    return day + '/' + month + '/' + year;
}

/* ===========================================
   GESTIÓN DE MODAL MAESTRO (Fase 2)
   =========================================== */
window.openMasterEditModal = function(id) {
    console.log('GESTIONAR PLAN: Abriendo para empresa ID:', id);
    var overlay = document.getElementById('modalEditCompanyOverlay');
    var msg = document.getElementById('editCompMessage');
    if (!overlay) return;
    if (msg) msg.innerHTML = '';

    // Resetear sección de historial
    var historySection = document.getElementById('companyPlanHistorySection');
    var historyBtn = document.getElementById('btnToggleHistory');
    if (historySection) historySection.style.display = 'none';
    if (historyBtn) historyBtn.innerHTML = '<i class="fas fa-eye"></i> <span>Ver historial completo</span>';

    fetch('php/dashboard/admin.php?action=get_company_details&id=' + id + '&_t=' + new Date().getTime(), {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Cache-Control': 'no-cache' }
    })
    .then(function(res) {
        if (!res.ok) throw new Error("HTTP " + res.status);
        return res.json();
    })
    .then(function(data) {
        if (data.success) {
            var c = data.data;
            var info = c.plan_info;

            document.getElementById('editCompId').value = c.id;
            document.getElementById('editCompNombre').value = c.nombre_empresa;
            document.getElementById('editCompEmail').value = c.correo;

            // Estado de la empresa (Desactivar / Activar)
            var btnToggle = document.getElementById('btnToggleCompanyStatus');
            var textToggle = document.getElementById('textToggleCompany');
            if (btnToggle && textToggle) {
                if (c.estado_plan === 'desactivado') {
                    btnToggle.style.background = '#3B82F6'; // Azul
                    btnToggle.style.color = '#fff';
                    textToggle.textContent = 'Activar Empresa';
                    btnToggle.dataset.status = 'desactivado';
                } else {
                    btnToggle.style.background = '#EF4444'; // Rojo
                    btnToggle.style.color = '#fff';
                    textToggle.textContent = 'Desactivar Empresa';
                    btnToggle.dataset.status = 'activo';
                }
            }

            var planSelect = document.getElementById('editCompPlan');
            var expGroup = document.getElementById('expiracionGroup');
            var planPagoFields = document.getElementById('planPagoFields');

            if (planSelect) {
                planSelect.value = c.plan || 'inicio_gratis';

                // Funcion para actualizar visibilidad de campos e informacion de gracia
                function actualizarCamposPlan(planVal) {
                    var esPago = (planVal !== 'inicio_gratis');
                    if (expGroup) expGroup.style.display = esPago ? 'none' : 'block';
                    if (planPagoFields) planPagoFields.style.display = esPago ? 'block' : 'none';

                    var graceInfo = document.getElementById('gracePeriodInfo');
                    if (graceInfo) {
                        if (planVal === 'inicio_gratis') {
                            graceInfo.innerHTML = '<i class="fas fa-info-circle"></i> <strong>Plan Prueba:</strong> No aplica periodo de gracia. Las restricciones se aplican inmediatamente al vencer.';
                        } else if (planVal === 'empresarial') {
                            graceInfo.innerHTML = '<i class="fas fa-info-circle"></i> La empresa se encuentra en periodo de gracia por <strong>7 días</strong>, hasta 7 días después de la fecha de vencimiento.';
                        } else {
                            graceInfo.innerHTML = '<i class="fas fa-info-circle"></i> La empresa se encuentra en periodo de gracia por <strong>3 días</strong>, hasta 3 días después de la fecha de vencimiento.';
                        }
                    }
                }

                actualizarCamposPlan(planSelect.value);
                planSelect.onchange = function() {
                    actualizarCamposPlan(this.value);
                };
            }

            // Poblar campo de expiracion para plan gratis
            var expiraEl = document.getElementById('editCompExpira');
            if (expiraEl) {
                expiraEl.value = c.expiracion_prueba ? c.expiracion_prueba.split(' ')[0] : '';
            }

            // Periodo de gracia manual removido por requerimiento. 
            // La informacion informativa se maneja en actualizarCamposPlan.

            // Poblar campos de planes pagos
            var fechaInicioEl = document.getElementById('editCompFechaInicio');
            var fechaFinEl = document.getElementById('editCompFechaFin');
            var reciboEl = document.getElementById('editCompRecibo');

            if (fechaInicioEl) {
                fechaInicioEl.value = c.fecha_inicio_plan ? c.fecha_inicio_plan.split(' ')[0] : '';
                // Auto-calcular fecha fin al cambiar fecha inicio (+1 mes exacto)
                fechaInicioEl.onchange = function() {
                    if (this.value && fechaFinEl) {
                        var partes = this.value.split('-');
                        var anio = parseInt(partes[0]);
                        var mes = parseInt(partes[1]) - 1; // 0-indexed
                        var dia = parseInt(partes[2]);
                        var fechaInicio = new Date(anio, mes, dia);
                        // Sumar 1 mes manteniendo el dia exacto
                        var mesDestino = mes + 1;
                        var anioDestino = anio;
                        if (mesDestino > 11) {
                            mesDestino = 0;
                            anioDestino++;
                        }
                        var fechaFin = new Date(anioDestino, mesDestino, dia);
                        var mm = String(fechaFin.getMonth() + 1);
                        if (mm.length < 2) mm = '0' + mm;
                        var dd = String(fechaFin.getDate());
                        if (dd.length < 2) dd = '0' + dd;
                        fechaFinEl.value = fechaFin.getFullYear() + '-' + mm + '-' + dd;
                    }
                };
            }

            if (fechaFinEl) {
                fechaFinEl.value = c.fecha_fin_plan ? c.fecha_fin_plan.split(' ')[0] : '';
            }

            if (reciboEl) {
                reciboEl.value = c.ultimo_recibo || '';
            }

            // Actualizar barras de uso
            updateModalUsage(info);
            
            overlay.style.setProperty('display', 'flex', 'important');
            overlay.classList.add('active');
        } else {
            alertify.error('Error: ' + (data.message || 'Desconocido'));
        }
    })
    .catch(function(err) {
        console.error('Fetch error:', err);
    });
};

function updateModalUsage(info) {
    if (!info) return;

    // Usuarios
    const uLabel = document.getElementById('usageUsuarios');
    const uBar = document.getElementById('barUsuarios');
    if (uLabel && uBar) {
        const current = info.usuarios_actuales || 0;
        const max = info.max_usuarios || 0;
        const maxLabel = max === 0 ? '∞' : max;
        uLabel.textContent = current + '/' + maxLabel;
        const perc = max === 0 ? 100 : Math.min(100, (current / max) * 100);
        uBar.style.width = perc + '%';
        uBar.className = 'plan-usage-fill' + (perc >= 90 ? ' danger' : (perc >= 70 ? ' warning' : ''));
    }

    // Sucursales
    const sLabel = document.getElementById('usageSucursales');
    const sBar = document.getElementById('barSucursales');
    if (sLabel && sBar) {
        const current = info.sucursales_actuales || 0;
        const max = info.max_sucursales || 0;
        const maxLabel = max === 0 ? '∞' : max;
        sLabel.textContent = current + '/' + maxLabel;
        const perc = max === 0 ? 100 : Math.min(100, (current / max) * 100);
        sBar.style.width = perc + '%';
        sBar.className = 'plan-usage-fill' + (perc >= 90 ? ' danger' : (perc >= 70 ? ' warning' : ''));
    }

    // Agendamientos
    const aLabel = document.getElementById('usageAgendamientos');
    const aBar = document.getElementById('barAgendamientos');
    if (aLabel && aBar) {
        const current = info.agendamientos_actuales || 0;
        const max = info.max_agendamientos || 0;
        const maxLabel = max === 0 ? '∞' : max;
        aLabel.textContent = current + '/' + maxLabel;
        const perc = max === 0 ? 100 : Math.min(100, (current / max) * 100);
        aBar.style.width = perc + '%';
        aBar.className = 'plan-usage-fill' + (perc >= 90 ? ' danger' : (perc >= 70 ? ' warning' : ''));
    }
}

window.closeMasterModal = function() {
    var overlay = document.getElementById('modalEditCompanyOverlay');
    if (overlay) {
        overlay.classList.remove('active');
        // Esperar a que termine la transicion (0.3s) antes de ocultar el display
        setTimeout(function() {
            overlay.style.display = 'none';
        }, 300);
    }
};

function initMasterConsoleListeners() {
    var masterPlanForm = document.getElementById('formEditCompany');
    if (masterPlanForm) {
        masterPlanForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var msg = document.getElementById('editCompMessage');
            var btn = document.getElementById('btnSaveCompany');
            
            var planVal = document.getElementById('editCompPlan').value;
            var esPago = (planVal !== 'inicio_gratis');

            var formData = new FormData();
            formData.append('action', 'update_company_plan');
            formData.append('id', document.getElementById('editCompId').value);
            formData.append('nombre', document.getElementById('editCompNombre').value);
            formData.append('email', document.getElementById('editCompEmail').value);
            formData.append('plan', planVal);

            if (!esPago) {
                // Plan gratis: enviar expiracion
                formData.append('expiracion', document.getElementById('editCompExpira').value);
            } else {
                // Plan pago: enviar fecha inicio y fecha fin (editable por el usuario)
                var fechaInicio = document.getElementById('editCompFechaInicio');
                var fechaFin = document.getElementById('editCompFechaFin');
                if (fechaInicio) formData.append('fecha_inicio_plan', fechaInicio.value);
                if (fechaFin && fechaFin.value) formData.append('fecha_fin_plan', fechaFin.value);
                
                // Enviar numero de recibo si existe
                var recibo = document.getElementById('editCompRecibo');
                if (recibo && recibo.value.trim()) formData.append('numero_recibo', recibo.value.trim());
            }

            // Preservar estado desactivado/activo si existe
            var btnToggle = document.getElementById('btnToggleCompanyStatus');
            if (btnToggle && btnToggle.dataset.status) {
                formData.append('estado_plan_actual', btnToggle.dataset.status);
            }

            if (btn) btn.disabled = true;
            
            fetch('php/dashboard/admin.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (btn) btn.disabled = false;
                if (data.success) {
                    alertify.success('Empresa actualizada correctamente.');
                    closeMasterModal();
                    loadMasterCompanies();
                } else {
                    if (msg) {
                        msg.innerHTML = '<div style="color:red; font-size:0.85rem;">' + data.message + '</div>';
                    } else {
                        alertify.error('Error: ' + data.message);
                    }
                }
            })
            .catch(function(err) {
                if (btn) btn.disabled = false;
                alertify.error('Error de conexión.');
            });
        });
    }
}

// Eliminado: filterUsersByCompany por requerimiento del usuario.

/**
 * Listeners para la funcionalidad de Ver otros Agendamientos (Admin)
 */
function initOtherAgendasListeners() {
    var menuOther = document.getElementById('menuOtherAgendas');
    if (menuOther) {
        menuOther.addEventListener('click', function(e) {
            e.preventDefault();
            openOtherAgendasModal();
        });
    }

    var btnConfirm = document.getElementById('btnConfirmOtherAgenda');
    if (btnConfirm) {
        btnConfirm.addEventListener('click', function() {
            var select = document.getElementById('selOtherAgendaUser');
            if (!select) return;

            var userId = select.value;
            var userName = select.options[select.selectedIndex].getAttribute('data-name');

            if (typeof window.switchCalendarUser === 'function') {
                window.switchCalendarUser(userId, userName);
                
                // Cambiar a la sección de agenda directamente sin disparar el reset por click
                switchSection('agenda');
            }
            closeModal('otherAgendasModal');
        });
    }

    var btnChange = document.getElementById('btnChangeOtherUser');
    if (btnChange) {
        btnChange.addEventListener('click', function() {
            openOtherAgendasModal();
        });
    }

    // Inicializar el calendario secundario
    if (typeof initSecondaryCalendar === 'function') {
        initSecondaryCalendar();
    }
}

/**
 * Buscador de usuarios para Ver otros Agendamientos
 */
window.handleOtherUserSearch = function() {
    var input = document.getElementById('otherUserSearchInput');
    var filter = input.value.toLowerCase();
    var rows = document.querySelectorAll('.other-user-row');

    rows.forEach(function(row) {
        var text = row.textContent.toLowerCase();
        if (text.indexOf(filter) > -1) {
            row.style.display = "";
        } else {
            row.style.display = "none";
        }
    });
};

/**
 * Abrir la agenda de un usuario específico dentro de sectionOtherAgendas
 */
window.openTargetUserAgenda = function(userId, userName) {
    if (typeof window.switchCalendarUser === 'function') {
        // Usamos la lógica de switch pero con el flag secundario
        window.switchCalendarUser(userId, userName, true);
    }

    // Cambiar de sub-vista dentro de la sección
    var listView = document.getElementById('otherAgendasListView');
    var calView = document.getElementById('otherAgendasCalendarView');
    var targetName = document.getElementById('valTargetUserName');

    if (listView) listView.style.display = 'none';
    if (calView) calView.style.display = 'block';
    if (targetName) targetName.textContent = userName;

    // Cargar los eventos del calendario secundario
    if (typeof loadEvents === 'function') {
        loadEvents(currentYear, currentMonth, true);
    }
};

/**
 * Volver al listado de usuarios
 */
window.closePlanBanner = function() {
    var banner = document.getElementById('planBanner');
    if (banner) {
        banner.style.opacity = '0';
        setTimeout(function() {
            banner.style.display = 'none';
        }, 400);
    }
    
    // Notificar al servidor para que no vuelva a aparecer en esta sesión
    fetch('php/dashboard/banner_helper.php?action=close', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
    .catch(function(err) { console.error('Error closing banner:', err); });
};

window.backToOtherAgendasList = function() {
    var listView = document.getElementById('otherAgendasListView');
    var calView = document.getElementById('otherAgendasCalendarView');

    if (listView) listView.style.display = 'block';
    if (calView) calView.style.display = 'none';
};

window.handleToggleCompanyStatus = function() {
    var id = document.getElementById('editCompId').value;
    var btn = document.getElementById('btnToggleCompanyStatus');
    var currentStatus = btn.dataset.status; // 'activo' o 'desactivado'
    var actionStatus = (currentStatus === 'activo') ? 'desactivado' : 'activo';
    var actionText = (currentStatus === 'activo') 
        ? '¿Estás seguro de desactivar esta empresa? Se bloqueará el acceso a todos sus usuarios.' 
        : '¿Deseas activar nuevamente el acceso para esta empresa?';

    if (!confirm(actionText)) return;

    btn.disabled = true;
    var formData = new FormData();
    formData.append('action', 'toggle_company_status');
    formData.append('id', id);
    formData.append('status', actionStatus);

    fetch('php/dashboard/admin.php', {
        method: 'POST',
        body: formData,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data.success) {
            alertify.success(data.message);
            // Actualizar el botón localmente para feedback inmediato
            if (actionStatus === 'desactivado') {
                btn.style.background = '#3B82F6';
                document.getElementById('textToggleCompany').textContent = 'Activar Empresa';
                btn.dataset.status = 'desactivado';
            } else {
                btn.style.background = '#EF4444';
                document.getElementById('textToggleCompany').textContent = 'Desactivar Empresa';
                btn.dataset.status = 'activo';
            }
            // Recargar la lista de empresas detrás
            if (typeof loadMasterCompanies === 'function') {
                loadMasterCompanies();
            }
        } else {
            alertify.error(data.message || 'Error al cambiar estatus');
        }
    })
    .catch(function(err) {
        console.error(err);
        alertify.error('Error de conexión');
    })
    .finally(function() {
        btn.disabled = false;
    });
};

/**
 * SUPERADMIN: Historial de Planes
 */
window.togglePlanHistory = function() {
    var section = document.getElementById('companyPlanHistorySection');
    var btn = document.getElementById('btnToggleHistory');
    var companyId = document.getElementById('editCompId').value;

    if (section.style.display === 'none') {
        section.style.display = 'block';
        btn.innerHTML = '<i class="fas fa-eye-slash"></i> <span>Ocultar historial</span>';
        loadPlanHistory(companyId);
    } else {
        section.style.display = 'none';
        btn.innerHTML = '<i class="fas fa-eye"></i> <span>Ver historial completo</span>';
    }
};

window.loadPlanHistory = function(companyId) {
    var body = document.getElementById('companyPlanHistoryBody');
    if (!body) return;

    body.innerHTML = '<tr><td colspan="4" style="text-align:center; padding:15px;"><i class="fas fa-spinner fa-spin"></i> Cargando...</td></tr>';

    fetch('php/dashboard/admin.php?action=get_company_plan_history&id=' + companyId, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
        if (data.success) {
            var history = data.data;
            if (history.length === 0) {
                body.innerHTML = '<tr><td colspan="4" style="text-align:center; padding:15px; color:#64748b;">No hay registros históricos.</td></tr>';
                return;
            }

            var html = '';
            history.forEach(function(h) {
                var planName = h.plan.charAt(0).toUpperCase() + h.plan.slice(1).replace('_', ' ');
                var inicio = h.fecha_inicio ? h.fecha_inicio.split(' ')[0] : 'N/A';
                var fin = h.fecha_fin ? h.fecha_fin.split(' ')[0] : 'N/A';
                var recibo = h.numero_recibo || '<span style="color:#94a3b8; font-style:italic;">N/A</span>';
                var admin = (h.admin_nombre || '') + (h.admin_apellido ? ' ' + h.admin_apellido : '');
                if (!admin.trim()) admin = 'Sistema';

                html += '<tr style="border-bottom: 1px solid #f1f5f9;">' +
                        '<td style="padding:10px; font-weight:600; color:#1e293b;">' + planName + '</td>' +
                        '<td style="padding:10px; color:#475569;">' + inicio + ' <i class="fas fa-arrow-right" style="font-size:0.7rem; color:#94a3b8;"></i> ' + fin + '</td>' +
                        '<td style="padding:10px; font-family:monospace; color:#4F6DF5;">' + recibo + '</td>' +
                        '<td style="padding:10px; font-size:0.75rem; color:#64748b;">' + admin + '<br><small>' + h.fecha_cambio + '</small></td>' +
                        '</tr>';
            });
            body.innerHTML = html;
        } else {
            body.innerHTML = '<tr><td colspan="4" style="text-align:center; padding:15px; color:#ef4444;">' + (data.message || 'Error al cargar') + '</td></tr>';
        }
    })
    .catch(function(err) {
        console.error('Error loading history:', err);
        body.innerHTML = '<tr><td colspan="4" style="text-align:center; padding:15px; color:#ef4444;">Error de conexión.</td></tr>';
    });
};
