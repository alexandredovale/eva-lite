# EVA Lite 1.2.0 deployment and customization guide

## Package structure

```text
eva-lite/
  .env.example                 Credential-free environment template
  .gitignore                   Excludes secrets, runtime data, and local work
  .gitattributes               Consistent text line endings
  .htaccess                    Blocks sensitive files and local tooling
  README.md                    English project overview and quick start
  index.php                    Direct-access demonstration page
  api.php                      Same-origin JSON API
  assets/
    chatbox.js                 Standalone Shadow DOM widget
    chatbox.css                Responsive styles and theme variables
    PHOSPHOR-LICENSE.txt        Bundled icon license
  docs/
    .htaccess                  Denies direct HTTP access
    README.md                  This guide
  private/
    .htaccess                  Denies all direct HTTP access
    brand.json                 Branding, messages, theme, and contact link
    bootstrap.php              Configuration, sessions, moderation, and quotas
    build-index.php            CLI index builder
    cleanup-sessions.php       CLI deletion of expired conversations
    memory.php                 Session-scoped SQLite memory and retrieval
    version.php                Application version constant
    context.php                Compact conversation memory
    conteudo-completo.md        English example knowledge source
    deepseek.php               HTTPS generation and review client
    eva.php                    Evidence selection, drafting, and validation
    selection.php              Shared core-aligned statistical stages
    continuity.php             Mandatory previous round and contextual query
    knowledge.php              Dynamic clarification topics and fallback
    rag-index.json             English evidence index; vectors built locally
    rag.php                    Markdown parser, embeddings, and retrieval
    runtime/
      .gitkeep                 Preserves the writable directory
  tests/
    run.php                    Offline regression suite
```

`.env`, sessions, SQLite databases and sidecars, generated runtime indexes, locks, logs, and scratch files are local data and must not be published. Deploy only the application files, with access restrictions applied before serving requests.

## Branding

Edit `private/brand.json` without changing the PHP or JavaScript:

| Setting | Purpose |
| --- | --- |
| `organization_name` | Organization name in the widget header and evidence metadata |
| `assistant_name`, `assistant_caption` | Assistant identity and header caption |
| `tooltip_text` | Launcher tooltip |
| `welcome_eyebrow`, `welcome_title`, `welcome_greeting` | Welcome screen |
| `input_placeholder`, `status_ready` | Composer and ready status |
| `contact_label`, `contact_url` | Official support link used by notices and fallback |
| `not_found_message` | Reply when the available evidence cannot support an answer |
| `privacy_note`, `ai_note` | Visitor-facing privacy and AI notices |
| `persona_tone` | Tone instruction used by the answer model |
| `session_cookie` | Cookie name, 4 to 32 ASCII letters, digits, or underscores |
| `evidence_prefix` | 2 to 6 uppercase letters, such as `WL`, producing `WL-E000001` |
| `theme` | Hexadecimal colors for launcher, header, message bubbles, and links |

Use a trusted HTTPS contact URL and replace every example contact address. Keep the trailing space in `ai_note`, because the widget appends the contact link. Invalid or absent fields fall back to the English defaults in `bootstrap.php`.

The same cookie name may be used in separate application paths because cookies are scoped to the API directory. Prefer distinct names for multiple installations. Start a new conversation after changing the installation's language or purpose. Memory is isolated per anonymous PHP session; no username or password is required.

## Knowledge source and index

`private/conteudo-completo.md` is the sole knowledge source. Its filename is retained for compatibility. Use `#` for top-level topics and `##` through `#####` for nested sections. `######` headings and certain detailed headings remain content within their parent evidence node. Preserve complete paragraphs and keep each evidence unit within the embedding budget; oversized units fail explicitly instead of being cut.

The parser preserves paragraph text and Markdown links, constructs structural paths, and generates evidence IDs and line references. Parent topic headings organize the tree; headings with no body do not create empty evidence records. Clarification topics are derived automatically from this tree.

The source hash includes both the Markdown and brand configuration. After either changes, run:

```sh
php private/build-index.php
```

Existing vectors are reused only when their model and structured content hash match. Updates are serialized with a shared file lock and written through a temporary file followed by an atomic rename. The builder writes `private/rag-index.json` when possible, otherwise `private/runtime/rag-index.json`. The runtime validates the source hash and embedding configuration before reusing an index.

