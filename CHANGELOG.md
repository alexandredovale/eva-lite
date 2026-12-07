# Changelog

## 1.2.0 - 2026-12-07

### Fixed

- Preserve initially admitted source/memory context across later priority classifications. Added the distinct `context` role without changing Kappa/CIE formulas or inventing core/convergence membership.
- Align the local full EVA core contract and include its reviewable patch plus an environment-free SQLite integration test.
- Read the complete prior interaction before retrieval; search the original current question and prior-context query independently without mixing scores or imposing evidence counts.
- Carry the complete prior question/reply to generation and review even at negative similarity. Added chronological recency levels and a dedicated, nonduplicated `previous_interaction` block.
- Keep the existing embedding input guard, lexical fallback, ownership, quotas, leases, expiry and source/index validation.
- Add nine captured-distribution regressions and isolated mandatory-previous-round/topic-change coverage.

No credentials, permanent history, scheduler or source-vector rebuild is introduced. Contextual retrieval may add an embedding call; preserving supporting context may increase input tokens. See docs/CONTEXT-PRESERVATION.md.

## 1.1.1 - 2026-12-07

### Fixed

- Replaced the simplified single-pass retrieval with the EVA core sequence: complete population, query-local Kappa, initial CIE, primary Kappa/CIE and global CIE, preserving the existing formulas and degenerate-population behavior.
- Removed the four-evidence fill, eight-evidence cap, fixed structural-result count, active-topic score boost and forced topic additions.
- Applied the same statistical sequence separately to semantic and lexical conversation populations; removed the eight-record/24,000-byte memory cuts and duplicate recent-turn prompt window. Explicit references and the immediate predecessor retain conversational continuity.
- Load the shared statistical selector through require_once from both retrieval callers, preserving compatibility while deployment files are replaced.
- Added full-path single-result and eighteen-result regressions, large complete-memory coverage, and an optional parity check against the actual local EVA classes.
- Updated source documentation and the credential-free sample index. Existing deployment credentials and institutional source embeddings require no rebuild for this code correction.

Operational API limits, provider timeouts/output limits and pending-embedding batch size remain separate from evidence selection. No new scheduler or permanent memory is introduced.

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
