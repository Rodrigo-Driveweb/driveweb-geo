# Changelog

All notable changes to **DriveWeb GEO** are documented here.
The format is based on [Keep a Changelog](https://keepachangelog.com/), and this
project adheres to [Semantic Versioning](https://semver.org/).

## [0.1.0] - 2026-08-21

### Added
- **GEO-readiness audit** with a weighted 0–100 score and A–F grade, covering
  seven evidence-based signals: answer-first opening, valid JSON-LD, heading
  structure, freshness, server-rendered content, FAQ section, and sourced
  statistics.
- Audit surfaces: a dedicated admin page (audit any published post/page) and an
  in-editor metabox.
- Loopback fetch of the served HTML so schema / JS-dependency checks reflect what
  crawlers actually see, with graceful fallback to the rendered draft.
- **Schema generator** producing correct `Article` JSON-LD and, when
  question-style headings exist, a `FAQPage` node — with a preview, copy button,
  and an optional per-post toggle to inject the JSON-LD into `<head>`.
- Security: nonce verification and `current_user_can( 'edit_post' )` checks on all
  AJAX endpoints; sanitized input and escaped output throughout.
- Internationalization: `driveweb-geo` text domain and a `.pot` template.
- Open-source packaging: MIT `LICENSE`, `README.md`, WordPress.org-style
  `readme.txt`, and this changelog.

[0.1.0]: https://github.com/driveweb/driveweb-geo/releases/tag/v0.1.0