The distributed index contains English evidence and no provider-generated vectors. With no OpenAI key, retrieval uses lexical term overlap and title weighting. Adding an OpenAI key makes the next retrieval rebuild the vector index; prebuild it during deployment to avoid first-question latency and unexpected provider charges. Failed or dimensionally incompatible query embeddings fall back to lexical retrieval. Repeated question vectors are cached only within their active conversation and deleted with it; the previous seven-day global query cache is removed on database initialization.

See [context preservation](CONTEXT-PRESERVATION.md) for independent current/contextual searches, the mandatory complete prior round, and the supporting `context` role.

## Response pipeline

1. Validate method, request origin, session, CSRF token, payload shape, and message length.
2. Apply local moderation, session throttling, and a per-session request lease.
3. Retrieve the official source and the authorized session's relevant/chronological interaction records. Greetings still go through retrieval but do not require answer generation/review.
4. Apply the EVA core sequence: full population, query-local Kappa, initial CIE, primary Kappa/CIE, then global CIE. No minimum fill, Top-k cap, topic boost, or post-selection count/byte clipping changes the elected evidence.
5. Ask DeepSeek for JSON containing an English answer and internal citations.
6. Validate citation IDs, the declared evidence set, explanatory text, and cited URLs.
7. Ask DeepSeek in a separate request to review the candidate against cited evidence.
8. Accept the reviewed answer, ask a justified clarification, or return the configured fallback. Up to three drafting attempts share the generation/review time budget. Commit the complete interaction before attempting its embedding; failed embeddings remain pending for later retries.

Internal evidence markers are removed before display. All completed turns remain available until the session ends or expires, without an eight-turn retention limit. Document and memory populations follow the core statistical sequence without a fixed evidence count. All elected memory records are sent complete and chronologically ordered, with explicit references and the immediate predecessor available for conversational continuity. There is no separate duplicate recent-turn window. See [retrieval](RETRIEVAL.md). Conversational citations support recall of what was said or agreed, while official-source citations support organization facts. Earlier assistant answers cannot become independent documentary facts. See [session memory](SESSION-MEMORY.md).

The semantic reviewer can still make mistakes. Local filters and prompt rules reduce abuse but are not a complete security boundary. The deterministic checks do not prove every statement true or guarantee complete sentence-level entailment. There are no built-in background jobs: the review is performed during the request before the visitor sees the answer.

## Environment and quotas

| Variable | Purpose/default |
| --- | --- |
| `DEEPSEEK_API_KEY` | Required for generated answers and review; empty in the template |
| `DEEPSEEK_MODEL` | Configurable model name; copied default `deepseek-flash` must be checked against your account |
| `DEEPSEEK_API_URL` | `https://api.deepseek.com/chat/completions` or its allowlisted `/v1/` variant |
| `OPENAI_API_KEY` | Optional semantic embeddings key; empty in the template |
| `OPENAI_EMBEDDING_MODEL` | `text-embedding-3-small` |
| `OPENAI_EMBEDDING_URL` | Allowlisted `https://api.openai.com/v1/embeddings` |
| `APP_SECRET` | Required installation secret, at least 32 random characters |
| `APP_ORIGIN` | Exact public origin; otherwise derived from the direct request host and HTTPS flag |
| `AI_REQUESTS_PER_IP_MINUTE` | 8 generation/review calls per IP per fixed minute |
| `AI_REQUESTS_PER_IP_HOUR` | 60 generation/review calls per IP per fixed hour |
| `AI_REQUESTS_PER_DAY` | 200 generation/review calls globally per UTC-aligned fixed day |

Quotas count **model calls**, not conversations. Drafting and semantic review each consume a call; retries can consume more. Embeddings use a separate provider and are not counted by these generation/review quotas. Provider prices and account model availability are not verified by the offline checks; this project promises no fixed per-conversation cost.

Additional fixed limits are 40 API requests per IP per minute, 6 submitted messages per session per minute, an 800-character question limit, and a 6,000-byte JSON payload limit. Fixed windows are based on Unix time. SQLite transactions serialize bucket updates. Leases prevent simultaneous generation in the same session, and releases verify the owner token.

