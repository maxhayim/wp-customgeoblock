// Render PNG branding from the SVG sources with resvg (deterministic, no browser).
//   cd scripts/branding && npm ci && node render.mjs
import { Resvg } from '@resvg/resvg-js';
import { readFileSync, writeFileSync, mkdirSync, copyFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const B = join(root, 'assets', 'branding');
const W = join(root, '.wordpress-org');
mkdirSync(W, { recursive: true });

function render(svg, width, out) {
	const r = new Resvg(readFileSync(join(B, svg)), {
		fitTo: { mode: 'width', value: width },
		font: { loadSystemFonts: true, defaultFontFamily: 'Helvetica' },
	});
	const png = r.render();
	writeFileSync(join(B, out), png.asPng());
	console.log(`${out}: ${png.width}x${png.height}`);
}
render('icon.svg', 256, 'icon-256.png');
render('icon.svg', 128, 'icon-128.png');
render('logo.svg', 1760, 'logo.png');
render('banner.svg', 1544, 'banner-1544x500.png');
render('banner.svg', 772, 'banner-772x250.png');
render('social-preview.svg', 1280, 'social-preview.png');
for (const [from, to] of [['icon-256.png', 'icon-256x256.png'], ['icon-128.png', 'icon-128x128.png'], ['banner-1544x500.png', 'banner-1544x500.png'], ['banner-772x250.png', 'banner-772x250.png'], ['icon.svg', 'icon.svg']]) {
	copyFileSync(join(B, from), join(W, to));
}
