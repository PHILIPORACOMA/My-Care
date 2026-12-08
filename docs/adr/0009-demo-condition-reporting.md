# ADR-0009: Demo-only staff condition reporting

Status: demonstration only; clinical and manuscript review pending (2026-12-06).

## Context

The oral-defense minutes ask for possible disease labels, demographic reports,
and graphical PDF reports. The project currently stores no patient identifier
or demographics and promises aggregate-only exports. The user authorized a
demo before the manuscript amendment, not a clinical deployment.

## Decision

- Only the PWA's `dev:demo` build assigns a random 16-digit label to its local profile. It has no name
  lookup. New checks reuse it until **Start over** clears IndexedDB. Already
  synced records retain the old label on the server. Browser HTTP cache alone
  does not necessarily clear IndexedDB. A shared browser profile must be
  cleared between patients; the app has no multi-patient profile switch.
- Age band, gender, and self-described economic group are optional in Settings. The
  category set and Tagalog/Cebuano wording are drafts requiring review.
- Old sync clients remain valid: the four new fields are nullable and the
  migration only adds columns. Raw symptom text remains on the device.
- Staff-only case suggestions are simple, unreviewed associations from positive
  symptom codes. They neither diagnose nor affect the triage engine's tier.
  They have no confidence score. Missing associations yield no suggestion.
- The temporary local Qwen trial also shows up to three catalog labels on the
  demo patient result after the tier. This is a separate online-only request,
  with a diagnosis warning and no effect on triage (ADR-0010).
- The case view and demographic report require `MYCARE_DEMO_REPORTS=true`.
  Production refuses them even when that flag is set. RHU accounts remain
  barangay scoped; super-admins can use the portal too.
- Demographic and possible-condition exports use `SuppressionRule` for every count. The case view is
  individual-level and therefore changes the privacy model; it is demo-only.
  The PDF adds bars from visible, already-suppressed counts, while CSV remains
  tabular.

## Demo label sources

These sources list symptom associations. They do not validate this mapping or
establish a diagnosis for any individual.

The local demo catalog covers 34 of the draft ruleset's 50 symptom codes. The
remaining codes are too nonspecific for a useful condition label from the code
alone, or describe an event/injury rather than an illness. A missing label means
"insufficient coded information," not that the patient has no illness. The
temporary local model may select at most three labels from this catalog; it
does not calculate a probability. All additions below still need clinical
review and manuscript amendment before deployment.

