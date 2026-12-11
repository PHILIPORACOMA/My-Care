# ADR-0012: Forensic report

**Status:** Accepted (post-defense revision)
**Date:** 2026-12-10

## Context

In the CAPSTONE-30 minutes, panelist Durano asked to "Add a forensic report".
In the same minutes, Barral asked that the audit trail support accountability.

The audit log already records every privileged action, stamped with the actor
and time (Figure 41, Table 19). Its export is de-identified for external review
and has no filters. An investigation asks narrower questions: what did this
account do, who changed this record, and what did it look like before and
after. It also needs evidence that the report itself can be trusted.

## Decision

Add a `forensic` report type ("Forensic report"), for super-admins only. It is
generated from the console's Audit log screen.

- **Filters:** period, account, audit category, record type (an audited table)
  and record number.
- **Before and after:** each update entry already stores the changed fields'
  previous values (`old_value`). A field's value *after* a change is its
  *before* value in the next change to the same record. When no later change
  exists, it is the record's value now. This needs no `new_value` column, which
  was rejected earlier (data dictionary, Table 19).
- **Evidence seal:** a SHA-256 hash chain over every entry in the report, built
  from the stored values. Each row shows its seal prefix. If the report is
  generated again with the same scope and period, the seal matches only if
  none of those entries changed.
- **Skipped entry numbers:** gaps in audit ids within the period are listed.
  The app cannot edit or delete entries. However, MySQL also skips an id when a
  transaction rolls back, so a gap is a lead to check, not proof of tampering.
- **File fingerprint, for every report type:** a SHA-256 of each generated file
  is stored beside it (`reports/{id}.{format}.sha256`). It is returned as
  `sha256`, shown in the console and sent as `X-Content-SHA256`. A file that no
  longer matches its fingerprint is refused with 409.
- **PDF:**
  - At a glance facts.
  - Activity per day as a line graph: all entries, record changes, sign-ins,
    and failed or blocked sign-ins.
  - Accounts involved.
  - The timeline with before and after values.
  - The integrity section.
- **CSV:** the same rows, with the scope and seal in its preamble.

## Privacy

- **Internal report:** unlike the audit log export, it names staff accounts
  (sign-in addresses), because accountability needs them. Only super-admins
  can generate or download it, and sub-admins cannot list it.
- **Never shown:** password digests, API tokens and remember tokens show as
  `[secret]`. An attempted sign-in address stays removed, because it may hold a
  mistyped password.
- **No patient data:** the audit log has none.

## Consequences

- No schema change; Table 19 is unchanged.
- The seal proves the entries are unchanged only against a stored or printed
  earlier seal. It does not prevent a database administrator from rewriting
  history before the first report is made. A write-once log store would be
  needed for that, and is out of scope.
- Rolled-back test runs leave skipped numbers, so a local database may show
  some.
