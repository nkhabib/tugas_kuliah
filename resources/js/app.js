import Swal from 'sweetalert2';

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

window.confirmDelete = async ({
    title = 'Hapus data?',
    text = 'Data yang dihapus tidak dapat dikembalikan.',
    confirmText = 'Ya, Hapus',
    cancelText = 'Batal',
} = {}) => {
    if (typeof window.Swal?.fire !== 'function') {
        return window.confirm(`${title}\n\n${text}`);
    }

    const result = await window.Swal.fire({
        ...swalThemeOptions(),
        title,
        text,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: confirmText,
        cancelButtonText: cancelText,
        confirmButtonColor: '#dc2626',
        reverseButtons: true,
        focusCancel: true,
    });

    return Boolean(result.isConfirmed);
};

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
