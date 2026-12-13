/**
 * The app's pages call Laravel with plain fetch(). This patch makes those calls safe
 * and consistent for same-origin requests:
 * - sends Laravel's XSRF-TOKEN cookie as the X-XSRF-TOKEN header on writes, so CSRF
 *   checks pass even where the browser doesn't send Sec-Fetch-Site (plain http on a LAN IP);
 * - asks for JSON, so auth / permission failures come back as 401 / 403 JSON instead of HTML;
 * - sends the user to the login page when the session has expired (401).
 */
const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

function readCookie(name: string): string | null {
    const match = document.cookie.split('; ').find((row) => row.startsWith(`${name}=`));

    return match ? decodeURIComponent(match.slice(name.length + 1)) : null;
}

export function installSecureFetch(): void {
    if (typeof window === 'undefined' || (window.fetch as { __secured?: boolean }).__secured) {
        return;
    }

    const originalFetch = window.fetch.bind(window);

    const securedFetch = async (input: RequestInfo | URL, init: RequestInit = {}): Promise<Response> => {
        const url = new URL(input instanceof Request ? input.url : String(input), window.location.href);

        if (url.origin !== window.location.origin) {
            return originalFetch(input, init);
        }

        const method = (init.method ?? (input instanceof Request ? input.method : 'GET')).toUpperCase();
        const headers = new Headers(input instanceof Request ? input.headers : undefined);
        new Headers(init.headers).forEach((value, key) => headers.set(key, value));

        if (!headers.has('Accept')) {
            headers.set('Accept', 'application/json');
        }

        if (!headers.has('X-Requested-With')) {
            headers.set('X-Requested-With', 'XMLHttpRequest');
        }

        const xsrf = readCookie('XSRF-TOKEN');

        if (xsrf && WRITE_METHODS.includes(method) && !headers.has('X-XSRF-TOKEN')) {
            headers.set('X-XSRF-TOKEN', xsrf);
        }

        const response = await originalFetch(input, { ...init, headers, credentials: init.credentials ?? 'same-origin' });

        if (response.status === 401 && !url.pathname.startsWith('/login')) {
            window.location.href = '/login';
        }

        return response;
    };

    (securedFetch as unknown as { __secured: boolean }).__secured = true;
    window.fetch = securedFetch as typeof window.fetch;
}
