export default {
    fetch(request) {
        return new Response(request.method === 'HEAD' ? null : 'Page not found.\n', {
            status: 404,
            headers: {
                'Cache-Control': 'no-store',
                'Content-Type': 'text/plain; charset=utf-8',
                'Referrer-Policy': 'no-referrer',
                'X-Content-Type-Options': 'nosniff',
                'X-Robots-Tag': 'noindex, nofollow',
            },
        });
    },
};
