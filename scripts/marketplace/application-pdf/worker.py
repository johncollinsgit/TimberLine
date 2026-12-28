"""One bounded invocation per private blank AcroForm. No files, remote sources or scripts."""
import base64
import hashlib
import io
import json
import logging
import math
import os
import re
import sys

if os.name == "posix":
    import resource
    resource.setrlimit(resource.RLIMIT_CPU, (6, 7))
    resource.setrlimit(resource.RLIMIT_AS, (512 << 20, 512 << 20))
    resource.setrlimit(resource.RLIMIT_FSIZE, (0, 0))
    resource.setrlimit(resource.RLIMIT_CORE, (0, 0))

import pypdfium2 as pdfium
from pypdf import PdfReader, PdfWriter
from pypdf.generic import IndirectObject

logging.disable(logging.CRITICAL)
GREENVILLE = "1207e97821f569581e9e77f839485ea4fcbf8bc6b0930b4e6094dd044b99f318"
# Verified in page annotation order on the printed 2027 blank only. Several embedded
# names are garbled, including an apparent DIY prompt over the vendor preference line.
FIELDS = [
    ("company_name", "Company name", "name"), ("contact", "Contact name"),
    ("program_name", "Name for the show program, if different"),
    ("mailing", "Mailing address"), ("mailing_city", "Mailing city, state and ZIP"),
    ("physical", "Physical address, if different"), ("physical_city", "Physical city, state and ZIP"),
    ("email", "Email"), ("work_phone", "Work phone"), ("mobile_phone", "Mobile phone"),
    ("website", "Website", "portfolio"), ("facebook", "Facebook"), ("instagram", "Instagram"),
    ("pinterest", "Pinterest"), ("other_social", "Other social profile"),
    ("products", "What will you sell?", "products"), ("years", "Years in business"),
    ("neighbor", "Preferred neighboring vendor, if any"),
    ("demo_description", "Describe your DIY demonstration if you chose Yes"),
    ("initial_1", "Initial 1 · Selection notice and $150 invoice"),
    ("initial_2", "Initial 2 · Card processing fee"),
    ("initial_3", "Initial 3 · Bring tables and chairs"),
    ("initial_4", "Initial 4 · Power and water cost extra"),
    ("initial_5", "Initial 5 · No booth sharing"),
    ("initial_6", "Initial 6 · Show rules and regulations"),
    ("signature", "Signature"), ("date_month", "Signing month"), ("date_day", "Signing day"),
    ("date_year", "Signing year"), ("demo_yes", "DIY Stage demonstration · Yes"),
    ("demo_no", "DIY Stage demonstration · No"),
]
INSTRUCTIONS = [
    "Page 1 · Circle Yes or No for previous participation on the form. This question has no editable box.",
    "Page 1 · Choose at most one DIY Stage option. If you choose Yes, describe your demonstration.",
    "Page 1 · Read and initial all six acknowledgements yourself. Sign and date the contract yourself.",
    "Page 1 · January 14, 2027 is the selection notice date. No application deadline is stated. "
    "The $150 fee is due upon receipt of the invoice if selected. Card payments incur a processing fee.",
    "Page 2 · Read the full rules, including food sampling approval, display limits and nonrefundable payments.",
    "Page 3 · The 10 × 10 ft space requires all three days, February 26–28, 2027. "
    "Bring or rent tables and chairs. Purchase utilities separately.",
]
MANUAL = re.compile(r"\b(sign(?:ature|ed|ing)?|initials?|agree|consent|understand|acknowledge|"
                    r"certify|accept|terms|payment|card|account|bank|routing|password|tax|"
                    r"ssn|ein|social security|passport|security code|policy number|permit number|"
                    r"licen[cs]e number|date of birth|dob|pin|routing number)\b", re.I)


def require(condition):
    if not condition:
        raise ValueError("unsupported")


def passive(document):
    # Examine reachable objects including indirect dictionaries before rendering
    # or copying. No actions, embedded files, dynamic forms or signed content.
    forbidden = {"/AA", "/A", "/JS", "/JavaScript", "/OpenAction", "/XFA", "/EmbeddedFiles",
                 "/EF", "/RichMediaContent", "/Launch", "/ByteRange", "/Perms", "/SubmitForm",
                 "/ImportData", "/URI", "/AcroFormXFA", "/Collection", "/AF"}
    stack, seen = [document.root_object], set()
    for _ in range(75000):
        if not stack:
            return
        node = stack.pop()
        if isinstance(node, IndirectObject):
            if node.idnum in seen:
                continue
            seen.add(node.idnum)
            node = node.get_object()
        if isinstance(node, dict):
            require(not forbidden.intersection(node))
            require(node.get("/Type") not in ("/EmbeddedFile", "/Filespec", "/Sig", "/Action"))
            stack.extend(node.values())
        elif isinstance(node, list):
            stack.extend(node)
        require(len(stack) < 50000)
    raise ValueError("unsupported")