| Symptom code | Possible conditions | Source |
|---|---|---|
| `cold_cough_no_sob` | Common cold; influenza; COVID-19 | https://medlineplus.gov/ency/article/003072.htm ; https://medlineplus.gov/ency/article/007770.htm |
| `headache_mild_moderate` | Tension headache; migraine | https://medlineplus.gov/ency/article/003024.htm |
| `diarrhea_mild_no_dehydration` | Viral gastroenteritis; foodborne illness | https://medlineplus.gov/ency/article/003126.htm |
| `muscle_pain_post_exertion` | Muscle strain | https://medlineplus.gov/ency/article/003178.htm |
| `cough_persistent` | Pulmonary tuberculosis (screening possibility at two weeks, not a diagnosis) | https://itis2.doh.gov.ph/assets/img/downloads/mop/NTP_MOP_6th_Edition.pdf |
| `diarrhea_mild_dehydration` | Dehydration; viral gastroenteritis | https://medlineplus.gov/ency/article/003126.htm ; https://medlineplus.gov/dehydration.html |
| `wound_early_infection` | Cellulitis | https://medlineplus.gov/ency/article/000855.htm |
| `excessive_thirst_urination` | Diabetes mellitus | https://medlineplus.gov/ency/article/001214.htm |
| `difficulty_breathing` | Asthma; pneumonia | https://medlineplus.gov/ency/article/000141.htm ; https://medlineplus.gov/ency/article/000145.htm |
| `abdominal_pain_severe_rigidity` | Peritonitis | https://medlineplus.gov/ency/article/003136.htm |
| `allergic_reaction_severe` | Anaphylaxis | https://medlineplus.gov/anaphylaxis.html |
| `fever_high_stiff_neck_altered_consciousness` | Meningitis | https://medlineplus.gov/meningitis.html |
| `nausea_vomiting` | Viral gastroenteritis; foodborne illness | https://medlineplus.gov/ency/article/003117.htm |
| `heartburn_acid_reflux` | Gastroesophageal reflux | https://medlineplus.gov/heartburn.html |
| `sore_throat` | Common cold; strep throat | https://medlineplus.gov/sorethroat.html |
| `runny_blocked_nose` | Common cold; allergic rhinitis | https://medlineplus.gov/ency/article/003049.htm |
| `ear_pain_discharge` | Middle ear infection; outer ear infection | https://medlineplus.gov/ency/article/003042.htm ; https://medlineplus.gov/ency/article/007865.htm |
| `toothache_swollen_gums` | Dental abscess; tooth decay | https://medlineplus.gov/ency/article/003067.htm |
| `red_itchy_eyes` | Conjunctivitis; allergic conjunctivitis | https://medlineplus.gov/ency/article/003034.htm |
| `skin_rash_itching` | Contact dermatitis; eczema | https://medlineplus.gov/ency/article/003217.htm |
| `boil_abscess` | Skin abscess | https://medlineplus.gov/ency/article/001474.htm |
| `back_pain` | Muscle strain | https://medlineplus.gov/ency/article/007425.htm |
| `joint_pain_swelling` | Osteoarthritis; gout | https://medlineplus.gov/ency/article/003261.htm |
| `painful_urination` | Urinary tract infection; urethritis | https://medlineplus.gov/ency/article/003145.htm ; https://medlineplus.gov/ency/article/000439.htm |
| `dizziness_fainting` | Dehydration; low blood pressure | https://medlineplus.gov/ency/article/003093.htm |
| `palpitations` | Arrhythmia | https://medlineplus.gov/ency/article/003081.htm |
| `numbness_tingling` | Peripheral neuropathy; nerve compression | https://medlineplus.gov/ency/article/003206.htm |
| `swollen_feet_legs` | Venous insufficiency; heart failure | https://medlineplus.gov/ency/article/003104.htm |
| `tiredness_weakness` | Anemia; hypothyroidism | https://medlineplus.gov/ency/article/003088.htm |
| `fever_with_rash_or_bleeding` | Dengue | https://www.who.int/news-room/fact-sheets/detail/dengue-and-severe-dengue |
| `insect_sting` | Local allergic reaction | https://medlineplus.gov/ency/article/000033.htm |
| `stroke_signs` | Stroke | https://www.cdc.gov/stroke/signs-symptoms/ |
| `chest_pain_severe_radiating` | Angina; heart attack | https://medlineplus.gov/ency/article/003079.htm |
| `vaginal_discharge_itching` | Vaginal yeast infection; bacterial vaginosis | https://medlineplus.gov/ency/article/003158.htm |

## Required before deployment

Amend manuscript scope, Data Dictionary, privacy model, and Figure 34. Obtain
clinical review of every association, demographic category, and user-facing
translation. Decide whether individual case views are allowed and document
retention and access controls with the health office. The demo flag defaults
off; leave it off until those decisions are approved.

## Running the demonstration

Use `npm run dev:demo -w @mycare/pwa`. In the local API `.env`, set
`MYCARE_DEMO_REPORTS=true` and run `php artisan migrate`. Serve the API and
portal normally; a super-admin can sign into the portal as well as an RHU
sub-admin. New demo-mode checks carry the numeric label and optional profile.
Sessions synced before this change have no label. The feature is not enabled
by `npm run build -w @mycare/pwa` or by a production API environment.

## Rollback

Turn off `MYCARE_DEMO_REPORTS` to hide the new staff surfaces without changing
existing data. The additive migration has a `down()` path, but dropping its
columns deletes profile data and needs a separate data-retention decision.
