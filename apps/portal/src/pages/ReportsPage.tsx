import { ApiError } from "@mycare/api-client";
import {
  Async,
  Banner,
  Button,
  Card,
  DataTable,
  Dialog,
  PageHeader,
  SelectField,
  formatDate,
  formatDateTime,
  saveBlob,
  useAsync,
} from "@mycare/ui";
import { useRef, useState } from "react";
import type { DemoCase, LocalConditionResult } from "@mycare/api-client";
import { api } from "../api";
import { PrivacyNote, RangeFilters, useRangeFilters } from "./filters";

/**
 * Figure 34, Data & Reports (UT-018). Every export carries the same privacy
 * guarantees as the live dashboard: de-identified, aggregated, suppressed
 * below five, and scoped to the account's barangay.
 */
export function ReportsPage() {
  const { range, setRange, today } = useRangeFilters(30);
  const [type, setType] = useState("tier_summary");
  const [format, setFormat] = useState<"csv" | "pdf">("csv");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const [notice, setNotice] = useState<string>();
  const state = useAsync(() => api.staff.reports(), []);
  const [downloading, setDownloading] = useState<number>();

  async function generate() {
    setBusy(true);
    setError(undefined);
    setNotice(undefined);
    try {
      const report = await api.staff.generateReport({ type, format, from: range.from, to: range.to, barangayId: range.barangayId });
      const file = await api.staff.downloadReport(report.id);
      saveBlob(file.blob, file.filename);
      setNotice(`${report.label} downloaded as ${file.filename}.`);
      state.reload();
    } catch (e) {
      setError(e instanceof ApiError ? e.message : (e as Error).message);
    } finally {
      setBusy(false);
    }
  }

  async function download(id: number) {
    setDownloading(id);
    try {
      const file = await api.staff.downloadReport(id);
      saveBlob(file.blob, file.filename);
    } catch (e) {
      setError((e as Error).message);
    } finally {
      setDownloading(undefined);
    }
  }

  return (
    <>
      <PageHeader title="Data & reports" subtitle="Export triage data for your records and for higher-level reporting." />

      <Async state={state}>
        {(data) => (
          <div className="mc-stack">
            {error && <Banner tone="danger">{error}</Banner>}
            {notice && <Banner tone="success">{notice}</Banner>}

            <Card title="Generate a report">
              <div className="mc-row mc-items-end">
                <SelectField label="Report" value={type} onChange={(e) => setType(e.target.value)}>
                  {data.types.map((t) => (
                    <option key={t.key} value={t.key}>
                      {t.label}
                    </option>
                  ))}
                </SelectField>
                <RangeFilters range={range} onChange={setRange} today={today} />
                <SelectField label="Format" value={format} onChange={(e) => setFormat(e.target.value as "csv" | "pdf")}>
                  <option value="csv">CSV</option>
                  <option value="pdf">PDF</option>
                </SelectField>
                <Button busy={busy} onClick={() => void generate()}>
                  Generate & download
                </Button>
              </div>
              <PrivacyNote>
                Exports inherit the dashboard's privacy rules: any bucket with fewer than five sessions is written as “&lt;5”, never a raw number. Every
                export is recorded in the audit log.
              </PrivacyNote>
            </Card>

            {data.types.some((entry) => entry.key === "demo_demographics") && <DemoCasesPanel range={range} />}

            <Card title="Recently generated">
              <DataTable
                rows={data.reports}
                rowKey={(r) => r.id}
                empty="No reports generated yet."
                columns={[
                  { key: "label", header: "Report", render: (r) => r.label },
                  { key: "range", header: "Period", render: (r) => `${formatDate(r.from)} – ${formatDate(r.to)}` },
                  { key: "barangay", header: "Barangay", render: (r) => r.barangayName ?? "All in scope" },
                  { key: "format", header: "Format", render: (r) => r.format.toUpperCase() },
                  { key: "size", header: "Size", numeric: true, render: (r) => `${r.fileSizeKb} kB` },
                  { key: "when", header: "Generated", render: (r) => formatDateTime(r.generatedAt) },
                  {
                    key: "download",
                    header: <span className="mc-visually-hidden">Download</span>,
                    render: (r) => (
                      <Button size="sm" variant="secondary" busy={downloading === r.id} onClick={() => void download(r.id)}>
                        Download
                      </Button>
                    ),
                  },
                ]}
              />
            </Card>
          </div>
        )}
      </Async>
    </>
  );
}

