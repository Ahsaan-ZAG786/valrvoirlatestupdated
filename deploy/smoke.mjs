// Read-only catalog and access checks; the empty checkout must not create an order.
import assert from 'node:assert/strict';
const base = new URL(process.env.APP_URL);
assert.equal(base.protocol, 'https:');
async function request(path, status, method = 'GET', privateRoute = false) {
    const response = await fetch(new URL(path, base), {
        method, redirect: 'manual', signal: AbortSignal.timeout(15000),
        headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
        body: method === 'POST' ? '{}' : undefined,
    });
    assert.equal(response.status, status);
    if (privateRoute) {
        assert.match(response.headers.get('cache-control') || '', /no-store/);
        assert.match(response.headers.get('x-robots-tag') || '', /noindex/);
    }
    const text = await response.text();
    assert(!/Stack trace:|APP_KEY=|DB_PASSWORD=/.test(text));
    console.log(method, path, status);
    return text;
}
try {
    assert((await request('/', 200)).includes('/api/store/checkout'));
    const {products} = JSON.parse(await request('/api/store/catalog', 200));
    assert(products.length > 0);
    const path = '/api/store/products/' + encodeURIComponent(products[0].handle);
    assert(JSON.parse(await request(path, 200)).handle === products[0].handle);
    await request('/api/store/checkout', 422, 'POST', true);
    await request('/admin/orders', 401, 'GET', true);
    await request('/login', 419, 'POST', true);
    const manifest = JSON.parse(await request('/build/manifest.json', 200));
    const entry = manifest['resources/js/app.js'].file;
    assert(/^assets\/[\w.-]+\.js$/.test(entry));
    await request('/build/' + entry, 200);
} catch {
    console.error('Smoke check failed; response details withheld.');
    process.exitCode = 1;
}
