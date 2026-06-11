document.addEventListener('DOMContentLoaded', () => {
    initNavbar();
    initScrollAnimations();
    initDemoTabs();
    initCounters();

    // AUTO-ABRIR LOGIN SI LA SESIÓN EXPIRÓ
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('error') === 'session') {
        setTimeout(() => {
            openModal('loginModal');
        }, 500);
    }
    if (urlParams.get('forgot') === '1') {
        setTimeout(() => {
            openModal('forgotPasswordModal');
        }, 400);
    }
});


/* ===========================================
====

   NAVBAR
   =========================================== */
function initNavbar() {
    const navbar = document.getElementById('navbar');
    const navToggle = document.getElementById('navToggle');
    const navLinks = document.getElementById('navLinks');
    const links = document.querySelectorAll('.nav-link');

    // Scroll effect
    window.addEventListener('scroll', () => {
        if (window.scrollY > 50) {
            navbar.classList.add('scrolled');
        } else {
            navbar.classList.remove('scrolled');
        }
        // Active link highlight
        updateActiveLink(links);
    });

    // Mobile toggle
    navToggle.addEventListener('click', () => {
        navLinks.classList.toggle('open');
    });

    // Close mobile menu on link click
    links.forEach(link => {
        link.addEventListener('click', () => {
            navLinks.classList.remove('open');
        });
    });

    // Close on outside click
    document.addEventListener('click', (e) => {
        if (!navToggle.contains(e.target) && !navLinks.contains(e.target)) {
            navLinks.classList.remove('open');
        }
    });
}

function updateActiveLink(links) {
    const sections = document.querySelectorAll('section[id]');
    const scrollPos = window.scrollY + 200;

    sections.forEach(section => {
        const top = section.offsetTop;
        const height = section.offsetHeight;
        const id = section.getAttribute('id');

        if (scrollPos >= top && scrollPos < top + height) {
            links.forEach(l => l.classList.remove('active'));
            const activeLink = document.querySelector(`.nav-link[href="#${id}"]`);
            if (activeLink) activeLink.classList.add('active');
        }
    });
}

/* ===========================================
   SCROLL ANIMATIONS
   =========================================== */
function initScrollAnimations() {
    const elements = document.querySelectorAll('[data-animate]');

    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                const delay = entry.target.getAttribute('data-delay') || 0;
                setTimeout(() => {
                    entry.target.classList.add('animated');
                }, parseInt(delay));
                observer.unobserve(entry.target);
            }
        });
    }, {
        threshold: 0.15,
        rootMargin: '0px 0px -50px 0px'
    });

    elements.forEach(el => observer.observe(el));
}

/* ===========================================
   COUNTER ANIMATION
   =========================================== */
function initCounters() {
    const counters = document.querySelectorAll('.stat-number[data-count]');

    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                animateCounter(entry.target);
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.5 });

    counters.forEach(el => observer.observe(el));
}

function animateCounter(el) {
    const target = parseInt(el.getAttribute('data-count'));
    const duration = 2000;
    const step = target / (duration / 16);
    let current = 0;

    const timer = setInterval(() => {
        current += step;
        if (current >= target) {
            current = target;
            clearInterval(timer);
        }
        el.textContent = Math.floor(current).toLocaleString();
    }, 16);
}

/* ===========================================
   DEMO TABS
   =========================================== */
function initDemoTabs() {
    const tabs = document.querySelectorAll('.demo-tab');

    tabs.forEach(tab => {
        tab.addEventListener('click', () => {
            const targetId = tab.getAttribute('data-tab');

            // Update tab buttons
            tabs.forEach(t => t.classList.remove('active'));
            tab.classList.add('active');

            // Update content
            document.querySelectorAll('.demo-tab-content').forEach(c => c.classList.remove('active'));
            const targetContent = document.getElementById(targetId);
            if (targetContent) targetContent.classList.add('active');
        });
    });
}

/* ===========================================
   MODALS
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
        // Reset forms
        clearFormMessages();
    }
}

function switchModal(fromId, toId) {
    closeModal(fromId);
    setTimeout(() => openModal(toId), 200);
}

// Cerrar al clic fuera solo en modales que no sean login/registro (esos: solo con la X)
document.addEventListener('click', (e) => {
    if (e.target.classList.contains('modal-overlay') && e.target.classList.contains('active')) {
        if (e.target.id === 'loginModal' || e.target.id === 'registerModal' || e.target.id === 'forgotPasswordModal') {
            return;
        }
        e.target.classList.remove('active');
        document.body.style.overflow = '';
    }
});

// Escape: no cerrar login ni registro (solo con la X)
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay.active').forEach(m => {
            if (m.id === 'loginModal' || m.id === 'registerModal' || m.id === 'forgotPasswordModal') {
                return;
            }
            m.classList.remove('active');
        });
        const anyActive = document.querySelector('.modal-overlay.active');
        document.body.style.overflow = anyActive ? 'hidden' : '';
    }
});

/* ===========================================
   PASSWORD TOGGLE
   =========================================== */
