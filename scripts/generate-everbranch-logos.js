// Source artwork is a single self-contained SVG. Standalone packages cannot
// resolve a reference back to the website, so ship an identical copy with each.
import { readFile, writeFile } from 'node:fs/promises';
import sharp from 'sharp';

const at = path => new URL('../' + path, import.meta.url);
const full = (await readFile(at('public/brand/everbranch-lockup.svg'), 'utf8')).replaceAll('\r\n', '\n');
const lettering = full.match(/<g id="lettering"[^>]*>\s*(<g [\s\S]+?<\/g>)\s*<\/g>/)?.[1];
if (!lettering || !full.includes('id="leaf"')) throw new Error('Expected the Everbranch leaf and lettering');
const word = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="-1 0 666 111" role="img" aria-label="Everbranch">
  <title>Everbranch</title>
  ${lettering.replaceAll('\n  ', '\n')}
</svg>
`;
await writeFile(at('public/brand/everbranch-wordmark.svg'), word);
for (const target of [
    'public/brand/everbranch-auth.svg',
    'public/field/brand/everbranch-lockup.svg',
    'native/studio-windows/editor-ui/everbranch-lockup.svg',
    'remotion/public/brand/everbranch-lockup.svg',
]) {
    await writeFile(at(target), full);
}
for (const [suffix, svg] of [['', full], ['-light', full.replaceAll('#173d31', '#fffdf7')]]) {
    const png = await sharp(Buffer.from(svg), {density: 288}).resize(1180, 200).png().toBuffer();
    await writeFile(at('public/brand/everbranch-lockup' + suffix + '.png'), png);
}
