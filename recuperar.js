// ============================================================
// Recuperar contraseña (tienda) — se agrega solo al modal de inicio de sesión.
// Paso 1: el cliente escribe su correo y recibe un código de 6 dígitos por WhatsApp.
// Paso 2: escribe el código y su nueva contraseña.
// Usa backend/recuperar.php (el código nunca se guarda en claro).
// ============================================================
(function () {
    'use strict';

    const loginForm = document.getElementById('login-form');
    const regForm = document.getElementById('register-form');
    if (!loginForm || !regForm) return;
    const toggle = document.querySelector('#modal-login .auth-toggle');
    const titulo = document.getElementById('auth-title');

    // ---------- estilos mínimos ----------
    const st = document.createElement('style');
    st.textContent =
        '.link-olvido{display:block;width:100%;margin-top:10px;background:none;border:none;color:var(--primary,#d32f2f);' +
        'font:inherit;font-size:.85rem;text-align:center;text-decoration:underline;cursor:pointer}' +
        '.auth-ok{color:#2e7d32;font-size:.85rem;margin-top:6px;text-align:left}' +
        '.auth-hint{font-size:.85rem;color:#555;margin:6px 0;text-align:left}' +
        '.auth-demo{background:#fff8e1;border:1px dashed #ffb300;border-radius:6px;padding:8px;font-size:.85rem;margin-top:8px;text-align:left}';
    document.head.appendChild(st);

    // ---------- enlace en el login ----------
    const link = document.createElement('button');
    link.type = 'button';
    link.className = 'link-olvido';
    link.textContent = '¿Olvidaste tu contraseña?';
    const loginOk = document.createElement('p');
    loginOk.className = 'auth-ok';
    loginOk.id = 'login-ok';
    const loginErr = document.getElementById('login-error');
    loginErr.before(link);
    loginErr.before(loginOk);
    loginForm.addEventListener('submit', () => { loginOk.textContent = ''; });

    // ---------- formulario de recuperación ----------
    const form = document.createElement('form');
    form.id = 'recover-form';
    form.className = 'auth-form hidden';
    form.setAttribute('autocomplete', 'off');
    form.innerHTML =
        '<p class="auth-hint" id="rec-hint">Escribe tu correo y te enviaremos un código de 6 dígitos por WhatsApp al celular registrado.</p>' +
        '<input type="email" id="recEmail" placeholder="Correo electrónico" required>' +
        '<div id="rec-paso2" class="hidden">' +
            '<input type="text" id="recCodigo" inputmode="numeric" maxlength="6" placeholder="Código de 6 dígitos" autocomplete="one-time-code">' +
            '<input type="password" id="recPass" placeholder="Nueva contraseña (mín. 6 caracteres)" autocomplete="new-password">' +
            '<input type="password" id="recPass2" placeholder="Repite la nueva contraseña" autocomplete="new-password">' +
        '</div>' +
        '<button type="submit" id="recBtn" class="btn btn-primary login-btn">ENVIAR CÓDIGO</button>' +
        '<button type="button" id="recReenviar" class="link-olvido hidden">Reenviar código</button>' +
        '<button type="button" id="recVolver" class="link-olvido">← Volver a iniciar sesión</button>' +
        '<p id="rec-demo" class="auth-demo hidden"></p>' +
        '<p id="rec-ok" class="auth-ok"></p>' +
        '<p id="rec-error" class="error-message"></p>';
    regForm.after(form);

    const $ = id => document.getElementById(id);
    let paso = 1, ocupado = false;

    function mensaje(ok, err) { $('rec-ok').textContent = ok || ''; $('rec-error').textContent = err || ''; }
    function reiniciar() {
        paso = 1; ocupado = false;
        form.reset();
        $('rec-paso2').classList.add('hidden');
        $('recReenviar').classList.add('hidden');
        $('rec-demo').classList.add('hidden');
        $('recEmail').readOnly = false;
        $('recBtn').textContent = 'ENVIAR CÓDIGO';
        $('rec-hint').textContent = 'Escribe tu correo y te enviaremos un código de 6 dígitos por WhatsApp al celular registrado.';
        mensaje('', '');
    }
    function mostrarRecuperar() {
        reiniciar();
        loginForm.classList.add('hidden');
        regForm.classList.add('hidden');
        if (toggle) toggle.classList.add('hidden');
        form.classList.remove('hidden');
        titulo.innerText = 'Recuperar contraseña';
        const e = $('loginEmail').value.trim();
        if (e) $('recEmail').value = e;
        $('recEmail').focus();
    }

    // Cada vez que la tienda cambia de formulario (login/registro) se oculta el de recuperación
    const original = window.showAuthForm;
    window.showAuthForm = function (mode) {
        if (typeof original === 'function') original(mode);
        form.classList.add('hidden');
        if (toggle) toggle.classList.remove('hidden');
        loginOk.textContent = '';
    };

    async function llamar(body) {
        const opts = { method: 'POST', body: JSON.stringify(body) };
        if (typeof apiFetch === 'function') return apiFetch('recuperar.php', opts);
        const res = await fetch('backend/recuperar.php', { ...opts, credentials: 'include', headers: { 'Content-Type': 'application/json' } });
        const d = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(d.error || 'Error del servidor');
        return d;
    }

    async function solicitar() {
        const email = $('recEmail').value.trim();
        mensaje('', '');
        const d = await llamar({ accion: 'solicitar', email });
        paso = 2;
        $('rec-paso2').classList.remove('hidden');
        $('recReenviar').classList.remove('hidden');
        $('recEmail').readOnly = true;
        $('recBtn').textContent = 'CAMBIAR CONTRASEÑA';
        $('rec-hint').textContent = d.mensaje;
        const demo = $('rec-demo');
        if (d.codigo_demo) { demo.textContent = '🧪 Modo demostración: tu código es ' + d.codigo_demo; demo.classList.remove('hidden'); }
        else demo.classList.add('hidden');
        $('recCodigo').focus();
    }

    async function confirmar() {
        const email = $('recEmail').value.trim();
        const codigo = $('recCodigo').value.replace(/\D+/g, '');
        const p1 = $('recPass').value, p2 = $('recPass2').value;
        mensaje('', '');
        if (codigo.length !== 6) return mensaje('', 'Escribe el código de 6 dígitos que te llegó por WhatsApp.');
        if (p1.length < 6) return mensaje('', 'La nueva contraseña debe tener al menos 6 caracteres.');
        if (p1 !== p2) return mensaje('', 'Las contraseñas no coinciden.');
        const d = await llamar({ accion: 'confirmar', email, codigo, password: p1 });
        window.showAuthForm('login');
        $('loginEmail').value = email;
        $('loginPassword').value = '';
        loginOk.textContent = d.mensaje || 'Contraseña actualizada. Ya puedes iniciar sesión.';
        $('loginPassword').focus();
    }

    form.addEventListener('submit', async e => {
        e.preventDefault();
        if (ocupado) return;
        ocupado = true; $('recBtn').disabled = true;
        try { if (paso === 1) await solicitar(); else await confirmar(); }
        catch (err) { mensaje('', err.message); }
        ocupado = false; $('recBtn').disabled = false;
    });
    $('recReenviar').addEventListener('click', async () => {
        if (ocupado) return;
        ocupado = true;
        try { await solicitar(); mensaje('Te enviamos un código nuevo (el anterior ya no sirve).', ''); }
        catch (err) { mensaje('', err.message); }
        ocupado = false;
    });
    $('recVolver').addEventListener('click', () => window.showAuthForm('login'));
    link.addEventListener('click', mostrarRecuperar);
})();
