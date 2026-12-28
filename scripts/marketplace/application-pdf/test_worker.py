"""Run with the worker interpreter. No downloads or copies of uploaded PDFs."""
import base64
import json
import os
import subprocess
import sys
import unittest
from io import BytesIO
from pathlib import Path

import pypdfium2 as pdfium
from pypdf import PdfReader, PdfWriter
from pypdf.generic import (
    ArrayObject, DecodedStreamObject, DictionaryObject, NameObject as Name,
    NumberObject as Number, TextStringObject as Text,
)


def blank(issue=None):
    writer = PdfWriter()
    page = writer.add_blank_page(500, 640)
    font = DictionaryObject({Name("/Type"): Name("/Font"), Name("/Subtype"): Name("/Type1"),
                             Name("/BaseFont"): Name("/Helvetica")})
    resources = DictionaryObject({Name("/Font"): DictionaryObject({Name("/Helv"): writer._add_object(font)})})
    page[Name("/Resources")] = resources
    stream = DecodedStreamObject()
    stream.set_data(b"0 0 20 20 re f" if issue == "scan" else
                    b"BT /Helv 12 Tf 40 590 Td (Company name is required) Tj ET")
    page[Name("/Contents")] = writer._add_object(stream)
    annotations = ArrayObject()
    fields = ArrayObject()
    for i, name in enumerate(["Company name", "Sign here", "Tax ID"]):
        widget = DictionaryObject({
            Name("/Type"): Name("/Annot"), Name("/Subtype"): Name("/Widget"),
            Name("/FT"): Name("/Tx"), Name("/T"): Text(name),
            Name("/Ff"): Number(2), Name("/F"): Number(4),
            Name("/DA"): Text("/Helv 10 Tf 0 g"),
            Name("/Rect"): ArrayObject(map(Number, [40, 550-i*30, 340, 570-i*30])),
        })
        if issue == "action":
            widget[Name("/AA")] = DictionaryObject()
        if issue == "prefilled":
            widget[Name("/V")] = Text("Private")
        if issue == "duplicate":
            widget[Name("/T")] = Text("Company name")
        ref = writer._add_object(widget)
        annotations.append(ref)
        if issue != "orphan" or i != 2:
            fields.append(ref)
    page[Name("/Annots")] = annotations
    writer.root_object[Name("/AcroForm")] = DictionaryObject({
        Name("/Fields"): fields, Name("/DR"): resources, Name("/DA"): Text("/Helv 10 Tf 0 g"),
    })
    if issue == "xfa":
        writer.root_object["/AcroForm"][Name("/XFA")] = Text("unsupported")
    if issue == "locked":
        writer.encrypt("test-only")
    if issue == "flat":
        del writer.root_object["/AcroForm"]
        del page["/Annots"]
    content = BytesIO()
    writer.write(content)
    return content.getvalue()


class WorkerTest(unittest.TestCase):
    def invoke(self, data, answers=None, rejected=False):
        payload = {"pdf": base64.b64encode(data).decode()}
        if answers is not None:
            payload["answers"] = answers
        result = subprocess.run(
            [sys.executable, "-I", "-B", str(Path(__file__).with_name("worker.py"))],
            input=json.dumps(payload).encode(), capture_output=True, timeout=10, check=False,
        )
        self.assertEqual(result.returncode, int(rejected), result.stderr)
        self.assertNotIn(b"Private", result.stderr)
        if rejected:
            self.assertFalse(result.stdout)
            return None
        return result.stdout if answers else json.loads(result.stdout)

    def test_maps_and_edits_only_eligible_fields(self):
        data = blank()
        report = self.invoke(data)
        self.assertFalse(report["reviewed"])
        self.assertIn("Company name is required", report["instructions"][0])
        name, signature, tax = report["fields"]
        self.assertTrue(name["required"])
        self.assertEqual(signature["type"], "manual")
        self.assertEqual(tax["type"], "manual")
        output = self.invoke(data, {name["id"]: "Café Workshop"})
        fields = PdfReader(BytesIO(output)).get_fields()
        self.assertEqual(fields["Company name"]["/V"], "Café Workshop")
        self.assertNotIn("/V", fields["Sign here"])
        self.assertNotIn("/V", fields["Tax ID"])
        for answers in [{name["id"]: "X" * 200}, {name["id"]: "器"}, {signature["id"]: "Private"}, {"obsolete": "Private"}]:
            with self.subTest(case=list(answers)):
                self.invoke(data, answers, rejected=True)

    def test_manual_fallbacks(self):
        for issue in ["scan", "flat", "locked", "action", "prefilled", "duplicate", "orphan", "xfa"]:
            with self.subTest(issue=issue):
                self.invoke(blank(issue), rejected=True)
        self.invoke(b"%PDF-broken", rejected=True)

    @unittest.skipUnless(os.getenv("MARKETPLACE_GREENVILLE_BLANK"), "Public blank path not supplied")
    def test_greenville(self):
        data = Path(os.environ["MARKETPLACE_GREENVILLE_BLANK"]).read_bytes()
        report = self.invoke(data)
        self.assertTrue(report["reviewed"])
        self.assertEqual(len(report["fields"]), 31)
        replacement = self.invoke(data + b"\n")
        self.assertFalse(replacement["reviewed"])
        self.assertNotIn("demo_yes", [field["id"] for field in replacement["fields"]])
        self.assertEqual(report["fields"][0]["rect"], [101.4, 576.12, 340.08, 588.72])
        answers = {"company_name": "Pottery Company", "products": "Cups and plates", "demo_no": "1"}
        output = self.invoke(data, answers)
        fields = PdfReader(BytesIO(output)).get_fields()
        self.assertEqual(fields["Company Name"]["/V"], "Pottery Company")
        self.assertEqual(fields["Check Box25"]["/V"], "/Yes")
        self.assertNotIn("/V", fields["Check Box24"])
        self.assertNotIn("/V", fields["Signature"])
        with pdfium.PdfDocument(data) as original, pdfium.PdfDocument(output) as draft:
            self.assertEqual(len(draft), 3)
            for index in [1, 2]:
                left, right = original[index].render(), draft[index].render()
                self.assertEqual(bytes(left.buffer), bytes(right.buffer))
                left.close()
                right.close()
        for invalid in [{"demo_yes": "1"}, {"demo_description": "Glazing"}, {"signature": "Private"},
                        {"initial_2": "AB"}, {"date_day": "22"}, {"company_name": "X" * 200}]:
            with self.subTest(case=list(invalid)):
                self.invoke(data, {**answers, **invalid}, rejected=True)


if __name__ == "__main__":
    unittest.main()
