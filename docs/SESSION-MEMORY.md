# Session memory - EVA Lite 1.2.0

## Scope and lifecycle

The official Markdown source and its index remain persistent. Conversations are temporary and confined to an anonymous browser session, without login, cross-session memory, or permanent chat history. All completed interactions are retained during that session, not just the latest eight.

The API determines the active conversation from the protected PHP session. Clients cannot select another `chat_id`. SQLite stores a conversation bound to an HMAC of the PHP session ID. Access requires the active server-selected scope and a nonexpired conversation. Existing CSRF, origin, request quotas, and session leases continue to apply.

The idle lifetime is 30 minutes and the absolute lifetime is two hours. The New conversation button (`action: reset`) deletes the old conversation and creates an empty one. `window.ChatboxIA.end()` (`action: end`) deletes the conversation and closes the widget. `close()` only hides the panel. Closing a browser tab cannot reliably notify the server; expiration is the fallback when no explicit end is sent.

Expired conversations cannot be read, even before physical cleanup. API requests sweep expired rows. No scheduler is required for entry-time cleanup. The optional `php private/cleanup-sessions.php` command can delete expired rows manually even with no traffic. The command needs no provider credentials. Deletion cascades to interaction text, interaction vectors, and query-vector cache entries belonging to that conversation. It preserves the official source/index, other visitors, and rate-limit counters.

## SQLite schema

The existing private runtime SQLite database contains these additional tables:

| Table | Purpose |
| --- | --- |
| `conversation_chats` | Server-generated chat ID, session binding, creation/expiry, and next sequence |
| `conversation_interactions` | Complete accepted question and final reply, plain reply text, request ID, ordered sequence, source/content hashes, embedding model/status/vector |
| `conversation_queries` | Per-conversation query-vector cache, deleted with its parent chat |

Foreign keys use `ON DELETE CASCADE`. `(chat_id, sequence_number)` and `(chat_id, request_id)` are unique. `BEGIN IMMEDIATE` serializes sequence allocation and retries. No database transaction is held while calling an AI provider. The existing per-session generation lease prevents parallel browser-tab responses in the same conversation.

`chat_memory_store()` commits the complete interaction first. The indexing step then attempts a small batch of pending interactions with an eight-second provider timeout. Missing keys, provider errors, invalid vectors, or oversized embedding input leave originals pending and available for lexical/chronological retrieval. Subsequent completed messages retry pending records in batches of four. There is no fixed retention count and no new background queue.

Each embedding input contains the interaction type, sequence, original accepted question, and final assistant text. It does not contain an unreviewed draft. Model names, content hashes, and dimensions prevent incompatible vector comparisons. Oversized records are not truncated: embedding is left pending and the full stored text remains available. API question and model-response size limits still apply.

## Retrieval and review

The complete previous question/reply is mandatory as level 1. Older selected records retain their true chronological level. Current and prior-context queries are searched independently before generation; source and memory candidates admitted initially remain available as supporting context. See [the current contract](CONTEXT-PRESERVATION.md).

Every accepted message queries the official source and the previous interactions of its authorized conversation. Source-document retrieval follows the EVA core initial, primary and global stages. Memory semantic and pending/lexical populations use that same sequence separately, without mixing scores from different methods. Explicit memory references and the immediate predecessor support direct and chronological recall without changing the statistical scores or imposing a selected-record count.

There is no eight-record cap, 24,000-byte skip rule, or duplicate three-turn prompt window. Every elected record is included complete, in sequence order. Other records remain in SQL and participate in later retrieval until the session ends. A flat population can legitimately retain every record; the provider context window remains an external operational limit, not a silent evidence-selection rule. No retrieval scheme guarantees recall of every distant correction within a finite context window; ambiguous or conflicting records must produce clarification instead of an invented decision.

Evidence provenance remains explicit:

- `WL-E...`: official source evidence, authoritative for organization facts.
- `WL-M...`: earlier conversational interactions, supporting recall of visitor statements, questions, explicit corrections, and agreements.

The configurable evidence prefix replaces `WL` when changed in the brand. Conversation records are passed separately from the official source. A previous assistant statement cannot establish an official fact. A later assistant proposal alone does not supersede an earlier confirmed decision. The generator and independent reviewer receive those rules, chronological sequence numbers, and the relevant source conditions. Both evidence types pass the same citation/URL validation; markers are removed before display.

## Retention boundary

Session files contain only control data such as CSRF, times, conversation ID, and compact topic state. Complete text is held in SQL until reset/end or expiry cleanup. Source-document embeddings are separate persistent data. The legacy global seven-day question-vector cache is disposable and is dropped on database initialization in this release.

SQL row deletion and `secure_delete` are not a promise of forensic erasure from WAL snapshots, operating-system caches, or hosting backups. Apply appropriate runtime backup/retention policies. There are no new text logs of visitor content.
