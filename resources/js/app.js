import Swal from 'sweetalert2';
import './article-editor';

window.Swal = Swal;

const swalThemeOptions = () => {
    const isDark = document.documentElement.classList.contains('dark');

    return {
        background: isDark ? '#1e293b' : '#f8fafc',
        color: isDark ? '#f1f5f9' : '#0f172a',
        backdrop: isDark ? 'rgba(2, 6, 23, 0.80)' : 'rgba(15, 23, 42, 0.65)',
        cancelButtonColor: isDark ? '#475569' : '#64748b',
    };
};

window.confirmAction = async ({
    title = 'Lanjutkan tindakan?',
    text = '',
    icon = 'warning',
    confirmText = 'Ya, Lanjutkan',
    cancelText = 'Batal',
    confirmColor = '#4f46e5',
} = {}) => {
    if (typeof window.Swal?.fire !== 'function') {
        return window.confirm(text ? `${title}\n\n${text}` : title);
    }

    const result = await window.Swal.fire({
        ...swalThemeOptions(),
        title,
        text,
        icon,
        showCancelButton: true,
        confirmButtonText: confirmText,
        cancelButtonText: cancelText,
        confirmButtonColor: confirmColor,
        reverseButtons: true,
        focusCancel: true,
    });

    return Boolean(result.isConfirmed);
};

window.confirmLivewireAction = (wire, method, id, options = {}) => {
    window.confirmAction(options).then((confirmed) => {
        if (confirmed) {
            wire[method](id);
        }
    });
};

window.confirmDelete = async ({
    title = 'Hapus data?',
    text = 'Data yang dihapus tidak dapat dikembalikan.',
    confirmText = 'Ya, Hapus',
    cancelText = 'Batal',
} = {}) => window.confirmAction({
    title,
    text,
    icon: 'warning',
    confirmText,
    cancelText,
    confirmColor: '#dc2626',
});

window.confirmLivewireDelete = (wire, method, id, options = {}) => {
    window.confirmDelete(options).then((confirmed) => {
        if (confirmed) {
            wire[method](id);
        }
    });
};

if (!window.__swalNotifyListenerRegistered) {
    window.__swalNotifyListenerRegistered = true;

    window.addEventListener('swal-notify', (event) => {
        if (typeof window.Swal?.fire !== 'function') {
            return;
        }

        const detail = event.detail ?? {};

        window.Swal.fire({
            ...swalThemeOptions(),
            icon: detail.icon ?? 'info',
            title: detail.title ?? 'Informasi',
            text: detail.text ?? '',
            confirmButtonColor: '#4f46e5',
            timer: detail.icon === 'success' ? 2200 : undefined,
            showConfirmButton: detail.icon !== 'success',
        });
    });
}

// Global centered full-page loading overlay for Livewire action calls (buttons, forms, uploads)
if (!window.__globalLoaderRegistered) {
    window.__globalLoaderRegistered = true;

    let activeCalls = 0;
    let showTimer = null;

    const getOverlay = () => document.getElementById('global-loading-overlay');

    const showOverlay = () => {
        const overlay = getOverlay();
        if (!overlay) {
            return;
        }
        overlay.classList.remove('hidden');
        overlay.classList.add('flex');
        overlay.setAttribute('aria-hidden', 'false');
    };

    const hideOverlay = () => {
        const overlay = getOverlay();
        if (!overlay) {
            return;
        }
        overlay.classList.add('hidden');
        overlay.classList.remove('flex');
        overlay.setAttribute('aria-hidden', 'true');
    };

    const beginActionLoading = () => {
        activeCalls += 1;
        if (activeCalls === 1 && showTimer === null) {
            showTimer = window.setTimeout(() => {
                showTimer = null;
                if (activeCalls > 0) {
                    showOverlay();
                }
            }, 100);
        }
    };

    const endActionLoading = () => {
        activeCalls = Math.max(0, activeCalls - 1);
        if (activeCalls === 0) {
            if (showTimer !== null) {
                window.clearTimeout(showTimer);
                showTimer = null;
            }
            hideOverlay();
        }
    };

    const resetActionLoading = () => {
        activeCalls = 0;
        if (showTimer !== null) {
            window.clearTimeout(showTimer);
            showTimer = null;
        }
        hideOverlay();
    };

    const registerLivewireLoaderHook = () => {
        if (!window.Livewire || typeof window.Livewire.hook !== 'function' || window.__livewireLoaderHooked) {
            return;
        }

        window.__livewireLoaderHooked = true;

        window.Livewire.hook('commit', ({ commit, respond, succeed, fail }) => {
            const hasCalls = Array.isArray(commit?.calls) && commit.calls.length > 0;
            if (!hasCalls) {
                return;
            }

            let finished = false;
            const complete = () => {
                if (finished) {
                    return;
                }
                finished = true;
                endActionLoading();
            };

            beginActionLoading();
            respond(complete);
            succeed(complete);
            fail(complete);
        });
    };

    document.addEventListener('livewire:init', registerLivewireLoaderHook);
    document.addEventListener('livewire:navigated', resetActionLoading);
    registerLivewireLoaderHook();
}
