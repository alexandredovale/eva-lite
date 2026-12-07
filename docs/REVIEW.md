# English edition review

This is the historical review of version 1.0.0. Current version 1.2.0 changes are documented in [the changelog](../CHANGELOG.md) and [session-memory architecture](SESSION-MEMORY.md). The old retention and cache behavior described below is superseded by that release.

Reviewed locally on December 4, 2026, before the initial GitHub publication.

## Scope

All supplied PHP, JavaScript, CSS, Markdown, JSON, Apache rules, environment configuration, and icon licensing files were reviewed. The previous JSON index was fully parsed, including every vector record, and replaced with an index generated from the English source. Existing local runtime data is excluded from Git.

The interface, accessibility labels, API errors, default branding, AI drafting/review prompts, validation feedback, conversation metadata, English language routing, moderation patterns, lexical stop words, knowledge source, and deployment guide were translated. Existing entry points, widget integration names, and the knowledge source filename were retained.

## Corrections

- Cleared both provider keys, the application secret, and the hosting origin from the local `.env`; distributed only the empty `.env.example` template.
- Added Git exclusions for credentials, SQLite/session data, runtime indexes and locks, temporary files, and local work.
- Added HTTP restrictions for Git metadata and local tooling; retained the private/docs access restrictions.
- Serialized CLI and automatic index refresh with a shared lock and atomic replacement.
- Rechecked index source hash, model compatibility, and vector dimensions before reuse.
- Refused cosine comparisons between incompatible vector dimensions.
- Required the declared evidence set to match the unique cited evidence IDs.
- Checked complete cited URLs against extracted source URLs, preventing a URL prefix from being accepted as an exact documented link.
- Aligned request/lease timeouts with retrieval and review work.
- Declared the widget language as English and preserved spacing before the appended AI-notice contact link.
- Replaced unsupported absolute claims about zero hallucinations and fixed operating costs with descriptions of the actual safeguards and limits.

## Verification

- PHP syntax checks passed for every application and test PHP file.
- JavaScript syntax check passed with `node --check assets/chatbox.js`.
- All 53 checks in `php tests/run.php` passed using isolated local fixtures and fake AI responses.
- An additional 26 local HTTP/concurrency checks passed: session bootstrap, cookies, headers, CSRF, origin validation, invalid payloads, greeting, replay handling, moderation, reset, missing credentials, and concurrent CLI index writers.
- Seven local Apache checks confirmed that `.env`, `.git/config`, private configuration, SQLite, local tooling, tests, and documentation could not be retrieved over HTTP.

## Limits

No live OpenAI or DeepSeek calls were made during verification. The distributed index contains English evidence without embeddings; deployments generate their own vectors after configuration. Provider model availability, account permissions, billing, and live output quality require a separate configured integration check.

The local `.env` is intentionally unconfigured. A deployment needs its own application secret and DeepSeek credentials for generated answers. Credential removal does not revoke previously issued provider keys.

The existing responsive stylesheet and local Phosphor icon set were retained. No browser visual regression suite is included. AI review and local moderation reduce risk but do not guarantee accuracy or complete attack prevention.
