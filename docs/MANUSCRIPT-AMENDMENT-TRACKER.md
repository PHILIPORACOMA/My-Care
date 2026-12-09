# Manuscript amendment tracker — demo changes

Status: working checklist for Philipo; no manuscript text has been edited here.
The oral-defense minutes request possible illness suggestions and demographic
reports. The implementation below is a local demonstration, not a clinically
validated release. Use the actual system behavior when revising the manuscript.
Sources inside the project: ADR-0009, ADR-0010, BUILD-LOG 9aw–9bb.

## Patient app, scope, and figures

- [ ] Revise Figures 25–27 and their text. After the deterministic Home/RHU/
      Emergency result and advice, `dev:demo` may show up to three **Possible
      condition** labels. The warning says these are not a diagnosis,
      a health worker must confirm, and the patient should follow the care
      advice above. No percentage or final diagnosis is displayed.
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
- [ ] Replace the claim of strict patient anonymity. A random 16-digit
      number has no name lookup, but it links repeat sessions. The demo PWA
      reuses it until **Start over** clears IndexedDB. Already synced records
      keep their prior number. Clearing only browser HTTP cache may not clear
      IndexedDB. Shared phones require a reset between patients.
- [ ] Update consent/privacy, staff access, retention, and threat analysis for
      individual case views and linkable numbers. RHU users see scoped cases;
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
      from a demo catalog covering all 50 draft symptom codes. Up to three
      labels are selected from that catalog. Nonspecific codes use a
      cause-unclear or presentation label, not an inferred disease. The report
      exports CSV or a bar-chart PDF with suppressed counts.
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