function togglePassword(inputId, btn) {
    const input = document.getElementById(inputId);
    const icon = btn.querySelector('i');

    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
}

/* ===========================================
   FORM MESSAGE HELPERS
   =========================================== */
function showMessage(elementId, message, type = 'error') {
    const el = document.getElementById(elementId);
    if (el) {
        el.textContent = message;
        el.className = 'form-message ' + type;
    }
}

function clearFormMessages() {
    document.querySelectorAll('.form-message').forEach(el => {
        el.textContent = '';
        el.className = 'form-message';
    });
}

function setLoading(btnId, loading) {
    const btn = document.getElementById(btnId);
    if (btn) {
        if (loading) {
            btn.classList.add('loading');
            btn.disabled = true;
        } else {
            btn.classList.remove('loading');
            btn.disabled = false;
        }
    }
}

/* ===========================================
   LOGIN HANDLER
   =========================================== */
function handleLogin(e) {
    e.preventDefault();
    clearFormMessages();

    const usuario = document.getElementById('loginUser').value.trim();
    const clave = document.getElementById('loginPass').value;

    if (!usuario || !clave) {
        showMessage('loginMessage', 'Por favor completa todos los campos.', 'error');
        return;
    }

    setLoading('loginSubmitBtn', true);

    // Send to PHP backend
    const formData = new FormData();
    formData.append('usuario', usuario);
    formData.append('clave', clave);

    fetch('php/auth/login.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        setLoading('loginSubmitBtn', false);
        if (data.success) {
            showMessage('loginMessage', '¡Bienvenido! Redirigiendo...', 'success');
            setTimeout(() => {
                window.location.href = 'dashboard.php';
            }, 1000);
        } else {
            showMessage('loginMessage', data.message || 'Credenciales incorrectas.', 'error');
        }
    })
    .catch(err => {
        setLoading('loginSubmitBtn', false);
        showMessage('loginMessage', 'Error de conexión. Intenta nuevamente.', 'error');
        console.error('Login error:', err);
    });
}

function openForgotPasswordModal(e) {
    if (e && e.preventDefault) {
        e.preventDefault();
    }
    clearFormMessages();
    switchModal('loginModal', 'forgotPasswordModal');
}

/* ===========================================
   FORGOT PASSWORD (correo + enlace de un solo uso)
   =========================================== */
function handleForgotPassword(e) {
    e.preventDefault();
    clearFormMessages();

    const correo = document.getElementById('forgotEmail').value.trim();
    if (!correo) {
        showMessage('forgotMessage', 'Indique su correo electrónico.', 'error');
        return;
    }

    setLoading('forgotSubmitBtn', true);

    const formData = new FormData();
    formData.append('correo', correo);

    fetch('php/auth/password_reset_request.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        setLoading('forgotSubmitBtn', false);
        if (data.success) {
            showMessage('forgotMessage', data.message || 'Revise su correo.', 'success');
        } else {
            showMessage('forgotMessage', data.message || 'No se pudo enviar la solicitud.', 'error');
        }
    })
    .catch(err => {
        setLoading('forgotSubmitBtn', false);
        showMessage('forgotMessage', 'Error de conexión. Intente nuevamente.', 'error');
        console.error('Forgot password error:', err);
    });
}

/* ===========================================
   REGISTER HANDLER
   =========================================== */
