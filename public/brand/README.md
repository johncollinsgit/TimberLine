# Everbranch logo guide

![Everbranch in Carved serif](everbranch-lockup.svg)

Use **Carved serif** for the Everbranch name wherever it appears as a logo.
The angled E and the curved finish of the h are part of the artwork. Preserve
the proportions, spacing and evergreen ink (`#173d31`).

| Placement | Artwork |
| --- | --- |
| Website, product or presentation | [Leaf and lettering](everbranch-lockup.svg) |
| An existing or independently animated leaf | [Lettering only](everbranch-wordmark.svg) |
| App tile, favicon or collapsed navigation | [Leaf](everbranch-mark.svg) |
| Email on a light background | [Green PNG](everbranch-lockup.png) |
| Email on a dark background | [Ivory PNG](everbranch-lockup-light.png) |

The email images are transparent and measure 1180 × 200 pixels. Use the
shared email partial at 177 × 30 pixels and set the alternative text to
Everbranch. A decorative leaf beside the name has empty alternative text.
Keep the full name readable on a phone and use the leaf alone in square spaces.

On the homepage the leaf drifts in from the right, rotates above the name
and settles beside the E. Reduced motion and Skip intro show the finished logo.
Everbranch films use the same arrival, hold the name in place, then let the leaf
lift away. Keep the other brands' animations and customers' own logos intact.
Use the existing interface typeface for product names such as Teams or Retail,
ordinary references to Everbranch, and running text.

## Regenerating exports

Edit [the master SVG](everbranch-lockup.svg) once. Keep its `leaf` and
`lettering` elements identifiable. From the project root with dependencies installed, run

```sh
node scripts/generate-everbranch-logos.js
node scripts/generate-everbranch-og.js
php vendor/bin/pest tests/Feature/Everbranch/BrandAssetRolloutTest.php
```

The first command creates the lettering, authentication logo, email PNGs
and local copies for Field, Studio and Remotion. The second builds the
social previews. Commit the regenerated files with the master. Use
`config('everbranch.brand_assets')` for paths in Laravel and
`<x-brand.wordmark />` beside an existing leaf. Add `full` for both
parts or `light` for a dark surface.
