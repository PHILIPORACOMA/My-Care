# ADR-0010: Temporary local GenAI condition trial

Status: temporary demonstration; remove after user evaluation.

The staff case panel can request a local Ollama model on `127.0.0.1:11434` to
rank at most three labels already associated with a session's positive symptom
codes. The request contains coded symptoms, negated codes, clarification
answers, and the allowed labels. It excludes patient number, demographic
profile, raw symptom text, urgency tier, and contact details. The backend
rejects labels outside the demo catalog and does not persist model output.
No model output changes the on-device triage engine or reaches the patient.

This is an interface trial, not a validated illness predictor. The local
`qwen3:4b` general model is not clinically validated; it only tests the
request path and user interface. The server uses a JSON schema limiting the
model to existing demo labels and rejects any other output. There is no
confidence score, calibrated probability, diagnosis, or prescription.

The endpoint is staff-authenticated, barangay-scoped, and available only when
`MYCARE_DEMO_REPORTS=true` in a local or testing environment. Set
`MYCARE_LOCAL_AI_MODEL` to an installed Ollama model to enable inference. A
missing or unavailable model returns an error; the app does not silently fall
back to a cloud service or pretend to generate a result.

Before any deployment: clinical evaluation on labeled cases, privacy review,
manuscript amendment, and an approved medical model and hosting plan.

## Revert after the user's test

The pre-trial copies of modified files are in
`%TEMP%\mycare-local-ai-rollback-20261208`. Remove the two new PHP files and
this ADR, restore only the trial's edits to the backed-up files, and stop the
local Ollama process. Remove the temporary `MYCARE_LOCAL_AI_MODEL` line from
`apps/api/.env` and the downloaded `qwen3:4b` model if this trial is rejected.
Preserve all earlier dashboard, demographic, and report changes. Do not remove
Ollama itself without checking whether the user uses it for another project.
