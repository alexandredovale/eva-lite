# EVA Lite 1.2.0

EVA Lite is a standalone, white-label AI support widget built with PHP 8.1+ and vanilla JavaScript. It combines hierarchical Markdown retrieval, EVA core Kappa and initial/primary/global CIE evidence selection, natural-language answers, and a separate semantic review step.

This repository contains the English edition: interface, accessibility labels, server messages, prompts, example knowledge base, and deployment documentation.

See [context preservation and continuity](docs/CONTEXT-PRESERVATION.md) for the current source-admission and mandatory previous-round contract.

## Features

- Self-contained widget with Shadow DOM and bundled Phosphor SVG icons.
- Brand, copy, colors, contact link, and assistant tone configured in one JSON file.
- Hierarchical Markdown evidence with stable structural paths and content hashes.
- Optional OpenAI semantic embeddings, incremental index updates, and a SQLite query-vector cache.
- Lexical retrieval when embeddings are not configured or a query embedding fails.
- DeepSeek answer generation followed by an independent semantic review call.
- Internal citation validation and URL checks before rendering an answer.
- Same-origin requests, CSRF protection, server-side sessions, SQLite quotas, and per-session request leases.
- Temporary conversational memory for every completed turn in the active anonymous session, with no eight-turn retention limit.
- Session-only interaction/query vectors, chronological and semantic recall, and selective deletion on reset, explicit end, or expiration cleanup.
- No MySQL, Node.js build process, package manager, or external icon CDN required at runtime.

The review process reduces unsupported answers; it does not guarantee factual accuracy or eliminate hallucinations. Review your knowledge base and test your deployment.

## Requirements

- PHP 8.1+ with `curl`, `mbstring`, `iconv`, and `pdo_sqlite`.
- Apache 2.4+ with the supplied `.htaccess` rules enabled, or equivalent Nginx access restrictions.
- A writable `private/runtime/` directory for SQLite, sessions, and the index lock.
- A writable `private/rag-index.json`, or a writable `private/runtime/` fallback, for index updates.
- A DeepSeek API key and a model available to that account for answer generation and review.
- An OpenAI API key if semantic embeddings are enabled.
- Outbound HTTPS access to the configured, allowlisted AI provider endpoints.

## Quick start

1. Clone the repository into your PHP web directory:

   ```sh
   git clone https://github.com/alexandredovale/eva-lite.git
   cd eva-lite
   ```

2. Copy `.env.example` to `.env`. Set `DEEPSEEK_API_KEY`, optionally `OPENAI_API_KEY`, and a unique `APP_SECRET` of at least 32 random characters. Generate a secret locally:

   ```sh
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```

   Confirm `DEEPSEEK_MODEL` is supported by your provider account. The copied default is configurable and is not a guarantee of model availability. Set `APP_ORIGIN` to the exact hosting origin, including the port when needed and without a path or trailing slash.

3. Edit `private/brand.json` and replace the example knowledge in `private/conteudo-completo.md` with your official content. Replace the `https://example.com/contact` placeholder.

4. Build the index locally:

   ```sh
   php private/build-index.php
   ```

   With an OpenAI key this sends the configured knowledge to OpenAI and can incur provider charges. Without it, the command writes an English index without vectors for lexical retrieval. A valid `APP_SECRET` is still required. Loading the widget does not call providers; every submitted message retrieves the source/memory and can use embedding calls, including a greeting. Greetings do not require generation/review calls.

5. Open `/eva-lite/index.php` through your configured Apache or Nginx server.

For Windows PowerShell, copy the environment template with `Copy-Item .env.example .env`. Never commit `.env`; it is ignored by Git. The published template has empty API keys, application secret, and hosting origin.

## Embed on a website

Serve the widget and API from the **same origin** as the host page. Put this before `</body>`:

```html
<script src="/eva-lite/assets/chatbox.js?v=1" defer></script>
```

Optional controls for existing website buttons:

```js
window.ChatboxIA.open();
window.ChatboxIA.close();
window.ChatboxIA.end(); // Delete this conversation and close the widget.
```

The `ChatboxIA` global, file paths, cookie configuration, and API action names are retained for integration compatibility. `private/conteudo-completo.md` keeps its original filename; its distributed content is English.

`close()` hides the panel and keeps the session available. The New conversation button deletes the previous conversation and starts a new one. `end()` deletes the current conversation; a later open starts an empty one. No history is shared between visitors.

Session inactivity expires after 30 minutes, with an absolute two-hour lifetime. Every API entry automatically deletes expired rows; no scheduled task is required. The optional `php private/cleanup-sessions.php` command also allows manual cleanup while there is no traffic. Tab closure alone cannot reliably notify a web server.

## Documentation and checks

See [the deployment and customization guide](docs/README.md) for configuration, architecture, security, Nginx rules, quotas, privacy, index updates, and troubleshooting.
See [core-aligned retrieval](docs/RETRIEVAL.md) and [the session-memory architecture](docs/SESSION-MEMORY.md), [localhost testing](docs/LOCALHOST.md), and [the changelog](CHANGELOG.md) for version 1.2.0.

Run the offline regression checks with:

```sh
php tests/run.php
```

The checks use local fixtures and fake AI responses, never real provider calls. Run `php tests/http.php` for loopback HTTP/lifecycle checks. Live provider/model availability must be verified by the deployment owner after configuring credentials. Exclude `tests/` and `work/` when deploying to a hosting account; these are development tools, not runtime dependencies.

## Third-party notices

The bundled Phosphor SVG icons are covered by [their MIT license](assets/PHOSPHOR-LICENSE.txt). That notice applies to the icons; it does not grant a separate license for the complete EVA Lite application.
