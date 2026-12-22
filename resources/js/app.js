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
