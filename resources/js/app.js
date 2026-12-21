import Swal from 'sweetalert2';

window.Swal = Swal;

const swalThemeOptions = () => {
    const isDark = document.documentElement.classList.contains('dark');

    return {
        background: isDark ? '#111827' : '#f5f7fb',
        color: isDark ? '#e2e8f0' : '#0f172a',
        cancelButtonColor: isDark ? '#334155' : '#64748b',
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