function handleRegister(e) {
    e.preventDefault();
    clearFormMessages();

    const nombre = document.getElementById('regNombre').value.trim();
    const apellido = document.getElementById('regApellido').value.trim();
    const rif = document.getElementById('regRif').value.trim();
    const telefonoPrefijo = document.getElementById('regTelefonoPrefijo').value;
    const telefono = document.getElementById('regTelefono').value.trim();
    const direccion = document.getElementById('regDireccion').value.trim();
    const correo = document.getElementById('regCorreo').value.trim();
    const usuario = document.getElementById('regUsuario').value.trim();
    const clave = document.getElementById('regClave').value;
    const claveConfirm = document.getElementById('regClaveConfirm').value;

    // Validations
    if (!nombre || !apellido || !rif || !telefono || !direccion || !correo || !usuario || !clave || !claveConfirm) {
        showMessage('registerMessage', 'Todos los campos son obligatorios.', 'error');
        return;
    }

    if (clave.length < 8) {
        showMessage('registerMessage', 'La contraseña debe tener al menos 8 caracteres.', 'error');
        return;
    }

    if (clave !== claveConfirm) {
        showMessage('registerMessage', 'Las contraseñas no coinciden.', 'error');
        return;
    }

    // Email validation
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(correo)) {
        showMessage('registerMessage', 'Ingresa un correo electrónico válido.', 'error');
        return;
    }

    setLoading('registerSubmitBtn', true);

    const formData = new FormData();
    formData.append('nombre', nombre);
    formData.append('apellido', apellido);
    formData.append('rif', rif);
    formData.append('telefono_prefijo', telefonoPrefijo);
    formData.append('telefono', telefono);
    formData.append('direccion', direccion);
    formData.append('correo', correo);
    formData.append('nombre_usuario', usuario);
    formData.append('clave', clave);

    fetch('php/auth/register.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        setLoading('registerSubmitBtn', false);
        if (data.success && data.requires_verification) {
            // Cambio de paso al aviso de verificación
            document.getElementById('registerStep1').classList.remove('active');
            document.getElementById('registerStep2').classList.add('active');
            document.getElementById('verifyEmailDisplay').textContent = data.email || correo;
            document.getElementById('registerSwitch').style.display = 'none'; // Ocultar switch de login
        } else if (data.success) {
            // Fallback por si no requiere verificación (poco probable ahora)
            showMessage('registerMessage', '¡Registro exitoso! Redirigiendo...', 'success');
            setTimeout(() => {
                window.location.href = 'dashboard.php';
            }, 1000);
        } else {
            showMessage('registerMessage', data.message || 'Error al registrar.', 'error');
        }
    })
    .catch(err => {
        setLoading('registerSubmitBtn', false);
        showMessage('registerMessage', 'Error de conexión. Intenta nuevamente.', 'error');
        console.error('Register error:', err);
    });
}

/**
 * Reenvío del link de activación
 */
function resendVerificationLink(e) {
    if (e) e.preventDefault();
    clearFormMessages();
    
    const email = document.getElementById('verifyEmailDisplay').textContent.trim();
    if (!email) return;

    setLoading('resendLinkBtn', true);

    const formData = new FormData();
    formData.append('correo', email);
    formData.append('resend', '1');

    fetch('php/auth/register.php', { // Reutilizamos el endpoint de registro con un flag de resend si es necesario
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        setLoading('resendLinkBtn', false);
        if (data.success) {
            showMessage('registerMessage', 'Nuevo enlace enviado. Revisa tu bandeja.', 'success');
        } else {
            showMessage('registerMessage', data.message || 'No se pudo reenviar el enlace.', 'error');
        }
    })
    .catch(err => {
        setLoading('resendLinkBtn', false);
        showMessage('registerMessage', 'Error de conexión.', 'error');
    });
}
/* ===========================================
   CONTACT MODAL HANDLERS
   =========================================== */
function openContactModal(planName = '') {
    const modal = document.getElementById('contactModal');
    const subjectInput = document.getElementById('contactSubject');
    
    if (planName) {
        subjectInput.value = 'Interés en Plan ' + planName;
    } else {
        subjectInput.value = '';
    }
    
    openModal('contactModal');
}

function handleContactSubmit(e) {
    e.preventDefault();
    var form = e.target;
    var msg = document.getElementById('contactMessage');
    var btn = document.getElementById('contactSubmitBtn');
    
    // Reset state
    clearFormMessages();
    setLoading('contactSubmitBtn', true);
    btn.disabled = true;
    
    var xhr = new XMLHttpRequest();
    // Usamos ./php/soporte/enviar_contacto.php para mayor seguridad en la ruta
    xhr.open('POST', './php/soporte/enviar_contacto.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    
    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4) {
            setLoading('contactSubmitBtn', false);
            btn.disabled = false;
            
            try {
                var resp = JSON.parse(xhr.responseText);
                if (resp.success) {
                    showMessage('contactMessage', resp.message || '¡Consulta enviada con éxito!', 'success');
                    setTimeout(function() {
                        closeModal('contactModal');
                        form.reset();
                    }, 2500);
                } else {
                    showMessage('contactMessage', resp.message || 'Error al enviar el mensaje.', 'error');
                }
            } catch (ex) {
                console.error('Respuesta no válida:', xhr.responseText);
                showMessage('contactMessage', 'Error de conexión. Intenta más tarde o escribe a soporte@bddcomando.net', 'error');
            }
        }
    };
    
    // Construir data al estilo x-www-form-urlencoded
    var data = '';
    var formData = new FormData(form);
    var entries = [];
    formData.forEach(function(value, key) {
        entries.push(encodeURIComponent(key) + '=' + encodeURIComponent(value));
    });
    data = entries.join('&');
    
    xhr.send(data);
}


