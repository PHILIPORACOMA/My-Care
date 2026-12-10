# ADR-0010: Temporary Qwen condition trial

Status: temporary demonstration; retain only if the user accepts the trial.

The staff case panel can request a local Ollama model on `127.0.0.1:11434` to
rank at most three labels already associated with a session's positive symptom
codes. The request contains coded symptoms, negated codes, clarification
answers, and the allowed labels. It excludes patient number, demographic
profile, raw symptom text, urgency tier, and contact details. The backend
rejects labels outside the demo catalog and does not persist model output.
No model output changes the on-device triage engine.

The local `dev:demo` patient PWA now makes a separate request after it has
displayed the deterministic tier. Its device-authenticated endpoint accepts
only positive and negated symptom codes and fixed clarification answers. The
PWA does not send raw symptom text, patient number, demographics, or the tier
to Qwen. The endpoint returns at most three catalog labels without storing
them. The result screen calls them "Possible condition" and warns that
they are not a diagnosis and a health worker must confirm. If the phone is
offline, the model is unavailable, or no label fits, the care tier and advice
remain visible. The model runs on the API host, not on the low-end phone.

This is an interface trial, not a validated illness predictor. The local
`qwen3:4b` general model is not clinically validated; it only tests the
request path and user interface. The server uses a JSON schema requiring one
to three existing demo labels when a mapped positive code is present and
rejects any other output. Broad symptoms and injuries use cause-unclear or
presentation labels. There is no
confidence score, calibrated probability, diagnosis, or prescription.
ADR-0011 (2026-12-10) widens this to three to five labels and has Qwen give
each a relative likelihood, shown as an AI-estimate percent. It is still not a
calibrated probability.

The original staff endpoint is staff-authenticated and barangay-scoped. The
new patient endpoint requires a device token and is rate limited. Both are
available only when `MYCARE_DEMO_REPORTS=true` in a local or testing environment. Set
`MYCARE_LOCAL_AI_MODEL` to an installed Ollama model to enable inference. A
missing or unavailable model returns an error; the app does not silently fall
back to a cloud service or pretend to generate a result.

Before any deployment: clinical evaluation on labeled cases, privacy review,
manuscript amendment of the patient result and offline claim, reviewed
Tagalog/Cebuano wording and condition labels, and an approved medical model
and hosting plan. The current catalog labels appear in English.

## Revert after the user's test

The pre-trial copies of the original staff-trial files are in
`%TEMP%\mycare-local-ai-rollback-20261208`. If the user rejects the trial,
remove the new patient endpoint, PWA request/UI and tests as well as the staff
trial's two new PHP files. Restore only the original trial's edits from the
backups and stop the local Ollama process. Remove the temporary
`MYCARE_LOCAL_AI_MODEL` line from `apps/api/.env` and the downloaded `qwen3:4b` model if this trial is rejected.
Preserve all earlier dashboard, demographic, and report changes. Do not remove
Ollama itself without checking whether the user uses it for another project.
