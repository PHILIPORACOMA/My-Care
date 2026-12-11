// @vitest-environment jsdom
import type { Dashboard, FacilityEntry, StaffUser, Trends } from "@mycare/api-client";
import { fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import { beforeEach, describe, expect, it, vi } from "vitest";

const staff: StaffUser = {
  id: 2,
  email: "nurse@rhu.example",
  role: "sub_admin",
  roleLabel: "Sub Admin",
  barangayId: 7,
  barangayName: "Valladolid",
};

const cell = (n: number | null) => (n === null ? { display: "<5", suppressed: true, value: null } : { display: String(n), suppressed: false, value: n });

const dashboard: Dashboard = {
  range: { from: "2026-09-01", to: "2026-09-18" },
  total: cell(18),
  tiers: { home: cell(7), rhu: cell(6), emergency: cell(null) },
  topSymptoms: [{ code: "code_a", displayName: "Fixture A", count: cell(12) }],
  computedAt: "2026-09-18T03:00:00+00:00",
};

const trends: Trends = {
  series: [
    { date: "2026-09-17", total: cell(12), tiers: { home: cell(7), rhu: cell(null), emergency: cell(null) } },
    { date: "2026-09-18", total: cell(null), tiers: { home: cell(null), rhu: cell(null), emergency: cell(null) } },
  ],
  clusters: [{ symptomCode: "code_a", displayName: "Fixture A", tier: "rhu", currentWeek: cell(12), changePercent: 38 }],
  currentWeek: { from: "2026-09-12", to: "2026-09-18" },
  watchList: [{ symptomCode: "code_a", displayName: "Fixture A", tier: null, currentWeek: cell(12), changePercent: 38, state: "rising" }],
  computedAt: "2026-09-18T03:00:00+00:00",
};

/* Placeholder numbers: test scaffolding, not real contact details. */
const facilities: FacilityEntry[] = [
  { id: 1, barangayId: 7, barangayName: "Valladolid", name: "Valladolid RHU", type: "rhu", address: null, contactNumber: "0900 000 0001", operatingHours: null, isActive: true },
  { id: 2, barangayId: null, barangayName: null, name: "City Hotline", type: "emergency_hotline", address: null, contactNumber: "0900 000 0002", operatingHours: "24/7", isActive: true },
];

const api = {
  auth: { me: vi.fn(async () => staff), login: vi.fn(), logout: vi.fn() },
  staff: {
    dashboard: vi.fn(async () => dashboard),
    trends: vi.fn(async () => trends),
    barangays: vi.fn(async () => []),
    syncStatus: vi.fn(),
    facilities: vi.fn(async () => facilities),
    map: vi.fn(),
    reports: vi.fn(),
    demoCases: vi.fn(),
    localSuggestions: vi.fn(),
    generateReport: vi.fn(),
    downloadReport: vi.fn(),
  },
};

vi.mock("./api", () => ({ api, onUnauthenticated: () => () => {} }));

const { App } = await import("./App");
const { AuthProvider } = await import("./auth");
const { TrendsPage } = await import("./pages/TrendsPage");
const { EmergencyNumbersPage } = await import("./pages/EmergencyNumbersPage");
const { ReportsPage } = await import("./pages/ReportsPage");

function renderIn(children: React.ReactNode, path = "/") {
  return render(
    <MemoryRouter initialEntries={[path]}>
      <AuthProvider>{children}</AuthProvider>
    </MemoryRouter>
  );
}

const renderApp = () => renderIn(<App />);

describe("portal", () => {
  beforeEach(() => vi.clearAllMocks());

  /* UT-017 and UT-020 as the health worker sees them. */
  it("shows tier counts and never renders a suppressed number", async () => {
    renderApp();

    // The heading renders before the request resolves, so wait for a figure.
    expect(await screen.findByText("7")).toBeInTheDocument();
    expect(screen.getByRole("heading", { name: /Triage overview/ })).toBeInTheDocument();
    // Emergency was under five: masked, with an explanation, and no digit.
    const masked = screen.getAllByTitle(/Fewer than 5/);
    expect(masked.length).toBeGreaterThan(0);
    expect(masked[0]!.textContent).toContain("<5");
  });

  it("names the health worker's own barangay, and offers no barangay chooser", async () => {
    renderApp();

    // Figure 31's heading: "Brgy. {name} — Triage overview".
    await waitFor(() => expect(screen.getByRole("heading", { name: /Brgy\. Valladolid/ })).toBeInTheDocument());
    expect(screen.queryByLabelText("Barangay")).toBeNull();
    await waitFor(() => expect(api.staff.dashboard).toHaveBeenCalled());
  });

  it("shows masked demographic session counts when demo data is available", async () => {
    api.staff.dashboard.mockResolvedValueOnce({
      ...dashboard,
      demographics: {
        age_band: { "18-29": cell(5), "Not stated": cell(null) },
        gender: { female: cell(5), "Not stated": cell(null) },
        economic_group: { low: cell(5), "Not stated": cell(null) },
      },
    });
    renderApp();
    expect(await screen.findByRole("region", { name: "Demographics" })).toBeInTheDocument();
    expect(screen.getByText(/Session counts, not unique patients/)).toBeInTheDocument();
    expect(screen.getAllByTitle(/Fewer than 5/).length).toBeGreaterThan(0);
  });

  it("shows suggestions only after staff requests them", async () => {
    api.staff.reports.mockResolvedValue({ types: [{ key: "demo_demographics", label: "Demographics" }], reports: [] });
    api.staff.demoCases.mockResolvedValue([{ sessionId: 9, patientNumber: "1234567890123456", completedAt: "2026-12-08T00:00:00Z", barangay: "Valladolid", ageBand: null, gender: null, economicGroup: null, possibleConditions: ["Urinary tract infection"] }]);
    api.staff.localSuggestions.mockResolvedValue({ suggestions: [{ label: "Urinary tract infection", evidenceCodes: ["painful_urination"], matchedCount: 1, symptomCount: 1, matchPercent: 25, aiPercent: 60 }], note: "Staff review only" });
    renderIn(<ReportsPage />);
    const button = await screen.findByRole("button", { name: "Generate suggestions" });
    expect(api.staff.localSuggestions).not.toHaveBeenCalled();
    expect(screen.queryByRole("dialog")).toBeNull();
    fireEvent.click(button);
    const dialog = await screen.findByRole("dialog");
    expect(within(dialog).getByText(/Reference associations: Urinary tract infection/)).toBeInTheDocument();
    expect(within(dialog).getByRole("heading", { name: "Suggested conditions" })).toBeInTheDocument();
    expect(await within(dialog).findByText(/Urinary tract infection — 60%/)).toBeInTheDocument();
    expect(within(dialog).getByText(/matches 1 of 1 symptoms: painful_urination/)).toBeInTheDocument();
    expect(within(dialog).getByText(/Unvalidated suggestions.*Not a diagnosis/)).toBeInTheDocument();
    expect(dialog.textContent).not.toMatch(/\blocal\b/i);
    expect(screen.queryByRole("columnheader", { name: "Possible conditions" })).toBeNull();
    expect(api.staff.localSuggestions).toHaveBeenCalledWith(9);
    fireEvent.click(within(dialog).getByRole("button", { name: "Close" }));
    expect(screen.queryByRole("dialog")).toBeNull();
  });

  /*
   * Figure 31 shows "▲ 12% vs last week" under each figure. It is only honest
   * when both periods are displayable: a percentage against a suppressed
   * figure would let a reader solve for the hidden count.
   */
  it("states a change only when both periods are displayable", async () => {
    api.staff.dashboard
      .mockResolvedValueOnce({ ...dashboard, tiers: { home: cell(14), rhu: cell(6), emergency: cell(null) } })
      .mockResolvedValueOnce({ ...dashboard, tiers: { home: cell(7), rhu: cell(6), emergency: cell(null) } });

    renderApp();

    expect(await screen.findByText(/100% vs previous period/)).toBeInTheDocument();
    expect(screen.getByText("No change vs previous period")).toBeInTheDocument();
    // Emergency is suppressed in both periods, so no change line at all.
    expect(screen.getAllByText(/vs previous period/)).toHaveLength(2);
  });

  it("states the cluster banner in words a health worker can act on", async () => {
    renderIn(<TrendsPage />);

    await waitFor(() => expect(screen.getByText(/Possible clusters this week/)).toBeInTheDocument());
    expect(screen.getByText(/38% week-over-week rise in rhu referrals/)).toBeInTheDocument();
    expect(screen.getByText(/Worth a look, not a conclusion/)).toBeInTheDocument();
  });

  /*
   * Figure 32's chart must not size a bar to a hidden count: a suppressed day
   * is a fixed hatched block, and within a shown day the masked tiers collapse
   * into one block whose height is only their sum.
   */
  it("draws suppressed days as hatching rather than a bar", async () => {
    const { container } = renderIn(<TrendsPage />);

    await waitFor(() => expect(container.querySelector("svg")).toBeTruthy());

    const titles = [...container.querySelectorAll("rect > title")].map((t) => t.textContent);
    expect(titles.some((t) => t?.includes("2026-09-18") && t.includes("Fewer than 5"))).toBe(true);
    expect(titles).toContain("2026-09-17 — Home management: 7");
  });

  /* ADR-0005: RHU staff see the numbers patients are given, and cannot change them. */
  it("lists the emergency numbers read-only, hotline first, city-wide ones marked", async () => {
    renderIn(<EmergencyNumbersPage />, "/emergency-numbers");

    const rows = await screen.findAllByRole("row");
    // Header, then the hotline ahead of the RHU: the order "Call for help" prefers.
    expect(rows[1]).toHaveTextContent("City Hotline");
    expect(rows[1]).toHaveTextContent("City-wide");
    expect(rows[2]).toHaveTextContent("Valladolid RHU");
    expect(screen.getByText("0900 000 0002")).toBeInTheDocument();
    expect(screen.getByText(/system administrator/)).toBeInTheDocument();
    // No way to edit from the portal.
    expect(screen.queryByRole("button", { name: /edit|deactivate|add/i })).toBeNull();
    expect(screen.queryByRole("textbox")).toBeNull();
  });
});
