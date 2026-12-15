import { readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const root = fileURLToPath(new URL('../public/', import.meta.url));
const browser = await chromium.launch();
try {
  const page = await browser.newPage();
  for (const [name, width, height] of [
    ['og-image-v2', 1200, 630],
    ['brand/everbranch-share-watercolor-v1', 1734, 907],
  ]) {
    const base = path.join(root, name);
    // Keep both cards tied to the master logo, without external network requests.
    const svg = readFileSync(base + '.svg', 'utf8').replace(/<image href="([^"]+)"/g, (_, src) => {
      const type = src.endsWith('.svg') ? 'svg+xml' : path.extname(src).slice(1);
      const data = readFileSync(path.resolve(path.dirname(base), src)).toString('base64');
      return '<image href="data:image/' + type + ';base64,' + data + '"';
    });
    await page.setViewportSize({ width, height });
    await page.setContent('<style>body{margin:0}</style>' + svg);
    await page.screenshot({ path: base + '.png' });
  }
} finally {
  await browser.close();
}