def widgets(document, blank):
    form = document.root_object["/AcroForm"]
    # Support canonical, named, single-widget fields. Ambiguous or repeated fields
    # must not accidentally mirror a private answer into another section.
    canonical = form["/Fields"].get_object()
    require(1 <= len(canonical) <= 100)
    by_id = {x.idnum: x.get_object() for x in canonical}
    require(len(by_id) == len(canonical))
    rows = {}
    for page_number, page in enumerate(document.pages, 1):
        box = page.cropbox
        require(page.rotation == 0 and box.left == box.bottom == 0 and
                0 < box.width <= 1600 and 0 < box.height <= 2000 and page.user_unit == 1)
        for ref in page["/Annots"] if "/Annots" in page else ():
            widget = ref.get_object()
            require(widget["/Subtype"] == "/Widget")
            field = by_id.pop(ref.idnum)
            name = field.get("/T")
            require(isinstance(name, str) and name.strip() and len(name) <= 240
                    and name not in rows and "/Kids" not in field and "/Parent" not in field)
            require(not (int(field.get("/F", 0)) & (1 | 2 | 32)))
            x0, y0, x1, y1 = map(float, field["/Rect"])
            require(0 <= x0 < x1 <= box.width and 0 <= y0 < y1 <= box.height)
            if blank:
                require(field.get("/V") in (None, "", "/Off") and field.get("/DV") in (None, "", "/Off")
                        and field.get("/AS") in (None, "/Off") and "/RV" not in field)
            rows[name] = (page_number, field)
    require(not by_id and set(document.get_fields() or {}) == set(rows))
    return rows


def describe(rows, reviewed, standard_font):
    fields = []
    if reviewed:
        require(len(rows) == len(FIELDS))
    for index, (name, (page, field)) in enumerate(rows.items()):
        flags = int(field.get("/Ff", 0))
        kind = "manual"
        if field["/FT"] == "/Tx" and not (flags & ~2) and standard_font:
            kind = "text"
        elif field["/FT"] == "/Btn" and not (flags & ~2) and "/AP" in field:
            if set(field["/AP"]["/N"]) == {"/Off", "/Yes"}:
                kind = "checkbox"
        label = " ".join(str(field.get("/TU") or name).split())[:180]
        semantic = re.sub(r"([a-z])([A-Z])", r"\1 \2", f"{label} {name}")
        semantic = re.sub(r"[_0-9]+", " ", semantic)
        code = "pdf_" + hashlib.sha256(name.encode()).hexdigest()[:20]
        key = None
        required = bool(flags & 2)
        if reviewed:
            code, label, *keys = FIELDS[index]
            key = keys[0] if keys else None
            if code.startswith(("initial_", "date_")) or code == "signature":
                kind, required = "manual", True
        elif MANUAL.search(semantic) or re.fullmatch(r"(?:text|field|checkbox|check box|undefined|date)[ _-]*\d*", label, re.I):
            kind = "manual"
        fields.append(dict(id=code, label=label, key=key, page=page, type=kind, required=required,
                           rect=list(map(float, field["/Rect"])),
                           required_source=("printed" if reviewed else "pdf") if required else None,
                           condition="demo_yes" if code == "demo_description" else None))
    return fields


def render(content, pages, inspect=False):
    # PDFium is independent of the writer. Validate page count, visual content
    # and the existence of a text layer. Never evaluate embedded JavaScript.
    images, notes = [], []
    with pdfium.PdfDocument(content) as pdf:
        require(len(pdf) == pages)
        pdf.init_forms()
        for index in range(pages):
            page = pdf[index]
            require(0 < page.get_width() <= 1600 and 0 < page.get_height() <= 2000)
            pixels = page.render(scale=1, grayscale=True)
            image = bytes(pixels.buffer)
            require(pixels.n_channels == 1 and min(image) < 220)
            images.append((pixels.stride, pixels.height, image))
            if inspect:
                text = page.get_textpage()
                require(8 <= text.count_chars() <= 50000)
                lines = text.get_text_bounded().splitlines()
                text.close()
                for line in lines:
                    clean = " ".join(line.split())
                    if 8 <= len(clean) <= 210 and re.search(r"\b(must|required|please|deadline|initial|sign|if yes|attach)\b", clean, re.I):
                        notes.append(f"Page {index + 1} · {clean}")
            pixels.close()
            page.close()
    return images, notes[:10]


