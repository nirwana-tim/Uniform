import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

const csrfToken = document.querySelector('meta[name="csrf-token"]');
if (csrfToken) {
    window.axios.defaults.headers.common['X-CSRF-TOKEN'] = csrfToken.getAttribute('content');
}

let sessionExpiredHandled = false;
window.axios.interceptors.response.use(
    (response) => response,
    (error) => {
        const status = error?.response?.status;
        if (status === 419 && !sessionExpiredHandled) {
            sessionExpiredHandled = true;
            if (typeof window.showAppModal === 'function') {
                window.showAppModal({
                    type: 'warning',
                    title: 'Sesi Berakhir',
                    message: 'Sesi Anda telah berakhir. Halaman akan dimuat ulang.',
                    confirmText: 'Muat Ulang',
                    onConfirm: () => window.location.reload(),
                });
            } else {
                window.location.reload();
            }
        } else if (status === 401 && window.location.pathname !== '/login') {
            window.location.href = '/login';
        }

        return Promise.reject(error);
    }
);
