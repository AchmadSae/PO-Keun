<!doctype html>
<html lang="id" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>PO-Keun API</title>
    <script src="https://unpkg.com/@stoplight/elements@8.4.2/web-components.min.js"></script>
    <link rel="stylesheet" href="https://unpkg.com/@stoplight/elements@8.4.2/styles.min.css">
    <script>
        // "Try it" on this host: send Laravel's XSRF-TOKEN cookie back as a header. Never to another origin.
        const originalFetch = window.fetch;
        window.fetch = (input, options = {}) => {
            const url = new URL(input instanceof Request ? input.url : input, location.href);
            const token = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='));
            if (url.origin !== location.origin || !token) {
                return originalFetch(input, options);
            }
            const headers = new Headers(options.headers || (input instanceof Request ? input.headers : undefined));
            headers.set('X-XSRF-TOKEN', decodeURIComponent(token.slice('XSRF-TOKEN='.length)));
            return originalFetch(input, { ...options, headers });
        };
    </script>
    <style>html, body { margin: 0; height: 100%; }</style>
</head>
<body style="height: 100vh; overflow-y: hidden">
<elements-api apiDescriptionUrl="/docs/api.json" router="hash" layout="responsive" tryItCredentialsPolicy="include"></elements-api>
</body>
</html>
