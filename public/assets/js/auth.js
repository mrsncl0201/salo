document.addEventListener('DOMContentLoaded', async () => {
    const params = new URLSearchParams(window.location.search);
    const invite = params.get('invite') || '';
    const next = params.get('next') || '';
    const roleParam = params.get('role') || '';

    const flashEl = document.querySelector('#auth-flash');
    const csrfInput = document.querySelector('#csrf_token');
    const inviteInput = document.querySelector('#invite');
    const nextInput = document.querySelector('#next');
    const switchLink = document.querySelector('#auth-switch-link');

    if (inviteInput && invite) {
        inviteInput.value = invite;
    }
    if (nextInput && next) {
        nextInput.value = next;
    }
    if (switchLink && (invite || next)) {
        const url = new URL(switchLink.href, window.location.origin);
        if (invite) {
            url.searchParams.set('invite', invite);
        }
        if (next) {
            url.searchParams.set('next', next);
        }
        switchLink.href = url.pathname + url.search;
    }

    const showFlash = (type, message) => {
        if (!flashEl || !message) {
            return;
        }
        flashEl.className = `flash-message ${type}`;
        flashEl.setAttribute('role', type === 'error' ? 'alert' : 'status');
        flashEl.textContent = message;
        flashEl.hidden = false;
    };

    try {
        const res = await fetch('/api/auth.php?action=session', { credentials: 'same-origin' });
        const session = await res.json();
        if (session.authenticated) {
            const target = session.user?.role === 'customer' && next ? next : session.redirect || '/index.html';
            window.location.replace(target);
            return;
        }
        if (csrfInput && session.csrf_token) {
            csrfInput.value = session.csrf_token;
        }
        if (session.flash?.error) {
            showFlash('error', session.flash.error);
        } else if (session.flash?.success) {
            showFlash('success', session.flash.success);
        }
    } catch (err) {
        // Session check failed; allow form to proceed.
    }

    // Password requirements (register) & visibility toggle (login and register)
    const passwordInput = document.querySelector('#password');
    const passwordToggle = document.querySelector('[data-password-toggle]');
    const isRegisterForm = Boolean(document.querySelector('#register-form'));

    if (passwordInput && isRegisterForm) {
        const requirements = document.querySelector('[data-password-requirements]');

        const updatePasswordRequirements = () => {
            if (!requirements) return;
            requirements.hidden = passwordInput.value.length >= 8;
        };

        passwordInput.addEventListener('input', updatePasswordRequirements);
        updatePasswordRequirements();
    }

    if (passwordInput && passwordToggle) {
        const eyeIcon = passwordToggle.querySelector('.icon-eye');
        const eyeOffIcon = passwordToggle.querySelector('.icon-eye-off');

        passwordToggle.addEventListener('click', () => {
            const isVisible = passwordInput.type === 'text';
            passwordInput.type = isVisible ? 'password' : 'text';
            passwordToggle.setAttribute('aria-pressed', String(!isVisible));
            passwordToggle.setAttribute('aria-label', isVisible ? 'Show password' : 'Hide password');
            if (eyeIcon) {
                if (!isVisible) {
                    eyeIcon.setAttribute('hidden', '');
                } else {
                    eyeIcon.removeAttribute('hidden');
                }
            }
            if (eyeOffIcon) {
                if (isVisible) {
                    eyeOffIcon.setAttribute('hidden', '');
                } else {
                    eyeOffIcon.removeAttribute('hidden');
                }
            }
            passwordInput.focus();
        });
    }

    // Provider fields toggle
    const registrationRole = document.querySelector('#role');
    const providerFields = document.querySelectorAll('[data-provider-field]');
    if (registrationRole && providerFields.length > 0) {
        if (roleParam === 'provider') {
            registrationRole.value = 'provider';
        }
        const businessNameInput = document.querySelector('#business_name');
        const syncProviderFields = () => {
            const isProvider = registrationRole.value === 'provider';
            providerFields.forEach((field) => {
                field.hidden = !isProvider;
            });
            if (businessNameInput) {
                businessNameInput.required = isProvider;
            }
        };
        registrationRole.addEventListener('change', syncProviderFields);
        syncProviderFields();
    }

    // Async form submission for login & register
    const authForm = document.querySelector('#login-form, #register-form');
    if (authForm) {
        const demoButtons = authForm.id === 'login-form'
            ? document.querySelectorAll('[data-demo-login]')
            : [];
        demoButtons.forEach((button) => {
            button.addEventListener('click', () => {
                const emailInput = document.querySelector('#email');
                const passwordInput = document.querySelector('#password');
                if (emailInput && passwordInput) {
                    emailInput.value = button.dataset.demoEmail || '';
                    passwordInput.value = button.dataset.demoPassword || '';
                    if (typeof authForm.requestSubmit === 'function') {
                        authForm.requestSubmit();
                    } else {
                        authForm.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
                    }
                }
            });
        });

        authForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const submitBtn = authForm.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
            }
            if (flashEl) {
                flashEl.hidden = true;
            }

            try {
                const res = await fetch(authForm.action, {
                    method: 'POST',
                    body: new FormData(authForm),
                    credentials: 'same-origin',
                });
                const payload = await res.json();
                if (payload.csrf_token && csrfInput) {
                    csrfInput.value = payload.csrf_token;
                }
                if (payload.ok && payload.redirect) {
                    window.location.href = payload.redirect;
                    return;
                }
                showFlash('error', payload.message || 'Please check your details and try again.');
                if (payload.redirect && flashEl) {
                    const link = document.createElement('a');
                    link.href = payload.redirect;
                    link.textContent = ' Log in here';
                    link.style.fontWeight = '700';
                    link.style.textDecoration = 'underline';
                    flashEl.append(link);
                }
            } catch (err) {
                showFlash('error', 'Network error. Please try again.');
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                }
            }
        });
    }
});
