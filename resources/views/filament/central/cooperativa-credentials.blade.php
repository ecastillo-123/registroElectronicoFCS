<div
    x-data="{
        copied: null,
        copyText(text, key) {
            const markCopied = () => {
                this.copied = key;
                setTimeout(() => {
                    if (this.copied === key) {
                        this.copied = null;
                    }
                }, 2000);
            };

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(markCopied).catch(() => this.fallbackCopy(text, markCopied));

                return;
            }

            this.fallbackCopy(text, markCopied);
        },
        fallbackCopy(text, markCopied) {
            const textarea = document.createElement('textarea');
            textarea.value = text;
            textarea.style.position = 'fixed';
            textarea.style.left = '-9999px';
            document.body.appendChild(textarea);
            textarea.focus();
            textarea.select();

            try {
                document.execCommand('copy');
                markCopied();
            } finally {
                document.body.removeChild(textarea);
            }
        },
    }"
    class="coop-cred"
>
    <style>
        .coop-cred { display: grid; gap: 1rem; }
        .coop-cred-help { margin: 0; font-size: .9rem; color: #475569; }
        .coop-cred-company { margin: 0; font-size: 1rem; font-weight: 700; color: #0F172A; }
        .coop-cred-field { display: grid; gap: .4rem; }
        .coop-cred-label { font-size: .85rem; font-weight: 600; color: #0F172A; }
        .coop-cred-row { display: flex; gap: .5rem; align-items: stretch; }
        .coop-cred-input {
            flex: 1 1 auto;
            min-width: 0;
            width: 100%;
            padding: .65rem .8rem;
            border: 1px solid #CBD5E1;
            border-radius: .55rem;
            background: #F8FAFC;
            color: #0F172A;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: .95rem;
            cursor: text;
        }
        .coop-cred-copy {
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 5.5rem;
            padding: .65rem .8rem;
            border: 0;
            border-radius: .55rem;
            background: #1D4ED8;
            color: #fff;
            font-size: .85rem;
            font-weight: 700;
            cursor: pointer;
        }
        .coop-cred-copy:hover { background: #1E40AF; }
        .coop-cred-warning {
            margin: 0;
            padding: .65rem .8rem;
            border-radius: .55rem;
            background: #FEF3C7;
            color: #92400E;
            font-size: .85rem;
        }
        html.dark .coop-cred-company,
        html.dark .coop-cred-label { color: #E2E8F0; }
        html.dark .coop-cred-help { color: #94A3B8; }
        html.dark .coop-cred-input { background: #111827; border-color: #374151; color: #F8FAFC; }
        html.dark .coop-cred-warning { background: rgba(217, 119, 6, .18); color: #FCD34D; }
    </style>

    <p class="coop-cred-help">Usa los botones para copiar el usuario y la contraseña temporal del administrador.</p>

    @if (filled($credentials['company'] ?? null))
        <p class="coop-cred-company">Cooperativa: {{ $credentials['company'] }}</p>
    @endif

    <div class="coop-cred-field">
        <label class="coop-cred-label" for="coop-cred-username">Usuario</label>
        <div class="coop-cred-row">
            <input
                id="coop-cred-username"
                type="text"
                class="coop-cred-input"
                value="{{ $credentials['username'] ?? '' }}"
                readonly
                x-ref="usernameInput"
                onclick="$el.select()"
            />
            <button
                type="button"
                class="coop-cred-copy"
                x-on:click="copyText($refs.usernameInput.value, 'username')"
            >
                <span x-text="copied === 'username' ? '¡Copiado!' : 'Copiar'">Copiar</span>
            </button>
        </div>
    </div>

    <div class="coop-cred-field">
        <label class="coop-cred-label" for="coop-cred-password">Contraseña temporal</label>
        <div class="coop-cred-row">
            <input
                id="coop-cred-password"
                type="text"
                class="coop-cred-input"
                value="{{ $credentials['password'] ?? '' }}"
                readonly
                x-ref="passwordInput"
                onclick="$el.select()"
            />
            <button
                type="button"
                class="coop-cred-copy"
                x-on:click="copyText($refs.passwordInput.value, 'password')"
            >
                <span x-text="copied === 'password' ? '¡Copiado!' : 'Copiar'">Copiar</span>
            </button>
        </div>
    </div>

    <p class="coop-cred-warning">Esta contraseña no se volverá a mostrar. El usuario deberá cambiarla al iniciar sesión.</p>
</div>
