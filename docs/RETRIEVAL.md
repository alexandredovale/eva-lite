# Core-aligned retrieval - EVA Lite 1.2.0

See [context preservation](CONTEXT-PRESERVATION.md) for the 1.2.0 admission/priority correction. The normative mathematical reference is EVA's `QueryLocalKappaDetector`, `ContextIntelligenceEngine`, `DocumentContextRetriever::loadSemanticEvidence/analyzePrimaryEvidence` and `DocumentQueryService::consolidateGlobalPrimaryContext`. This correction was checked against local core commit `e5d97d2163877408f5cbb7a75c3253450dbaee19`.

For the Lite's single official Markdown corpus, `chat_eva_select()` preserves the core statistical sequence:

1. Rank the complete candidate population and apply query-local Kappa.
2. Classify retained candidates with the initial CIE. Use the core when present; otherwise use convergence.
3. Apply primary Kappa and CIE to that elected population. Again use the core, or convergence when there is no core.
4. Apply global CIE to the resulting primary nucleus. Preserve its core and auxiliary convergence in the final context.

The formulas are unchanged: CIE discards below the population mean, places convergence between the mean and mean plus population standard deviation, and places the core at or above the latter boundary, with the core's numeric tolerance. Kappa preserves the complete population when no unique supported break exists. Empty, small and homogeneous populations follow the core behavior. For a homogeneous population, all candidates can remain; no fixed Top-k silently reduces it.

Direct evidence references and literal matches remain explicit retrieval routes. Structural matches use the same statistical selector instead of a fixed number of results. Topic state is interpretation metadata: it no longer adds an artificial score or forces extra source records into the context.

Conversation semantic and lexical populations use the same sequence separately. Explicit references and the immediately preceding interaction provide direct/chronological context. All selected records remain complete and ordered. No eight-evidence cap, four-evidence fill, memory record-count/byte cut, or separate recent-turn duplication is applied. The source remains authoritative for institutional facts; conversation records support only what was said or agreed.

This aligns statistical evidence selection, not every feature of the full EVA application: the Lite retains its chat JSON contract and semantic review, without adding the full application's multi-document UI or structured `simetry`/`assimetry` output.

API abuse limits, the embedding input guard, pending-embedding batch size, provider deadlines and output limits are operational controls, not evidence-count thresholds. A provider context-window error fails through the existing safe error path; elected evidence is never silently dropped to conceal it. Statistical selection does not promise a fixed token cost or recall of every relevant record.

## Verification

`php tests/run.php` exercises single-result retrieval without padding, homogeneous document populations above eight records, complete large memory, citation review, ownership and concurrent writes. `php tests/http.php` checks the isolated HTTP lifecycle. No real credentials or provider calls are used.

Maintainers with a local full EVA checkout can additionally run `php tests/core-parity.php C:/path/to/eva`. This loads only the actual mathematical core classes, never its bootstrap, configuration or database, and compares 309 distributions across the initial, primary and global stages. It is a parity test, not a benchmark of answer quality or token cost.