def text_value(value, field):
    require(isinstance(value, str) and value.strip())
    if not value.isprintable() or value.encode("cp1252", errors="ignore").decode("cp1252") != value:
        raise ValueError("characters")
    if len(value) > min(500, int(field.get("/MaxLen", 500))):
        raise ValueError("overflow")
    left, bottom, right, top = map(float, field["/Rect"])
    # Round glyph widths up for standard Helvetica and refuse tiny or clipped text.
    units = sum(0.35 if c in " iIl.,:;'!|" else 0.6 if c in "abcdefghknopqsuvxyz0123456789-/"
                else 1.1 for c in value)
    size = min(11, int((top - bottom - 1) / 1.15), int((right - left - 4) / units))
    if size < 7:
        raise ValueError("overflow")
    return (value, "/Helv", size)


def region(image, rect):
    stride, height, pixels = image
    left, bottom, right, top = map(float, rect)
    return b"".join(pixels[y*stride + int(left):y*stride + math.ceil(right)]
                    for y in range(max(0, height - math.ceil(top)), height - int(bottom)))


def fill(document, rows, fields, answers, before):
    require(isinstance(answers, dict) and not set(answers).difference(f["id"] for f in fields))
    values = {}
    for (name, (_, widget)), field in zip(rows.items(), fields):
        value = answers.get(field["id"])
        if value in ("", None, False):
            continue
        if field["type"] == "checkbox":
            require(value in ("1", "0", "yes", "no", "Yes", "No", "on", "off", True))
            if value in ("1", "yes", "Yes", "on", True):
                values[name] = "/Yes"
        else:
            require(field["type"] == "text")
            values[name] = text_value(value, widget)
    require(values)
    reviewed = fields[0]["id"] == "company_name"
    if reviewed:
        if ("Check Box24" in values and "Check Box25" in values) or (
            answers.get("demo_description") and "Check Box24" not in values
        ):
            raise ValueError("demo")
    writer = PdfWriter(clone_from=document)
    writer.pdf_header = document.pdf_header
    writer.update_page_form_field_values(None, values, auto_regenerate=False)
    if reviewed:
        # This blank uses a Zapf Dingbats check that disappears in some print viewers.
        # Keep both states interactive and paint a vector tick in the checked state.
        for ref in writer.pages[0]["/Annots"][-2:]:
            states = ref.get_object()["/AP"]["/N"]
            states["/Yes"].set_data(states["/Off"].get_data() +
                                    b"\nq 0 G 2.4 w 1 J 1 j 4 9 m 7 6 l 14 13 l S Q\n")
    output = io.BytesIO()
    writer.write(output)
    data = output.getvalue()
    require(len(data) <= 10 << 20)
    check = PdfReader(io.BytesIO(data), strict=True)
    updated = widgets(check, blank=False)
    canonical = check.get_fields()
    require(updated.keys() == rows.keys())
    after, _ = render(data, len(before))
    changed_pages = set()
    for name, (page, widget) in updated.items():
        original_page, original = rows[name]
        require(page == original_page and widget["/Rect"] == original["/Rect"])
        if name not in values:
            require(widget.get("/V") == original.get("/V"))
            continue
        value = values[name]
        expected = value[0] if isinstance(value, tuple) else value
        require(canonical[name]["/V"] == widget["/V"] == expected)
        appearance = widget["/AP"]["/N"]
        if widget["/FT"] == "/Btn":
            require(widget["/AS"] == expected)
            appearance = appearance[expected]
        require(appearance.get_data())
        require(region(before[page-1], widget["/Rect"]) != region(after[page-1], widget["/Rect"]))
        changed_pages.add(page)
    for page_number, original in enumerate(before, 1):
        if page_number not in changed_pages:
            require(original == after[page_number - 1])
    return data


def run():
    payload = json.loads(sys.stdin.buffer.read(8 << 20))
    data = base64.b64decode(payload["pdf"], validate=True)
    require(data.startswith(b"%PDF-") and len(data) <= 5 << 20)
    reviewed = hashlib.sha256(data).hexdigest() == GREENVILLE
    document = PdfReader(io.BytesIO(data), strict=True)
    require(not document.is_encrypted and 1 <= len(document.pages) <= 10)
    passive(document)
    rows = widgets(document, blank=True)
    try:
        standard_font = document.root_object["/AcroForm"]["/DR"]["/Font"]["/Helv"]["/BaseFont"] == "/Helvetica"
    except KeyError:
        standard_font = False
    fields = describe(rows, reviewed, standard_font)
    images, notes = render(data, len(document.pages), inspect=True)
    if "answers" in payload:
        return fill(document, rows, fields, payload["answers"], images)
    return json.dumps(dict(fields=fields, instructions=INSTRUCTIONS if reviewed else notes,
                           reviewed=reviewed)).encode()


if __name__ == "__main__":
    try:
        sys.stdout.buffer.write(run())
    except Exception as error:
        # Never emit raw form content or exception messages into the application log.
        if isinstance(error, ValueError) and str(error) in ("demo", "overflow", "characters"):
            sys.stderr.write(str(error))
        sys.exit(1)
