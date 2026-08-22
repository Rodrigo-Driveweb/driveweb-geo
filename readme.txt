=== DriveWeb GEO ===
Contributors: driveweb
Tags: geo, aeo, seo, schema, json-ld, structured-data, ai, faq
Requires at least: 5.8
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 0.1.0
License: MIT
License URI: https://opensource.org/licenses/MIT

GEO-first toolkit: audit any post/page for AI-answer-engine readiness and generate correct Article + FAQPage JSON-LD. No dependencies, no API keys.

== Description ==

Search is shifting from ten blue links to one synthesized answer. DriveWeb GEO scores your content against the signals that make it quotable by AI answer engines (ChatGPT, Perplexity, Google AI Overviews, Claude) — and generates the structured data those engines read.

It is deliberately honest: it does not promise rankings, and it does not center on llms.txt (no measured correlation with AI visibility). It measures what the evidence supports.

**What it audits (0–100 score + A–F grade):**

* Answer-first opening — a concise, self-contained answer near the top.
* Valid JSON-LD — Article / FAQPage / LocalBusiness present and well-formed.
* Heading structure — a single H1 and question-style H2s.
* Freshness — recently-updated content is cited far more.
* Server-rendered content — the answer exists in the served HTML (AI crawlers do not run JS).
* FAQ section — Q&A blocks with FAQPage schema.
* Sourced statistics — data backed by a named source.

Where possible the audit fetches the actually-served HTML so it reflects what crawlers see.

**Schema generator:** one click builds correct Article (+ FAQPage from your question headings) JSON-LD. Preview it, copy it, and optionally inject it into the page <head> — no theme edits.

**Built to standard:** nonces + capability checks on every action, sanitized input, escaped output, i18n-ready, PHP 7.4+, zero external dependencies.

== Installation ==

1. Upload the `driveweb-geo` folder to `/wp-content/plugins/`, or install the ZIP via Plugins → Add New → Upload Plugin.
2. Activate **DriveWeb GEO** through the Plugins menu.
3. Edit any post/page and use the **DriveWeb GEO** metabox, or open **DriveWeb GEO** in the admin menu.

No configuration required.

== Frequently Asked Questions ==

= Does this guarantee my page appears in AI answers? =

No. No tool can. GEO improves the *structure and signals* that correlate with being cited. Authority, brand mentions and genuine quality still matter most.

= Does it change my content or theme? =

No. Audits are read-only. Schema is stored as post meta and injected in <head> only when you explicitly enable it per post.

= Does it need an API key or external service? =

No. Everything runs locally in WordPress. The only outbound request is an optional loopback fetch of your own page to check server-side rendering.

= Why doesn't it push llms.txt? =

Because current evidence shows no measurable correlation between llms.txt and AI visibility. The plugin focuses on signals that are supported by data.

== Screenshots ==

1. Audit result: score gauge and per-signal breakdown.
2. Editor metabox: run audit and generate schema.
3. Schema generator preview with the inject toggle.

== Changelog ==

= 0.1.0 =
* Initial MVP: GEO-readiness audit (7 evidence-based signals, 0–100 score), Article + FAQPage schema generator with preview and optional head injection, admin page + editor metabox.

== Upgrade Notice ==

= 0.1.0 =
First public release.