PHP and the frontend allow enough request time for index refresh, retrieval, and the 50-second generation/review budget. Configure your web server or reverse proxy timeout accordingly; prebuilding the index is preferred. A browser timeout may occur after server work has started, so avoid rapidly resubmitting a question.

## Hosting and access restrictions

Use the provided Apache rules with `AllowOverride` permitting authorization, options, and redirects. Do not serve this application with PHP's built-in development server on a public interface: that server does not enforce `.htaccess`.

For Nginx, adapt these rules to the actual installation path and put them before generic PHP handling:

```nginx
location = /eva-lite/private { return 403; }
location = /eva-lite/docs { return 403; }
location = /eva-lite/tests { return 403; }
location = /eva-lite/work { return 403; }
location ~* ^/eva-lite/(?:\.|private/|docs/|tests/|work/) {
    return 403;
}
location ~* ^/eva-lite/.*\.(?:md|json|sqlite|sqlite-wal|sqlite-shm|log|sh|py|example|tmp)$ {
    return 403;
}
```

Verify `.env`, `.git/config`, `private/brand.json`, `private/runtime/limits.sqlite`, and tooling paths return 403 or 404. The widget script, stylesheet, `index.php`, and `api.php` must remain reachable. Keep the page and API on the same origin; the API intentionally does not enable cross-origin embedding.

When TLS terminates at a proxy, configure the trusted proxy/web server to provide the correct HTTPS state to PHP and set `APP_ORIGIN` explicitly. The application does not trust arbitrary forwarded headers. Rate limits use `REMOTE_ADDR`; configure trusted proxy IP handling at the server if visitor-level limits are needed.

## Privacy and operations

The server stores conversation text and vectors in session-scoped SQLite rows and hashes IP/session rate-limit keys with `APP_SECRET`. PHP session files contain control metadata rather than conversation text. Sessions have a 30-minute idle timeout and a two-hour maximum age. Reset and explicit end delete the current conversation's rows and query vectors; expiration makes them inaccessible and cleanup removes expired rows on the next API request or CLI sweep. The entry-time cleanup needs no scheduled job. The optional `php private/cleanup-sessions.php` command can also sweep expired rows manually without traffic. Restrict runtime filesystem permissions. Hashing IP addresses does not make all stored data anonymous. SQLite row deletion is not a guarantee of forensic removal from filesystem backups or historical WAL pages.

OpenAI receives configured document content during vector creation and questions for query embeddings. DeepSeek receives the question, complete selected documentary/conversation evidence, and compact topic memory; the review call receives the candidate answer and cited evidence. The project has no telemetry integration. Do not put passwords, API keys, or unnecessary sensitive personal data in the knowledge source or visitor messages.

Changing `.env` does not revoke a provider key. If a key has been exposed elsewhere, revoke or rotate it through its provider account. Never print `.env` while diagnosing configuration.

## Troubleshooting

- **503 before a conversation opens:** check PHP extensions, a nonempty `APP_SECRET`, and runtime permissions locally. Errors are intentionally generic.
- **AI unavailable:** verify the DeepSeek key, configured model, endpoint, quota, outbound HTTPS, and CA certificates. Never disable TLS verification.
- **Only lexical retrieval:** confirm the optional OpenAI key/model and rebuild the index.
- **403 on POST:** use the same origin and the CSRF token obtained from GET. Check the configured origin and TLS/proxy setup.
- **409:** wait for the current same-session request; close and reopen the widget if the conversation was reset elsewhere.
- **429:** respect the returned `Retry-After` header. One visitor answer may use multiple model calls.
- **Outdated answers:** rebuild after changing Markdown or branding, and start a new conversation. A source-hash change clears compact topic memory.
- **No widget:** verify the script/CSS URLs and the host site's Content Security Policy. If the stylesheet fails to load, the widget removes itself.

Run `php tests/run.php` for offline regression checks and `php -l` on each PHP source for syntax validation. Real provider integration requires explicitly configured credentials and a separate live deployment check.

For local HTTP lifecycle checks, run `php tests/http.php`. See [LOCALHOST.md](LOCALHOST.md) for the localhost checklist, and [the changelog](../CHANGELOG.md) for upgrade notes. Existing 1.0 PHP-session text buffers are cleared on access rather than imported into permanent history; the official source index is retained and validated.
