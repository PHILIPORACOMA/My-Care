# Unit test matrix (UT-001 – UT-020)

Source: manuscript Table 31 (Unit Testing). This is the registry every
unit test must map back to. Update the **Status** and
**Implemented in** columns in the same change that adds or moves a test —
do not let this drift from the code.

| Test Case ID | Module | Unit | Description | Expected Result | Status | Implemented in |
|---|---|---|---|---|---|---|
| UT-001 | On-Device Triage Engine | Barangay Selection | Patient selects a barangay from the cached list | Selected barangay is stored in the session and applied to the triage record | **Implemented.** The list ships inside the app (names only, `apps/pwa/src/barangays.ts`), so a phone can choose with no signal, and is replaced by the server's list once fetched. The server's barangay id is resolved by name at first contact, before any triage, and written onto every session that syncs; a name the server no longer has is asked again, never guessed | `apps/pwa/src/barangays.test.ts`, `apps/pwa/src/app.test.tsx` ("choosing a barangay before the phone has ever had signal"), `e2e/tests/patient.first-run-offline.spec.ts` |
| UT-002 | On-Device Triage Engine | Symptom Text Input | Patient types a symptom phrase in Tagalog or Cebuano | Input is accepted and passed to the lexicon matcher | **Implemented.** Free text is matched against the published lexicon as the patient types, and the matched words are shown back; tapping a chip produces the same structured codes. Text the lexicon does not recognise at all is still accepted: it goes on to the engine's RHU fail-safe, never home, and the words stay on the phone | `apps/pwa/src/app.test.tsx`, `apps/pwa/src/triage.test.ts` |
| UT-003 | On-Device Triage Engine | Lexicon Matching | Input "sip-on" is compared against lexicon term "sipon" | Correct symptom code is assigned despite spelling variation | **Implemented** in `packages/lexicon-matcher`, and used by the patient app for every free-text entry. A phrase of two or more words also matches with one extra word inside it, within one clause (ADR-0008) | `packages/lexicon-matcher/src/match.test.ts`, `apps/pwa/src/app.test.tsx` |
| UT-004 | On-Device Triage Engine | Negation Detection | Patient enters "walay hilanat" (no fever) | Symptom is correctly excluded, not flagged as present | **Implemented** in `packages/lexicon-matcher`; a negated code is recorded as negated rather than dropped, so the surveillance record still shows it was asked about. A negation matches word for word only, so a positive near-twin ("naay hilanat") is never read as "no fever" | `packages/lexicon-matcher/src/match.test.ts` ("a positive mention one or two letters from a negation is never read as the negation"), `apps/pwa/src/triage.test.ts` ("records a negated symptom as negated rather than dropping it") |
| UT-005 | On-Device Triage Engine | Rule Evaluation | Matched symptoms satisfy the conditions of a rule | Correct tier (home / RHU / emergency) is returned with the matching rule ID | **Implemented.** With no symptom at all the fail-safe gives RHU, and the patient app says the words were not recognised (`app.test.tsx`, `e2e/tests/lexicon.free-text.spec.ts`, `packages/engine-replay/src/replay.test.ts`). Also holds for the v2 draft (v1 + 26 complaints from the Batch 2 Lexicon Appraisal Form, Part D): each of the 49 resolves to the tier the appraiser ticked. A 50th, unspecified chest pain, was added after the form with two "Is the pain severe?" follow-ups (stomach and chest): Yes is Emergency, No keeps ordinary stomach pain at Home and sends chest pain to Home too (Philipo, 2026-11-16), each with three drafted home tips for the appraiser to review. Batch 2 Part C (approved by the appraiser 2026-11-16) adds seven follow-up questions on six v1 presentations: every answer gives its approved tier, an unanswered question keeps the v1 tier, and the rhu answers match rules R-051 to R-056 through a text comparison (`!=` against the English home answer, ADR-0001). There is also an rhu tip for an animal bite, which stays rhu. A nurse's phrase review (2026-11-17) adds thirteen danger-sign follow-ups to presentations that asked nothing: seven Home presentations rise to rhu through R-057 to R-063 or to Emergency through the red flag, and six rhu presentations gain an Emergency answer. Every answer gives the result the nurse approved; the Tagalog, and the five questions recast to fit the 50-character red-flag column, await the nurse's confirmation. The exported file imports as a 63-rule draft with 13 thresholds, 66 question rows and 21 tips, including over a published v1, which switches the seven v1 codes' follow-up on (ADR-0006) | `packages/triage-engine/src/evaluate.test.ts` ("v1 bundle: every one of the 23 presentations...", "v2 bundle: all 50 presentations...", "v2 bundle: ordinary stomach pain asks if it is severe...", "v2 bundle: unspecified chest pain asks if it is severe...", "v2 bundle: saying 'not severe' cannot pull down a severe presentation...", "v2 bundle: every Part C follow-up answer gives the result the appraiser approved", "v2 bundle: an answer that leads to rhu matches its own follow-up rule", "v2 bundle: every nurse-review follow-up answer gives the result the nurse approved", "v2 bundle: a nurse-review answer that leads to rhu matches its own rule, R-057 to R-063", "v2 bundle: the two wound questions combine...", "text answers: ..." ×3, "numbers still compare as numbers...", "highest tier among matches wins", AND/NOT chain test), `packages/ruleset/src/testing/testing.test.ts` ("v2 is v1 plus the 26 Batch 2 presentations...", "v2's follow-ups (Part C and the nurse review)...", "v2's follow-up thresholds...", "v2's animal-bite tip..."), `apps/api/tests/Feature/Console/RulesetLifecycleTest.php` ("imports the exported v2 bundle...", "imports v2 over a published v1...", "accepts a text threshold compared with = or !=...", "rejects content that would silently mis-triage"), `apps/api/tests/Feature/Api/RulesetBundleTest.php` ("lists each question's English variant first...") |
| UT-006 | On-Device Triage Engine | Result Display | Triage session completes | Tier, plain-language explanation, and disclaimer render correctly in the selected language | **Implemented.** The three result screens (Figures 25–27) render the verdict, advice and disclaimer in the chosen language, with the matched symptoms listed for a health worker. ⚠️ Tagalog and Cebuano copy are unreviewed drafts | `apps/pwa/src/app.test.tsx` |
| UT-007 | Triage Rule & Lexicon Configuration | Rule Authoring | Super-admin creates a new rule | Rule is saved as a new draft version and is not yet live | **Implemented** (API). A saved rule lands in a new `draft` version and the device endpoint still serves nothing new. Console UI: Milestone 6 | `apps/api/tests/Feature/Console/RulesetLifecycleTest.php` ("saves a new rule as a draft version that is not live"), `apps/console/src/rules/rules.test.tsx` (TestPanel, the Figure 39 explainability check: "runs the real matcher and engine on unsaved content", "offers a follow-up's answers as a choice and sends the exact answer the phone would") |
| UT-008 | Triage Rule & Lexicon Configuration | Lexicon Editing | Super-admin adds a synonym to an existing symptom term | Change is saved under a pending lexicon version | **Implemented** (API). The synonym is saved in a new draft; the published version is untouched | `apps/api/tests/Feature/Console/RulesetLifecycleTest.php` ("saves an added synonym under a new pending version") |
| UT-009 | Triage Rule & Lexicon Configuration | Threshold Configuration | Super-admin sets a red-flag override condition | Override forces an emergency-tier result whenever triggered, regardless of other rules | **Implemented** — engine behavior, plus authoring through the API: an override threshold saves, publishes and reaches the device bundle intact | `packages/triage-engine/src/evaluate.test.ts` ("a red-flag severity threshold escalates ahead of normal rule matching", "red-flag clarification answer short-circuits..."); `apps/api/tests/Feature/Console/RulesetLifecycleTest.php` ("saves and publishes a red-flag override threshold") |
| UT-010 | Triage Rule & Lexicon Configuration | Content Versioning | Draft rule set is edited multiple times before publishing | Each save creates a new version; prior versions remain retrievable | **Implemented.** Every save writes a whole new version; earlier drafts become `superseded` and remain retrievable (ADR-0006). A draft that never went to review can be deleted; saved-over, reviewed, published and retired versions never are, and sit behind "Show older versions" in the console | `apps/api/tests/Feature/Console/RulesetLifecycleTest.php` ("creates a new version on every save and keeps the old ones", "deletes a draft that never went to review...", "keeps every version that was in review, published, retired or saved over", "never hands out a deleted draft's label again"), `apps/console/src/rules/ruleset-list.test.tsx` |
| UT-011 | Triage Rule & Lexicon Configuration | Publish / Rollback | Super-admin publishes a rule version | Devices receive the updated rule set on next sync; rollback restores the prior version | **Implemented** (server). Publish serves the new version to devices; rollback publishes a copy of the prior one. The device half now holds too: it polls the endpoint, caches the bundle it gets, and keeps the cached one when offline Publishing also records who reviewed and approved the version, a name given with consent or a role. It is required, kept in one audit entry, carried over by a rollback, and shown in the console as "Reviewed and approved by: …" (ADR-0006, 2026-11-17) | `apps/api/tests/Feature/Console/RulesetLifecycleTest.php` ("publishes to devices and rolls back to the prior version"), `apps/pwa/src/sync.test.ts`, `apps/api/tests/Feature/Console/RulesetLifecycleTest.php` ("requires who reviewed and approved a version, records it once, and shows it", "keeps the original reviewer on a rolled-back copy..."), `apps/console/src/rules/publish-dialog.test.tsx`, `apps/console/src/rules/ruleset-list.test.tsx` ("shows who reviewed and approved each published version") |
| UT-012 | Sync & Data Aggregation | Aggregate Sync | Device regains connectivity after being offline | De-identified aggregate data is uploaded; raw symptom text is never transmitted | **Implemented, both halves.** The device queues finished checks in IndexedDB and flushes them on reconnect; tests assert the payload carries codes and published lexicon terms but never the patient's own words | `apps/pwa/src/sync.test.ts`, `apps/pwa/src/triage.test.ts`, `apps/api/tests/Feature/Api/SyncBatchTest.php` |
| UT-013 | Sync & Data Aggregation | Version Sync | Device checks for rule/lexicon updates | Latest published version is downloaded and cached locally | **Implemented, both halves.** The server serves only published versions; the device caches the bundle, keeps the cached copy when offline, and stamps each session with the version that triaged it | `apps/pwa/src/sync.test.ts`, `apps/api/tests/Feature/Api/RulesetBundleTest.php` |
| UT-014 | Sync & Data Aggregation | Sync Status Monitoring | Sub-admin opens the Sync Status screen | Last sync timestamp and device/session counts display correctly | **Implemented.** Last sync time, device totals by type and recency, suppressed session counts, and the device-reported pending queue. Portal UI built and verified 2026-09-18 | `apps/api/tests/Feature/Staff/SurveillanceTest.php`, `apps/api/tests/Feature/Api/DeviceMoveTest.php` (a device that moves barangay moves between the two barangays' Sync & status) ("reports last sync, device counts and suppressed session counts") |
| UT-015 | Sync & Data Aggregation | Deduplication | Same triage session is submitted twice due to a retry | Duplicate is detected and not double-counted in aggregates | **Implemented.** Both halves now hold: UNIQUE on `sync_batches.client_batch_uuid` and `triage_sessions.client_session_uuid` at the database, and the endpoint contract above it — a replayed POST returns **200 with the original result, never 409**, and four identical POSTs still yield one batch and one session. A session already stored keeps its original batch rather than moving between uploads. **The device half now holds too:** a retry after a failed upload reuses the same batch uuid rather than minting a new one | `apps/pwa/src/sync.test.ts` ("reuses the batch uuid when retrying after a failure"), `apps/api/tests/Feature/Api/SyncBatchTest.php` (replay, double-count, attempt-count and original-batch tests), `apps/api/tests/Feature/SchemaTest.php` (the two index tests) |
| UT-016 | Sync & Data Aggregation | Barangay-Scoped Isolation | Sub-admin account is scoped to Barangay X | Only Barangay X aggregates are visible to that account | **Implemented.** Verified live 2026-09-18: signed in as a sub-admin, the barangay list returned only their own and the console refused them 403. Every surveillance and report read path starts from `Domain/Auth/BarangayScope`; asking for another barangay by id returns nothing, and another barangay's report downloads as 404 | `apps/api/tests/Feature/BarangayScopeTest.php`, `apps/api/tests/Feature/Staff/SurveillanceTest.php` ("shows a sub-admin only their own barangay, whatever they ask for"), `apps/api/tests/Feature/Staff/ReportTest.php` ("refuses a sub-admin another barangay's report or download"), `apps/api/tests/Feature/Console/FacilityManagementTest.php` ("shows a sub-admin their own barangay and the city-wide numbers, read-only") |
| UT-017 | Dashboard, Reporting & Account Management | Trends Dashboard | Sub-admin opens the Trends & Surveillance dashboard | Correct tier counts and top-symptom trends are displayed | **Implemented.** Tier counts come from sessions replayed through the real engine (ADR-0007), so override and red-flag escalations are counted correctly. Portal UI built and verified 2026-09-18 | `apps/api/tests/Feature/Staff/SurveillanceTest.php` ("shows correct tier counts and top symptoms"), `apps/api/tests/Feature/Aggregation/AggregationTest.php`, `apps/portal/src/portal.test.tsx` |
| UT-018 | Dashboard, Reporting & Account Management | Report Export | Sub-admin generates a CSV/PDF report | File downloads with correct date range and de-identified content | **Implemented.** CSV and PDF, the requested range in the file name and header, counts suppressed, scoped to the account's barangay, audited as an export | `apps/api/tests/Feature/Staff/ReportTest.php` ("generates a CSV with the requested range, suppressed and de-identified", "generates a PDF"), `apps/portal/src/portal.test.tsx` |
| UT-019 | Dashboard, Reporting & Account Management | Account Management | Super-admin creates a new sub-admin account | Account is created and correctly scoped to its assigned barangay | **Implemented** (API). A super-admin creates a sub-admin with a barangay; signing in as that account returns the scope. Deactivation (no status column: the password digest is locked, ending existing sessions), reactivation and barangay reassignment are covered too. Console UI: Milestone 6. Also, not a manuscript figure: My account, where the signed-in super-admin changes their own password (current password required, other sessions end, BUILD-LOG 9av) | `apps/api/tests/Feature/Console/AccountManagementTest.php` ("creates a sub-admin scoped to its assigned barangay"), `apps/api/tests/Feature/Console/MyAccountTest.php`, `apps/console/src/pages/account.test.tsx`, `apps/api/app/Domain/Accounts/AccountManager.php` |
| UT-020 | Dashboard, Reporting & Account Management | Suppression Rule | Aggregate count for a symptom/barangay falls below 5 | Value is suppressed rather than displayed, per the less-than-5 privacy rule | **Implemented** — the rule, and every read path that calls it: dashboard, trends, sync status, map, CSV and PDF. API cells carry `value: null` when suppressed, and complementary suppression stops a masked part being recovered from a shown total | `apps/api/app/Domain/Aggregation/SuppressionRule.php`, `apps/api/tests/Unit/SuppressionRuleTest.php`, `apps/api/tests/Feature/Staff/SurveillanceTest.php` ("never sends a raw count under 5…"), `apps/api/tests/Feature/Staff/ReportTest.php` |

## Notes

- **2026-12-06 demo extension (ADR-0009):** `apps/pwa/src/patient-number.test.ts`
  checks the local numeric ID lifecycle (UT-012); `apps/pwa/src/demo-profile.test.tsx`
  checks demo-only demographic entry; `apps/api/tests/Feature/Api/SyncBatchTest.php`
  checks optional profile sync and legacy clients (UT-012); and
  `apps/api/tests/Feature/Staff/DemoReportsTest.php` checks staff scope,
  suppression, and CSV/PDF generation (UT-016, UT-018, UT-020). These tests
  do not validate medical condition labels.

- **2026-12-08 dashboard extension:** `DemoReportsTest.php` checks demo-only
  demographic cells on RHU and super-admin dashboards, barangay scope, and
  suppressed values (UT-016, UT-017, UT-020). `apps/portal/src/portal.test.tsx`
  checks the portal's masked demographic display.

- **2026-12-08 temporary Qwen trial:** `DemoReportsTest.php` checks
  loopback-only requests, RHU scope, exclusion of the numeric patient label,
  and rejection of invented condition labels. `apps/portal/src/portal.test.tsx`
  checks that staff must request a suggestion before it appears. These test
  containment, not medical validity.

- **2026-12-08 demo catalog and modal:** `DemoReportsTest.php` checks a sample
  of the expanded sourced associations and an unmapped code;
  `apps/portal/src/portal.test.tsx` checks that the staff-only local result
  appears in a dismissible dialog. These tests do not establish clinical
  accuracy or completeness.

- **2026-12-08 patient demo result (UT-006, UT-012):**
  `apps/pwa/src/possible-illness.test.tsx` checks that a possible illness
  appears after the RHU advice, the request contains coded symptoms but no raw
  phrase or patient number, and an offline model does not hide the tier.
  `apps/api/tests/Feature/Api/DevicePossibleIllnessTest.php` checks the device
  gate, local-demo restriction, catalog-only labels, and rejected extra
  identity fields. These tests do not establish clinical accuracy.

- **2026-12-09 demo catalog coverage (UT-006):**
  `apps/api/tests/Feature/Staff/DemoReportsTest.php` checks that each of the
  draft bundle's 50 symptom codes has a condition, presentation, or
  cause-unclear demo label. `DevicePossibleIllnessTest.php` rejects an empty
  Qwen selection when the code has a catalog label. These tests establish
  coverage and response containment, not clinical validity.

- UT-005 and UT-009 are the two test cases whose *engine* behavior is
  buildable in Phase 2, since `packages/triage-engine` only needs a
  ruleset bundle and pre-resolved symptom codes — it does not depend on
  the lexicon/NLP layer, the Laravel API, or any UI.
- UT-003 and UT-004 look like triage-engine tests but aren't: the project
  rule is that the NLP layer may propose symptom codes, but only the rule
  engine assigns a tier — so lexicon matching and
  negation detection belong to the NLP layer, not `evaluate()`. They stay
  pending until that layer exists (Phase 5, `apps/pwa`).
- **A test case is only "Implemented" when the behaviour Table 31 describes is
  the behaviour under test.** The Status column says how far each one actually
  reaches, and several sit deliberately at "Partially implemented" rather than
  being rounded up. UT-015 was one of them until the sync endpoint landed: the
  UNIQUE indexes were always the load-bearing half, but the HTTP contract they
  support — a replay answering 200 with the original result — had nothing
  exercising it. It does now, so UT-015 is Implemented.
- **Staff authentication is in place as of 2026-09-14** (ADR-0004): Sanctum in
  SPA cookie mode, which adds no table and needed no manuscript amendment.
  Logins, logouts, failed attempts and throttle lockouts are all audited.
  A failed attempt records `actor_id` as **null** — whoever typed the wrong
  password did not prove they are the account holder, and an audit trail that
  can put an action in an innocent person's history is worth less than none.
- **UT-012 and UT-013 are half-tests by nature.** Both describe a *device*
  doing something: regaining connectivity and uploading, checking for updates
  and caching locally. Phase 3 built the server side each one talks to, and
  that side is fully tested, but the handset that initiates them is Phase 5/6.
  They stay Partially implemented until `apps/pwa` exists — the server passing
  its own tests is not the same as the test case Table 31 wrote down.
- **UT-018 and UT-020 now share their read paths.** Every export and every
  dashboard count goes through `SuppressionRule` (ADR-0007).
- ⚠️ **One UT-020 assertion is pinned to an undecided question.**
  `it('suppresses a true zero as well')` follows CLAUDE.md literally — any
  bucket under 5 renders `<5`, and 0 is under 5. It is arguable either way: a
  bare 0 discloses the absence of cases just as a 1 discloses their presence,
  but a dashboard of `<5` where the real answer is "none" is also misleading to
  a health worker. **Philipo's call, still open** (see `docs/STATUS.md`). If it
  goes the other way, that test and `SuppressionRule::render()` change
  together — the matrix row does not.

## End-to-end coverage (Phase 8, `e2e/`)

Table 31 describes unit tests, and the rows above stay the registry. These
Playwright specs are an additional layer: the same behavior checked in a real
browser against the real API, MySQL 8 and the patient app's production build
(BUILD-LOG 9a). Nothing in them is stubbed.

| Test Case ID | Also covered end to end by |
|---|---|
| UT-002 | `e2e/tests/lexicon.free-text.spec.ts` (Cebuano, Tagalog and English free text typed offline, matched, triaged) |
| UT-003 | `e2e/tests/lexicon.free-text.spec.ts` ("sip on" matches the sip-on / sipon entry) |
| UT-004 | `e2e/tests/lexicon.free-text.spec.ts` ("walay hilanat" alone leaves nothing to check; next to "sakit sa ulo" it excludes only fever) |
| UT-005 | `e2e/tests/lexicon.free-text.spec.ts` (free text reaches v1's rules: home, RHU and emergency) |
| UT-001 | `e2e/tests/patient.offline.spec.ts` ("onboards with signal and caches the published rules"), `e2e/tests/patient.first-run-offline.spec.ts` (chooses offline, registers under the server's id when signal returns) |
| UT-006 | `e2e/tests/patient.offline.spec.ts` ("triages all three tiers with no signal at all") |
| UT-011 | `e2e/tests/lexicon.free-text.spec.ts` (a super-admin submits and publishes a version in the console, attestation checkbox required) |
| UT-012 | `e2e/tests/patient.offline.spec.ts` ("uploads on reconnect, and a retried upload is not double-counted") |
| UT-013 | `e2e/tests/patient.offline.spec.ts` (first two tests: download and cache, then triage from the cache after a hard reload with no network), `e2e/tests/lexicon.free-text.spec.ts` (a phone downloads the newly published version, lexicon included; sessions upload against it with the matched lexicon entry) |
| UT-014 | `e2e/tests/portal.smoke.spec.ts` (Sync & status shows current data after the journey's upload), `e2e/tests/patient.change-barangay.spec.ts` (a phone that changes barangay in Settings moves its device record, at once with signal and on reconnect without; it never registers twice) |
| UT-015 | `e2e/tests/patient.offline.spec.ts` (server stores the batch, the response is dropped, the phone retries with the same batch uuid: 3 sessions, 1 batch) |
| UT-016 | `e2e/tests/portal.smoke.spec.ts` (no other barangay appears for a Valladolid sub-admin) |
| UT-020 | `e2e/tests/portal.smoke.spec.ts` (the journey's 3 sessions render as `<5`) |

**UT-002 to UT-005 by free text use an invented TEST lexicon** (BUILD-LOG 9e).
v1 still publishes no lexicon terms. On 2026-09-27 Philipo approved using
kizaru3214's existing draft terms from PR #2, unchanged, as a test fixture
only: `packages/ruleset/src/testing/lexicon-fixture.ts`, reachable only
through `@mycare/ruleset/testing`. The browser spec publishes it inside the
throwaway `mycare_e2e` schema, and the unit tests in
`apps/pwa/src/free-text.test.ts` run it through the real matcher and engine.
These prove the mechanism, not the vocabulary: whether a Cebuano or Tagalog
phrase is the right one is still for the reviewed terms to settle.

**Against a deployed server too.** The `deploy-smoke` workflow runs the same
specs through nginx and PHP-FPM on a fresh Ubuntu 24.04 machine built from
`docs/DEPLOYMENT.md` (BUILD-LOG 9b). That is where UT-012's upload was found
failing with a 419 on the one-host layout. `tests/Feature/Api/DeviceStatelessTest.php`
now pins the cause at the unit level (UT-012, UT-015): device routes never get
a session, even from the staff apps' origin.
