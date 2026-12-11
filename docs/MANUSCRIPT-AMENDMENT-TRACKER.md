# Manuscript amendment tracker — demo changes

Status: a first amendment pass is saved in `docs/My Care Manuscript Final - amended 2026-12-11.docx`.
It updates 22 passages, two table descriptions, and the `TRIAGE_SESSION` and
`AUDIT_LOG` data dictionary tables.
The checklist remains open for figure replacements, clinical/language review, and final manuscript review.
The oral-defense minutes request possible illness suggestions and demographic
reports. The implementation below is a local demonstration, not a clinically
validated release. Use the actual system behavior when revising the manuscript.
Sources inside the project: ADR-0009, ADR-0010, ADR-0011, BUILD-LOG 9aw–9bb.

## Patient app, scope, and figures

- [ ] Revise Figures 25–27 and their text. After the deterministic Home/RHU/
      Emergency result and advice, `dev:demo` shows three to five **Possible
      condition** labels (fewer only for injuries), ranked by an **AI
      estimate percent** from Qwen, with "matches X of Y symptoms" (ADR-0011).
      The warning says these are not a diagnosis, the percent is an AI
      estimate and not a confirmed chance of having the condition, a health worker must confirm, and the patient should follow
      the care advice above. No final diagnosis is displayed.
- [ ] Explain the two paths: the ruleset alone assigns the triage tier on the
      phone, including offline. A separate optional Qwen request runs after
      that result and needs a connection to the local API and Ollama host.
      Offline, missing model, or insufficient coded symptoms yields no label;
      the tier and care advice still appear.
- [ ] Amend the scope/limitations that currently say patients see no illness
      suggestion. The staff case view remains, but this demo also shows labels
      to patients. Do not claim diagnostic accuracy, calibrated probability,
      prescription, or clinical decision support validation.
- [ ] Review every English condition label and the new Tagalog/Cebuano heading,
      warning, loading, unavailable, and insufficient messages with the
      clinical and language reviewers. Catalog labels are still English in
      every PWA language. Resolve this before patient use.

## Data Dictionary, privacy, and workflow

- [ ] Amend Table 13 (`TRIAGE_SESSION`) and related sync/API descriptions for
      nullable `patient_number`, `age_band`, `gender`, and `economic_group`.
      Older clients may send none of these. Specify the actual allowed values
      and that the three demographic fields are optional and self reported.
- [ ] Review the amended privacy text and replace affected screenshots. The
      demo PWA optionally stores the patient's **full name, exact birthday,
      and mobile number in IndexedDB on the phone** and shows name, derived
      age, and phone on RHU/Emergency referral results. Those three values are
      not synced or sent to Qwen. A random 16-digit number has no name lookup
      on the server, but it links repeat sessions. The PWA reuses the number
      until **Start over** clears IndexedDB. Already synced records keep their
      prior number. Clearing only browser HTTP cache may not clear IndexedDB.
      Shared phones require a reset between patients. The patient experience
      is no longer strictly anonymous while local personal details are stored.
- [ ] Update consent/privacy, staff access, retention, and threat analysis for
      locally stored names, birthdays and mobile numbers, referral-screen
      exposure, individual case views, and linkable numbers. RHU users see scoped cases;
      super-admins can access the portal. Decide whether individual case access
      is permitted beyond the demo and who may reidentify or retain records.
- [ ] Describe the model data path precisely: device sends positive and
      negated symptom codes plus fixed clarification answers to a local API;
      that API calls loopback Ollama/Qwen. Raw symptom text, numeric patient
      number, demographics, and urgency tier are not in the model request.
      Model output is not stored. Existing session sync still sends coded,
      de-identified session records, not raw text.
- [ ] Correct the Data Dictionary introduction: session records sync to the
      server; it does not receive only aggregates. Separately add the already
      approved `AUDIT_LOG.created_at` column to Table 19 in the .docx.

## Staff dashboards and reports

- [ ] Revise Figures 31, 34, and 37 and dashboard descriptions. RHU and
      super-admin dashboards show age band, gender, and economic group session
      counts. RHU scope follows barangay/date filters; super-admin totals
      cover all barangays for the last 30 days. Small and complementary cells
      are masked through the shared suppression rule.
- [ ] Describe the recent scoped case view and the possible-condition report:
      staff can request a local Qwen suggestion in a modal; associations come
      from a demo catalog covering all 50 draft symptom codes. Three to five
      labels are selected from that catalog. Qwen gives each a 1–100 likelihood;
      the server shows each as a share of the listed total (AI estimate) and
      also returns the catalog symptom-match count. The AI estimate is not a
      calibrated probability and has not been evaluated. Nonspecific codes use a
      cause-unclear or presentation label, not an inferred disease. The report
      exports CSV (full table) or a graphical PDF (charts and key facts,
      not the table) with suppressed counts. Every report type's PDF is now
      graphical; update the Data & Reports figure and text (ADR-0009).
- [ ] Add the forensic report (panel: Durano, CAPSTONE-30 minutes). From the
      console's Audit log screen, a super-admin filters by period, account,
      category, record type and record number, then exports a PDF or CSV.
      The report includes:
      - each entry, with the field values before and after the change;
      - the accounts involved;
      - activity per day as a line graph;
      - an evidence seal (a SHA-256 hash chain over the entries);
      - any skipped entry numbers.
      Every report file also gets a SHA-256 fingerprint, which the server
      checks at download. No schema change (ADR-0012).
- [ ] Add the **Triage outcomes by demographic group** report (panel: a
      demographic report "by diagnostics"). For each age range, gender and
      economic group it gives home, RHU and emergency counts, the total, and
      the three possible conditions most often suggested (5 or more checks).
      It appears in the staff portal's report list, as CSV or graphical PDF,
      and only while `MYCARE_DEMO_REPORTS` is on, like the other demographic
      reports. Tiers come from replaying each check through the engine
      (ADR-0007). Because rows and columns both have published totals, masking
      continues until no row or column has exactly one "<5" cell. Comparing
      it with another breakdown of the same checks can still narrow a range,
      the limit ADR-0007 already accepts. No schema change.
- [ ] Keep the **Not stated/unassigned** demographic row as current behavior.
      Its final treatment is a pending decision; do not describe it as fixed.

## Method, evaluation, and release decision

- [ ] State Qwen3:4b runs through Ollama on the local API computer. It is a
      temporary general model trial, not an on-device transformer or part of
      the minimum 2 GB phone requirement. `MYCARE_DEMO_REPORTS` limits this
      feature to local/testing environments; the production flag is off.
- [ ] Add a clinician-reviewed condition catalog and a labeled-case evaluation
      plan before making any accuracy claim. Review false reassurance, missed
      conditions, language quality, and patient comprehension of the warning.
- [ ] Decide whether to retain or revert the Qwen trial after the demo, and
      record the hosting, offline fallback, privacy, and retention decisions
      before any deployment. Until then, label all screenshots and findings
      as a demonstration.

## December 11 amendment pass

The edited manuscript now describes the optional local referral details, the
server's linkable coded case records, Qwen's uncalibrated percentages, the
offline fallback, demographic outcomes, graphical reports, and the forensic
report. Table 13 gains the four nullable session fields from the migration;
Table 19 gains the previously approved `AUDIT_LOG.created_at` field. The old
figures embedded in the manuscript were retained and must be recaptured from
the current UI. The checklist above remains open until the team has checked
each image, label, and clinical claim against the implemented demo.
