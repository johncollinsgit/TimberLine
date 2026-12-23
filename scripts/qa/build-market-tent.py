"""Build the Markets & Makers outlined SVGs. Run from the repository root with fonttools and brotli."""
from pathlib import Path
from fontTools.ttLib import TTFont
from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen

root = Path("public/images/marketplace")
dest = root / "tent"
dest.mkdir(exist_ok=True)
font = TTFont(root / "basket/baskervville.woff2")
glyphs = font.getGlyphSet()
cmap = font.getBestCmap()


def word(text, x, y, size, color, width):
    scale = size / font["head"].unitsPerEm
    names = [cmap[ord(char)] for char in text]
    advance = sum(glyphs[n].width for n in names)
    sx = (width - (len(names) - 1) * .55) / advance
    pen = SVGPathPen(glyphs, ntos=lambda n: f"{n:.2f}".rstrip("0").rstrip(".") or "0")
    for n in names:
        glyphs[n].draw(TransformPen(pen, (sx, 0, 0, -scale, x, y)))
        x += glyphs[n].width * sx + .55
    return f'<path fill="{color}" stroke="{color}" stroke-width="1.22" stroke-linejoin="round" d="{pen.getCommands()}"/>'


# Retain the serif face and align the custom squared terminal s on both lines.
terminal = "M17.6 1.8V8.75H15.55C14.85 4.46 12.3 1.98 8.75 1.98C5.72 1.98 3.55 3.67 3.55 6.36C3.55 8.98 5.38 10.42 9.2 12.08L11.69 13.16C16.54 15.25 18.7 17.51 18.7 21.3C18.7 26.2 14.85 29 9.55 29C5.95 29 2.76 28.15 .43 26.88V19.64H2.42C3.35 24.63 6.3 26.99 10.05 26.99C13.6 26.99 15.25 25 15.25 22.68C15.25 20.28 13.63 18.85 9.65 17.13L6.2 15.62C2.2 13.84 .16 11.33 .16 7.9C.16 3.23 3.85 0 9 0C12.53 0 15 .54 17.6 1.8Z"


def label(text, x, y, size, color, width):
    scale = size / 62
    right = 221.5 if size == 62 else x + width - 2
    start = right - 18.7 * scale
    gap = (4.1 if text == "Markets" else 3.55) * scale
    prefix = word(text[:-1], x, y, size, color, start - gap - x)
    return prefix + (f'<path fill="{color}" stroke="{color}" stroke-width=".48" '
                     f'transform="translate({start:.3f} {y - 28.25 * scale:.3f}) scale({scale:.5f})" d="{terminal}"/>')


def tent(light, motion):
    # The SVG master contains an open, still group for reduced motion and non-browser surfaces.
    art = Path(__file__).with_name("market-tent.svg").read_text(encoding="utf8")
    if light:
        art = art.replace("#335044", "#c4d3c5").replace("#708d7d", "#9fbbb1").replace('stroke-width="1.95"', 'stroke-width="1.25"')
    inside = art.split("<defs>", 1)[1].rsplit("</svg>", 1)[0]
    if not motion:
        inside = inside.split("</defs>", 1)[0] + "</defs>" + inside.split('<g class="rest">', 1)[1].rsplit("</g>", 1)[0]
    return "<defs>" + inside


def emit(name, width, content):
    svg = (f'<svg xmlns="http://www.w3.org/2000/svg" width="{width}" height="120" '
           f'viewBox="0 0 {width} 120" role="img" aria-label="Markets and Makers">'
           f'<title>Markets &amp; Makers</title>{content}</svg>\n')
    (dest / (name + ".svg")).write_text(svg, encoding="utf8", newline="\n")


emit("mark", 120, '<g transform="translate(0 10.52) scale(.52632)">' + tent(False, False) + '</g>')
for light in [False, True]:
    color = "#fff8e6" if light else "#292b26"
    accent = "#f3ba70" if light else "#a24f36"
    for wide in ([False] if light else [False, True]):
        if wide:
            lines = label("Markets", 2, 79, 55, color, 184) + word("&", 196, 79, 50, accent, 40) + label("Makers", 245, 79, 55, color, 169)
        else:
            lines = label("Markets", 2, 52, 62, color, 219) + word("&", 2, 111, 52, accent, 42) + label("Makers", 52, 111, 62, color, 172)
        for motion in [False, True]:
            name = ("cream" if light else "ink") + ("-motion" if motion else "") + ("-wide" if wide else "")
            placement = "translate(0 16) scale(.47)" if wide else "translate(0 5.6) scale(.58)"
            graphic = f'<g transform="{placement}">{tent(light, motion)}</g>'
            emit(name, 539 if wide else 356, graphic + f'<g transform="translate({119 if wide else 141} 0) scale({1 if wide else .964} 1)">{lines}</g>')
