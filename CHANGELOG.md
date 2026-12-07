# Changelog

## 1.1.0 - 2026-12-07

### Added

- Anonymous, session-scoped conversational memory stored in local SQLite, retaining all completed interactions for the active session without an eight-turn retention limit.
- Complete question/reply records, transactional sequence allocation, persistent request deduplication, and retryable per-interaction embeddings.
- Memory retrieval combining existing Kappa/CIE selection with direct references and recent chronological context, alongside official-source retrieval on every accepted message.
- Separate document (`-E...`) and conversational (`-M...`) provenance in drafting, deterministic citation validation, and independent semantic review.
- Explicit `end` API action and `window.ChatboxIA.end()`; resetting or ending a conversation deletes its text, interaction vectors, and query-vector cache through foreign-key cascades.
- CLI expired-session cleanup: `php private/cleanup-sessions.php`.
- Version metadata in the bootstrap API and session-memory regression coverage.

### Changed

- PHP session files contain session/control metadata; complete conversation text is stored in temporary SQLite rows instead of an eight-turn PHP session buffer.
- Question-vector caching is conversation-scoped. The former global seven-day query cache is removed during database initialization; source-document embeddings remain separate.
- Missing or failed interaction embeddings retain the full original text for lexical/chronological retrieval and later indexing retries.
- A context budget selects complete records for prompts without deleting older session interactions or cutting stored text.

### Fixed

- Official index validation now rejects reordered evidence records, mismatched IDs/content hashes/scopes, malformed vectors, and non-list vector data.
- Incompatible query-vector dimensions now activate lexical retrieval instead of returning all-zero semantic scores.

### Operations

- Existing idle and absolute lifetimes remain 30 minutes and two hours. Expired data becomes inaccessible immediately; deletion runs on the next API request or via the cleanup CLI. Schedule that command every minute to remove expired SQL rows when the application has no traffic.
- Closing the floating panel only hides it. Browser tab closure is not a reliable server session-end event; use explicit end/reset or server expiration.
- No login, permanent chat history, cross-session memory, or change to the Kappa/CIE formulas is introduced.

## 1.0.0 - 2026-12-04

- Initial English white-label edition with configurable branding, hierarchical Markdown retrieval, optional OpenAI embeddings, EVA-inspired Kappa/CIE selection, DeepSeek generation/review, and same-origin/CSRF/quota controls.