function DemoCasesPanel({ range }: { range: { from: string; to: string; barangayId?: number | null } }) {
  const cases = useAsync(() => api.staff.demoCases(range), [range.from, range.to, range.barangayId]);
  const [selectedCase, setSelectedCase] = useState<DemoCase | null>(null);
  const [result, setResult] = useState<LocalConditionResult>();
  const [busy, setBusy] = useState<number>();
  const [error, setError] = useState<string>();
  const requestId = useRef(0);

  async function generate(row: DemoCase) {
    const currentRequest = ++requestId.current;
    setSelectedCase(row);
    setResult(undefined);
    setError(undefined);
    setBusy(row.sessionId);
    try {
      const generated = await api.staff.localSuggestions(row.sessionId);
      if (requestId.current === currentRequest) setResult(generated);
    } catch {
      if (requestId.current === currentRequest) setError("Could not generate suggestions. Try again.");
    } finally {
      if (requestId.current === currentRequest) setBusy(undefined);
    }
  }

  function closeDialog() {
    requestId.current += 1;
    setSelectedCase(null);
    setBusy(undefined);
  }

  return (
    <>
      <Card title="Possible conditions for staff review">
        <p>Unreviewed associations from public references. These are not diagnoses. Patient triage guidance does not use them.</p>
        <Async state={cases}>
        {(rows: DemoCase[]) => (
          <DataTable
            rows={rows}
            rowKey={(row) => row.sessionId}
            empty="No synced cases in this range."
            columns={[
              { key: "id", header: "Numeric ID", render: (row) => row.patientNumber ?? "Earlier session" },
              { key: "when", header: "Completed", render: (row) => formatDateTime(row.completedAt) },
              { key: "barangay", header: "Barangay", render: (row) => row.barangay ?? "—" },
              { key: "age", header: "Age range", render: (row) => row.ageBand ?? "Not stated" },
              { key: "gender", header: "Gender", render: (row) => row.gender ?? "Not stated" },
              { key: "economic", header: "Economic group", render: (row) => row.economicGroup ?? "Not stated" },
              { key: "local", header: "Suggestions", render: (row) => {
                return (
                  <Button size="sm" variant="secondary" busy={busy === row.sessionId} onClick={() => void generate(row)}>
                    Generate suggestions
                  </Button>
                );
              } },
            ]}
          />
        )}
        </Async>
      </Card>
      <Dialog
        open={selectedCase !== null}
        title={`Possible conditions — ${selectedCase?.patientNumber ?? "earlier session"}`}
        onClose={closeDialog}
        footer={<Button variant="secondary" onClick={closeDialog}>Close</Button>}
      >
        <p>Reference associations: {selectedCase?.possibleConditions.join(", ") || "No demo association"}</p>
        {busy === selectedCase?.sessionId && <p>Generating suggestions…</p>}
        {error && <Banner tone="danger">{error}</Banner>}
        {result && (
          <>
            <h3>Suggested conditions</h3>
            {result.suggestions.length === 0 ? (
              <p>Insufficient coded information.</p>
            ) : (
              <ul>
                {result.suggestions.map((item) => (
                  <li key={item.label}>
                    <strong>{item.label} — {item.aiPercent}%</strong> AI estimate
                    {" "}(matches {item.matchedCount} of {item.symptomCount} symptoms: {item.evidenceCodes.join(", ")})
                  </li>
                ))}
              </ul>
            )}
            <p className="mc-small">Unvalidated suggestions. Staff review only. Not a diagnosis. The percent is the AI model's relative estimate among the listed conditions, not a calibrated probability; the doctor makes the diagnosis.</p>
          </>
        )}
      </Dialog>
    </>
  );
}
