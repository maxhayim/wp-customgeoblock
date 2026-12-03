// CustomGeoBlock end-to-end tests against a running WordPress Playground
// (tests/e2e/serve.sh). Node 18+, no dependencies.
//
//   BASE=http://127.0.0.1:9400 node run.mjs
//
// Country is simulated with the CF-IPCountry header: the "reset" scenario
// treats loopback as a Cloudflare edge address. The "untrusted" scenario
// verifies the header is ignored when it is not from a trusted proxy.

const BASE = process.env.BASE || 'http://127.0.0.1:9400';
// Skip Playground's one-time auto-login redirect for anonymous requests.
const ANON = 'playground_auto_login_already_happened=1';
const results = [];

async function req(path, { country, lang, ua, cookie, method = 'GET' } = {}) {
	const headers = { Cookie: [ANON, cookie].filter(Boolean).join('; ') };
	if (country) headers['CF-IPCountry'] = country;
	if (lang !== undefined) headers['Accept-Language'] = lang;
	headers['User-Agent'] = ua || 'Mozilla/5.0 (CustomGeoBlock e2e)';
	const res = await fetch(BASE + path, { method, headers, redirect: 'manual' });
	const body = await res.text();
	return { status: res.status, headers: res.headers, body };
}
async function scenario(name) {
	const r = await req(`/?cgb_e2e=scenario&name=${name}`);
	if (r.status !== 200) throw new Error(`scenario ${name} failed: ${r.status} ${r.body.slice(0, 300)}`);
	return JSON.parse(r.body);
}
function robotsMeta(body) {
	const m = body.match(/<meta[^>]+name=['"]robots['"][^>]*content=['"]([^'"]*)['"]/i);
	return m ? m[1] : '';
}
function canonical(body) {
	const m = body.match(/<link[^>]+rel=['"]canonical['"][^>]*href=['"]([^'"]*)['"]/i);
	return m ? m[1] : '';
}
async function test(name, fn) {
	try {
		await fn();
		results.push({ name, ok: true });
		console.log(`  ok   ${name}`);
	} catch (e) {
		results.push({ name, ok: false, error: e.message });
		console.log(`  FAIL ${name}\n       ${e.message}`);
	}
}
function assert(cond, msg) { if (!cond) throw new Error(msg); }

const ZH = 'zh-CN,zh;q=0.9,en;q=0.6';
const EN = 'en-US,en;q=0.9';

console.log(`CustomGeoBlock e2e against ${BASE}`);
await req('/?cgb_e2e=clearlog');
await test('0. debug.log captures PHP notices (makes test 19 meaningful)', async () => {
	await req('/?cgb_e2e=probe');
	const r = await req('/?cgb_e2e=log');
	assert(/PHP Notice:.*customgeoblock e2e logging probe/.test(r.body), `probe not logged; log: ${r.body.slice(0, 200)}`);
	await req('/?cgb_e2e=clearlog');
});

/* ---- Chinese landing page (spec section: mandatory SEO regression tests) ---- */
await scenario('chinese');

await test('1. Visitor from China is redirected 302 to /zh-cn/', async () => {
	const r = await req('/', { country: 'CN', lang: EN });
	assert(r.status === 302, `status ${r.status}`);
	assert(/\/zh-cn\/$/.test(r.headers.get('location') || ''), `location ${r.headers.get('location')}`);
});
await test('2. Chinese browser language outside China (VPN case) is redirected', async () => {
	const r = await req('/', { country: 'US', lang: ZH });
	assert(r.status === 302 && /\/zh-cn\/$/.test(r.headers.get('location') || ''), `status ${r.status} location ${r.headers.get('location')}`);
});
await test('3. Redirect response is not cacheable and carries no noindex', async () => {
	const r = await req('/', { country: 'CN', lang: ZH });
	const cc = r.headers.get('cache-control') || '';
	assert(/no-store/.test(cc) && /private/.test(cc), `cache-control: ${cc}`);
	assert(!/noindex/i.test(r.headers.get('x-robots-tag') || ''), `x-robots-tag: ${r.headers.get('x-robots-tag')}`);
});
await test('4. No redirect loop: Chinese visitor on /zh-cn/ gets 200', async () => {
	const r = await req('/zh-cn/', { country: 'CN', lang: ZH });
	assert(r.status === 200, `status ${r.status} location ${r.headers.get('location')}`);
});
await test('5. /zh-cn/ outputs noindex, follow (meta + X-Robots-Tag)', async () => {
	const r = await req('/zh-cn/', { country: 'US', lang: EN });
	const meta = robotsMeta(r.body);
	assert(/noindex/.test(meta) && /follow/.test(meta) && !/nofollow/.test(meta), `robots meta: "${meta}"`);
	assert(/noindex/i.test(r.headers.get('x-robots-tag') || ''), `x-robots-tag: ${r.headers.get('x-robots-tag')}`);
});
await test('6. Homepage stays indexable for crawlers and non-matching visitors', async () => {
	for (const ua of ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'Mozilla/5.0 (CustomGeoBlock e2e)']) {
		const r = await req('/', { country: 'US', lang: EN, ua });
		assert(r.status === 200, `status ${r.status} for ${ua}`);
		assert(!/noindex/.test(robotsMeta(r.body)), `homepage robots meta: ${robotsMeta(r.body)}`);
		assert(!/noindex/i.test(r.headers.get('x-robots-tag') || ''), 'homepage X-Robots-Tag noindex');
	}
});
await test('7. Crawler without Accept-Language is not redirected', async () => {
	const r = await req('/', { country: 'US', lang: '', ua: 'Mozilla/5.0 (compatible; bingbot/2.0)' });
	assert(r.status === 200, `status ${r.status}`);
});
await test('8. /zh-cn/ is excluded from the core page sitemap; homepage and /about/ are listed', async () => {
	const r = await req('/wp-sitemap-posts-page-1.xml', { country: 'CN', lang: ZH });
	assert(r.status === 200, `sitemap status ${r.status}`);
	assert(!/\/zh-cn\//.test(r.body), 'zh-cn present in sitemap');
	assert(/\/about\//.test(r.body), 'about missing from sitemap');
});
await test('9. robots.txt, sitemap index and wp-login.php are never redirected', async () => {
	for (const p of ['/robots.txt', '/wp-sitemap.xml', '/wp-login.php']) {
		const r = await req(p, { country: 'CN', lang: ZH });
		assert(r.status === 200, `${p} → ${r.status} ${r.headers.get('location') || ''}`);
	}
});
await test('10. REST API is never redirected', async () => {
	const r = await req('/wp-json/', { country: 'CN', lang: ZH });
	assert(r.status === 200, `status ${r.status}`);
});
await test('11. Visitor choice "original site" disables the redirect', async () => {
	const r1 = await req('/?cgb_pref=original&value=1', { country: 'CN', lang: ZH });
	const set = r1.headers.get('set-cookie') || '';
	const m = set.match(/cgb_pref=([^;]+)/);
	assert(m, `no preference cookie (status ${r1.status}, set-cookie: ${set})`);
	const r2 = await req('/', { country: 'CN', lang: ZH, cookie: `cgb_pref=${m[1]}` });
	assert(r2.status === 200, `status ${r2.status} location ${r2.headers.get('location')}`);
});
await test('12. POST requests are not redirected', async () => {
	const r = await req('/', { country: 'CN', lang: ZH, method: 'POST' });
	assert(r.status !== 302, `status ${r.status}`);
});

/* ---- Spoofing and emergency ---- */
await scenario('chinese');
await scenario('untrusted');
await test('13. CF-IPCountry from an untrusted peer is ignored', async () => {
	const r = await req('/', { country: 'CN', lang: EN });
	assert(r.status === 200, `status ${r.status} location ${r.headers.get('location')}`);
});
await scenario('chinese');
await scenario('emergency');
await test('14. Emergency switch stops enforcement', async () => {
	const r = await req('/', { country: 'CN', lang: ZH });
	assert(r.status === 200, `status ${r.status}`);
});

/* ---- Maintenance ---- */
await scenario('maintenance');
await test('15. Conditional maintenance: 503 + Retry-After, no noindex, matching visitors only', async () => {
	const r = await req('/about/', { country: 'JP', lang: 'ja' });
	assert(r.status === 503, `status ${r.status}`);
	assert(r.headers.get('retry-after') === '600', `retry-after ${r.headers.get('retry-after')}`);
	assert(!/noindex/.test(robotsMeta(r.body)) && !/noindex/i.test(r.headers.get('x-robots-tag') || ''), 'maintenance response has noindex');
	const other = await req('/about/', { country: 'US', lang: EN });
	assert(other.status === 200, `non-matching visitor status ${other.status}`);
	const home = await req('/', { country: 'JP', lang: 'ja' });
	assert(home.status === 200, `out-of-scope URL status ${home.status}`);
});

/* ---- Same-URL replacement ---- */
await scenario('replace');
await test('16. Same-URL replacement keeps the original canonical and does not leak noindex', async () => {
	const r = await req('/about/', { country: 'DE', lang: 'de' });
	assert(r.status === 200, `status ${r.status}`);
	assert(r.body.includes('这是简体中文页面'), 'replacement content not shown');
	assert(/\/about\/$/.test(canonical(r.body)), `canonical ${canonical(r.body)}`);
	assert(!/noindex/.test(robotsMeta(r.body)), `robots ${robotsMeta(r.body)}`);
	assert(!/noindex/i.test(r.headers.get('x-robots-tag') || ''), 'X-Robots-Tag noindex leaked');
});

/* ---- Block ---- */
await scenario('block');
await test('17. Block rule returns the configured status (451)', async () => {
	const r = await req('/', { country: 'RU', lang: 'ru' });
	assert(r.status === 451, `status ${r.status}`);
	const ok = await req('/', { country: 'US', lang: EN });
	assert(ok.status === 200, `non-matching status ${ok.status}`);
});

/* ---- Defaults ---- */
await test('18. Every library example is stored disabled', async () => {
	const out = await scenario('examples');
	const enabled = Object.entries(out).filter(([, v]) => v);
	assert(enabled.length === 0, `enabled: ${enabled.map(([k]) => k).join(', ')}`);
});
await scenario('reset');

await test('19. No PHP errors, warnings or notices in debug.log', async () => {
	const r = await req('/?cgb_e2e=log');
	const lines = r.body.split('\n').filter((l) => /PHP (Fatal|Warning|Notice|Deprecated|Parse)/.test(l) && /customgeoblock/i.test(l));
	assert(lines.length === 0, lines.slice(0, 5).join('\n'));
});

const failed = results.filter((r) => !r.ok);
console.log(`\n${results.length - failed.length} passed, ${failed.length} failed`);
process.exit(failed.length ? 1 : 0);
