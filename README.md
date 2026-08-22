# DriveWeb GEO

**A GEO-first toolkit for WordPress.** Audit any post or page for **Generative Engine Optimization (GEO / AEO)** readiness, and generate correct `Article` + `FAQPage` JSON-LD — the signals that make content quotable by AI answer engines (ChatGPT, Perplexity, Google AI Overviews, Claude).

> Search is shifting from *ten blue links* to *one synthesized answer*. Zero-click results are now the majority of queries, and AI answer engines cite a small set of pages. The winners are not the flashiest — they are the ones structured so a machine can lift a clean, sourced answer. DriveWeb GEO measures exactly that, on the content you already have.

- **License:** MIT
- **Requires:** WordPress 5.8+, PHP 7.4+
- **Dependencies:** none (no build step, no external services, no API keys)

---

## Why GEO-first (and not "just another SEO plugin")

Most SEO plugins optimize for the classic ranked list. DriveWeb GEO focuses on **being cited by AI**, which research shows depends on a *different* (and smaller) set of signals:

| Signal DriveWeb GEO checks | Why it matters |
|---|---|
| **Answer-first opening** | AI engines quote a concise, self-contained answer near the top. A buried lead is skipped. |
| **Valid JSON-LD** (`Article` / `FAQPage` / `LocalBusiness`) | Machine-readable structure engines can parse without guessing. |
| **Heading structure** (one H1, question-style H2s) | Question headings match how users phrase AI queries. |
| **Freshness** | Recently-updated pages are cited far more often. |
| **Server-rendered content** | AI crawlers do **not** run JavaScript — the answer must be in the served HTML. |
| **FAQ section** | Q&A blocks (with `FAQPage` schema) are one of the most-cited formats. |
| **Sourced statistics** | Original data + a named source earns AI trust and citations. |

The plugin is deliberately **honest**: it does not promise rankings, and it does not center on `llms.txt` (which currently has no measured correlation with AI visibility). It scores what the evidence supports.

---

## Features

### 1. GEO-readiness audit (0–100 score)
Run on any published post/page — from a dedicated admin page **or** right inside the editor (metabox). You get:

- A weighted **score out of 100** and an **A–F grade**.
- A per-signal breakdown (pass / warn / fail) with the exact reason.
- A prioritized list of **actionable fixes**.

Where possible the audit fetches the **actually-served HTML** via a loopback request, so the "content in HTML / not JS-dependent" and "schema present" checks reflect what crawlers really see. It falls back gracefully to the rendered draft when a live fetch is not possible.

### 2. Schema generator (preview before you save)
From a single click, DriveWeb GEO builds correct JSON-LD:

- **Article** — headline, description, published/modified dates, author, publisher, featured image.
- **FAQPage** — auto-derived from question-style H2/H3 headings and the answer paragraph beneath each one.

You **preview** the JSON before anything is written, can copy it, and can optionally toggle **automatic injection** into `<head>` for that post (stored as post meta, no theme edits).

### 3. Built to WordPress standards
- Standard plugin header, activation/deactivation hooks.
- Security: nonces on every AJAX call, `current_user_can( 'edit_post' )` checks, sanitized input, escaped output.
- i18n-ready (`driveweb-geo` text domain, `.pot` included).
- No heavy dependencies; PHP 7.4+ compatible.

---

## Installation

**From a ZIP:**
1. Download / build a ZIP of this folder (`driveweb-geo`).
2. WordPress admin → **Plugins → Add New → Upload Plugin** → choose the ZIP → **Install** → **Activate**.

**Manually:**
1. Copy the `driveweb-geo` folder into `wp-content/plugins/`.
2. Activate **DriveWeb GEO** under **Plugins**.

No configuration is required.

---

## Usage

### Audit from the editor
1. Edit any post or page.
2. In the **DriveWeb GEO** metabox (right sidebar) click **Run GEO audit**.
3. Review the score, the per-signal list, and the priority fixes.

### Audit from the dashboard
1. Go to **DriveWeb GEO** in the admin menu.
2. Pick a post/page from the dropdown and click **Run GEO audit**.

### Generate & inject schema
1. In the editor metabox, click **Generate schema**.
2. Review the `Article` (+ `FAQPage`, when questions are found) JSON-LD preview.
3. Tick **Inject this schema in `<head>`** to output it on the front end, then **save the post**.
4. Verify with [Google's Rich Results Test](https://search.google.com/test/rich-results) or [Schema Markup Validator](https://validator.schema.org/).

---

## Screenshots

_(placeholders — replace with real captures before publishing)_

1. `screenshot-1.png` — Audit result with score gauge and per-signal breakdown.
2. `screenshot-2.png` — Editor metabox: audit + generate schema.
3. `screenshot-3.png` — Schema generator preview with the inject toggle.

---

## How scoring works

Each signal contributes a weighted share of the 100 points:

| Signal | Weight |
|---|---|
| Answer-first opening | 20 |
| JSON-LD structured data | 20 |
| Heading structure | 15 |
| Content freshness | 15 |
| Server-rendered content | 10 |
| FAQ section | 10 |
| Sourced statistics | 10 |

Each check returns a ratio between 0 and 1; the score is the weighted sum. Grades: **A** ≥ 90, **B** ≥ 75, **C** ≥ 60, **D** ≥ 40, **F** below.

---

## Roadmap (v2 ideas)

- **AI citation tracking** — measure where your brand is actually cited across ChatGPT / Perplexity / Claude / Gemini / AI Overviews (pairs naturally with an MCP `mcp-geo`-style backend).
- **Local-first reporting** — batch-audit a whole site and export a monthly report.
- **Bulk audits & site-wide score** with a content-hotspot list.
- **`LocalBusiness` / `Product` / `HowTo`** schema generators.
- **WP-CLI command** (`wp dwgeo audit <id>`).
- **Gutenberg sidebar panel** (block editor native).

---

## Contributing

Issues and pull requests are welcome. Keep code dependency-free, PHP 7.4+ compatible, and follow the WordPress coding & security standards already used here (nonces, capability checks, escaping, i18n).

## License

[MIT](LICENSE) © DriveWeb
