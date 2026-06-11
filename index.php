<?php
require_once 'php/config.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Centro Odontológico la Pachamama</title>
    <meta name="description" content="Centro Odontológico la Pachamama, donde tu salud es nuestra prioridad. Agenda tu cita hoy.">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Tailwind CSS (CDN for rapid professional UI) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        teal: {
                            50: '#f0fdfa',
                            100: '#ccfbf1',
                            500: '#14b8a6',
                            600: '#0d9488',
                            900: '#134e4a',
                        }
                    },
                    fontFamily: {
                        sans: ['Outfit', 'sans-serif'],
                    }
                }
            }
        }
    </script>
    <style>
        .glass {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        .hero-pattern {
            background-color: #f0fdfa;
            background-image: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%2314b8a6' fill-opacity='0.05'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }
    </style>
</head>
<body class="bg-gray-50 text-gray-800 antialiased font-sans">

    <!-- Navbar -->
    <nav class="fixed w-full z-50 glass shadow-sm transition-all duration-300" id="navbar">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-20">
                <div class="flex items-center">
                    <img src="img/logo.png" alt="Logo Pachamama" class="h-12 w-auto mr-3 rounded-md shadow-sm">
                    <span class="font-bold text-xl text-teal-900 tracking-tight">C.O. la Pachamama</span>
                </div>
                <div class="hidden md:flex items-center space-x-8">
                    <a href="#inicio" class="text-gray-600 hover:text-teal-600 font-medium transition-colors">Inicio</a>
                    <a href="#especialistas" class="text-gray-600 hover:text-teal-600 font-medium transition-colors">Especialistas</a>
                    <a href="#contacto" class="text-gray-600 hover:text-teal-600 font-medium transition-colors">Contacto</a>
                    <button onclick="openBookingModal()" class="bg-teal-600 hover:bg-teal-700 text-white px-6 py-2.5 rounded-full font-semibold shadow-lg hover:shadow-teal-500/30 transition-all transform hover:-translate-y-0.5">
                        Agendar Cita
                    </button>
                    <a href="login.php" class="text-teal-600 hover:text-teal-800 font-medium ml-4 border border-teal-200 px-4 py-2 rounded-full hover:bg-teal-50 transition-all">Acceso Doctores</a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section id="inicio" class="pt-32 pb-20 hero-pattern min-h-[80vh] flex items-center">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-12 items-center">
                <div class="space-y-8">
                    <div class="inline-flex items-center px-4 py-2 rounded-full bg-teal-100 text-teal-800 font-medium text-sm">
                        <i class="fas fa-tooth mr-2"></i> Odontología de primer nivel
                    </div>
                    <h1 class="text-5xl md:text-6xl font-extrabold text-gray-900 leading-tight">
                        Tu sonrisa, nuestra <span class="text-teal-600">prioridad</span>
                    </h1>
                    <p class="text-lg text-gray-600 leading-relaxed max-w-lg">
                        En el Centro Odontológico la Pachamama brindamos atención profesional y personalizada para cuidar la salud dental de toda tu familia.
                    </p>
                    <div class="flex flex-col sm:flex-row gap-4 pt-4">
                        <button onclick="openBookingModal()" class="bg-teal-600 hover:bg-teal-700 text-white px-8 py-4 rounded-full font-bold shadow-xl hover:shadow-teal-500/40 transition-all transform hover:-translate-y-1 text-center text-lg">
                            Agendar Cita Ahora
                        </button>
                    </div>
                </div>
                <div class="relative">
                    <div class="absolute inset-0 bg-teal-500 rounded-3xl transform rotate-3 scale-105 opacity-20"></div>
                    <img src="https://images.unsplash.com/photo-1606811841689-23dfddce3e95?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80" alt="Clínica Moderna" class="relative rounded-3xl shadow-2xl object-cover h-[500px] w-full">
                </div>
            </div>
        </div>
    </section>

    <!-- Especialistas -->
    <section id="especialistas" class="py-24 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center max-w-3xl mx-auto mb-16">
                <h2 class="text-3xl font-bold text-gray-900 mb-4">Nuestros Especialistas</h2>
                <p class="text-gray-600 text-lg">Contamos con un equipo altamente calificado para brindarte la mejor atención odontológica.</p>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-12 max-w-4xl mx-auto">
                <!-- Dr 1 -->
                <div class="bg-gray-50 rounded-2xl overflow-hidden shadow-sm hover:shadow-xl transition-all duration-300 border border-gray-100 group">
                    <div class="h-64 overflow-hidden relative">
                        <img src="https://images.unsplash.com/photo-1622253692010-333f2da6031d?ixlib=rb-4.0.3&auto=format&fit=crop&w=600&q=80" alt="Dr. Javier Sanz" class="w-full h-full object-cover transform group-hover:scale-105 transition-transform duration-500">
                    </div>
                    <div class="p-8 text-center relative">
                        <div class="absolute -top-6 left-1/2 transform -translate-x-1/2 bg-teal-600 text-white p-3 rounded-full shadow-lg">
                            <i class="fas fa-stethoscope text-xl"></i>
                        </div>
                        <h3 class="text-2xl font-bold text-gray-900 mb-2 mt-2">Dr. Javier Sanz</h3>
                        <p class="text-teal-600 font-medium mb-4">Odontólogo General & Ortodoncista</p>
                        <p class="text-gray-500 mb-6 line-clamp-3">Especialista en ortodoncia invisible y diseño de sonrisa con más de 10 años de experiencia devolviendo la confianza a nuestros pacientes.</p>
                    </div>
                </div>

                <!-- Dr 2 -->
                <div class="bg-gray-50 rounded-2xl overflow-hidden shadow-sm hover:shadow-xl transition-all duration-300 border border-gray-100 group">
                    <div class="h-64 overflow-hidden relative">
                        <img src="https://images.unsplash.com/photo-1537368910025-700350fe46c7?ixlib=rb-4.0.3&auto=format&fit=crop&w=600&q=80" alt="Dr. Jose Care" class="w-full h-full object-cover transform group-hover:scale-105 transition-transform duration-500">
                    </div>
                    <div class="p-8 text-center relative">
                        <div class="absolute -top-6 left-1/2 transform -translate-x-1/2 bg-teal-600 text-white p-3 rounded-full shadow-lg">
                            <i class="fas fa-tooth text-xl"></i>
                        </div>
                        <h3 class="text-2xl font-bold text-gray-900 mb-2 mt-2">Dr. Jose Care</h3>
                        <p class="text-teal-600 font-medium mb-4">Cirujano Maxilofacial</p>
                        <p class="text-gray-500 mb-6 line-clamp-3">Experto en implantes dentales y cirugía oral compleja. Su enfoque en procedimientos indoloros garantiza la comodidad en cada visita.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Info / Contacto -->
    <section id="contacto" class="py-24 bg-teal-900 text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-12">
                <div>
                    <div class="flex items-center mb-6">
                        <img src="img/logo.png" alt="Logo" class="h-10 bg-white rounded p-1 mr-3">
                        <span class="font-bold text-xl">C.O. la Pachamama</span>
                    </div>
                    <p class="text-teal-200 mb-6">Transformando vidas a través de sonrisas saludables y hermosas en un ambiente cómodo y profesional.</p>
                </div>
                <div>
                    <h4 class="text-lg font-bold mb-6 border-b border-teal-700 pb-2">Contacto</h4>
                    <ul class="space-y-4 text-teal-100">
                        <li class="flex items-start">
                            <i class="fas fa-map-marker-alt mt-1.5 mr-3 text-teal-400"></i>
                            <span>Avenida la Paz, Calle 5 con transversal 3,<br>Torre Panamericana</span>
                        </li>
                        <li class="flex items-center">
                            <i class="fas fa-phone mr-3 text-teal-400"></i>
                            <span>04268548696</span>
                        </li>
                        <li class="flex items-center">
                            <i class="fas fa-envelope mr-3 text-teal-400"></i>
                            <span>javiersl0990@gmail.com</span>
                        </li>
                    </ul>
                </div>
                <div>
                    <h4 class="text-lg font-bold mb-6 border-b border-teal-700 pb-2">Horario de Atención</h4>
                    <ul class="space-y-2 text-teal-100">
                        <li class="flex justify-between">
                            <span>Lunes - Viernes:</span>
                            <span class="font-medium">09:00 AM - 03:00 PM</span>
                        </li>
                        <li class="flex justify-between text-teal-400">
                            <span>Sábados y Domingos:</span>
                            <span>Cerrado</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </section>

    <!-- Modal de Agendamiento -->
    <div id="bookingModal" class="fixed inset-0 z-[100] hidden">
        <div class="absolute inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" onclick="closeBookingModal()"></div>
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
            <div class="relative bg-white rounded-2xl shadow-2xl overflow-hidden max-w-2xl w-full text-left transform transition-all p-8 border border-gray-100 max-h-[90vh] overflow-y-auto" onclick="event.stopPropagation()">
                <button onclick="closeBookingModal()" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-full w-8 h-8 flex items-center justify-center transition-colors">
                    <i class="fas fa-times"></i>
                </button>
                
                <div class="text-center mb-8">
                    <h3 class="text-2xl leading-6 font-bold text-gray-900 mb-2">Agendar Cita Médica</h3>
                    <p class="text-sm text-gray-500">Completa el formulario para reservar tu consulta.</p>
                </div>

                <form id="bookingForm" class="space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Nombre *</label>
                            <input type="text" id="nombre" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-teal-500 focus:border-teal-500 outline-none transition-shadow bg-gray-50">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Apellido *</label>
                            <input type="text" id="apellido" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-teal-500 focus:border-teal-500 outline-none transition-shadow bg-gray-50">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Teléfono (WhatsApp) *</label>
                            <input type="tel" id="telefono" required placeholder="+584120000000 o +56900000000" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-teal-500 focus:border-teal-500 outline-none transition-shadow bg-gray-50">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Correo Electrónico</label>
                            <input type="email" id="correo" placeholder="Opcional" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-teal-500 focus:border-teal-500 outline-none transition-shadow bg-gray-50">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Especialista *</label>
                            <select id="doctor_id" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-teal-500 focus:border-teal-500 outline-none transition-shadow bg-gray-50 appearance-none cursor-pointer">
                                <option value="">Seleccione un doctor...</option>
                                <option value="2">Dr. Javier Sanz</option>
                                <option value="3">Dr. Jose Care</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Fecha de la Cita *</label>
                            <input type="date" id="fecha" required min="<?php echo date('Y-m-d'); ?>" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-teal-500 focus:border-teal-500 outline-none transition-shadow bg-gray-50">
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Hora de la Cita *</label>
                        <select id="hora" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-teal-500 focus:border-teal-500 outline-none transition-shadow bg-gray-50 appearance-none cursor-pointer">
                            <option value="">Seleccione la hora (Lun-Vie)</option>
                            <?php
                            for ($i = 9; $i <= 14; $i++) {
                                $hStr = str_pad($i, 2, '0', STR_PAD_LEFT);
                                echo "<option value='{$hStr}:00'>{$hStr}:00</option>";
                                echo "<option value='{$hStr}:30'>{$hStr}:30</option>";
                            }
                            ?>
                            <option value="15:00">15:00</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Motivo de la Consulta *</label>
                        <textarea id="motivo" required rows="3" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 focus:ring-teal-500 focus:border-teal-500 outline-none transition-shadow bg-gray-50 resize-none"></textarea>
                    </div>

                    <div class="pt-4 border-t border-gray-100">
                        <button type="submit" id="btnSubmit" class="w-full bg-teal-600 hover:bg-teal-700 text-white px-6 py-4 rounded-xl font-bold shadow-lg hover:shadow-teal-500/40 transition-all transform hover:-translate-y-0.5 text-lg flex justify-center items-center">
                            <span>Confirmar Solicitud</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Modal Logic
        const modal = document.getElementById('bookingModal');
        const form = document.getElementById('bookingForm');

        function openBookingModal() {
            modal.classList.remove('hidden');
        }

        function closeBookingModal() {
            modal.classList.add('hidden');
        }

        // Add date validation for weekends
        document.getElementById('fecha').addEventListener('change', function(e) {
            const date = new Date(e.target.value + 'T12:00:00');
            const day = date.getDay();
            if(day === 0 || day === 6) {
                Swal.fire('Atención', 'Nuestros especialistas solo atienden de Lunes a Viernes.', 'warning');
                e.target.value = '';
            }
        });

        form.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const correo = document.getElementById('correo').value.trim();
            
            if(!correo) {
                Swal.fire({
                    title: '¿Continuar sin correo?',
                    text: "No has ingresado un correo. No recibirás el correo de confirmación, pero la cita se agendará y te contactaremos por WhatsApp.",
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#0d9488',
                    cancelButtonColor: '#9ca3af',
                    confirmButtonText: 'Sí, continuar',
                    cancelButtonText: 'Cancelar'
                }).then((result) => {
                    if (result.isConfirmed) {
                        submitForm();
                    }
                });
            } else {
                submitForm();
            }
        });

        function submitForm() {
            const btn = document.getElementById('btnSubmit');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Procesando...';
            btn.disabled = true;

            const data = {
                nombre: document.getElementById('nombre').value,
                apellido: document.getElementById('apellido').value,
                telefono: document.getElementById('telefono').value,
                correo: document.getElementById('correo').value,
                doctor_id: document.getElementById('doctor_id').value,
                fecha: document.getElementById('fecha').value,
                hora: document.getElementById('hora').value,
                motivo: document.getElementById('motivo').value
            };

            fetch('php/procesar_cita.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(data)
            })
            .then(response => response.json())
            .then(res => {
                btn.innerHTML = '<span>Confirmar Solicitud</span>';
                btn.disabled = false;
                
                if(res.success) {
                    closeBookingModal();
                    Swal.fire({
                        title: '¡Cita Agendada!',
                        text: 'Su solicitud ha sido registrada. En breve recibirá un mensaje vía WhatsApp para confirmar.',
                        icon: 'success',
                        confirmButtonColor: '#0d9488'
                    }).then(() => {
                        form.reset();
                    });
                } else {
                    Swal.fire('Error', res.message || 'Hubo un error al procesar tu cita.', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                btn.innerHTML = '<span>Confirmar Solicitud</span>';
                btn.disabled = false;
                Swal.fire('Error', 'Error de conexión. Intenta nuevamente.', 'error');
            });
        }
    </script>
</body>
</html>
