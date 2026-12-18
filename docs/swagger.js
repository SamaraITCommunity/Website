const themePicker = document.getElementById('docs-theme');
const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');
const themeKey = 'sitc-swagger-theme';

function applyTheme() {
    const preference = themePicker.value;
    const dark = preference === 'dark' || (preference === 'system' && systemTheme.matches);
    document.documentElement.classList.toggle('dark-mode', dark);
}

try {
    const savedTheme = localStorage.getItem(themeKey);
    if (savedTheme === 'light' || savedTheme === 'dark') {
        themePicker.value = savedTheme;
    }
} catch {
    // The system theme remains available when preferences cannot be stored.
}
applyTheme();
systemTheme.addEventListener('change', applyTheme);
themePicker.addEventListener('change', () => {
    applyTheme();
    try {
        localStorage.setItem(themeKey, themePicker.value);
    } catch {
        // The current page still uses the selected theme.
    }
});

SwaggerUIBundle({
    dom_id: '#swagger-ui',
    url: '/api/openapi.json',
    deepLinking: true,
    docExpansion: 'list',
    filter: true,
    validatorUrl: null,
    showMutatedRequest: false,

    async requestInterceptor(request) {
        const url = new URL(request.url, window.location.href);
        const methods = ['POST', 'PATCH', 'DELETE'];
        if (url.origin !== window.location.origin || !url.pathname.startsWith('/api/v1/')
            || !methods.includes(request.method?.toUpperCase())) {
            return request;
        }

        const response = await fetch('/api/v1/auth/csrf', { cache: 'no-store' });
        if (!response.ok) {
            throw new Error('Не удалось получить CSRF-токен.');
        }

        const { token } = await response.json();
        request.headers['X-CSRF-Token'] = token;
        return request;
    },
});
