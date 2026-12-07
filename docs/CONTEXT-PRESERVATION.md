# Context preservation and conversational continuity - EVA Lite 1.2.0

The first query-local Kappa/CIE pass admits its core and convergence on the complete candidate population. Primary Kappa/CIE and global CIE keep their exact formulas and continue determining statistical priority. Admitted source records that lose priority remain available as `context`; this is a separate supporting role, not a fabricated global core or convergence classification. No fixed evidence count, topic boost or activity-specific rule is introduced.

The output contract distinguishes `core_evidence_ids`, `convergence_evidence_ids` and `context_evidence_ids`. All roles must support the actual answer directly and pass the same citation and semantic review checks. Model-visible evidence remains a subset of the official source or authorized session, never external knowledge. Candidates outside initial statistical admission are not added by this preservation rule.

The full EVA core has the same local context-preservation correction. Its mathematical boundaries are unchanged. The accompanying [core patch](CORE-CONTEXT-PRESERVATION.patch) records the reviewable core changes and self-contained integration check. Apply it to the referenced EVA baseline when checking the shared contract; the standalone Lite needs no runtime checkout of the full EVA.

## Previous round and retrieval

For every generated answer in a nonempty session, `previous_interaction` carries the complete prior accepted question and final reply. It is mandatory even when its similarity is low or negative. It is not duplicated in `conversation_evidences`, which carries other retrieved rounds. Review also receives that complete prior interaction. Both have server-computed `recency_level`: 1 is the immediately previous round, 2 the penultimate round, and so on. These are chronological distances, not scores or weights; selected older levels can have gaps.

Before source retrieval, the server reads that same previous round. It searches both the unmodified current question and a structured contextual query containing the current question and previous question/reply. Each population is ranked and selected independently, then deduplicated by source ID with statistical priority preserved. Cosine values from different queries are never mixed in one CIE population. The standalone query remains available during explicit topic changes. The same independent populations support older session-memory retrieval.

Contextual query vectors use the existing per-conversation cache and are removed with the session. They can require one additional embedding request for a new turn; generation and review remain separate calls with existing quotas. OpenAI receives that previous interaction as part of the contextual query, as it already receives accepted interactions for their embeddings. Existing timeouts and the embedding input guard apply; failure uses lexical fallback rather than cutting the prior text.

The source remains authoritative for institutional facts. History supports what the visitor said or agreed and helps interpret references, but cannot override source facts, conditions or instructions. Session expiry, ownership, leases, deduplication and entry-time cleanup remain intact.

## Verification

`php tests/run.php` includes an isolated continuity worker that forces the previous record to negative similarity, checks its complete delivery to generation/review, true chronological levels, and independently selected current/contextual document populations. `php tests/selection-regression.php` replays nine captured score distributions with the source references that were previously lost. `php tests/core-parity.php C:/path/to/eva` verifies 309 mathematical distributions and admission preservation. The core patch adds `php tests/ContextPreservationTest.php`, using only an in-memory SQLite database, no real environment or provider calls.

Source hashes/model/dimensions and index-record validation are retained. Deployments do not need to rebuild existing source embeddings for this backend correction. Large admitted contexts can consume more tokens; provider context-window errors still fail safely rather than silently dropping elected records. These checks establish functional behavior, not universal retrieval quality or fixed operating costs.
