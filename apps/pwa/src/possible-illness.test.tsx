// @vitest-environment jsdom
import type { RulesetBundle } from "@mycare/ruleset";
import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, expect, it, vi } from "vitest";

const bundle: RulesetBundle = {
  versionLabel: "demo-fixture",
  symptomCodes: [{ code: "painful_urination", displayName: "Painful urination", needsClarification: false }],
  lexiconTerms: [{ symptomCode: "painful_urination", language: "en", term: "fixture burning", isNegation: false }],
  severityThresholds: [],
  clarificationQuestions: [],
  rules: [{
    code: "R-001", name: "Fixture", expression: "IF painful_urination THEN rhu",
    conditions: [{ symptomCode: "painful_urination", operator: "AND" }],
    outcomeTier: "rhu", priority: 1, isActive: true,
  }],
  healthTips: [],
};

let modelRequest: Record<string, unknown> | undefined;
let modelUnavailable = false;

beforeEach(async () => {
  vi.stubEnv("MODE", "demo");
  vi.resetModules();
  modelRequest = undefined;
  modelUnavailable = false;
  const storage = await import("./storage");
  await storage.clearEverything();
  await storage.writePrefs({
    language: "en",
    ageConfirmed: true,
    patientNumber: "1234567890123456",
    barangay: { id: 1, name: "Valladolid", city: "Carcar City" },
    device: { id: 3, token: "fixture-device-token", barangayId: 1 },
    bundle: { versionLabel: "demo-fixture", publishedAt: null, fetchedAt: new Date().toISOString(), bundle },
  });

  vi.stubGlobal("fetch", async (url: string, init: RequestInit = {}) => {
    const path = String(url);
    if (path.endsWith("/api/v1/ruleset/current")) {
      return new Response(JSON.stringify({ versionLabel: "demo-fixture", publishedAt: null, bundle }), { status: 200 });
    }
    if (path.endsWith("/api/v1/facilities")) return new Response(JSON.stringify({ facilities: [] }), { status: 200 });
    if (path.endsWith("/api/v1/demo/possible-illness")) {
      modelRequest = JSON.parse(String(init.body)) as Record<string, unknown>;
      if (modelUnavailable) throw new TypeError("offline");
      return new Response(JSON.stringify({ suggestions: [
        { label: "Urinary tract infection", evidenceCodes: ["painful_urination"], matchedCount: 1, symptomCount: 1, matchPercent: 25, aiPercent: 60 },
        { label: "Urethritis", evidenceCodes: ["painful_urination"], matchedCount: 1, symptomCount: 1, matchPercent: 25, aiPercent: 25 },
        { label: "Kidney stones", evidenceCodes: ["painful_urination"], matchedCount: 1, symptomCount: 1, matchPercent: 25, aiPercent: 15 },
      ] }), { status: 200 });
    }
    return new Response(JSON.stringify({ client_batch_uuid: "b", status: "complete", stored_session_uuids: [], duplicate: false }), { status: 200 });
  });
});

afterEach(() => {
  vi.unstubAllGlobals();
  vi.unstubAllEnvs();
});

async function completeCheck() {
  const { App } = await import("./App");
  const user = userEvent.setup();
  render(<App />);
  await user.click(await screen.findByRole("button", { name: /Check symptoms/ }));
  await user.type(await screen.findByRole("textbox"), "fixture burning");
  await user.click(screen.getByRole("button", { name: "Continue" }));
  expect(await screen.findByText("Go to the nearest Rural Health Unit.", {}, { timeout: 5000 })).toBeInTheDocument();
}

it("shows Qwen's constrained possible illness after the triage advice without sending raw words or ID", async () => {
  await completeCheck();

  const section = await screen.findByRole("region", { name: "Possible condition" });
  expect(await within(section).findByText("Urinary tract infection")).toBeInTheDocument();
  expect(within(section).getAllByRole("listitem")).toHaveLength(3);
  expect(within(section).getAllByRole("listitem")[0]).toHaveTextContent(/Urinary tract infection\s*60%/);
  expect(within(section).getByText("15%")).toBeInTheDocument();
  expect(within(section).getAllByText("AI estimate · matches 1 of 1 symptoms")).toHaveLength(3);
  expect(within(section).getByText(/AI estimate of which condition best fits.*not a confirmed chance/)).toBeInTheDocument();
  expect(within(section).getByText(/They are not a diagnosis/)).toBeInTheDocument();
  expect(within(section).getByText(/Some labels describe a symptom or injury/)).toBeInTheDocument();
  await waitFor(() => expect(modelRequest).toBeDefined());
  expect(modelRequest).toMatchObject({ positiveSymptomCodes: ["painful_urination"] });
  expect(JSON.stringify(modelRequest)).not.toMatch(/fixture burning|1234567890123456|rhu/);
});

it("keeps the RHU result visible when suggestions cannot be generated", async () => {
  modelUnavailable = true;
  await completeCheck();

  expect(await screen.findByText("Suggestions are unavailable. Follow the care advice above.")).toBeInTheDocument();
  expect(screen.getByText("Go to the nearest Rural Health Unit.")).toBeInTheDocument();
});
