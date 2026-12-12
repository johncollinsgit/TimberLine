import path from 'path';
import { fileURLToPath } from 'url';
import sharp from 'sharp';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const width = 1200;
const height = 630;

const svg = Buffer.from(`
  <svg width="${width}" height="${height}" viewBox="0 0 ${width} ${height}" xmlns="http://www.w3.org/2000/svg">
    <defs>
      <linearGradient id="wash" x1="0" y1="0" x2="1" y2="0">
        <stop offset="0" stop-color="#f5f0e4" stop-opacity="0.96"/>
        <stop offset="0.62" stop-color="#f5f0e4" stop-opacity="0.62"/>
        <stop offset="1" stop-color="#f5f0e4" stop-opacity="0"/>
      </linearGradient>
      <filter id="shadow" x="-20%" y="-20%" width="140%" height="140%">
        <feDropShadow dx="0" dy="14" stdDeviation="18" flood-color="#10251e" flood-opacity="0.16"/>
      </filter>
    </defs>
    <rect width="${width}" height="${height}" fill="url(#wash)"/>
    <rect x="28" y="28" width="1144" height="574" rx="30" fill="none" stroke="#f8f5ed" stroke-opacity="0.82" stroke-width="2"/>
    <text x="76" y="326" fill="#102a24" font-family="Georgia, 'Times New Roman', serif" font-size="78" font-weight="700" letter-spacing="-3.4">Work, in</text>
    <text x="76" y="410" fill="#102a24" font-family="Georgia, 'Times New Roman', serif" font-size="78" font-weight="700" letter-spacing="-3.4">one place.</text>
    <line x1="78" y1="460" x2="250" y2="460" stroke="#c96b43" stroke-width="6" stroke-linecap="round"/>
    <text x="78" y="530" fill="#24493f" font-family="Arial, Helvetica, sans-serif" font-size="24" font-weight="600" letter-spacing="0.2">theeverbranch.com</text>
  </svg>
`);

async function generate() {
  const background = await sharp(path.join(root, 'public/images/public-site/everbranch-og-background-v2.png'))
    .resize(width, height, { fit: 'cover', position: 'centre' })
    .png()
    .toBuffer();

  const logo = await sharp(path.join(root, 'public/brand/everbranch-lockup.svg'))
    .resize(300)
    .png()
    .toBuffer();

  await sharp(background)
    .composite([
      { input: svg },
      { input: logo, left: 76, top: 72 },
    ])
    .png({ compressionLevel: 9, quality: 92 })
    .toFile(path.join(root, 'public/og-image-v2.png'));

  // The services page uses a wider watercolor card with its own copy.
  const landscape = path.join(root, 'public/brand/watercolor-home/blue-ridge.webp');
  const partnerLogo = await sharp(path.join(root, 'public/brand/everbranch-lockup.svg'))
    .resize(434).png().toBuffer();
  const copy = Buffer.from(`
    <svg xmlns="http://www.w3.org/2000/svg" width="1734" height="907">
      <defs>
        <linearGradient id="paper" x1="0" y1="0" x2="1" y2=".24">
          <stop offset="0" stop-color="#fff9eb" stop-opacity=".97"/>
          <stop offset=".49" stop-color="#fff9eb" stop-opacity=".9"/>
          <stop offset=".86" stop-color="#fff9eb" stop-opacity="0"/>
        </linearGradient>
      </defs>
      <rect width="1734" height="907" fill="url(#paper)"/>
      <g fill="#173d31" font-family="Arial, sans-serif">
        <text x="125" y="283" font-size="78" font-weight="700" letter-spacing="-2">A development partner
          <tspan x="125" dy="86">who gets to know</tspan>
          <tspan x="125" dy="86">your business.</tspan>
        </text>
        <text x="130" y="555" font-size="39">Custom software, websites and automation
          <tspan x="130" dy="51">built around your people, your needs</tspan>
          <tspan x="130" dy="51">and the way you work.</tspan>
        </text>
        <text x="130" y="810" font-size="26" font-weight="700">theeverbranch.com   |   Built by Evergrove Software</text>
      </g>
    </svg>`);
  await sharp(landscape).resize(1734, 907)
    .composite([{ input: copy }, { input: partnerLogo, left: 125, top: 75 }])
    .png({ compressionLevel: 9, palette: true })
    .toFile(path.join(root, 'public/brand/everbranch-share-watercolor-v1.png'));
}

generate().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
