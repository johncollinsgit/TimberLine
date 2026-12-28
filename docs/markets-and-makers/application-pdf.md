# Private application PDFs and question matching

## Runtime and rollback

The application keeps a manual draft when inspection fails. The file owner, shop, Maker Plus access, source version and review checks belong at the application endpoint. Validate them again before requesting a download. Keep both original and exported documents private. Offer the original as an attachment with no inline script execution. Never route a receipt, a completed copy or private answers to the question matcher.

Install the worker on each application host using a separate environment outside the web root. Version 1 uses Python 3.10 or newer, pypdf 7.4.2 and pypdfium2 5.16.1. Use a reviewed interpreter and the pinned binary packages below. Keep the environment read-only for the web user after installation.

```sh
python3 -m venv /opt/marketplace-application-pdf-v1
/opt/marketplace-application-pdf-v1/bin/python -m pip install --only-binary=:all: -r scripts/marketplace/application-pdf/requirements.txt
```

Set `MARKETPLACE_APPLICATION_PDF_PYTHON` to the absolute interpreter path. On Windows use the environment’s `Scripts\python.exe`. The defaults are `python3` on Linux and `python` on Windows. Verify the actual web worker can launch that interpreter and load PDFium. Retain the previous environment when switching versions. Roll back by restoring the previous path and normal configuration refresh. An unavailable interpreter causes a manual fallback.

The interpreter takes JSON on standard input. It ignores user site packages and Python environment variables. It does not need credentials, source paths, persistent storage or outbound network access. Run it with the host’s normal unprivileged isolation and restrict filesystem and network access at the OS layer. The application sets a ten-second wall timeout. On POSIX the worker also caps CPU time, virtual memory, file writes and core dumps. Windows testing does not exercise those POSIX limits. Keep PDFium and pypdf current through isolated version upgrades and run the checks below before switching hosts.

## What the maker can expect

- Inspection allows up to 5 MiB, 10 pages and 100 named, single-widget fields. It checks field objects against page widgets and renders each page with PDFium. Scans without legible text layers, active documents, protected or signed copies, prefilled fields, ambiguous widgets and unsupported structures require manual review.
- The editable copy supports short, printable Windows-1252 text in standard Helvetica fields and simple Yes/Off checkboxes. Unsupported fields stay manual. Text that does not fit at seven points or larger, an unsupported character, conflicting selections or an unknown field stops export. Shorten the answer or use the original to complete it manually. The worker reopens the copy and checks the saved values, appearances and visible changes. It leaves the original intact.
- Generic forms show locally extracted instruction snippets and a review warning. Inspect the original for printed rules, blank lines, conditional questions and attachment requirements. A field without a required flag can still be required on the printed page.
- Only the exact reviewed [Greenville 2027 Artisan Market blank](https://southernhomeandgardenshow.com/wp-content/uploads/2026/07/2027-Artisan-Market-Application-Fillable0726.pdf) uses the hand-checked map. Its fingerprint is `1207e97821f569581e9e77f839485ea4fcbf8bc6b0930b4e6094dd044b99f318`. An updated PDF must undergo a fresh inspection. Review all three pages before updating the map and fixture fingerprint.
- Page 1 has 31 interactive fields. The blank for a neighboring vendor has a misleading internal label. The previous-participation question requires circling a choice by hand. The two DIY boxes are mutually exclusive. The description applies only to Yes. Six initials, signature and signing date stay with the maker. January 14 is the selection notification date. The $150 invoice is due on receipt if selected. Pages 2 and 3 contain the rules and show commitments.

## Optional AI assistance

Leave `MARKETPLACE_APPLICATION_AI_KEY` unset to disable suggestions. Use a dedicated key in the host secret store and an approved [Responses model with Structured Outputs](https://developers.openai.com/api/docs/guides/structured-outputs/) for activation. `MARKETPLACE_APPLICATION_AI_MODEL` defaults to [gpt-5.4-mini](https://developers.openai.com/api/docs/models/gpt-5.4-mini). Verify operational approval, provider retention settings and budget limits independently before enabling live requests.

Require explicit maker approval for the blank questions. The service uses exact local matching first. The reviewed Greenville blank needs no API call. For other forms the optional request sends at most 32 eligible question labels in a temporary numbered list. It excludes document bytes, URLs, stored answers, receipts and draft identifiers. The provider returns suggested field keys only. The app checks indexes, allowed keys and evidence in each original label. It uses `store: false`, no tools, no redirects and no automatic retries. Failure, timeout or an unverified answer leaves manual review available. Keep private templates isolated. Only reviewed public source versions may use a shared cache.

## Local acceptance

Use an offline copy of the exact public blank above. The example path is a placeholder for that local copy. No test makes a live provider request. The Greenville cases skip if the variable is absent.

```sh
export MARKETPLACE_APPLICATION_PDF_PYTHON=/opt/marketplace-application-pdf-v1/bin/python
export MARKETPLACE_GREENVILLE_BLANK=/path/to/artisan-public-blank.pdf
"$MARKETPLACE_APPLICATION_PDF_PYTHON" -I -B scripts/marketplace/application-pdf/test_worker.py -v
php -d memory_limit=1G vendor/bin/pest tests/Unit/Marketplace/ApplicationPdfTest.php --compact
```

The worker tests compare the two unchanged instruction pages, check editable text and box states, and reject overflow, stale IDs, invalid inputs and attempts to sign. Recheck the exported first page in a browser and a print viewer. The original checkbox uses a font some print viewers omit, so the reviewed copy draws its tick as a vector in the interactive checked state. For background see [pypdf form handling](https://pypdf.readthedocs.io/en/stable/user/forms.html).
