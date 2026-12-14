<x-filament-panels::page>
    <div class="mx-auto w-full max-w-xl">
        <style>
            .fi-cp-form { display: grid; gap: 1rem; }
            .fi-cp-field { display: grid; gap: .35rem; }
            .fi-cp-label { font-size: .875rem; font-weight: 600; color: #0F172A; }
            .fi-cp-input { width: 100%; padding: .65rem .8rem; border: 1px solid #CBD5E1; border-radius: .6rem; font-size: .95rem; }
            .fi-cp-error { color: #B91C1C; font-size: .8rem; }
            .fi-cp-submit { display: inline-flex; justify-content: center; padding: .75rem 1rem; border: 0; border-radius: .6rem; background: #1D4ED8; color: #fff; font-weight: 700; cursor: pointer; }
            .fi-cp-help { color: #64748B; font-size: .85rem; }
        </style>

        <p class="fi-cp-help">
            Debes actualizar tu contraseña temporal antes de continuar usando el sistema.
        </p>

        <form wire:submit="changePassword" class="fi-cp-form">
            <div class="fi-cp-field">
                <label class="fi-cp-label" for="current_password">Contraseña actual</label>
                <input id="current_password" type="password" class="fi-cp-input" wire:model="current_password" autocomplete="current-password" />
                @error('current_password') <span class="fi-cp-error">{{ $message }}</span> @enderror
            </div>

            <div class="fi-cp-field">
                <label class="fi-cp-label" for="password">Nueva contraseña</label>
                <input id="password" type="password" class="fi-cp-input" wire:model="password" autocomplete="new-password" />
                @error('password') <span class="fi-cp-error">{{ $message }}</span> @enderror
            </div>

            <div class="fi-cp-field">
                <label class="fi-cp-label" for="password_confirmation">Confirmar nueva contraseña</label>
                <input id="password_confirmation" type="password" class="fi-cp-input" wire:model="password_confirmation" autocomplete="new-password" />
            </div>

            <button type="submit" class="fi-cp-submit">Guardar contraseña</button>
        </form>
    </div>
</x-filament-panels::page>
