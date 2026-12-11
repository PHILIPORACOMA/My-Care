# ADR-0011: AI likelihood percent and 3–5 possible conditions

Status: demonstration only; clinical review of the added labels pending (2026-12-10).

## Context

The oral-defense minutes (Barral) ask: "Using the collected symptoms, can you
use it to feed it to gen AI that will predictably tell the probable illness per
patient". The panel framed these as secondary suggestions: the doctor makes the
diagnosis, and the list only helps them narrow down what the symptoms point to.
The team asked for three to five conditions per check, each with a percentage,
and for the AI (local Qwen through Ollama) to decide which is most likely.

ADR-0009 and ADR-0010 showed one to three labels with no number. A first
version of this ADR used a symptom-match share only. That share gave every
condition the same percent whenever each one matched a single symptom.
Example: persistent fever plus high fever with stiff neck showed 13% for every
condition. The team asked for Qwen to rank them instead.

## Decision

- **Qwen estimates the likelihood.** Qwen receives the positive and negated
  codes, the clarification answers, the catalog candidates and each
  candidate's match count. It returns three to five
  `{label, likelihood 1–100}` objects, or every candidate when the catalog has
  fewer than three. The prompt asks it to weigh all symptoms together, the
  answers and how common each condition is. "…, cause unclear" labels are
  fallbacks, ranked below a specific condition that fits. A JSON schema
  constrains the reply.
- **The server divides and validates.** The server rejects:
  - a label outside the catalog;
  - a likelihood outside 1–100;
  - a repeated label;
  - the wrong number of labels.

  `aiPercent` is each weight ÷ the sum of the listed weights, rounded. So the
  shown percents add up to about 100 and compare only the listed conditions.
  Results are sorted by `aiPercent`, then by match count, then by Qwen's order.
  Temperature is 0, so the same input normally gives the same output.
- **The symptom match is kept alongside.** Each condition's matches ÷ all
  catalog matches is still returned as `matchPercent`
  (`DemoConditionSuggestions::matchScores`), along with `matchedCount` and
  `symptomCount`. The patient sees "AI estimate · matches X of Y symptoms".
  Staff also see the evidence codes.
- **Wording.** The patient warning says the percent is an AI estimate of which
  condition best fits, not a confirmed chance of having it (English, Tagalog,
  Cebuano). The staff dialog says it is not a calibrated probability and that
  the doctor makes the diagnosis.
- Triage tiers, offline behaviour, privacy limits on the model request,
  `MYCARE_DEMO_REPORTS` gating and non-persistence of model output are
  unchanged from ADR-0010.

Spot checks with `qwen3:4b` on 2026-12-10:

| Positive codes | Result |
|---|---|
| `fever_persistent` + `fever_high_stiff_neck_altered_consciousness` | Meningitis 26%, Sepsis 24%, Dengue 19%, Typhoid fever 17%, Pulmonary tuberculosis 14% |
| `fever_mild` + `cold_cough_no_sob` | Common cold 38%, Influenza 34%, Fever, cause unclear 28% |
| `fever_with_rash_or_bleeding` + `fever_persistent` | Dengue 25%, Measles 23%, Leptospirosis 20%, Typhoid fever 17%, Persistent fever, cause unclear 15% |

## Catalog expansion

To reach 3–5 conditions, labels were added to most of the 50 codes in
`DemoConditionSuggestions::BY_SYMPTOM`. The ADR-0009 labels are kept and listed
first. The added labels are common textbook causes of each symptom, drafted on
2026-12-10. **None has been checked against a cited source or by a
clinician.** Each needs that review before the list is described as
reference-based. Codes left with fewer than three labels: `minor_wound_no_infection`,
`bleeding_severe_uncontrolled`, `burns` (one each); `insect_sting`, `snake_bite` (two).

The code file is the source of truth for the full list. Labels shown to
patients that need particular review: Threatened miscarriage, Ectopic
pregnancy, Placental abruption, Sepsis, Aortic dissection, Pulmonary embolism,
Rabies exposure, Pulmonary tuberculosis (now also under `fever_persistent`).

Because one session now maps to more labels, the possible-condition report
counts each session under more condition rows. Suppression still applies.

## Consequences

- The panel's "probable illness" request is met: the AI ranks the conditions
  and gives each a percentage.
- **The percent is a general language model's opinion, not a measured
  probability.** Its accuracy has not been evaluated, it can change with the
  model or prompt, and it may be wrong in either direction. Do not present it
  as diagnostic accuracy or calibrated probability. A real probability needs a
  clinician-reviewed catalog and evaluation on labelled cases (the evaluation
  plan is in the amendment tracker).
- Revert:
  - restore `BY_SYMPTOM` and remove `matchScores`;
  - remove the new response fields, the PWA/portal rendering and the
    `possibleIllnessMatch` strings;
  - set the Qwen schema back to a 1–3 `labels` array.
