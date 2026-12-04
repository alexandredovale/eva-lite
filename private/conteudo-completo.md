# EVA Lite overview

EVA Lite is a standalone, white-label conversational support widget built with PHP 8.1 or later and vanilla JavaScript. It can be embedded on an organization's website using a single script from the same origin.

It combines hierarchical Markdown evidence, optional OpenAI semantic embeddings, EVA-inspired statistical evidence selection, DeepSeek answer generation, and a separate semantic review request before an answer is displayed.

---

# Main benefits

## Natural answers with documentary review

The assistant writes natural English answers from the official knowledge source. Factual claims must include internal evidence citations. PHP validates the cited identifiers and links, and a separate semantic review evaluates whether the answer is supported by the cited evidence.

These safeguards reduce unsupported answers but cannot guarantee factual accuracy or eliminate hallucinations. The configured AI notice reminds visitors that the assistant can make mistakes.

## Simple deployment without an external database

The application does not require MySQL, PostgreSQL, Docker, Node.js, Python, a JavaScript build process, or WordPress plugins at runtime. Copy it to a suitable PHP host, configure credentials and access restrictions, and embed its script on a page from the same origin.

Evidence and optional semantic vectors are stored in a local JSON index. PHP's SQLite extension stores quotas, request leases, and query-vector caches. PHP sessions store recent conversation history on the server.

## Isolated responsive interface

The floating launcher and conversation panel use Shadow DOM, responsive CSS, and bundled Phosphor SVG icons. No external icon CDN is needed. Branding and theme colors are configured in a JSON file. The interface supports keyboard controls, accessible labels, and a mobile dialog layout.

## Configurable operating costs

OpenAI embeddings are optional. Existing vectors can be reused when their model and content hash match, and repeated question embeddings are cached locally for seven days. Without configured embeddings, retrieval uses lexical term overlap.

DeepSeek generates and reviews answers. Generation and review each count toward the configured AI call quotas; retries may use more calls. Embeddings are billed separately by their provider and do not count toward these model-call quotas. Actual costs depend on provider pricing, usage, document size, and retries. No fixed cost per conversation is promised.

---

# How the EVA cognitive engine works

## Hierarchical topic contexts

The knowledge source is `private/conteudo-completo.md`. Its historical filename is retained for compatibility, and the supplied content is English. The parser builds a hierarchy from Markdown topic and subsection headings instead of splitting text at arbitrary character boundaries.

Evidence records preserve paragraph text and links, along with a structural path, breadcrumb, line reference, and content hash. Oversized evidence units are rejected instead of being truncated. Clarification topics are derived from this tree.

## Kappa selection and Context Intelligence Engine

For a visitor question, the engine ranks evidence using cosine similarity when compatible semantic vectors are available, or lexical overlap otherwise. It applies EVA-inspired Kappa selection to the relevance distribution and CIE classification using the mean and standard deviation.

CIE groups evidence into core, convergence, and discarded regions. Relevant core and convergence evidence is passed to the answer model, subject to a maximum of eight evidence records. Compact topic memory can help interpret follow-up questions but is not a source of facts.

## Two validation stages before display

The first stage is deterministic PHP validation. It checks the JSON contract, internal citation identifiers, declared evidence set, explanatory text around citations, and whether emitted HTTP links appear in the cited evidence. These checks do not prove complete sentence-level factual support.

The second stage is a separate semantic review request. The reviewer checks the proposed answer against cited source content, looking for unsupported claims, omitted essential conditions, and wrong-topic answers. Up to three drafting attempts share a 50-second generation and review budget.

The review happens within the visitor request before display, without a background job queue. The reviewer is also an AI model and can make mistakes. If the pipeline cannot produce an accepted answer, the assistant returns a clarification or the configured support fallback.

---

# Security, privacy, and usage controls

## Credentials and sessions

API keys and the installation secret belong in the local `.env` file. They are not sent to the browser or committed to the repository. The published `.env.example` contains empty credential fields.

Sessions use HttpOnly and SameSite=Strict cookies, with Secure cookies when PHP receives HTTPS requests. POST requests require a session CSRF token and same-origin validation. SQLite request leases prevent simultaneous AI requests in the same conversation, while owner checks protect lease release.

## Local moderation

English-language local filters normalize input and check inappropriate terms, spam, and common prompt-manipulation patterns before answer generation. These filters and model instructions reduce abuse but are not complete protection against every attack.

## Configurable rate limits

The `.env` file controls generation and review call limits per IP per minute, per IP per hour, and globally per fixed day. Defaults are 8, 60, and 200 calls respectively. Every generation or review call consumes quota, including retries; embedding calls are separate.

Additional limits include 40 API requests per IP per minute, 6 submitted messages per session per minute, and questions between 2 and 800 characters. SQLite transactions keep counter updates atomic.

## Data sent to providers

OpenAI receives knowledge content when embeddings are created and visitor questions for query embeddings. DeepSeek receives questions, recent conversation turns, selected evidence, and compact topic memory. Its separate review request receives the proposed answer and cited evidence.

Recent conversation history is stored in local session files. Rate-limit identifiers are hashed using the application secret; this does not make all stored data anonymous. Do not submit passwords or unnecessary sensitive personal information. Configure server access restrictions and retention practices for runtime data.

---

# Customize EVA Lite for an organization

## Step 1: Brand identity and messages

Edit `private/brand.json` to set the organization name, assistant name, caption, welcome messages, input placeholder, tone of voice, privacy notice, AI notice, contact label, and official support URL.

The theme settings control launcher, header, user-message, and link colors. The session cookie name and evidence prefix can also be customized. Replace the example contact URL before deployment.

## Step 2: Official knowledge source

Replace `private/conteudo-completo.md` with the organization's approved services, hours, policies, plans, prices, addresses, and frequently asked questions. Organize topics using Markdown headings such as `#`, `##`, and `###`.

The source should contain only approved information that may be sent to the configured AI providers. No separate topic JSON file is required.

## Step 3: Credentials and indexing

Copy `.env.example` to `.env`. Configure a DeepSeek key, a model supported by the account, and a unique application secret containing at least 32 random characters. Add an OpenAI key if semantic embeddings are needed.

Run `php private/build-index.php` to build the evidence index. With an OpenAI key this calls the provider and may incur charges. Without that key it creates a lexical index. Index refresh uses a shared lock and atomic file replacement. Run the builder after changing the source or brand; compatible content-hash matches reuse existing vectors.

The first relevant visitor request can refresh an outdated index automatically. Prebuilding during deployment avoids that first-request work. Loading the widget and exchanging simple greetings do not call AI providers.

## Step 4: Website embedding

Serve EVA Lite from the same origin as the host page. Include `<script src="/eva-lite/assets/chatbox.js?v=1" defer></script>` before the page's closing body tag.

Existing website buttons can open or close the widget using `window.ChatboxIA.open()` and `window.ChatboxIA.close()`. The integration name is retained for compatibility.

---

# Hosting requirements and support

Use PHP 8.1 or later with curl, mbstring, iconv, and pdo_sqlite. Allow outbound HTTPS to the configured OpenAI and DeepSeek endpoints when those services are enabled. The runtime directory must be writable by PHP.

Apache must enforce the supplied access restrictions. Nginx requires equivalent rules denying hidden files, internal folders, and sensitive file extensions. Keep the widget and API on the same origin. Verify proxy HTTPS and IP handling at the web server when deploying behind a reverse proxy.

The example support link is [Contact Support](https://example.com/contact). Replace it with the organization's real support address before production use.
